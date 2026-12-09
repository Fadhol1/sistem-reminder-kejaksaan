<?php

namespace Tests\Feature;

use App\Models\Berita;
use App\Models\Perkara;
use App\Models\PerkaraReminder;
use App\Models\PushNotificationLog;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\Fcm\FcmSenderService;
use App\Services\Notification\NotificationService;
use App\Services\PerkaraWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserDeactivationMutasiTest extends TestCase
{
    use RefreshDatabase;

    protected User $pidum;
    protected User $jaksaMutasi;
    protected User $jaksaAktif;
    protected User $kasiPidum;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pidum = User::factory()->create([
            'name' => 'Admin PIDUM',
            'email' => 'pidum.mutasi@kejaksaan.go.id',
            'password' => Hash::make('Password123!'),
            'role' => 'pidum',
            'is_active' => true,
        ]);

        $this->jaksaMutasi = User::factory()->create([
            'name' => 'Jaksa Mutasi',
            'email' => 'jaksa.mutasi@kejaksaan.go.id',
            'password' => Hash::make('Password123!'),
            'role' => 'jaksa',
            'is_active' => true,
        ]);

        $this->jaksaAktif = User::factory()->create([
            'name' => 'Jaksa Aktif',
            'email' => 'jaksa.aktif@kejaksaan.go.id',
            'password' => Hash::make('Password123!'),
            'role' => 'jaksa',
            'is_active' => true,
        ]);

        $this->kasiPidum = User::factory()->create([
            'name' => 'Kasi PIDUM',
            'email' => 'kasipidum.mutasi@kejaksaan.go.id',
            'password' => Hash::make('Password123!'),
            'role' => 'kasipidum',
            'is_active' => true,
        ]);
    }

    public function test_admin_pidum_can_deactivate_user_and_revoke_all_tokens_and_login(): void
    {
        $sanctumToken = $this->jaksaMutasi->createToken('android-app-token');
        $fcmToken = 'fcm_token_mutasi_user_12345';
        UserDeviceToken::create([
            'user_id' => $this->jaksaMutasi->id,
            'device_id' => 'hp_mutasi',
            'device_type' => 'android',
            'fcm_token' => $fcmToken,
            'fcm_token_hash' => UserDeviceToken::hashToken($fcmToken),
            'is_active' => true,
        ]);

        $this->actingAs($this->pidum)
            ->patch(route('users.toggleStatus', $this->jaksaMutasi->id), [
                'deactivated_reason' => 'Mutasi ke Kejari Palembang',
            ])
            ->assertRedirect(route('users.index'));

        $this->jaksaMutasi->refresh();

        $this->assertFalse($this->jaksaMutasi->isActive());
        $this->assertNotNull($this->jaksaMutasi->deactivated_at);
        $this->assertSame('Mutasi ke Kejari Palembang', $this->jaksaMutasi->deactivated_reason);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $sanctumToken->accessToken->id,
        ]);
        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => $this->jaksaMutasi->id,
            'is_active' => false,
        ]);

        // Login Web harus ditolak
        $this->actingAs($this->pidum)->post('/logout');
        $this->post('/login', [
            'email' => $this->jaksaMutasi->email,
            'password' => 'Password123!',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Login API Android harus ditolak dengan HTTP 403
        $this->postJson('/api/login', [
            'email' => $this->jaksaMutasi->email,
            'password' => 'Password123!',
        ])->assertStatus(403)
            ->assertJson([
                'success' => false,
            ]);
    }

    public function test_deactivated_jaksa_excluded_from_p16_create_and_notifications_but_kept_in_assigned_case_edit(): void
    {
        $this->jaksaMutasi->update([
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivated_reason' => 'Mutasi keluar daerah',
        ]);

        // 1. Pada form Tambah Perkara, hanya Jaksa aktif yang muncul
        $createRes = $this->actingAs($this->pidum)->get(route('perkara.create'));
        $createRes->assertOk();
        $createJaksas = $createRes->viewData('jaksas');
        $this->assertTrue($createJaksas->contains('id', $this->jaksaAktif->id));
        $this->assertFalse($createJaksas->contains('id', $this->jaksaMutasi->id));

        // 2. Pada form Edit Perkara yang masih terikat Jaksa mutasi, Jaksa tersebut tetap muncul dengan badge agar bisa diganti
        $perkara = Perkara::create([
            'nomor_perkara' => 'SPDP/MUTASI/01/2026',
            'tanggal_spdp' => now()->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaMutasi->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_MONITORING,
            'status_saat_ini' => 'Menunggu Berkas Tahap I',
        ]);
        $perkara->jaksas()->sync([$this->jaksaMutasi->id]);

        $editRes = $this->actingAs($this->pidum)->get(route('perkara.edit', $perkara->id));
        $editRes->assertOk();
        $editJaksas = $editRes->viewData('jaksas');
        $this->assertTrue($editJaksas->contains('id', $this->jaksaMutasi->id));
        $this->assertTrue($editJaksas->contains('id', $this->jaksaAktif->id));
        $editRes->assertSee('Nonaktif / Mutasi');

        // 3. NotificationService mengabaikan akun nonaktif
        $mockFcm = $this->createMock(FcmSenderService::class);
        $mockFcm->method('sendToToken')
            ->willReturn(['success' => true, 'http_status' => 200, 'message_id' => 'ok', 'error' => null, 'is_unregistered' => false]);
        $this->app->instance(FcmSenderService::class, $mockFcm);

        $reminder = PerkaraReminder::create([
            'perkara_id' => $perkara->id,
            'tahap' => PerkaraWorkflowService::TAHAP_MONITORING,
            'jenis_reminder' => 'SLA Monitoring SPDP',
            'tanggal_mulai' => now()->subDays(28)->toDateString(),
            'deadline' => now()->addDays(2)->toDateString(),
            'status_urgensi' => 'H-3',
            'is_active' => true,
        ]);

        $notificationService = app(NotificationService::class);
        $notificationService->notifyReminderUrgency($reminder, 'H-3');

        $this->assertDatabaseMissing('push_notification_logs', [
            'user_id' => $this->jaksaMutasi->id,
            'event_type' => NotificationService::EVENT_REMINDER_H3,
        ]);
        $this->assertDatabaseHas('push_notification_logs', [
            'user_id' => $this->kasiPidum->id,
            'event_type' => NotificationService::EVENT_REMINDER_H3,
        ]);

        $berita = Berita::create([
            'judul' => 'Uji Notif Berita Aktif Saja',
            'slug' => 'uji-notif-berita-aktif-saja',
            'konten' => 'Isi berita resmi.',
            'tanggal' => now()->toDateString(),
            'user_id' => $this->pidum->id,
            'is_published' => true,
        ]);

        $notificationService->notifyBeritaPublished($berita);

        $this->assertDatabaseMissing('push_notification_logs', [
            'user_id' => $this->jaksaMutasi->id,
            'event_type' => NotificationService::EVENT_BERITA_PUBLISHED,
        ]);
        $this->assertDatabaseHas('push_notification_logs', [
            'user_id' => $this->jaksaAktif->id,
            'event_type' => NotificationService::EVENT_BERITA_PUBLISHED,
        ]);
    }

    public function test_rbac_self_deactivation_blocked_and_reactivation_and_status_filters_work(): void
    {
        // Admin tidak bisa menonaktifkan dirinya sendiri
        $this->actingAs($this->pidum)
            ->patch(route('users.toggleStatus', $this->pidum->id))
            ->assertRedirect();
        $this->assertTrue($this->pidum->fresh()->isActive());

        // Role selain pidum ditolak 403
        $this->actingAs($this->jaksaAktif)
            ->patch(route('users.toggleStatus', $this->jaksaMutasi->id))
            ->assertStatus(403);

        $this->actingAs($this->kasiPidum)
            ->patch(route('users.toggleStatus', $this->jaksaMutasi->id))
            ->assertStatus(403);

        // Buat 1 perkara selesai + 1 perkara aktif untuk memastikan active_perkaras_count hanya menghitung yang aktif
        $perkaraAktif = Perkara::create([
            'nomor_perkara' => 'SPDP/COUNT/AKTIF/01',
            'tanggal_spdp' => now()->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaMutasi->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_KOORDINASI,
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);
        $perkaraSelesai = Perkara::create([
            'nomor_perkara' => 'SPDP/COUNT/SELESAI/02',
            'tanggal_spdp' => now()->subDays(30)->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaMutasi->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_II,
            'status_saat_ini' => 'Tahap II Selesai',
        ]);
        $this->jaksaMutasi->perkaras()->sync([$perkaraAktif->id, $perkaraSelesai->id]);

        // Nonaktifkan akun
        $this->actingAs($this->pidum)
            ->patch(route('users.toggleStatus', $this->jaksaMutasi->id))
            ->assertRedirect(route('users.index'));
        $this->assertSame('Mutasi / Nonaktif', $this->jaksaMutasi->fresh()->deactivated_reason);

        // Filter ?status=nonaktif hanya menampilkan jaksaMutasi, dengan active_perkaras_count == 1
        $nonaktifRes = $this->actingAs($this->pidum)->get('/users?status=nonaktif');
        $nonaktifRes->assertOk();
        $nonaktifUsers = $nonaktifRes->viewData('users');
        $this->assertCount(1, $nonaktifUsers);
        $this->assertSame($this->jaksaMutasi->id, $nonaktifUsers->first()->id);
        $this->assertSame(1, (int) $nonaktifUsers->first()->active_perkaras_count);

        // Filter ?status=aktif tidak menampilkan jaksaMutasi
        $aktifRes = $this->actingAs($this->pidum)->get('/users?status=aktif');
        $aktifRes->assertOk();
        $aktifUsers = $aktifRes->viewData('users');
        $this->assertFalse($aktifUsers->contains('id', $this->jaksaMutasi->id));

        // Aktifkan kembali akun
        $this->actingAs($this->pidum)
            ->patch(route('users.toggleStatus', $this->jaksaMutasi->id))
            ->assertRedirect(route('users.index'));

        $this->jaksaMutasi->refresh();
        $this->assertTrue($this->jaksaMutasi->isActive());
        $this->assertNull($this->jaksaMutasi->deactivated_at);
        $this->assertNull($this->jaksaMutasi->deactivated_reason);

        // Bisa login kembali via API
        $this->postJson('/api/login', [
            'email' => $this->jaksaMutasi->email,
            'password' => 'Password123!',
        ])->assertOk()->assertJson(['success' => true]);
    }
}

