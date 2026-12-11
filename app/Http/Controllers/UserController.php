<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Perkara;
use App\Models\UserDeviceToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rules;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat mengelola pengguna.');

        $query = User::query()->withCount([
            'activeDeviceTokens',
            'perkaras as active_perkaras_count' => function ($q) {
                $q->where('status_saat_ini', '!=', 'Tahap II Selesai')
                    ->where('status_saat_ini', 'not like', '%FORM-3%')
                    ->where('status_saat_ini', 'not like', '%P-20%')
                    ->where('status_saat_ini', 'not like', '%FORM-7%');
            },
        ]);

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->has('role') && $request->role != '') {
            $query->where('role', $request->role);
        }
        if ($request->filled('status')) {
            if ($request->status === 'aktif') {
                $query->where('is_active', true);
            } elseif ($request->status === 'nonaktif') {
                $query->where('is_active', false);
            }
        }

        // Urutkan akun aktif di atas, lalu hierarki jabatan (Kajari -> Kasi -> Kaur/Kasubsi -> Pegawai), lalu ID
        $query->orderedByHierarchy();

        $users = $query->paginate(10)->withQueryString();

        return view('users.index', compact('users'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat menambah pengguna.');

        return view('users.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat menyimpan pengguna.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'role' => ['required', 'string', 'in:jaksa,pidum,kasipidum'],
            'nip' => ['nullable', 'string', 'max:50', 'unique:users'],
            'nrp' => ['nullable', 'string', 'max:50'],
            'nomor_hp' => ['nullable', 'string', 'max:20'],
            'pangkat_golongan' => ['nullable', 'string', 'max:255'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'urutan_pegawai' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:10240'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $fotoPath = null;
        if ($request->hasFile('foto_profil')) {
            $fotoPath = $request->file('foto_profil')->store('profiles', 'public');
        }

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'nip' => $validated['nip'] ?? null,
            'nrp' => $validated['nrp'] ?? null,
            'nomor_hp' => $validated['nomor_hp'] ?? null,
            'pangkat_golongan' => $validated['pangkat_golongan'] ?? null,
            'jabatan' => $validated['jabatan'] ?? null,
            'urutan_pegawai' => $validated['urutan_pegawai'] ?? User::detectUrutanFromJabatan($validated['jabatan'] ?? null, $validated['role']),
            'foto_profil' => $fotoPath,
            'password' => Hash::make($validated['password']),
        ]);

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil ditambahkan.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, string $id)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat mengedit pengguna.');

        $user = User::withCount('activeDeviceTokens')->findOrFail($id);

        return view('users.edit', compact('user'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat memperbarui pengguna.');

        $user = User::findOrFail($id);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'role' => ['required', 'string', 'in:jaksa,pidum,kasipidum'],
            'nip' => ['nullable', 'string', 'max:50', 'unique:users,nip,' . $user->id],
            'nrp' => ['nullable', 'string', 'max:50'],
            'nomor_hp' => ['nullable', 'string', 'max:20'],
            'pangkat_golongan' => ['nullable', 'string', 'max:255'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'urutan_pegawai' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,gif', 'max:10240'],
        ];

        // Validasi password opsional (hanya diisi jika admin ingin mengubah password user)
        if ($request->filled('password')) {
            $rules['password'] = ['required', 'confirmed', Rules\Password::defaults()];
        }

        $validated = $request->validate($rules);

        $oldRole = $user->role;
        $oldJabatan = $user->jabatan;
        $oldUrutan = (int) ($user->urutan_pegawai ?? 100);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->nip = $validated['nip'] ?? null;
        $user->nrp = $validated['nrp'] ?? null;
        $user->nomor_hp = $validated['nomor_hp'] ?? null;
        $user->pangkat_golongan = $validated['pangkat_golongan'] ?? null;
        $user->jabatan = $validated['jabatan'] ?? null;

        if ($request->hasFile('foto_profil')) {
            if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
                Storage::disk('public')->delete($user->foto_profil);
            }
            $user->foto_profil = $request->file('foto_profil')->store('profiles', 'public');
        }

        // Prevent admin from changing their own role maliciously and locking themselves out
        if ($user->id !== $request->user()->id) {
            $user->role = $validated['role'];
        }

        if (!$request->filled('urutan_pegawai')) {
            $user->urutan_pegawai = User::detectUrutanFromJabatan($user->jabatan, $user->role);
        } else {
            $submittedUrutan = (int) $validated['urutan_pegawai'];
            $jabatanOrRoleChanged = ($user->jabatan !== $oldJabatan) || ($user->role !== $oldRole);
            if ($jabatanOrRoleChanged && $submittedUrutan === $oldUrutan && $oldUrutan === User::detectUrutanFromJabatan($oldJabatan, $oldRole)) {
                $user->urutan_pegawai = User::detectUrutanFromJabatan($user->jabatan, $user->role);
            } else {
                $user->urutan_pegawai = $submittedUrutan;
            }
        }

        $passwordChanged = $request->filled('password');
        if ($passwordChanged) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        if ($passwordChanged) {
            // Cabut seluruh token API Sanctum dan nonaktifkan token FCM perangkat user
            $user->tokens()->delete();
            UserDeviceToken::where('user_id', $user->id)->update(['is_active' => false]);

            // Hapus sesi web aktif milik user tersebut agar akses langsung terputus
            if (config('session.driver') === 'database' && $user->id !== $request->user()->id) {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
        }

        return redirect()->route('users.index')->with('success', 'Profil pengguna berhasil diperbarui.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Request $request, string $id)
    {
        abort_unless($request->user()->isPidum(), 403, 'Akses Ditolak: Hanya Admin PIDUM yang dapat menghapus pengguna.');

        $user = User::findOrFail($id);

        // 1. Prevent suicide deletion
        if ($user->id === $request->user()->id) {
            return redirect()->back()->with('error', 'Keamanan: Anda tidak dapat menghapus akun Anda sendiri saat sedang login.');
        }

        // 2. Prevent deletion if tied to active PERKARA timeline or mapping
        $isActiveInPerkara = $user->perkaras()->exists() || Perkara::where('penyidik', $user->name)->exists();

        if ($isActiveInPerkara) {
            return redirect()->back()->with('error', 'Keamanan: Akun ini tidak dapat dihapus karena tercatat sedang/pernah memegang Perkara. Anda disarankan untuk menonaktifkan atau mengubah passwordnya jika ingin menutup akses.');
        }

        if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        $user->delete();

        return redirect()->route('users.index')->with('success', 'Pengguna berhasil dihapus.');
    }

    public function toggleStatus(Request $request, User $user)
    {
        abort_unless($request->user()->isPidum(), 403, "Akses Ditolak: Hanya Admin PIDUM yang dapat mengubah status pengguna.");
        if ($user->id === $request->user()->id) {
            return redirect()->back()->with('error', 'Keamanan: Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        if ($user->isActive()) {
            $validated = $request->validate([
                'deactivated_reason' => ['nullable', 'string', 'max:255'],
            ]);
            $user->update([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivated_reason' => ($validated['deactivated_reason'] ?? null) ?: 'Mutasi / Nonaktif',
            ]);

            //Putus akses HP (Sanctum), matikan push notification (FCM), & hapus sesi web
            $user->tokens()->delete();
            UserDeviceToken::where('user_id', $user->id)->update(['is_active' => false]);
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->delete();
            }
            return redirect()->route('users.index')->with('success', "Akun {$user->name} berhasil dinonaktifkan dan seluruh sesi perangkat telah diputus.");
        }
        $user->update([
            'is_active' => true,
            'deactivated_at' => null,
            'deactivated_reason' => null,
        ]);

        return redirect()->route('users.index')
            ->with('success', "Akun {$user->name} berhasil diaktifkan kembali.");
    }
}
