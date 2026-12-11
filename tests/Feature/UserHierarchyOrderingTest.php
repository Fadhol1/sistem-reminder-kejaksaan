<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserHierarchyOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_detect_urutan_from_jabatan_covers_kejaksaan_hierarchy(): void
    {
        $this->assertSame(1, User::detectUrutanFromJabatan('Kepala Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(2, User::detectUrutanFromJabatan('Kepala Subbagian Pembinaan pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(3, User::detectUrutanFromJabatan('Kepala Seksi Intelijen pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(4, User::detectUrutanFromJabatan('Kepala Seksi Tindak Pidana Umum pada Kejaksaan Negeri Ogan Komering Ulu', 'kasipidum'));
        $this->assertSame(4, User::detectUrutanFromJabatan('Kepala Seksi Pidana Umum', 'jaksa'));
        $this->assertSame(4, User::detectUrutanFromJabatan('Kasi Pidum', 'jaksa'));
        $this->assertSame(5, User::detectUrutanFromJabatan('Kepala Seksi Tindak Pidana Khusus pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(5, User::detectUrutanFromJabatan('Kepala Seksi Pidana Khusus', 'jaksa'));
        $this->assertSame(5, User::detectUrutanFromJabatan('Kasi Pidsus', 'jaksa'));
        $this->assertSame(6, User::detectUrutanFromJabatan('Kepala Seksi Perdata dan Tata Usaha Negara pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(7, User::detectUrutanFromJabatan('Kepala Seksi Pemulihan Aset dan Pengelolaan Barang Bukti pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(10, User::detectUrutanFromJabatan('Kepala Urusan Perlengkapan, Data Statistik Kriminal dan Teknologi Informasi, dan Perpustakaan', 'jaksa'));
        $this->assertSame(11, User::detectUrutanFromJabatan('Kepala Urusan Tata Usaha, Kepegawaian dan Keuangan dan Penerimaan Negara Bukan Pajak', 'jaksa'));
        $this->assertSame(13, User::detectUrutanFromJabatan('Kepala Subseksi I pada Seksi Intelijen Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(14, User::detectUrutanFromJabatan('Kepala Subseksi II pada Seksi Intelijen Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(15, User::detectUrutanFromJabatan('Kepala Subseksi Prapenuntutan pada Seksi Tindak Pidana Umum', 'jaksa'));
        $this->assertSame(60, User::detectUrutanFromJabatan('Jaksa Muda pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(70, User::detectUrutanFromJabatan('Jaksa Ahli Pertama / Ajun Jaksa pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(80, User::detectUrutanFromJabatan('Penelaah Penuntutan dan Penegakan Hukum (Calon Jaksa Ahli Pertama)', 'jaksa'));
        $this->assertSame(100, User::detectUrutanFromJabatan('Pengelola Penanganan Perkara pada Kejaksaan Negeri Ogan Komering Ulu', 'jaksa'));
        $this->assertSame(4, User::detectUrutanFromJabatan(null, 'kasipidum'));
    }

    public function test_users_index_orders_kajari_kasi_pegawai_and_inactive_at_bottom(): void
    {
        $admin = User::factory()->create([
            'role' => 'pidum',
            'name' => 'Admin Operator',
            'jabatan' => 'Petugas Administrasi Perkara Pidum',
        ]);

        // Pegawai biasa dibuat lebih awal (ID lebih kecil)
        $staf = User::factory()->create([
            'role' => 'jaksa',
            'name' => 'Pegawai Staf Pertama',
            'jabatan' => 'Pengelola Penanganan Perkara pada Kejaksaan Negeri OKU',
        ]);

        // Kasi Pidsus mutasi/nonaktif
        $kasiMutasi = User::factory()->create([
            'role' => 'jaksa',
            'name' => 'Kasi Lama Mutasi',
            'jabatan' => 'Kepala Seksi Tindak Pidana Khusus',
            'is_active' => false,
            'deactivated_at' => now(),
            'deactivated_reason' => 'Mutasi',
        ]);

        // Kasi Pidsus & Kasi Pidum baru dibuat belakangan
        $kasiPidsus = User::factory()->create([
            'role' => 'jaksa',
            'name' => 'Pejabat Kasi Pidsus Baru',
            'jabatan' => 'Kepala Seksi Tindak Pidana Khusus pada Kejaksaan Negeri OKU',
        ]);

        $kasiPidum = User::factory()->create([
            'role' => 'kasipidum',
            'name' => 'Pejabat Kasi Pidum Baru',
            'jabatan' => 'Kepala Seksi Tindak Pidana Umum pada Kejaksaan Negeri OKU',
        ]);

        // Kajari dibuat paling akhir (ID paling besar)
        $kajari = User::factory()->create([
            'role' => 'jaksa',
            'name' => 'Kepala Kejaksaan Negeri Baru',
            'jabatan' => 'Kepala Kejaksaan Negeri Ogan Komering Ulu',
        ]);

        $response = $this->actingAs($admin)->get(route('users.index'));
        $response->assertStatus(200);
        $response->assertDontSee('#100');
        $response->assertDontSee('#4');

        $orderedNames = $response->viewData('users')->pluck('name')->values()->all();
        $this->assertSame([
            'Kepala Kejaksaan Negeri Baru', // #1 Kajari
            'Pejabat Kasi Pidum Baru',      // #4 Kasi Pidum
            'Pejabat Kasi Pidsus Baru',     // #5 Kasi Pidsus
            'Admin Operator',               // #100 Admin (ID lebih kecil dari staf)
            'Pegawai Staf Pertama',         // #100 Staf
            'Kasi Lama Mutasi',             // Nonaktif tetap di bawah
        ], $orderedNames);
    }

    public function test_jaksa_updating_jabatan_via_api_cannot_alter_urutan_pegawai(): void
    {
        $jaksa = User::factory()->create([
            'role' => 'jaksa',
            'jabatan' => 'Jaksa Pratama',
        ]);
        $this->assertSame(70, $jaksa->urutan_pegawai);

        Sanctum::actingAs($jaksa);
        $res = $this->putJson('/api/user', [
            'jabatan' => 'Kepala Kejaksaan Negeri Ogan Komering Ulu',
            'urutan_pegawai' => 1,
        ]);
        $res->assertStatus(200);

        $jaksa->refresh();
        $this->assertSame('Kepala Kejaksaan Negeri Ogan Komering Ulu', $jaksa->jabatan);
        $this->assertSame(70, $jaksa->urutan_pegawai);
    }

    public function test_admin_can_override_or_auto_redetect_urutan_when_promoting_user(): void
    {
        $admin = User::factory()->create(['role' => 'pidum']);
        $pegawai = User::factory()->create([
            'role' => 'jaksa',
            'jabatan' => 'Pengelola Penanganan Perkara',
        ]);
        $this->assertSame(100, $pegawai->urutan_pegawai);

        // 1. Admin mempromosikan jabatan ke Kasi Pidsus tanpa mengubah input angka lama -> otomatis naik ke 5
        $this->actingAs($admin)->put(route('users.update', $pegawai->id), [
            'name' => $pegawai->name,
            'email' => $pegawai->email,
            'role' => 'jaksa',
            'jabatan' => 'Kepala Seksi Tindak Pidana Khusus',
            'urutan_pegawai' => 100,
        ])->assertRedirect(route('users.index'));

        $this->assertSame(5, $pegawai->fresh()->urutan_pegawai);

        // 2. Admin menyetel angka manual khusus (misal urutan DUK 24) -> angka manual dipertahankan
        $this->actingAs($admin)->put(route('users.update', $pegawai->id), [
            'name' => $pegawai->name,
            'email' => $pegawai->email,
            'role' => 'jaksa',
            'jabatan' => 'Pengelola Penanganan Perkara',
            'urutan_pegawai' => 24,
        ])->assertRedirect(route('users.index'));

        $this->assertSame(24, $pegawai->fresh()->urutan_pegawai);

        // 3. Halaman Edit masih menampilkan input urutan_pegawai
        $this->actingAs($admin)
            ->get(route('users.edit', $pegawai->id))
            ->assertStatus(200)
            ->assertSee('name="urutan_pegawai"', false);
    }

    public function test_create_form_hides_urutan_input_and_store_detects_from_jabatan(): void
    {
        $admin = User::factory()->create(['role' => 'pidum']);

        $this->actingAs($admin)
            ->get(route('users.create'))
            ->assertStatus(200)
            ->assertDontSee('name="urutan_pegawai"', false);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Kasi Pidum Otomatis',
            'email' => 'kasipidum.auto@example.com',
            'role' => 'kasipidum',
            'jabatan' => 'Kepala Seksi Pidana Umum',
            'urutan_pegawai' => 999,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('users.index'));

        $created = User::where('email', 'kasipidum.auto@example.com')->firstOrFail();
        $this->assertSame(4, $created->urutan_pegawai);
    }
}

