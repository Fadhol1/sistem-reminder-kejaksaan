@extends('layouts.app')

@section('title', 'Manajemen Pengguna')

@section('content')
<div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h3 class="text-xl font-semibold text-gray-900">Manajemen Pengguna</h3>
            <p class="text-sm text-gray-500 mt-1">Kelola akun akses Jaksa, Penyidik, dan Admin PIDUM.</p>
        </div>
        <a href="{{ route('users.create') }}" class="inline-flex items-center justify-center rounded-lg bg-gradient-to-r from-[#881337] via-[#991b1b] to-[#7f1d1d] hover:from-[#700d1a] hover:via-[#881337] hover:to-[#5c0b15] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition w-full sm:w-auto">
            <svg class="-ml-1 mr-2 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
            </svg>
            Tambah Pengguna
        </a>
    </div>

    <!-- Alert Messages -->
    @if(session('success'))
        <div class="p-4 rounded-md bg-green-50 border border-green-200">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-green-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-green-800">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-md bg-red-50 border border-red-200">
            <div class="flex">
                <div class="flex-shrink-0">
                    <svg class="h-5 w-5 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div class="ml-3">
                    <p class="text-sm font-medium text-red-800">{{ session('error') }}</p>
                </div>
            </div>
        </div>
    @endif

    <!-- Catatan Penting: Aktivasi Push Notification & Token Perangkat Mobile -->
    <div class="rounded-xl border border-amber-300 bg-amber-50/90 p-4 sm:p-5 shadow-2xs">
        <div class="flex items-start gap-3.5">
            <div class="shrink-0 rounded-lg bg-amber-500/15 p-2 text-amber-800 border border-amber-200">
                <svg class="h-6 w-6 text-amber-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
            </div>
            <div class="flex-1">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5">
                    <h4 class="text-sm font-bold text-amber-950 flex items-center gap-1.5">
                        <span>Catatan Penting: Aktivasi Token Notifikasi Mobile (Android)</span>
                    </h4>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-200/90 text-amber-900 border border-amber-300 w-fit">
                        Wajib untuk Role Jaksa
                    </span>
                </div>
                <p class="mt-1.5 text-xs text-amber-900 leading-relaxed">
                    Setiap akun pengguna baru (terutama <strong>Jaksa Peneliti / JPU</strong>) yang didaftarkan melalui web <strong>wajib segera melakukan login minimal 1 (satu) kali pada Aplikasi Mobile Android SIPETA</strong>.
                </p>
                <div class="mt-3 pt-2.5 border-t border-amber-200 grid grid-cols-1 md:grid-cols-2 gap-2 text-xs text-amber-900">
                    <div class="flex items-start gap-2">
                        <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        </svg>
                        <span><strong>Registrasi Otomatis:</strong> Saat login pertama di HP, aplikasi Android secara otomatis mendaftarkan <em>FCM Device Token</em> perangkat ke server.</span>
                    </div>
                    <div class="flex items-start gap-2">
                        <svg class="w-4 h-4 text-rose-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                        </svg>
                        <span><strong>Konsekuensi:</strong> Selama belum pernah login di aplikasi mobile, akun berstatus <em>Belum Ada Token</em> dan <strong>tidak dapat menerima Push Notification pengingat tenggat waktu</strong> (H-3, Jatuh Tempo, dan Lewat Batas Waktu).</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Search/Filter Filter -->
    <div class="bg-white p-4 rounded-lg border border-gray-200 shadow-sm">
        <form action="{{ route('users.index') }}" method="GET" class="flex flex-col sm:flex-row gap-3">
            <div class="flex-1">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama atau email..." class="block w-full rounded-lg border border-gray-300 py-2 px-3 text-sm focus-visible:outline-none focus:border-red-600 focus:ring-2 focus:ring-red-600/20">
            </div>
            <div class="sm:w-48">
                <select name="role" class="block w-full rounded-lg border border-gray-300 py-2 px-3 text-sm focus-visible:outline-none focus:border-red-600 focus:ring-2 focus:ring-red-600/20">
                    <option value="">Semua Role</option>
                    <option value="jaksa" {{ request('role') == 'jaksa' ? 'selected' : '' }}>Jaksa</option>
                    <option value="kasipidum" {{ request('role') == 'kasipidum' ? 'selected' : '' }}>Kasi PIDUM</option>
                    <option value="pidum" {{ request('role') == 'pidum' ? 'selected' : '' }}>PIDUM / Admin</option>
                </select>
            </div>
            <div class="sm:w-44">
                <select name="status" class="block w-full rounded-lg border border-gray-300 py-2 px-3 text-sm focus-visible:outline-none focus:border-red-600 focus:ring-2 focus:ring-red-600/20">
                    <option value="">Semua Status</option>
                    <option value="aktif" {{ request('status') == 'aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="nonaktif" {{ request('status') == 'nonaktif' ? 'selected' : '' }}>Nonaktif / Mutasi</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="inline-flex items-center justify-center rounded-md border border-transparent bg-gray-900 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-gray-800 focus:outline-none">
                    Cari
                </button>
                @if(request()->hasAny(['search', 'role', 'status']))
                    <a href="{{ route('users.index') }}" class="inline-flex items-center justify-center rounded-md border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-lg border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nama & Email</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Peran (Role)</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Status Notifikasi HP</th>
                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Tgl Daftar</th>
                        <th scope="col" class="px-6 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                    @forelse($users as $user)
                        <tr class="transition-colors {{ $user->isActive() ? 'hover:bg-gray-50' : 'bg-slate-50/80 opacity-80' }}">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center">
                                    <div class="h-10 w-10 shrink-0 rounded-full bg-red-50 flex items-center justify-center text-red-700 font-semibold overflow-hidden border border-red-100 {{ $user->isActive() ? '' : 'grayscale' }}">
                                        @if($user->foto_profil)
                                            <img src="{{ Storage::url($user->foto_profil) }}" alt="{{ $user->name }}" class="h-full w-full object-cover">
                                        @else
                                            <svg class="h-5 w-5 text-red-400" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                            </svg>
                                        @endif
                                    </div>
                                    <div class="ml-4">
                                        <div class="flex items-center gap-2">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200" title="Urutan Hierarki Pegawai">
                                                #{{ $user->urutan_pegawai ?? 100 }}
                                            </span>
                                            <span class="text-sm font-semibold {{ $user->isActive() ? 'text-gray-900' : 'text-gray-500 line-through' }}">{{ $user->name }}</span>
                                            @if(!$user->isActive())
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-700 border border-slate-300">
                                                    Nonaktif / Mutasi
                                                </span>
                                            @endif
                                        </div>
                                        <div class="text-xs text-gray-500">{{ $user->email }}</div>
                                        @if($user->jabatan)
                                            <div class="text-[11px] text-gray-400 mt-0.5 uppercase tracking-wide">{{ $user->jabatan }}</div>
                                        @endif
                                        @if(!$user->isActive() && $user->deactivated_reason)
                                            <div class="text-[11px] text-rose-600 mt-0.5 font-medium">
                                                Ket: {{ $user->deactivated_reason }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize 
                                    @if($user->role == 'pidum') bg-red-100 text-red-800 border border-red-200
                                    @elseif($user->role == 'kasipidum') bg-indigo-100 text-indigo-800 border border-indigo-200
                                    @elseif($user->role == 'jaksa') bg-emerald-100 text-emerald-800 border border-emerald-200
                                    @else bg-blue-100 text-blue-800 border border-blue-200 @endif
                                ">
                                    {{ $user->role === 'kasipidum' ? 'Kasi Pidum' : $user->role }}
                                </span>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if(($user->active_device_tokens_count ?? 0) > 0)
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200" title="{{ $user->active_device_tokens_count }} perangkat aktif terhubung">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Token Aktif ({{ $user->active_device_tokens_count }} HP)
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium bg-amber-50 text-amber-800 border border-amber-200" title="Pengguna belum pernah login di aplikasi Android SIPETA">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Belum Ada Token
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                {{ $user->created_at->format('d M Y') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                <div class="flex justify-end items-center space-x-2">
                                    <a href="{{ route('users.edit', $user->id) }}" class="text-amber-800 hover:text-amber-900 bg-amber-50 hover:bg-amber-100 border border-amber-200 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors">Edit</a>

                                    @if($user->id !== auth()->id())
                                        @if($user->isActive())
                                            <button type="button"
                                                onclick="openMutasiModal({{ $user->id }}, @js($user->name), {{ $user->active_perkaras_count ?? 0 }})"
                                                class="text-slate-700 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 border border-slate-300 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors">
                                                Nonaktifkan
                                            </button>
                                        @else
                                            <form action="{{ route('users.toggleStatus', $user->id) }}" method="POST" class="inline-block"
                                                onsubmit="return confirm('Aktifkan kembali akun {{ $user->name }}?');">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                    class="text-emerald-700 hover:text-emerald-900 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 px-2.5 py-1.5 rounded-lg text-xs font-semibold transition-colors">
                                                    Aktifkan
                                                </button>
                                            </form>
                                        @endif
                                    @endif

                                    <form action="{{ route('users.destroy', $user->id) }}" method="POST" class="inline-block" onsubmit="return confirm('Apakah Anda yakin ingin menghapus pengguna ini secara permanen?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-600 hover:text-red-900 bg-red-50 hover:bg-red-100 px-2.5 py-1.5 rounded-md transition-colors" {{ $user->id === auth()->id() ? 'disabled' : '' }}>
                                            Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-gray-500 text-sm">
                                Tidak ada data pengguna yang ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        @if($users->hasPages())
            <div class="bg-white px-4 py-3 border-t border-gray-200 sm:px-6">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>

<!-- Modal Nonaktifkan / Mutasi Pegawai -->
<div id="mutasiModal" onclick="if (event.target === this) closeMutasiModal()" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 backdrop-blur-xs p-4">
    <div class="bg-white rounded-2xl shadow-xl border border-gray-200 max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between">
            <h3 class="text-sm font-bold">Nonaktifkan Akun (Mutasi / Pensiun)</h3>
            <button type="button" onclick="closeMutasiModal()" class="text-slate-300 hover:text-white text-lg leading-none">&times;</button>
        </div>
        <form id="mutasiForm" method="POST" class="p-6 space-y-4">
            @csrf
            @method('PATCH')
            <p class="text-sm text-gray-700 leading-relaxed">
                Anda akan menonaktifkan akun <strong id="mutasiUserName" class="text-gray-900"></strong>.
                Akses login Web/HP dan notifikasi perangkat akan langsung diputus, namun riwayat perkara lama tetap aman.
            </p>

            <!-- Peringatan otomatis jika masih memegang perkara aktif -->
            <div id="mutasiPerkaraWarning" class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900 leading-relaxed">
                <strong>Perhatian:</strong> Pegawai ini masih terdaftar pada <strong id="mutasiPerkaraCount">0</strong> perkara aktif. Jangan lupa alihkan perkara tersebut ke Jaksa pengganti (P-16 baru) melalui menu <em>Edit Perkara</em>.
            </div>

            <div>
                <label for="deactivated_reason" class="block text-xs font-semibold text-gray-700 mb-1">
                    Keterangan / Alasan (Opsional)
                </label>
                <input type="text" name="deactivated_reason" id="deactivated_reason"
                    placeholder="Contoh: Mutasi ke Kejari Palembang"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-red-600 focus:ring-2 focus:ring-red-600/20 focus:outline-none">
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeMutasiModal()"
                    class="px-4 py-2 rounded-lg border border-gray-300 bg-white text-xs font-semibold text-gray-700 hover:bg-gray-50">
                    Batal
                </button>
                <button type="submit"
                    class="px-4 py-2 rounded-lg bg-rose-700 hover:bg-rose-800 text-xs font-semibold text-white shadow-xs">
                    Ya, Nonaktifkan Akun
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openMutasiModal(userId, userName, activePerkaraCount) {
        const modal = document.getElementById('mutasiModal');
        const reasonInput = document.getElementById('deactivated_reason');
        document.getElementById('mutasiForm').action = `/users/${userId}/toggle-status`;
        document.getElementById('mutasiUserName').textContent = userName;
        reasonInput.value = '';

        const warnBox = document.getElementById('mutasiPerkaraWarning');
        if (activePerkaraCount > 0) {
            document.getElementById('mutasiPerkaraCount').textContent = activePerkaraCount;
            warnBox.classList.remove('hidden');
        } else {
            warnBox.classList.add('hidden');
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        reasonInput.focus();
    }

    function closeMutasiModal() {
        const modal = document.getElementById('mutasiModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeMutasiModal();
        }
    });
</script>
@endsection
