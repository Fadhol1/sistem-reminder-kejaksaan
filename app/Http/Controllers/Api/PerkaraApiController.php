<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Perkara;
use App\Models\PerkaraReminder;
use App\Models\PerkaraTimeline;
use App\Services\Notification\NotificationService;
use App\Services\PerkaraWorkflowService;
use App\Services\SLAEngineService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PerkaraApiController extends Controller
{
    /**
     * 1. INDEX: Mengembalikan daftar semua perkara dalam format JSON,
     * lengkap dengan relasi tersangkas dan reminder aktif.
     * Selalu menggunakan pagination untuk kompatibilitas dengan Android (PerkaraResponse).
     */
    public function index(Request $request): JsonResponse
    {
        SLAEngineService::runThrottled();

        $query = Perkara::with(['tersangkas', 'activeReminders', 'latestTimeline', 'jaksas:id,name'])->orderBy('created_at', 'desc');

        // Filter berdasarkan role user (selain Admin PIDUM & Kasi PIDUM, dibatasi hanya perkara yang ditugaskan kepadanya)
        $user = $request->user();
        if ($user && !$user->canMonitorAllPerkara()) {
            $query->whereHas('jaksas', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        // Filter pencarian berdasarkan nomor perkara atau nama tersangka (via relasi)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('nomor_perkara', 'like', "%{$search}%")
                    ->orWhereHas('tersangkas', function ($subQ) use ($search) {
                        $subQ->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        // Filter berdasarkan tahap
        if ($request->filled('tahap')) {
            $query->where('tahap_saat_ini', $request->input('tahap'));
        }

        // Filter kelompok status perkara (aktif, selesai, tanpa_jaksa) untuk monitoring
        $kelompok = strtolower((string) $request->input('status_kelompok', ''));
        if ($kelompok === 'tanpa_jaksa') {
            $query->butuhPenugasanJaksa();
        } elseif ($kelompok === 'aktif') {
            $query->where('status_saat_ini', '!=', 'Tahap II Selesai')
                ->where('status_saat_ini', 'not like', '%FORM-3%')
                ->where('status_saat_ini', 'not like', '%P-20%')
                ->where('status_saat_ini', 'not like', '%FORM-7%');
        } elseif ($kelompok === 'selesai') {
            $query->where(function ($q) {
                $q->where('status_saat_ini', 'Tahap II Selesai')
                    ->orWhere('status_saat_ini', 'like', '%FORM-3%')
                    ->orWhere('status_saat_ini', 'like', '%P-20%')
                    ->orWhere('status_saat_ini', 'like', '%FORM-7%');
            });
        }

        // Filter berdasarkan tingkat urgensi reminder aktif (Overdue, Jatuh Tempo, H-3, Aman, semua_mendesak)
        $urgensi = $request->input('urgensi');
        if ($urgensi === 'semua_mendesak') {
            $query->whereHas('activeReminders', function ($q) {
                $q->urgent();
            });
        } elseif (!empty($urgensi) && !in_array(strtolower((string) $urgensi), ['semua', 'all'], true)) {
            $urgensiList = array_map('trim', explode(',', (string) $urgensi));
            $query->whereHas('activeReminders', function ($q) use ($urgensiList) {
                $q->whereIn('status_urgensi', $urgensiList);
            });
        }

        // Filter berdasarkan status kegiatan
        if ($request->filled('status')) {
            $query->where('status_saat_ini', $request->input('status'));
        }

        // Filter berdasarkan Jaksa atau Penyidik (manual filter via query param)
        if ($request->filled('jaksa')) {
            $query->whereHas('jaksas', function ($q) use ($request) {
                $q->where('users.name', 'like', "%{$request->input('jaksa')}%");
            });
        }
        if ($request->filled('penyidik')) {
            $query->where('penyidik', 'like', "%{$request->input('penyidik')}%");
        }

        // Selalu gunakan pagination (default 15, maksimal 50 per halaman)
        $perPage = max(1, min((int) $request->input('per_page', 15), 50));
        $perkaras = $query->paginate($perPage);

        // Ringkasan jumlah perkara per kategori/tahap untuk pill filter aplikasi mobile
        $summaryBase = Perkara::query();
        if ($user && !$user->canMonitorAllPerkara()) {
            $summaryBase->whereHas('jaksas', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        $summary = [
            'total' => (clone $summaryBase)->count(),
            'tanpa_jaksa' => (clone $summaryBase)->butuhPenugasanJaksa()->count(),
            'per_tahap' => [
                'koordinasi_awal' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_KOORDINASI)->count(),
                'monitoring_spdp' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_MONITORING)->count(),
                'penelitian_p24' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_P24)->count(),
                'pra_penuntutan_p19' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_P19)->count(),
                'tahap_i_p21' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_P21)->count(),
                'tahap_ii' => (clone $summaryBase)->where('tahap_saat_ini', PerkaraWorkflowService::TAHAP_II)->count(),
            ],
        ];

        return response()->json([
            'success' => true,
            'summary' => $summary,
            'data' => $perkaras,
        ]);
    }

    /**
     * 2. SHOW: Mengembalikan detail lengkap satu perkara berdasarkan ID
     * beserta seluruh riwayat timeline dan reminder-nya.
     */
    public function show(Request $request, int|string $id): JsonResponse
    {
        SLAEngineService::runThrottled();

        $perkara = Perkara::with([
            'timelines' => function ($q) {
                $q->with('user:id,name,role')->orderBy('tanggal_kejadian', 'desc')->orderBy('id', 'desc');
            },
            'reminders' => function ($q) {
                $q->orderBy('deadline', 'asc')->orderBy('is_active', 'desc');
            },
            'activeReminders',
            'jaksas:id,name,email,role',
            'tersangkas',
            'penyidiks',
        ])->find($id);

        if (!$perkara) {
            return response()->json([
                'success' => false,
                'message' => "Data perkara dengan ID {$id} tidak ditemukan.",
                'data' => null,
            ], 404);
        }

        // Keamanan IDOR: selain Admin PIDUM & Kasi PIDUM, hanya boleh membuka detail perkara yang ditugaskan kepadanya
        $user = $request->user();
        if ($user && !$user->canMonitorAllPerkara()) {
            $isAssigned = $perkara->jaksas->contains('id', $user->id);
            if (!$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses Ditolak: Anda tidak memiliki wewenang penugasan kedinasan untuk mengakses perkara ini.',
                    'data' => null,
                ], 403);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail perkara berhasil dimuat.',
            'data' => $perkara,
        ]);
    }

    /**
     * GET TIMELINES: Mengembalikan daftar riwayat timeline untuk perkara tertentu.
     */
    public function getTimelines(Request $request, int|string $id): JsonResponse
    {
        $perkara = Perkara::with('jaksas:id')->find($id);

        if (!$perkara) {
            return response()->json([
                'success' => false,
                'message' => "Data perkara dengan ID {$id} tidak ditemukan.",
                'data' => null,
            ], 404);
        }

        // Keamanan IDOR: selain Admin PIDUM & Kasi PIDUM, hanya boleh melihat timeline perkara yang ditugaskan kepadanya
        $user = $request->user();
        if ($user && !$user->canMonitorAllPerkara()) {
            $isAssigned = $perkara->jaksas->contains('id', $user->id);
            if (!$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses Ditolak: Anda tidak memiliki wewenang untuk melihat riwayat timeline perkara ini.',
                    'data' => null,
                ], 403);
            }
        }

        $timelines = PerkaraTimeline::with('user:id,name,role')
            ->where('perkara_id', $id)
            ->orderBy('tanggal_kejadian', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Riwayat timeline perkara berhasil dimuat.',
            'perkara' => [
                'id' => $perkara->id,
                'nomor_perkara' => $perkara->nomor_perkara,
                'tahap_saat_ini' => $perkara->tahap_saat_ini,
                'status_saat_ini' => $perkara->status_saat_ini,
            ],
            'data' => $timelines,
        ]);
    }

    /**
     * GET ALL TIMELINES: Mengembalikan seluruh timeline (Audit Trail) dengan filter role dan pagination.
     */
    public function getAllTimelines(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = PerkaraTimeline::with([
            'perkara:id,nomor_perkara,tahap_saat_ini,status_saat_ini,penyidik',
            'user:id,name,role'
        ])->orderBy('tanggal_kejadian', 'desc')->orderBy('id', 'desc');

        if ($user && !$user->canMonitorAllPerkara()) {
            $query->whereHas('perkara.jaksas', function ($sub) use ($user) {
                $sub->where('users.id', $user->id);
            });
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('status_kegiatan', 'like', "%{$search}%")
                    ->orWhere('catatan', 'like', "%{$search}%")
                    ->orWhereHas('perkara', function ($subQ) use ($search) {
                        $subQ->where('nomor_perkara', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = max(1, min((int) $request->input('per_page', 20), 50));
        $timelines = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar timeline berhasil dimuat.',
            'data' => $timelines,
        ]);
    }

    /**
     * 3. STORE: Menyimpan data perkara baru dengan validasi lengkap,
     * serta otomatis menginisialisasi timeline awal dan reminder SLA (opsional/default).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user && !$user->isPidum()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Hanya Admin PIDUM yang memiliki wewenang untuk mendaftarkan perkara baru.',
            ], 403);
        }

        $validated = $request->validate([
            'nomor_perkara' => 'required|string|max:255|unique:perkaras,nomor_perkara',
            'nama_tersangka' => 'nullable|string|max:255',
            'tersangkas' => 'nullable|array|min:1',
            'tersangkas.*.nama' => 'required|string|max:255',
            'penyidik' => 'nullable|string|max:255',
            'penyidiks' => 'nullable|array|min:1',
            'penyidiks.*.nama' => 'required|string|max:255',
            'jaksa' => 'nullable|string|max:255',
            'jaksas' => 'nullable|array',
            'jaksas.*' => 'exists:users,id',
            'tanggal_spdp' => 'required|date',
            'tahap_saat_ini' => 'required|string|max:255',
            'status_saat_ini' => 'required|string|max:255',

            // Input tambahan opsional untuk catatan awal & reminder SLA
            'catatan' => 'nullable|string',
            'buat_reminder' => 'nullable|boolean',
            'jenis_reminder' => 'nullable|string|max:255',
            'deadline_days' => 'nullable|integer|min:1|max:3650',
            'deadline' => 'nullable|date|after_or_equal:tanggal_spdp',
        ], [
            'nomor_perkara.required' => 'Nomor perkara wajib diisi.',
            'nomor_perkara.unique' => 'Nomor perkara sudah terdaftar di sistem.',
            'tanggal_spdp.required' => 'Tanggal SPDP wajib diisi.',
            'tahap_saat_ini.required' => 'Tahap saat ini wajib diisi.',
            'status_saat_ini.required' => 'Status saat ini wajib diisi.',
        ]);

        if (empty($validated['nama_tersangka']) && empty($validated['tersangkas'])) {
            return response()->json([
                'success' => false,
                'message' => 'Data tersangka wajib diisi (melalui nama_tersangka atau tersangkas).',
            ], 422);
        }

        if (empty($validated['penyidik']) && empty($validated['penyidiks'])) {
            return response()->json([
                'success' => false,
                'message' => 'Data penyidik wajib diisi (melalui penyidik atau penyidiks).',
            ], 422);
        }

        $result = DB::transaction(function () use ($validated, $request) {
            // Kumpulkan daftar nama penyidik
            $penyidikList = [];
            if (!empty($validated['penyidiks'])) {
                $penyidikList = collect($validated['penyidiks'])->pluck('nama')->filter()->values()->all();
            } elseif (!empty($validated['penyidik'])) {
                $penyidikList = [$validated['penyidik']];
            }
            $summaryPenyidik = implode(', ', $penyidikList);

            // Kumpulkan daftar nama tersangka
            $tersangkaList = [];
            if (!empty($validated['tersangkas'])) {
                $tersangkaList = collect($validated['tersangkas'])->pluck('nama')->filter()->values()->all();
            } elseif (!empty($validated['nama_tersangka'])) {
                $tersangkaList = [$validated['nama_tersangka']];
            }

            // Kumpulkan dan sinkronkan ID Jaksa ke tabel pivot perkara_jaksa
            $jaksaIds = $validated['jaksas'] ?? [];
            if (empty($jaksaIds) && !empty($validated['jaksa'])) {
                $matchedJaksa = \App\Models\User::where('role', 'jaksa')
                    ->where(function ($q) use ($validated) {
                        $q->where('name', $validated['jaksa'])
                            ->orWhere('id', $validated['jaksa']);
                    })
                    ->first();
                if ($matchedJaksa) {
                    $jaksaIds = [$matchedJaksa->id];
                }
            }

            $firstJaksaName = null;
            if (!empty($jaksaIds)) {
                $firstJaksaName = \App\Models\User::find($jaksaIds[0])?->name;
            } elseif (!empty($validated['jaksa'])) {
                $firstJaksaName = $validated['jaksa'];
            }

            // 1. Simpan perkara utama
            $perkara = Perkara::create([
                'nomor_perkara' => $validated['nomor_perkara'],
                'penyidik' => $summaryPenyidik,
                'jaksa' => $firstJaksaName,
                'tanggal_spdp' => $validated['tanggal_spdp'],
                'tahap_saat_ini' => $validated['tahap_saat_ini'],
                'status_saat_ini' => $validated['status_saat_ini'],
            ]);

            // Sinkronkan ke tabel pivot perkara_jaksa agar Jaksa langsung memiliki hak akses
            if (!empty($jaksaIds)) {
                $perkara->jaksas()->sync($jaksaIds);
            }

            // Simpan data tersangka ke tabel tersangkas
            foreach ($tersangkaList as $namaTersangka) {
                $perkara->tersangkas()->create([
                    'nama' => $namaTersangka,
                ]);
            }

            // Simpan data penyidik ke tabel penyidiks
            foreach ($penyidikList as $namaPenyidik) {
                $perkara->penyidiks()->create([
                    'nama' => $namaPenyidik,
                ]);
            }

            // 2. Buat entri timeline perdana
            $perkara->timelines()->create([
                'tahap' => $perkara->tahap_saat_ini,
                'status_kegiatan' => $perkara->status_saat_ini,
                'tanggal_kejadian' => $perkara->tanggal_spdp,
                'catatan' => $validated['catatan'] ?? 'Penerimaan berkas SPDP awal.',
            ]);

            // 3. Inisialisasi reminder awal jika diminta atau secara default (SLA SPDP ke P-17: 30 hari)
            $buatReminder = $request->boolean('buat_reminder', true);
            if ($buatReminder) {
                $jenisReminder = $validated['jenis_reminder'] ?? 'Koordinasi / P-17 (SLA 30 Hari SPDP)';
                $deadlineDate = isset($validated['deadline'])
                    ? Carbon::parse($validated['deadline'])
                    : Carbon::parse($perkara->tanggal_spdp)->addDays($request->input('deadline_days', 30));

                $perkara->reminders()->create([
                    'jenis_reminder' => $jenisReminder,
                    'tanggal_mulai' => $perkara->tanggal_spdp,
                    'deadline' => $deadlineDate->toDateString(),
                    'status_urgensi' => PerkaraReminder::determineUrgensi($deadlineDate),
                    'is_active' => true,
                ]);
            }

            // Muat relasi lengkap untuk response
            $perkara->load(['latestTimeline', 'activeReminders', 'jaksas:id,name,role', 'tersangkas', 'penyidiks']);

            return [
                'perkara' => $perkara,
                'jaksa_ids' => $jaksaIds,
            ];
        });

        try {
            $notificationService = app(NotificationService::class);
            if (!empty($result['jaksa_ids'])) {
                $notificationService->notifyJaksaAssigned($result['perkara'], $result['jaksa_ids']);
            } else {
                $notificationService->notifyPerkaraCreatedWithoutJaksa($result['perkara']);
            }
        } catch (\Throwable $e) {
            Log::warning('Notification dispatch failed on API Perkara store', [
                'perkara_id' => $result['perkara']->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Data perkara baru berhasil disimpan dan diinisialisasi.',
            'data' => $result['perkara'],
        ], 201);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        if (!$user || !$user->isPidum()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Hanya Admin PIDUM yang memiliki wewenang untuk menghapus berkas perkara.',
            ], 403);
        }

        $perkara = Perkara::find($id);

        if (!$perkara) {
            return response()->json([
                'success' => false,
                'message' => 'Data perkara tidak ditemukan.'
            ], 404);
        }

        return DB::transaction(function () use ($perkara) {
            // Bersihkan pivot dan relasi secara eksplisit untuk mencegah orphan record
            $perkara->jaksas()->detach();
            $perkara->tersangkas()->delete();
            $perkara->penyidiks()->delete();
            $perkara->timelines()->delete();
            $perkara->reminders()->delete();

            $perkara->delete();

            return response()->json([
                'success' => true,
                'message' => 'Data perkara berhasil dihapus.'
            ], 200);
        });
    }

    /**
     * 4. STORE TIMELINE: Mencatat perkembangan baru ke tabel perkara_timelines,
     * memperbarui status_saat_ini pada tabel perkaras, serta mengelola reminder terkait.
     */
    public function storeTimeline(Request $request, int|string|null $id = null): JsonResponse
    {
        $user = $request->user();
        if ($user && !$user->isPidum()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses Ditolak: Hanya Admin PIDUM yang memiliki wewenang untuk mencatat perkembangan perkara manual.',
            ], 403);
        }
        // Mendukung ID dari URL parameter (/perkara/{id}/timeline) atau body parameter ({ perkara_id: 1 })
        $perkaraId = $id ?? $request->input('perkara_id');
        $request->merge(['perkara_id' => $perkaraId]);

        $validated = $request->validate([
            'perkara_id' => 'required|exists:perkaras,id',
            'tahap' => 'required|string|max:255',
            'status_kegiatan' => 'required|string|max:255',
            'tanggal_kejadian' => 'required|date',
            'catatan' => 'nullable|string',

            // Update status perkara opsional (default menggunakan tahap dan status_kegiatan baru)
            'update_status_perkara' => 'nullable|boolean',
            'tahap_saat_ini' => 'nullable|string|max:255',
            'status_saat_ini' => 'nullable|string|max:255',

            // Manajemen reminder baru / pengganti
            'create_reminder' => 'nullable|boolean',
            'close_previous_reminders' => 'nullable|boolean', // Tutup reminder aktif sebelumnya
            'jenis_reminder' => 'nullable|string|max:255',
            'tanggal_mulai' => 'nullable|date',
            'deadline' => 'nullable|date',
            'status_urgensi' => ['nullable', Rule::in(['Aman', 'H-3', 'Jatuh Tempo', 'Overdue'])],
            'is_active' => 'nullable|boolean',
        ], [
            'perkara_id.required' => 'ID Perkara wajib disertakan.',
            'perkara_id.exists' => 'Data perkara yang dipilih tidak ditemukan.',
            'tahap.required' => 'Tahap perkembangan perkara wajib diisi.',
            'status_kegiatan.required' => 'Status kegiatan wajib diisi.',
            'tanggal_kejadian.required' => 'Tanggal kejadian wajib diisi.',
        ]);

        return DB::transaction(function () use ($validated, $request, $perkaraId) {
            $perkara = Perkara::with(['activeReminders', 'reminders'])->findOrFail($perkaraId);

            // 1. Simpan riwayat perkembangan ke perkara_timelines
            $timeline = $perkara->timelines()->create([
                'tahap' => $validated['tahap'],
                'status_kegiatan' => $validated['status_kegiatan'],
                'tanggal_kejadian' => $validated['tanggal_kejadian'],
                'catatan' => $validated['catatan'] ?? null,
            ]);

            // 2. Perbarui tahap_saat_ini dan status_saat_ini pada tabel perkaras
            $updateStatusPerkara = $request->boolean('update_status_perkara', true);
            if ($updateStatusPerkara) {
                $perkara->update([
                    'tahap_saat_ini' => $validated['tahap_saat_ini'] ?? $validated['tahap'],
                    'status_saat_ini' => $validated['status_saat_ini'] ?? $validated['status_kegiatan'],
                ]);
            }

            // Notifikasi perkembangan alur perkara
            try {
                $stageName = $validated['status_kegiatan'] ?? $validated['tahap'];
                app(\App\Services\Notification\NotificationService::class)->notifyStageTransition(
                    $perkara,
                    $stageName,
                    $validated['catatan'] ?? null,
                    auth()->id(),
                    $timeline->id
                );
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Gagal notif timeline: ' . $e->getMessage());
            }

            // 3. Kelola reminder terkait:
            // Nonaktifkan reminder aktif sebelumnya jika diinstruksikan atau jika ada reminder baru yang menggantikan
            $hasNewReminderData = $request->boolean('create_reminder') || !empty($validated['jenis_reminder']);
            $shouldClosePrevious = $request->boolean('close_previous_reminders', $hasNewReminderData);

            if ($shouldClosePrevious) {
                $perkara->reminders()->where('is_active', true)->update([
                    'is_active' => false,
                ]);
            }

            // Buat reminder baru jika data reminder disediakan
            $newReminder = null;
            if ($hasNewReminderData && !empty($validated['jenis_reminder'])) {
                $tglMulai = $validated['tanggal_mulai'] ?? $validated['tanggal_kejadian'];
                $deadline = $validated['deadline'] ?? Carbon::parse($tglMulai)->addDays(14)->toDateString();
                $urgensi = $validated['status_urgensi'] ?? PerkaraReminder::determineUrgensi($deadline);

                $newReminder = $perkara->reminders()->create([
                    'jenis_reminder' => $validated['jenis_reminder'],
                    'tanggal_mulai' => $tglMulai,
                    'deadline' => $deadline,
                    'status_urgensi' => $urgensi,
                    'is_active' => $request->boolean('is_active', true),
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Perkembangan perkara berhasil dicatat, status perkara diperbarui, dan reminder dikelola.',
                'data' => [
                    'timeline' => $timeline,
                    'perkara' => $perkara->fresh(['latestTimeline', 'activeReminders']),
                    'new_reminder' => $newReminder,
                ],
            ], 201);
        });
    }

    /**
     * 5. GET REMINDERS: Mengembalikan daftar reminder aktif/mendesak
     * dengan dukungan pagination dan filter urgensi untuk Android SIPETA.
     */
    public function getReminders(Request $request): JsonResponse
    {
        SLAEngineService::runThrottled();

        $user = $request->user();

        // 1. Query builder dengan relasi perkara dan tersangkas (tanpa kolom nama_tersangka yang sudah deprecated)
        $query = PerkaraReminder::with([
            'perkara' => function ($q) {
                $q->select('id', 'nomor_perkara', 'penyidik', 'jaksa', 'tahap_saat_ini', 'status_saat_ini')
                    ->with('tersangkas');
            },
        ]);

        // 2. Filter data hanya milik user yang sedang login (selain Admin PIDUM & Kasi PIDUM)
        if ($user && !$user->canMonitorAllPerkara()) {
            if ($user->role === 'penyidik') {
                $query->whereHas('perkara', function ($q) use ($user) {
                    $q->where('penyidik', $user->name);
                });
            } else {
                $query->whereHas('perkara.jaksas', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                });
            }
        }

        // 3. Filter aktif (default true, kecuali jika meminta 'all')
        if ($request->input('is_active') !== 'all') {
            $isActive = $request->boolean('is_active', true);
            $query->where('is_active', $isActive);
        }

        // 4. Dukungan filter parameter urgensi (semua_mendesak, Overdue, H-3, Aman)
        $urgensi = $request->input('urgensi') ?? $request->input('status_urgensi');
        if ($urgensi === 'semua_mendesak' || $request->boolean('urgent_only', false)) {
            $query->urgent(); // Mengambil status H-3, Jatuh Tempo, dan Overdue
        } elseif (!empty($urgensi) && strtolower($urgensi) !== 'semua' && strtolower($urgensi) !== 'all') {
            $urgensiList = explode(',', $urgensi);
            $query->whereIn('status_urgensi', array_map('trim', $urgensiList));
        }

        // 5. Filter pencarian perkara (nomor perkara, jaksa, atau tersangka)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->whereHas('perkara', function ($q) use ($search) {
                $q->where('nomor_perkara', 'like', "%{$search}%")
                    ->orWhere('jaksa', 'like', "%{$search}%")
                    ->orWhereHas('tersangkas', function ($q2) use ($search) {
                        $q2->where('nama', 'like', "%{$search}%");
                    });
            });
        }

        // 6. Urutkan prioritas urgensi: Overdue -> Jatuh Tempo -> H-3 -> Aman, lalu deadline terdekat
        $query->orderByRaw("
            CASE status_urgensi
                WHEN 'Overdue' THEN 1
                WHEN 'Jatuh Tempo' THEN 2
                WHEN 'H-3' THEN 3
                WHEN 'Aman' THEN 4
                ELSE 5
            END ASC
        ")->orderBy('deadline', 'asc');

        // 7. Pagination (default 15, maksimal 50 per halaman)
        $perPage = max(1, min((int) $request->input('per_page', 15), 50));
        $reminders = $query->paginate($perPage);

        // 8. Rekapitulasi ringkas statistik dashboard Android
        $summaryQuery = PerkaraReminder::where('is_active', true);
        if ($user && !$user->canMonitorAllPerkara()) {
            if ($user->role === 'penyidik') {
                $summaryQuery->whereHas('perkara', function ($q) use ($user) {
                    $q->where('penyidik', $user->name);
                });
            } else {
                $summaryQuery->whereHas('perkara.jaksas', function ($q) use ($user) {
                    $q->where('users.id', $user->id);
                });
            }
        }

        $summary = [
            'total_active' => (clone $summaryQuery)->count(),
            'total_urgent' => (clone $summaryQuery)->whereIn('status_urgensi', ['H-3', 'Jatuh Tempo', 'Overdue'])->count(),
            'overdue'      => (clone $summaryQuery)->where('status_urgensi', 'Overdue')->count(),
            'jatuh_tempo'  => (clone $summaryQuery)->where('status_urgensi', 'Jatuh Tempo')->count(),
            'h_min_3'      => (clone $summaryQuery)->where('status_urgensi', 'H-3')->count(),
            'aman'         => (clone $summaryQuery)->where('status_urgensi', 'Aman')->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Daftar reminder berhasil dimuat.',
            'summary' => $summary,
            'data'    => $reminders,
        ]);
    }

    /**
     * 6. GET REMINDER LOGS: Mengembalikan seluruh riwayat/log reminder (termasuk yang sudah selesai/inaktif)
     * sebagai audit trail SLA yang bersifat permanen dan tidak dapat dihapus.
     */
    public function getReminderLogs(Request $request): JsonResponse
    {
        SLAEngineService::runThrottled();

        $user = $request->user();

        $query = PerkaraReminder::with([
            'perkara' => function ($q) {
                $q->select('id', 'nomor_perkara', 'penyidik', 'jaksa', 'tahap_saat_ini', 'status_saat_ini')
                    ->with('tersangkas');
            },
        ]);

        // 1. Role-based scoping (selain Admin PIDUM & Kasi PIDUM hanya melihat perkara miliknya)
        if ($user && !$user->canMonitorAllPerkara()) {
            $query->whereHas('perkara.jaksas', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        // 2. Filter Status Log:
        // status = 'all' (default), 'selesai' / 'inactive', 'aktif' / 'active', 'overdue'
        $status = strtolower($request->input('status', 'all'));
        if ($status === 'selesai' || $status === 'inactive') {
            $query->where('is_active', false);
        } elseif ($status === 'aktif' || $status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'overdue') {
            $query->where('status_urgensi', 'Overdue');
        }

        // 3. Filter berdasarkan Tahap jika dikirimkan
        if ($request->filled('tahap')) {
            $query->where('tahap', $request->input('tahap'));
        }

        // 4. Pencarian (nomor perkara, nama tersangka, jaksa, atau jenis reminder)
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('jenis_reminder', 'like', "%{$search}%")
                    ->orWhere('tahap', 'like', "%{$search}%")
                    ->orWhereHas('perkara', function ($subQ) use ($search) {
                        $subQ->where('nomor_perkara', 'like', "%{$search}%")
                            ->orWhere('jaksa', 'like', "%{$search}%")
                            ->orWhereHas('tersangkas', function ($tQ) use ($search) {
                                $tQ->where('nama', 'like', "%{$search}%");
                            });
                    });
            });
        }

        // 5. Urutan audit log: dari yang paling baru diupdate/dibuat ke yang terlama
        $query->orderBy('updated_at', 'desc')->orderBy('id', 'desc');

        // 6. Pagination (default 20, maksimal 50 per halaman)
        $perPage = max(1, min((int) $request->input('per_page', 20), 50));
        $logs = $query->paginate($perPage);

        // 7. Ringkasan statistik untuk header kartu log di aplikasi mobile
        $summaryQuery = PerkaraReminder::query();
        if ($user && !$user->canMonitorAllPerkara()) {
            $summaryQuery->whereHas('perkara.jaksas', function ($q) use ($user) {
                $q->where('users.id', $user->id);
            });
        }

        $summary = [
            'total_logs'    => (clone $summaryQuery)->count(),
            'total_selesai' => (clone $summaryQuery)->where('is_active', false)->count(),
            'total_aktif'   => (clone $summaryQuery)->where('is_active', true)->count(),
            'total_overdue' => (clone $summaryQuery)->where('status_urgensi', 'Overdue')->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Data log reminder berhasil dimuat.',
            'summary' => $summary,
            'data'    => $logs,
        ]);
    }

    /**
     * 7. GET AVAILABLE ACTIONS: Mengembalikan daftar aksi workflow yang dapat dieksekusi
     * pada perkara tertentu berdasarkan tahap dan status saat ini serta otorisasi pengguna.
     */
    public function getAvailableActions(Request $request, int|string $id): JsonResponse
    {
        SLAEngineService::runThrottled();

        $perkara = Perkara::find($id);

        if (!$perkara) {
            return response()->json([
                'success' => false,
                'message' => "Data perkara dengan ID {$id} tidak ditemukan.",
                'data' => null,
            ], 404);
        }

        $user = $request->user();

        // 0. Kasi PIDUM hanya monitoring (Read-Only): akses OK, tetapi tidak ada aksi eksekusi
        if ($user && $user->isKasiPidum()) {
            return response()->json([
                'success' => true,
                'message' => 'Mode monitoring (Read-Only): Kasi PIDUM hanya memantau perkembangan perkara.',
                'perkara' => [
                    'id' => $perkara->id,
                    'nomor_perkara' => $perkara->nomor_perkara,
                    'tahap_saat_ini' => $perkara->tahap_saat_ini,
                    'status_saat_ini' => $perkara->status_saat_ini,
                ],
                'can_execute' => false,
                'data' => [],
            ], 200);
        }

        // 1. Jaksa hanya boleh melihat/mengeksekusi aksi jika ditugaskan pada perkara terkait via pivot perkara_jaksa
        if ($user && $user->isJaksa()) {
            $isAssigned = $perkara->jaksas()->where('users.id', $user->id)->exists();
            if (!$isAssigned) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak ditugaskan sebagai jaksa pada perkara ini.',
                    'can_execute' => false,
                    'data' => [],
                ], 403);
            }
        } elseif (!$user || !$user->isPidum()) {
            // Bukan PIDUM dan bukan Jaksa berwenang
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki kewenangan atas perkara ini.',
                'can_execute' => false,
                'data' => [],
            ], 403);
        }

        // 2. Ambil opsi aksi dinamis dari PerkaraWorkflowService (single source of truth)
        $actions = PerkaraWorkflowService::getAvailableActions($perkara);

        return response()->json([
            'success' => true,
            'message' => 'Daftar aksi workflow yang tersedia berhasil dimuat.',
            'perkara' => [
                'id' => $perkara->id,
                'nomor_perkara' => $perkara->nomor_perkara,
                'tahap_saat_ini' => $perkara->tahap_saat_ini,
                'status_saat_ini' => $perkara->status_saat_ini,
            ],
            'can_execute' => true,
            'data' => $actions,
        ]);
    }

    /**
     * 8. PROCESS ACTION: Mengeksekusi aksi workflow perkara dari aplikasi Android SIPETA.
     * Menggunakan locking pesimistik, verifikasi pivot perkara_jaksa,
     * dan proteksi stale state / double-submit.
     */
    public function processAction(Request $request, int|string $id): JsonResponse
    {
        $validated = $request->validate([
            'action_id' => 'required|string',
            'tanggal' => 'nullable|date',
            'catatan' => 'nullable|string|max:1000',
        ], [
            'action_id.required' => 'Action ID wajib diisi.',
            'tanggal.date' => 'Format tanggal tidak valid.',
            'catatan.max' => 'Catatan maksimal 1000 karakter.',
        ]);

        $user = $request->user();

        return DB::transaction(function () use ($id, $validated, $user) {
            // 2. Lock perkara untuk update guna mencegah race condition / double-submit
            $perkara = Perkara::lockForUpdate()->find($id);

            if (!$perkara) {
                return response()->json([
                    'success' => false,
                    'message' => "Data perkara dengan ID {$id} tidak ditemukan.",
                    'data' => null,
                ], 404);
            }

            // 3. Verifikasi Otorisasi Jaksa via pivot perkara_jaksa
            if ($user && $user->isJaksa()) {
                $isAssigned = $perkara->jaksas()->where('users.id', $user->id)->exists();
                if (!$isAssigned) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Akses ditolak: Anda tidak ditugaskan sebagai jaksa pada perkara ini.',
                    ], 403);
                }
            } elseif (!$user || !$user->isPidum()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: Anda tidak memiliki kewenangan atas perkara ini.',
                ], 403);
            }

            // 4. Validasi Ulang Action terhadap state mutakhir perkara (Proteksi Stale State)
            $availableActions = PerkaraWorkflowService::getAvailableActions($perkara);
            $actionValid = collect($availableActions)->contains('id', $validated['action_id']);

            if (!$actionValid) {
                return response()->json([
                    'success' => false,
                    'message' => 'Tahap atau status perkara telah berubah atau aksi tidak valid untuk tahap saat ini. Silakan segarkan data perkara Anda.',
                    'current_tahap' => $perkara->tahap_saat_ini,
                    'current_status' => $perkara->status_saat_ini,
                ], 409);
            }

            // 5. Eksekusi Workflow melalui PerkaraWorkflowService (Single Source of Truth)
            try {
                PerkaraWorkflowService::processAction(
                    $perkara,
                    $validated['action_id'],
                    $validated,
                    $user->id,
                    'USER'
                );
            } catch (\DomainException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            } catch (\Throwable $e) {
                Log::error("Gagal memproses aksi perkara {$id}: " . $e->getMessage(), [
                    'exception' => $e,
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Terjadi kesalahan internal saat memproses aksi perkara.',
                ], 500);
            }

            $perkara->refresh();

            return response()->json([
                'success' => true,
                'message' => 'Aksi perkara berhasil diproses.',
                'data' => $perkara->load(['activeReminders', 'latestTimeline', 'jaksas:id,name,role']),
            ], 200);
        });
    }
}
