<?php

namespace Tests\Feature;

use App\Models\Perkara;
use App\Models\PerkaraReminder;
use App\Models\PerkaraTimeline;
use App\Models\User;
use App\Services\PerkaraWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerkaraApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = \App\Models\User::factory()->create([
            'role' => 'pidum',
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);
    }

    public function test_store_perkara_creates_record_and_initial_timeline_and_reminder(): void
    {
        $payload = [
            'nomor_perkara'   => 'BP/001/IX/2026/RESKRIM',
            'nama_tersangka'  => 'Ahmad Santoso',
            'penyidik'        => 'IPTU Bambang Wijaya',
            'jaksa'           => 'Rudi Hermawan, S.H.',
            'tanggal_spdp'    => '2026-09-10',
            'tahap_saat_ini'  => 'Pra-Penuntutan (SPDP)',
            'status_saat_ini' => 'Penerimaan SPDP',
            'catatan'         => 'SPDP diterima langsung di PTSP Kejaksaan.',
            'buat_reminder'   => true,
        ];

        $response = $this->postJson('/api/perkara', $payload);

        $response->assertStatus(201)
                 ->assertJson([
                     'success' => true,
                     'data' => [
                         'nomor_perkara'  => 'BP/001/IX/2026/RESKRIM',
                     ],
                 ]);

        $this->assertDatabaseHas('perkaras', [
            'nomor_perkara' => 'BP/001/IX/2026/RESKRIM',
        ]);

        $this->assertDatabaseHas('tersangkas', [
            'perkara_id' => $response->json('data.id'),
            'nama' => 'Ahmad Santoso',
        ]);

        $this->assertDatabaseHas('perkara_timelines', [
            'tahap'           => 'Pra-Penuntutan (SPDP)',
            'status_kegiatan' => 'Penerimaan SPDP',
        ]);

        $this->assertDatabaseHas('perkara_reminders', [
            'is_active' => true,
        ]);
    }

    public function test_index_perkara_returns_list_with_latest_timeline_and_active_reminders(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/002/IX/2026/RESKRIM',
            'penyidik'        => 'AIPTU Joko',
            'jaksa'           => 'Siti Aminah, S.H.',
            'tanggal_spdp'    => '2026-09-01',
            'tahap_saat_ini'  => 'Tahap I',
            'status_saat_ini' => 'Penelitian Berkas Perkara',
        ]);
        $perkara->tersangkas()->create(['nama' => 'Budi Darmawan']);

        $perkara->timelines()->create([
            'tahap'            => 'Tahap I',
            'status_kegiatan'  => 'Penelitian Berkas Perkara',
            'tanggal_kejadian' => '2026-09-05',
            'catatan'          => 'Berkas tahap 1 diterima dari penyidik.',
        ]);

        $perkara->reminders()->create([
            'jenis_reminder' => 'P-18 / P-19 (SLA 7/14 Hari)',
            'tanggal_mulai'  => '2026-09-05',
            'deadline'       => '2026-09-19',
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $response = $this->getJson('/api/perkara');

        $response->assertStatus(200)
                 ->assertJson([
                     'success' => true,
                 ])
                 ->assertJsonStructure([
                     'data' => [
                         'data' => [
                             '*' => [
                                 'id',
                                 'nomor_perkara',
                                 'latest_timeline',
                                 'active_reminders',
                             ],
                         ],
                     ],
                 ]);
    }

    public function test_show_perkara_returns_full_history(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/003/IX/2026/RESKRIM',
            'penyidik'        => 'IPDA Surya',
            'jaksa'           => 'Diana Putri, S.H.',
            'tanggal_spdp'    => '2026-09-01',
            'tahap_saat_ini'  => 'SPDP',
            'status_saat_ini' => 'Diterima',
        ]);
        $perkara->tersangkas()->create(['nama' => 'Hendro Kusumo']);

        $perkara->timelines()->create([
            'tahap'            => 'SPDP',
            'status_kegiatan'  => 'Diterima',
            'tanggal_kejadian' => '2026-09-01',
        ]);

        $perkara->reminders()->create([
            'jenis_reminder' => 'P-17',
            'tanggal_mulai'  => '2026-09-01',
            'deadline'       => '2026-10-01',
            'status_urgensi' => 'Aman',
            'is_active'      => true,
        ]);

        $response = $this->getJson("/api/perkara/{$perkara->id}");

        $response->assertStatus(200)
                 ->assertJson([
                     'success' => true,
                     'data' => [
                         'id'            => $perkara->id,
                         'nomor_perkara' => 'BP/003/IX/2026/RESKRIM',
                     ],
                 ])
                 ->assertJsonStructure([
                     'data' => [
                         'timelines',
                         'reminders',
                         'active_reminders',
                     ],
                 ]);
    }

    public function test_store_timeline_updates_perkara_and_manages_reminder(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/004/IX/2026/RESKRIM',
            'penyidik'        => 'Penyidik Y',
            'jaksa'           => 'Jaksa Z',
            'tanggal_spdp'    => '2026-09-01',
            'tahap_saat_ini'  => 'SPDP',
            'status_saat_ini' => 'Menunggu Berkas Tahap 1',
        ]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka X']);

        $oldReminder = $perkara->reminders()->create([
            'jenis_reminder' => 'P-17',
            'tanggal_mulai'  => '2026-09-01',
            'deadline'       => '2026-10-01',
            'status_urgensi' => 'Aman',
            'is_active'      => true,
        ]);

        // Kirim update timeline: Berkas Tahap 1 diterima, buat reminder SLA P-18/P-21 baru
        $timelinePayload = [
            'tahap'                    => 'Tahap 1',
            'status_kegiatan'          => 'Penerimaan Berkas Tahap 1',
            'tanggal_kejadian'         => '2026-09-15',
            'catatan'                  => 'Penyidik menyerahkan berkas tahap 1 untuk diteliti.',
            'create_reminder'          => true,
            'close_previous_reminders' => true,
            'jenis_reminder'           => 'Penelitian Berkas (SLA 7 Hari / P-18)',
            'deadline'                 => '2026-09-22',
        ];

        $response = $this->postJson("/api/perkara/{$perkara->id}/timeline", $timelinePayload);

        $response->assertStatus(201)
                 ->assertJson([
                     'success' => true,
                     'data' => [
                         'perkara' => [
                             'tahap_saat_ini'  => 'Tahap 1',
                             'status_saat_ini' => 'Penerimaan Berkas Tahap 1',
                         ],
                     ],
                 ]);

        // Verifikasi database
        $this->assertDatabaseHas('perkaras', [
            'id'              => $perkara->id,
            'tahap_saat_ini'  => 'Tahap 1',
            'status_saat_ini' => 'Penerimaan Berkas Tahap 1',
        ]);

        // Reminder lama harus dinonaktifkan
        $this->assertFalse($oldReminder->fresh()->is_active);

        // Reminder baru harus aktif
        $this->assertDatabaseHas('perkara_reminders', [
            'perkara_id'     => $perkara->id,
            'jenis_reminder' => 'Penelitian Berkas (SLA 7 Hari / P-18)',
            'is_active'      => true,
        ]);
    }

    public function test_get_reminders_returns_active_urgent_reminders_and_dashboard_summary(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/005/IX/2026/RESKRIM',
            'penyidik'        => 'Penyidik A',
            'jaksa'           => 'Jaksa B',
            'tanggal_spdp'    => '2026-09-01',
            'tahap_saat_ini'  => 'Tahap 1',
            'status_saat_ini' => 'Penelitian',
        ]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka Urgensi']);

        $perkara->reminders()->create([
            'jenis_reminder' => 'P-19 (Pengembalian Berkas)',
            'tanggal_mulai'  => '2026-09-01',
            'deadline'       => '2026-09-15',
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $perkara->reminders()->create([
            'jenis_reminder' => 'P-21',
            'tanggal_mulai'  => '2026-09-01',
            'deadline'       => '2026-09-23',
            'status_urgensi' => 'H-3',
            'is_active'      => true,
        ]);

        $response = $this->getJson('/api/reminders?urgent_only=1');

        $response->assertStatus(200)
                 ->assertJson([
                     'success' => true,
                 ])
                 ->assertJsonStructure([
                     'summary' => [
                         'total_active',
                         'total_urgent',
                         'overdue',
                         'jatuh_tempo',
                         'h_min_3',
                         'aman',
                     ],
                     'data' => [
                         'data' => [
                             '*' => [
                                 'id',
                                 'jenis_reminder',
                                 'status_urgensi',
                                 'perkara' => [
                                     'nomor_perkara',
                                 ],
                             ],
                         ],
                     ],
                 ]);
    }

    public function test_pidum_can_view_edit_perkara_page_with_jaksas_and_penyidik(): void
    {
        $jaksa1 = \App\Models\User::factory()->create(['role' => 'jaksa', 'name' => 'Jaksa Satu, S.H.']);
        $jaksa2 = \App\Models\User::factory()->create(['role' => 'jaksa', 'name' => 'Jaksa Dua, S.H.']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/EDIT/01/2026',
            'penyidik'        => 'Penyidik Asli',
            'jaksa'           => $jaksa1->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Pendaftaran SPDP',
        ]);
        $perkara->jaksas()->attach([$jaksa1->id]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka Lama']);

        $response = $this->get(route('perkara.edit', $perkara->id));

        $response->assertStatus(200);
        $response->assertViewIs('perkara.edit');
        $response->assertViewHas('perkara');
        $response->assertViewHas('jaksas');
        $response->assertViewHas('selectedJaksaIds', [$jaksa1->id]);
        $response->assertSee('Penyidik Asli');
        $response->assertSee('Jaksa Satu, S.H.');
        $response->assertSee('Jaksa Dua, S.H.');
    }

    public function test_pidum_can_update_perkara_with_new_penyidik_and_jaksas(): void
    {
        $jaksa1 = \App\Models\User::factory()->create(['role' => 'jaksa', 'name' => 'Jaksa Satu, S.H.']);
        $jaksa2 = \App\Models\User::factory()->create(['role' => 'jaksa', 'name' => 'Jaksa Dua, S.H.']);
        $jaksa3 = \App\Models\User::factory()->create(['role' => 'jaksa', 'name' => 'Jaksa Tiga, S.H.']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/EDIT/02/2026',
            'penyidik'        => 'Penyidik Awal',
            'jaksa'           => $jaksa1->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Pendaftaran SPDP',
        ]);
        $perkara->jaksas()->attach([$jaksa1->id]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka 1']);

        $payload = [
            'nomor_perkara' => 'BP/EDIT/02/2026-REVISI',
            'penyidik' => 'IPTU Hendro / Unit Tipidter Polres',
            'jaksas' => [$jaksa2->id, $jaksa3->id],
            'tersangkas' => [
                ['nama' => 'Tersangka Revisi 1'],
                ['nama' => 'Tersangka Revisi 2'],
            ],
        ];

        $response = $this->put(route('perkara.update', $perkara->id), $payload);

        $response->assertRedirect(route('perkara.show', $perkara->id));
        $response->assertSessionHas('success');

        // Verify updated database records
        $this->assertDatabaseHas('perkaras', [
            'id' => $perkara->id,
            'nomor_perkara' => 'BP/EDIT/02/2026-REVISI',
            'penyidik' => 'IPTU Hendro / Unit Tipidter Polres',
            'jaksa' => $jaksa2->name,
        ]);

        // Verify synced jaksas
        $freshPerkara = $perkara->fresh(['jaksas', 'tersangkas']);
        $this->assertEqualsCanonicalizing(
            [$jaksa2->id, $jaksa3->id],
            $freshPerkara->jaksas->pluck('id')->toArray()
        );

        // Verify synced tersangkas
        $this->assertEqualsCanonicalizing(
            ['Tersangka Revisi 1', 'Tersangka Revisi 2'],
            $freshPerkara->tersangkas->pluck('nama')->toArray()
        );
    }

    public function test_non_pidum_cannot_edit_or_update_perkara(): void
    {
        $jaksaUser = \App\Models\User::factory()->create(['role' => 'jaksa']);
        \Laravel\Sanctum\Sanctum::actingAs($jaksaUser);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/EDIT/03/2026',
            'penyidik'        => 'Penyidik X',
            'jaksa'           => 'Jaksa X',
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Pendaftaran SPDP',
        ]);

        $this->get(route('perkara.edit', $perkara->id))->assertStatus(403);
        $this->put(route('perkara.update', $perkara->id), [
            'nomor_perkara' => 'BP/EDIT/03/2026',
            'penyidik' => 'Penyidik X',
            'jaksas' => [$jaksaUser->id],
            'tersangkas' => [['nama' => 'Tersangka X']],
        ])->assertStatus(403);
    }

    public function test_pidum_can_store_perkara_with_multiple_penyidiks(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $payload = [
            'nomor_perkara' => 'BP/TEST/MULTI-PENYIDIK/01',
            'tanggal_spdp' => '2026-10-28',
            'tersangkas' => [
                ['nama' => 'Tersangka Satu'],
                ['nama' => 'Tersangka Dua'],
            ],
            'penyidiks' => [
                ['nama' => 'IPTU Bambang Wijaya / Polres OKU'],
                ['nama' => 'AIPDA Supriadi / Polres OKU'],
            ],
            'jaksas' => [$jaksa->id],
        ];

        $response = $this->post(route('perkara.store'), $payload);

        $response->assertRedirect(route('perkara.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('perkaras', [
            'nomor_perkara' => 'BP/TEST/MULTI-PENYIDIK/01',
            'penyidik' => 'IPTU Bambang Wijaya / Polres OKU, AIPDA Supriadi / Polres OKU',
        ]);

        $perkara = Perkara::where('nomor_perkara', 'BP/TEST/MULTI-PENYIDIK/01')->first();
        $this->assertNotNull($perkara);
        $this->assertCount(2, $perkara->penyidiks);
        $this->assertEqualsCanonicalizing(
            ['IPTU Bambang Wijaya / Polres OKU', 'AIPDA Supriadi / Polres OKU'],
            $perkara->penyidiks->pluck('nama')->toArray()
        );
    }

    public function test_pidum_can_update_perkara_with_multiple_penyidiks(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/EDIT/MULTI-PENYIDIK/02',
            'penyidik'        => 'Penyidik Awal',
            'jaksa'           => $jaksa->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Pendaftaran SPDP',
        ]);
        $perkara->jaksas()->attach([$jaksa->id]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka 1']);
        $perkara->penyidiks()->create(['nama' => 'Penyidik Awal']);

        $payload = [
            'nomor_perkara' => 'BP/EDIT/MULTI-PENYIDIK/02',
            'penyidiks' => [
                ['nama' => 'Kompol Agus / Ditreskrimum'],
                ['nama' => 'AKP Budi / Subdit Jatanras'],
                ['nama' => 'Bripka Chandra / Penyidik Pembantu'],
            ],
            'jaksas' => [$jaksa->id],
            'tersangkas' => [
                ['nama' => 'Tersangka 1'],
            ],
        ];

        $response = $this->put(route('perkara.update', $perkara->id), $payload);

        $response->assertRedirect(route('perkara.show', $perkara->id));
        $response->assertSessionHas('success');

        $fresh = $perkara->fresh(['penyidiks']);
        $this->assertCount(3, $fresh->penyidiks);
        $this->assertEqualsCanonicalizing(
            ['Kompol Agus / Ditreskrimum', 'AKP Budi / Subdit Jatanras', 'Bripka Chandra / Penyidik Pembantu'],
            $fresh->penyidiks->pluck('nama')->toArray()
        );
        $this->assertEquals('Kompol Agus / Ditreskrimum, AKP Budi / Subdit Jatanras, Bripka Chandra / Penyidik Pembantu', $fresh->penyidik);
    }

    public function test_perkara_show_displays_all_penyidiks(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/SHOW/MULTI/01',
            'penyidik'        => 'Penyidik Ringkasan',
            'jaksa'           => $jaksa->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Pendaftaran SPDP',
        ]);
        $perkara->jaksas()->attach([$jaksa->id]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka Utama']);
        $perkara->penyidiks()->create(['nama' => 'Penyidik Kesatu / Reskrim']);
        $perkara->penyidiks()->create(['nama' => 'Penyidik Kedua / Reskrim']);

        $response = $this->get(route('perkara.show', $perkara->id));

        $response->assertStatus(200);
        $response->assertSee('Daftar Penyidik');
        $response->assertSee('Penyidik Kesatu / Reskrim');
        $response->assertSee('Penyidik Kedua / Reskrim');
    }

    public function test_pidum_can_view_create_perkara_page_with_multiple_penyidik_inputs(): void
    {
        $response = $this->get(route('perkara.create'));

        $response->assertStatus(200);
        $response->assertSee('Daftar Penyidik / Instansi Asal');
        $response->assertSee('penyidiks[0][nama]');
        $response->assertSee('addPenyidikRow');
        $response->assertSee('removePenyidikRow');
        $response->assertSee('Tambah Penyidik');
    }

    public function test_pidum_can_view_edit_page_when_koordinasi_awal_is_overdue(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/OVERDUE/EDIT/01',
            'penyidik'        => 'Penyidik Polsek',
            'jaksa'           => $jaksa->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Overdue / Tindak Lanjut SOP Form-1B & Form-1C',
        ]);
        $perkara->jaksas()->attach([$jaksa->id]);

        $response = $this->get(route('perkara.edit', $perkara->id));

        $response->assertStatus(200);
    }

    public function test_pidum_can_update_perkara_when_koordinasi_awal_is_overdue(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/OVERDUE/UPDATE/02',
            'penyidik'        => 'Penyidik Asli',
            'jaksa'           => $jaksa->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);
        $perkara->jaksas()->attach([$jaksa->id]);
        $perkara->tersangkas()->create(['nama' => 'Tersangka Asli']);
        $perkara->penyidiks()->create(['nama' => 'Penyidik Asli']);

        // Create overdue active reminder
        $perkara->reminders()->create([
            'tahap'          => 'Koordinasi Awal',
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai'  => '2026-10-01',
            'deadline'       => '2026-10-04',
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $payload = [
            'nomor_perkara' => 'BP/OVERDUE/UPDATE/02-UPDATED',
            'penyidiks'     => [['nama' => 'Penyidik Baru']],
            'jaksas'        => [$jaksa->id],
            'tersangkas'    => [['nama' => 'Tersangka Baru']],
        ];

        $response = $this->put(route('perkara.update', $perkara->id), $payload);

        $response->assertRedirect(route('perkara.show', $perkara->id));

        // Verify database IS updated cleanly
        $this->assertDatabaseHas('perkaras', [
            'id'            => $perkara->id,
            'nomor_perkara' => 'BP/OVERDUE/UPDATE/02-UPDATED',
            'penyidik'      => 'Penyidik Baru',
        ]);
    }

    public function test_api_store_timeline_allows_update_when_koordinasi_awal_is_overdue(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/API/OVERDUE/03',
            'penyidik'        => 'Penyidik Asli',
            'jaksa'           => 'Jaksa Asli',
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Overdue / Tindak Lanjut SOP Form-1B & Form-1C',
        ]);

        $response = $this->postJson('/api/perkara/timeline', [
            'perkara_id'            => $perkara->id,
            'tahap'                 => 'Monitoring Penyidikan',
            'status_kegiatan'       => 'Penerimaan Berkas',
            'tanggal_kejadian'      => '2026-10-29',
            'update_status_perkara' => true,
        ]);

        $response->assertStatus(201);
    }

    public function test_catat_perkembangan_succeeds_when_koordinasi_awal_is_overdue(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/OVERDUE/CATAT/01',
            'penyidik'        => 'Penyidik Polsek',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Overdue / Tindak Lanjut SOP Form-1B & Form-1C',
        ]);

        $response = $this->post(route('perkara.catatPerkembangan', $perkara->id), [
            'action_id' => 'koordinasi_selesai',
            'tanggal'   => '2026-10-29',
        ]);

        $response->assertRedirect(route('perkara.show', $perkara->id));
        $response->assertSessionHas('success');
        $this->assertEquals('Monitoring Penyidikan', $perkara->fresh()->tahap_saat_ini);
    }

    public function test_perkara_show_displays_teguran_note_and_active_catat_perkembangan_when_overdue(): void
    {
        $jaksa = \App\Models\User::factory()->create(['role' => 'jaksa']);

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/SHOW/OVERDUE/02',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => $jaksa->name,
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);
        $perkara->jaksas()->attach([$jaksa->id]);

        $perkara->reminders()->create([
            'tahap'          => 'Koordinasi Awal',
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai'  => '2026-10-01',
            'deadline'       => '2026-10-04',
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $response = $this->get(route('perkara.show', $perkara->id));

        $response->assertStatus(200);
        $response->assertSee('Catatan Teguran Koordinasi Awal');
        $response->assertSee('Teguran Form-1B/1C');
        $response->assertSee('Simpan Perkembangan');
        $response->assertDontSee('Pencatatan Perkembangan Dinonaktifkan');
    }

    public function test_workflow_service_get_available_actions_allows_continue_when_koordinasi_awal_is_overdue(): void
    {
        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/WORKFLOW/OVERDUE/03',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => '2026-10-01',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Overdue / Tindak Lanjut SOP Form-1B & Form-1C',
        ]);

        $actions = \App\Services\PerkaraWorkflowService::getAvailableActions($perkara);
        $this->assertNotEmpty($actions);
        $this->assertEquals('koordinasi_selesai', $actions[0]['id']);
    }

    public function test_reminder_and_perkara_dates_are_serialized_as_ymd_without_timezone_day_shift(): void
    {
        \Carbon\Carbon::setTestNow('2026-10-29 10:00:00');

        $perkara = Perkara::create([
            'nomor_perkara'   => 'BP/TZ/TEST/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => '2026-10-29',
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Koordinasi Awal',
        ]);

        $reminder = $perkara->reminders()->create([
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai'  => '2026-10-26',
            'deadline'       => '2026-10-29',
            'status_urgensi' => 'Jatuh Tempo',
            'is_active'      => true,
        ]);

        $serializedReminder = $reminder->toArray();
        $this->assertEquals('2026-10-29', $serializedReminder['deadline']);
        $this->assertEquals('2026-10-26', $serializedReminder['tanggal_mulai']);
        $this->assertEquals(0, $serializedReminder['sisa_hari']);
        $this->assertEquals('Jatuh Tempo', $serializedReminder['status_urgensi']);

        $serializedPerkara = $perkara->toArray();
        $this->assertEquals('2026-10-29', $serializedPerkara['tanggal_spdp']);
    }

    public function test_catat_perkembangan_allowed_when_jatuh_tempo_and_disabled_only_when_overdue_or_spdp_returned(): void
    {
        $pidum = User::factory()->create(['role' => 'pidum']);

        // 1. Kasus Jatuh Tempo Hari Ini (deadline = today, urgensi = Jatuh Tempo) -> Harus BISA catat perkembangan
        $perkaraJatuhTempo = Perkara::create([
            'nomor_perkara'   => 'BP/JATUH_TEMPO/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => now()->subDays(3)->toDateString(),
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);

        $perkaraJatuhTempo->reminders()->create([
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai'  => now()->subDays(3)->toDateString(),
            'deadline'       => now()->toDateString(), // Hari ini
            'status_urgensi' => 'Jatuh Tempo',
            'is_active'      => true,
        ]);

        $this->assertFalse($perkaraJatuhTempo->isKoordinasiAwalOverdue());
        $actions = \App\Services\PerkaraWorkflowService::getAvailableActions($perkaraJatuhTempo);
        $this->assertNotEmpty($actions);
        $this->assertEquals('koordinasi_selesai', $actions[0]['id']);

        $responseJatuhTempo = $this->actingAs($pidum)->get(route('perkara.show', $perkaraJatuhTempo->id));
        $responseJatuhTempo->assertStatus(200);
        $responseJatuhTempo->assertSee('Simpan Perkembangan');
        $responseJatuhTempo->assertDontSee('Pencatatan Perkembangan Dinonaktifkan');

        // 2. Kasus SPDP Dikembalikan (FORM-3) -> Catat perkembangan MATI
        $perkaraForm3 = Perkara::create([
            'nomor_perkara'   => 'BP/FORM3/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => now()->subDays(90)->toDateString(),
            'tahap_saat_ini'  => 'Monitoring Penyidikan',
            'status_saat_ini' => 'SOP FORM-3 (Pengembalian SPDP)',
        ]);

        $actionsForm3 = \App\Services\PerkaraWorkflowService::getAvailableActions($perkaraForm3);
        $this->assertEmpty($actionsForm3);

        $responseForm3 = $this->actingAs($pidum)->get(route('perkara.show', $perkaraForm3->id));
        $responseForm3->assertStatus(200);
        $responseForm3->assertSee('SPDP Dikembalikan');
        $responseForm3->assertSee('Pencatatan Perkembangan Dinonaktifkan');
        $responseForm3->assertDontSee('Simpan Perkembangan');

        // 3. Kasus Melewati Jatuh Tempo (Overdue) di Koordinasi Awal -> Tetap bisa lanjut (hanya catatan teguran)
        $perkaraOverdue = Perkara::create([
            'nomor_perkara'   => 'BP/OVERDUE/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => 'Jaksa Peneliti',
            'tanggal_spdp'    => now()->subDays(5)->toDateString(),
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Menunggu Koordinasi',
        ]);

        $perkaraOverdue->reminders()->create([
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tanggal_mulai'  => now()->subDays(5)->toDateString(),
            'deadline'       => now()->subDay()->toDateString(), // Kemarin (melewati jatuh tempo)
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $this->assertTrue($perkaraOverdue->isKoordinasiAwalOverdue());
        $this->assertFalse($perkaraOverdue->isTerkunci());
        $actionsOverdue = \App\Services\PerkaraWorkflowService::getAvailableActions($perkaraOverdue);
        $this->assertNotEmpty($actionsOverdue);
        $this->assertEquals('koordinasi_selesai', $actionsOverdue[0]['id']);

        $responseOverdue = $this->actingAs($pidum)->get(route('perkara.show', $perkaraOverdue->id));
        $responseOverdue->assertStatus(200);
        $responseOverdue->assertSee('Catatan Teguran Koordinasi Awal');
        $responseOverdue->assertSee('Simpan Perkembangan');
        $responseOverdue->assertDontSee('Pencatatan Perkembangan Dinonaktifkan');
    }

    public function test_perkara_tanpa_jaksa_best_practice_when_overdue_and_selesai(): void
    {
        $pidum = User::factory()->create([
            'role' => 'pidum',
        ]);

        $jaksa = User::factory()->create([
            'role' => 'jaksa',
        ]);

        // 1. Perkara tanpa jaksa yang sudah SELESAI / SPDP DIKEMBALIKAN (SOP FORM-3)
        $perkaraForm3 = Perkara::create([
            'nomor_perkara'   => 'BP/SEL/FORM3/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => null,
            'tanggal_spdp'    => now()->subDays(40)->toDateString(),
            'tahap_saat_ini'  => 'Monitoring Penyidikan',
            'status_saat_ini' => 'SOP FORM-3 (Pengembalian SPDP)',
        ]);
        $perkaraForm3->tersangkas()->create(['nama' => 'Tersangka FORM3']);

        $this->assertTrue($perkaraForm3->isSelesai());
        $this->assertTrue($perkaraForm3->isTanpaJaksa());
        $this->assertFalse(Perkara::butuhPenugasanJaksa()->where('id', $perkaraForm3->id)->exists());

        // 2. Perkara tanpa jaksa yang OVERDUE di tahap Koordinasi Awal
        $perkaraOverdue = Perkara::create([
            'nomor_perkara'   => 'BP/OVD/KOORD/01',
            'penyidik'        => 'Penyidik Polsek',
            'jaksa'           => null,
            'tanggal_spdp'    => now()->subDays(6)->toDateString(),
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Overdue / Tindak Lanjut SOP Form-1B & Form-1C',
        ]);
        $perkaraOverdue->tersangkas()->create(['nama' => 'Tersangka Overdue']);
        $perkaraOverdue->reminders()->create([
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tahap'          => 'Koordinasi Awal',
            'tanggal_mulai'  => now()->subDays(6)->toDateString(),
            'deadline'       => now()->subDays(3)->toDateString(),
            'status_urgensi' => 'Overdue',
            'is_active'      => true,
        ]);

        $this->assertTrue($perkaraOverdue->isKoordinasiAwalOverdue());
        $this->assertTrue($perkaraOverdue->isTanpaJaksa());
        $this->assertFalse($perkaraOverdue->isTerkunci());
        $this->assertTrue(Perkara::butuhPenugasanJaksa()->where('id', $perkaraOverdue->id)->exists());

        // 3. Perkara tanpa jaksa yang MASIH AKTIF & BELUM OVERDUE (Harus memicu Atensi)
        $perkaraAktif = Perkara::create([
            'nomor_perkara'   => 'BP/AKTIF/NOJAKSA/01',
            'penyidik'        => 'Penyidik Polres',
            'jaksa'           => null,
            'tanggal_spdp'    => now()->toDateString(),
            'tahap_saat_ini'  => 'Koordinasi Awal',
            'status_saat_ini' => 'Menunggu Koordinasi Awal',
        ]);
        $perkaraAktif->tersangkas()->create(['nama' => 'Tersangka Aktif']);
        $perkaraAktif->reminders()->create([
            'jenis_reminder' => 'SLA Koordinasi Awal',
            'tahap'          => 'Koordinasi Awal',
            'tanggal_mulai'  => now()->toDateString(),
            'deadline'       => now()->addDays(3)->toDateString(),
            'status_urgensi' => 'Aman',
            'is_active'      => true,
        ]);

        $this->assertFalse($perkaraAktif->isSelesai());
        $this->assertFalse($perkaraAktif->isKoordinasiAwalOverdue());
        $this->assertTrue($perkaraAktif->isTanpaJaksa());
        $this->assertTrue(Perkara::butuhPenugasanJaksa()->where('id', $perkaraAktif->id)->exists());

        // A. Cek Dashboard: 2 perkara aktif/overdue yang belum punya Jaksa dihitung
        $responseDashboard = $this->actingAs($pidum)->get(route('dashboard'));
        $responseDashboard->assertStatus(200);
        $responseDashboard->assertSee('Atensi Penugasan: Ada 2 Perkara Belum Ditunjuk Jaksa (P-16)');

        // B. Cek Perkara Index: Banner menghitung 2 perkara belum ada Jaksa (FORM-3 tetap dikecualikan)
        $responseIndex = $this->actingAs($pidum)->get(route('perkara.index'));
        $responseIndex->assertStatus(200);
        $responseIndex->assertSee('Atensi Penugasan: Ada 2 Perkara Belum Ditunjuk Jaksa (P-16)');

        // Periksa tampilan baris di tabel:
        // - Perkara FORM-3: badge netral, tanpa link + Tugaskan
        $responseIndex->assertSee('Tidak Ditunjuk (SPDP Dikembalikan)');
        // - Perkara Aktif & Overdue: tetap dapat ditugaskan P-16
        $responseIndex->assertSee('Belum Ditunjuk (P-16)');
        $responseIndex->assertDontSee('Belum Ditunjuk (Terkunci - Overdue)');

        // C. Cek Perkara Show untuk FORM-3 (Selesai/Arsip):
        $responseShowForm3 = $this->actingAs($pidum)->get(route('perkara.show', $perkaraForm3->id));
        $responseShowForm3->assertStatus(200);
        $responseShowForm3->assertSee('Tidak Ditunjuk (SPDP Dikembalikan / Selesai)');
        $responseShowForm3->assertSee('Selesai (Arsip)');
        $responseShowForm3->assertDontSee('+ Tugaskan Jaksa');

        // D. Cek Proteksi Edit untuk FORM-3:
        $responseEditForm3 = $this->actingAs($pidum)->get(route('perkara.edit', $perkaraForm3->id));
        $responseEditForm3->assertStatus(403);

        $responseUpdateForm3 = $this->actingAs($pidum)->put(route('perkara.update', $perkaraForm3->id), [
            'nomor_perkara' => $perkaraForm3->nomor_perkara,
            'penyidiks'     => [['nama' => 'Penyidik Polres']],
            'tersangkas'    => [['nama' => 'Tersangka FORM3']],
            'jaksas'        => [$jaksa->id],
        ]);
        $responseUpdateForm3->assertStatus(403);

        // E. Cek Perkara Show untuk Overdue: tetap ada teguran Form-1B/1C tetapi tetap bisa Tugaskan Jaksa & Edit
        $responseShowOverdue = $this->actingAs($pidum)->get(route('perkara.show', $perkaraOverdue->id));
        $responseShowOverdue->assertStatus(200);
        $responseShowOverdue->assertSee('Catatan Teguran Koordinasi Awal');
        $responseShowOverdue->assertSee('+ Tugaskan Jaksa');
        $responseShowOverdue->assertSee('Edit Perkara');

        // F. Cek Akses Edit untuk Overdue: sekarang diperbolehkan (200 OK)
        $responseEditOverdue = $this->actingAs($pidum)->get(route('perkara.edit', $perkaraOverdue->id));
        $responseEditOverdue->assertStatus(200);

        // G. Cek Perkara Show untuk Aktif:
        $responseShowAktif = $this->actingAs($pidum)->get(route('perkara.show', $perkaraAktif->id));
        $responseShowAktif->assertStatus(200);
        $responseShowAktif->assertSee('Belum Ditunjuk (P-16)');
        $responseShowAktif->assertSee('+ Tugaskan Jaksa');
        $responseShowAktif->assertSee('Edit Perkara');

        // H. Admin PIDUM dapat mengedit perkara aktif untuk menugaskan jaksa:
        $responseEditAktif = $this->actingAs($pidum)->get(route('perkara.edit', $perkaraAktif->id));
        $responseEditAktif->assertStatus(200);

        $responseUpdateAktif = $this->actingAs($pidum)->put(route('perkara.update', $perkaraAktif->id), [
            'nomor_perkara' => $perkaraAktif->nomor_perkara,
            'penyidiks'     => [['nama' => 'Penyidik Polres']],
            'tersangkas'    => [['nama' => 'Tersangka Aktif']],
            'jaksas'        => [$jaksa->id],
        ]);
        $responseUpdateAktif->assertRedirect(route('perkara.show', $perkaraAktif->id));

        $perkaraAktif->refresh();
        $this->assertFalse($perkaraAktif->isTanpaJaksa());
        $this->assertEquals(1, Perkara::butuhPenugasanJaksa()->count());

        // I. Admin PIDUM juga tetap dapat menugaskan jaksa pada perkara Koordinasi Awal yang overdue:
        $responseUpdateOverdue = $this->actingAs($pidum)->put(route('perkara.update', $perkaraOverdue->id), [
            'nomor_perkara' => $perkaraOverdue->nomor_perkara,
            'penyidiks'     => [['nama' => 'Penyidik Polsek']],
            'tersangkas'    => [['nama' => 'Tersangka Overdue']],
            'jaksas'        => [$jaksa->id],
        ]);
        $responseUpdateOverdue->assertRedirect(route('perkara.show', $perkaraOverdue->id));

        $perkaraOverdue->refresh();
        $this->assertFalse($perkaraOverdue->isTanpaJaksa());
        $this->assertEquals(0, Perkara::butuhPenugasanJaksa()->count());
    }

    public function test_koordinasi_awal_deadline_calculated_from_tanggal_spdp_not_input_date(): void
    {
        $pidum = User::factory()->create(['role' => 'pidum']);
        $jaksa = User::factory()->create(['role' => 'jaksa']);

        // Simulasi: SPDP diterima tgl 1 (kemarin), Admin baru menginput tgl 2 (hari ini)
        $tanggalSpdp = now()->subDay()->toDateString();
        $expectedDeadline = now()->subDay()->addDays(3)->toDateString(); // 1 + 3 = 4 (tersisa 2 hari dari hari input)

        $response = $this->actingAs($pidum)->post(route('perkara.store'), [
            'nomor_perkara' => 'SPDP/KOORD-SPDP/2026',
            'tanggal_spdp'  => $tanggalSpdp,
            'tersangkas'    => [['nama' => 'Tersangka Simulasi']],
            'penyidiks'     => [['nama' => 'Penyidik Polres']],
            'jaksas'        => [$jaksa->id],
        ]);

        $response->assertRedirect(route('perkara.index'));
        $response->assertSessionHas('success');

        $perkara = Perkara::where('nomor_perkara', 'SPDP/KOORD-SPDP/2026')->firstOrFail();
        $reminder = $perkara->activeReminders()->first();

        $this->assertNotNull($reminder);
        $this->assertEquals('SLA Koordinasi Awal', $reminder->jenis_reminder);
        $this->assertEquals($tanggalSpdp, $reminder->tanggal_mulai->toDateString());
        $this->assertEquals($expectedDeadline, $reminder->deadline->toDateString());
        $this->assertEquals(2, $reminder->sisa_hari);

        // Pastikan restoreDefaultReminderForStage juga menggunakan tanggal_spdp + 3 hari
        $perkara->reminders()->delete();
        PerkaraWorkflowService::restoreDefaultReminderForStage(
            $perkara,
            PerkaraWorkflowService::TAHAP_KOORDINASI,
            'Menunggu Koordinasi'
        );

        $restoredReminder = $perkara->activeReminders()->first();
        $this->assertNotNull($restoredReminder);
        $this->assertEquals($tanggalSpdp, $restoredReminder->tanggal_mulai->toDateString());
        $this->assertEquals($expectedDeadline, $restoredReminder->deadline->toDateString());
        $this->assertEquals(2, $restoredReminder->sisa_hari);
    }
}

