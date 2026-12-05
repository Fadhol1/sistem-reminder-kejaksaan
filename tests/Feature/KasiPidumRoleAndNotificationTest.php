<?php

namespace Tests\Feature;

use App\Models\Perkara;
use App\Models\PerkaraReminder;
use App\Models\PushNotificationLog;
use App\Models\User;
use App\Models\UserDeviceToken;
use App\Services\Fcm\FcmSenderService;
use App\Services\Notification\NotificationService;
use App\Services\PerkaraWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KasiPidumRoleAndNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $pidum;
    protected User $kasiPidum;
    protected User $jaksaA;
    protected User $jaksaB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pidum = User::factory()->create([
            'name' => 'Admin PIDUM',
            'email' => 'pidum.kasi@kejaksaan.go.id',
            'role' => 'pidum',
        ]);

        $this->kasiPidum = User::factory()->create([
            'name' => 'Bapak Kasi Pidum',
            'email' => 'kasipidum@kejaksaan.go.id',
            'role' => 'kasipidum',
        ]);

        $this->jaksaA = User::factory()->create([
            'name' => 'Jaksa Andi',
            'email' => 'jaksa.andi@kejaksaan.go.id',
            'role' => 'jaksa',
        ]);

        $this->jaksaB = User::factory()->create([
            'name' => 'Jaksa Budi',
            'email' => 'jaksa.budi@kejaksaan.go.id',
            'role' => 'jaksa',
        ]);

        foreach ([$this->kasiPidum, $this->jaksaA, $this->jaksaB] as $idx => $user) {
            $token = "fcm_token_test_{$user->id}_{$idx}";
            UserDeviceToken::create([
                'user_id' => $user->id,
                'device_id' => "device_{$user->id}",
                'device_type' => 'android',
                'fcm_token' => $token,
                'fcm_token_hash' => UserDeviceToken::hashToken($token),
                'is_active' => true,
            ]);
        }
    }

    protected function mockFcmSuccess(): array
    {
        $sent = [];
        $mockFcm = $this->createMock(FcmSenderService::class);
        $mockFcm->method('sendToToken')
            ->willReturnCallback(function ($deviceToken, $title, $body, $data) use (&$sent) {
                $sent[] = compact('deviceToken', 'title', 'body', 'data');
                return [
                    'success' => true,
                    'http_status' => 200,
                    'message_id' => 'mock-msg-' . count($sent),
                    'error' => null,
                    'is_unregistered' => false,
                ];
            });

        $this->app->instance(FcmSenderService::class, $mockFcm);

        return [&$sent, $mockFcm];
    }

    public function test_admin_pidum_can_create_kasipidum_user_and_kasipidum_excluded_from_jaksa_assignment(): void
    {
        $this->actingAs($this->pidum)
            ->post('/users', [
                'name' => 'Kasi Pidum Baru',
                'email' => 'kasipidum.baru@kejaksaan.go.id',
                'role' => 'kasipidum',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])
            ->assertRedirect('/users');

        $this->assertDatabaseHas('users', [
            'email' => 'kasipidum.baru@kejaksaan.go.id',
            'role' => 'kasipidum',
        ]);

        $createResponse = $this->actingAs($this->pidum)->get('/perkara/create');
        $createResponse->assertOk();
        $jaksas = $createResponse->viewData('jaksas');

        $this->assertTrue($jaksas->contains('id', $this->jaksaA->id));
        $this->assertFalse($jaksas->contains('id', $this->kasiPidum->id));
        $this->assertFalse($jaksas->where('role', 'kasipidum')->isNotEmpty());
    }

    public function test_kasipidum_has_global_read_only_monitoring_and_filtering_on_api(): void
    {
        $perkaraTanpaJaksa = Perkara::create([
            'nomor_perkara' => 'SPDP/001/KASI/2026',
            'tanggal_spdp' => now()->toDateString(),
            'penyidik' => 'Polres OKU',
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_KOORDINASI,
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);

        $perkaraJaksaA = Perkara::create([
            'nomor_perkara' => 'SPDP/002/KASI/2026',
            'tanggal_spdp' => now()->subDays(5)->toDateString(),
            'penyidik' => 'Polsek Baturaja',
            'jaksa' => $this->jaksaA->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_P24,
            'status_saat_ini' => 'Menunggu Hasil Penelitian (P-24)',
        ]);
        $perkaraJaksaA->jaksas()->sync([$this->jaksaA->id]);

        $reminderOverdue = PerkaraReminder::create([
            'perkara_id' => $perkaraJaksaA->id,
            'tahap' => PerkaraWorkflowService::TAHAP_P24,
            'jenis_reminder' => 'SLA Penelitian Berkas (P-24)',
            'tanggal_mulai' => now()->subDays(16)->toDateString(),
            'deadline' => now()->subDay()->toDateString(),
            'status_urgensi' => 'Overdue',
            'is_active' => true,
        ]);

        $perkaraSelesai = Perkara::create([
            'nomor_perkara' => 'SPDP/003/KASI/2026',
            'tanggal_spdp' => now()->subDays(20)->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaB->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_II,
            'status_saat_ini' => 'Tahap II Selesai',
        ]);
        $perkaraSelesai->jaksas()->sync([$this->jaksaB->id]);

        Sanctum::actingAs($this->kasiPidum);

        // 1. Monitoring global semua perkara + ringkasan tahap
        $indexRes = $this->getJson('/api/perkara');
        $indexRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.tanpa_jaksa', 1)
            ->assertJsonPath('summary.per_tahap.koordinasi_awal', 1)
            ->assertJsonPath('summary.per_tahap.penelitian_p24', 1)
            ->assertJsonPath('summary.per_tahap.tahap_ii', 1)
            ->assertJsonCount(3, 'data.data');

        // 2. Filtering tanpa_jaksa, tahap, dan urgensi
        $this->getJson('/api/perkara?status_kelompok=tanpa_jaksa')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $perkaraTanpaJaksa->id);

        $this->getJson('/api/perkara?tahap=' . urlencode(PerkaraWorkflowService::TAHAP_P24))
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $perkaraJaksaA->id);

        $this->getJson('/api/perkara?urgensi=Overdue')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $perkaraJaksaA->id);

        // 3. Akses baca detail, timeline, reminder, dan log reminder milik semua jaksa
        $this->getJson("/api/perkara/{$perkaraJaksaA->id}")->assertOk();
        $this->getJson("/api/perkara/{$perkaraJaksaA->id}/timeline")->assertOk();
        $this->getJson('/api/timelines')->assertOk();
        $this->getJson('/api/reminders')
            ->assertOk()
            ->assertJsonPath('summary.overdue', 1);
        $this->getJson('/api/reminders/logs')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        // 4. Available actions harus sukses 200 tetapi Read-Only (can_execute: false, data: [])
        $this->getJson("/api/perkara/{$perkaraJaksaA->id}/available-actions")
            ->assertOk()
            ->assertJsonPath('can_execute', false)
            ->assertJsonCount(0, 'data');

        // 5. Semua endpoint mutasi ditolak 403 untuk Kasi PIDUM
        $this->postJson("/api/perkara/{$perkaraJaksaA->id}/actions", [
            'action_id' => 'berkas_tahap_1',
        ])->assertStatus(403);

        $this->postJson("/api/perkara/{$perkaraJaksaA->id}/timeline", [
            'tahap' => PerkaraWorkflowService::TAHAP_MONITORING,
            'status_kegiatan' => 'Uji Coba Mutasi',
        ])->assertStatus(403);

        $this->postJson('/api/perkara', [
            'nomor_perkara' => 'SPDP/FORBIDDEN/2026',
            'penyidik' => 'Polres',
            'tanggal_spdp' => now()->toDateString(),
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_KOORDINASI,
            'status_saat_ini' => 'Menunggu Koordinasi',
        ])->assertStatus(403);

        // 6. Web RBAC: Kasi PIDUM dapat memonitor index/show tetapi ditolak create/users
        $this->actingAs($this->kasiPidum)->get('/perkara')->assertOk();
        $this->actingAs($this->kasiPidum)->get("/perkara/{$perkaraJaksaA->id}")->assertOk();
        $this->actingAs($this->kasiPidum)->get('/perkara/create')->assertStatus(403);
        $this->actingAs($this->kasiPidum)->get('/users')->assertStatus(403);

        // 7. Pastikan Jaksa A tetap punya can_execute: true pada perkaranya (tidak berubah)
        Sanctum::actingAs($this->jaksaA);
        $this->getJson("/api/perkara/{$perkaraJaksaA->id}/available-actions")
            ->assertOk()
            ->assertJsonPath('can_execute', true);
    }

    public function test_creating_perkara_without_jaksa_sends_custom_notification_to_kasipidum(): void
    {
        $sent = [];
        $mockFcm = $this->createMock(FcmSenderService::class);
        $mockFcm->method('sendToToken')
            ->willReturnCallback(function ($deviceToken, $title, $body, $data) use (&$sent) {
                $sent[] = compact('deviceToken', 'title', 'body', 'data');
                return ['success' => true, 'http_status' => 200, 'message_id' => 'ok', 'error' => null, 'is_unregistered' => false];
            });
        $this->app->instance(FcmSenderService::class, $mockFcm);

        $this->actingAs($this->pidum)
            ->post('/perkara', [
                'nomor_perkara' => 'SPDP/NOJAKSA/01/2026',
                'tanggal_spdp' => now()->toDateString(),
                'penyidiks' => [['nama' => 'Polres OKU']],
                'tersangkas' => [['nama' => 'Tersangka X']],
            ])
            ->assertRedirect('/perkara');

        $kasiLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('event_type', NotificationService::EVENT_PERKARA_BARU_TANPA_JAKSA)
            ->first();

        $this->assertNotNull($kasiLog);
        $this->assertStringContainsString('SPDP/NOJAKSA/01/2026', $kasiLog->title);
        $this->assertStringContainsString('P-16', $kasiLog->body);
        $this->assertDatabaseMissing('push_notification_logs', [
            'user_id' => $this->jaksaA->id,
            'event_type' => NotificationService::EVENT_PERKARA_BARU_TANPA_JAKSA,
        ]);
    }

    public function test_p16_jaksa_assignment_notifies_only_new_jaksa_and_sends_custom_notification_to_kasipidum(): void
    {
        $mockFcm = $this->createMock(FcmSenderService::class);
        $mockFcm->method('sendToToken')
            ->willReturn(['success' => true, 'http_status' => 200, 'message_id' => 'ok', 'error' => null, 'is_unregistered' => false]);
        $this->app->instance(FcmSenderService::class, $mockFcm);

        $perkara = Perkara::create([
            'nomor_perkara' => 'SPDP/P16/99/2026',
            'tanggal_spdp' => now()->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaA->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_MONITORING,
            'status_saat_ini' => 'SPDP Diterima (Monitoring)',
        ]);
        $perkara->jaksas()->sync([$this->jaksaA->id]);
        $perkara->penyidiks()->create(['nama' => 'Polres OKU']);
        $perkara->tersangkas()->create(['nama' => 'Tersangka A']);

        // Admin menambahkan Jaksa B pada perkara yang sudah memiliki Jaksa A
        $this->actingAs($this->pidum)
            ->put("/perkara/{$perkara->id}", [
                'nomor_perkara' => 'SPDP/P16/99/2026',
                'penyidiks' => [['nama' => 'Polres OKU']],
                'tersangkas' => [['nama' => 'Tersangka A']],
                'jaksas' => [$this->jaksaA->id, $this->jaksaB->id],
            ])
            ->assertRedirect("/perkara/{$perkara->id}");

        // Jaksa A yang sudah ditugaskan sebelumnya TIDAK mendapat notifikasi duplikat
        $this->assertDatabaseMissing('push_notification_logs', [
            'user_id' => $this->jaksaA->id,
            'event_type' => NotificationService::EVENT_JAKSA_ASSIGNED,
        ]);

        // Jaksa B yang baru ditugaskan mendapat notifikasi penunjukan
        $jaksaBLog = PushNotificationLog::where('user_id', $this->jaksaB->id)
            ->where('event_type', NotificationService::EVENT_JAKSA_ASSIGNED)
            ->first();
        $this->assertNotNull($jaksaBLog);
        $this->assertStringContainsString('SPDP/P16/99/2026', $jaksaBLog->body);

        // Kasi PIDUM mendapat notifikasi custom lengkap dengan nama Jaksa & nomor perkara
        $kasiLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('event_type', NotificationService::EVENT_JAKSA_ASSIGNED)
            ->first();
        $this->assertNotNull($kasiLog);
        $this->assertStringContainsString('Jaksa Budi', $kasiLog->body);
        $this->assertStringContainsString('SPDP/P16/99/2026', $kasiLog->body);
    }

    public function test_kasipidum_receives_all_reminder_and_workflow_notifications_with_jaksa_context(): void
    {
        $mockFcm = $this->createMock(FcmSenderService::class);
        $mockFcm->method('sendToToken')
            ->willReturn(['success' => true, 'http_status' => 200, 'message_id' => 'ok', 'error' => null, 'is_unregistered' => false]);
        $this->app->instance(FcmSenderService::class, $mockFcm);

        $notificationService = app(NotificationService::class);

        $perkaraWithJaksa = Perkara::create([
            'nomor_perkara' => 'SPDP/ALLNOTIF/10/2026',
            'tanggal_spdp' => now()->subDays(27)->toDateString(),
            'penyidik' => 'Polres OKU',
            'jaksa' => $this->jaksaA->name,
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_MONITORING,
            'status_saat_ini' => 'SPDP Diterima (Monitoring)',
        ]);
        $perkaraWithJaksa->jaksas()->sync([$this->jaksaA->id]);

        $reminderH3 = PerkaraReminder::create([
            'perkara_id' => $perkaraWithJaksa->id,
            'tahap' => PerkaraWorkflowService::TAHAP_MONITORING,
            'jenis_reminder' => 'SLA Monitoring SPDP',
            'tanggal_mulai' => now()->subDays(27)->toDateString(),
            'deadline' => now()->addDays(3)->toDateString(),
            'status_urgensi' => 'H-3',
            'is_active' => true,
        ]);

        // 1. Reminder H-3
        $notificationService->notifyReminderUrgency($reminderH3, 'H-3');
        $h3KasiLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('event_type', NotificationService::EVENT_REMINDER_H3)
            ->first();
        $this->assertNotNull($h3KasiLog);
        $this->assertStringContainsString('Jaksa Andi', $h3KasiLog->body);
        $this->assertNotNull(PushNotificationLog::where('user_id', $this->jaksaA->id)
            ->where('event_type', NotificationService::EVENT_REMINDER_H3)
            ->first());

        // 2. Stage transition & Undo correction
        $notificationService->notifyStageTransition(
            $perkaraWithJaksa,
            'Berkas Tahap I Diterima',
            'Diterima lengkap',
            $this->jaksaA->id,
            101
        );
        $stageKasiLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('event_type', NotificationService::EVENT_STAGE_TRANSITION)
            ->first();
        $this->assertNotNull($stageKasiLog);
        $this->assertStringContainsString('Jaksa Andi', $stageKasiLog->body);

        $notificationService->notifyActionReverted($perkaraWithJaksa, 'Berkas Tahap I', 'Salah input', 102);
        $undoKasiLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('event_type', NotificationService::EVENT_STAGE_CORRECTION)
            ->first();
        $this->assertNotNull($undoKasiLog);
        $this->assertStringContainsString('Jaksa Andi', $undoKasiLog->body);

        // 3. Reminder perkara yang belum ditunjuk jaksa tetap masuk ke Kasi PIDUM
        $perkaraBelumAdaJaksa = Perkara::create([
            'nomor_perkara' => 'SPDP/UNASSIGNED/11/2026',
            'tanggal_spdp' => now()->toDateString(),
            'penyidik' => 'Polres OKU',
            'tahap_saat_ini' => PerkaraWorkflowService::TAHAP_KOORDINASI,
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);
        $reminderKoordinasi = PerkaraReminder::create([
            'perkara_id' => $perkaraBelumAdaJaksa->id,
            'tahap' => PerkaraWorkflowService::TAHAP_KOORDINASI,
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai' => now()->toDateString(),
            'deadline' => now()->addDays(3)->toDateString(),
            'status_urgensi' => 'H-3',
            'is_active' => true,
        ]);

        $notificationService->notifyReminderUrgency($reminderKoordinasi, 'H-3');
        $unassignedLog = PushNotificationLog::where('user_id', $this->kasiPidum->id)
            ->where('perkara_id', $perkaraBelumAdaJaksa->id)
            ->where('event_type', NotificationService::EVENT_REMINDER_H3)
            ->first();
        $this->assertNotNull($unassignedLog);
        $this->assertStringContainsString('Menunggu P-16', $unassignedLog->body);
    }
}
