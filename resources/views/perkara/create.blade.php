@extends('layouts.app')

@section('title', 'Tambah Perkara (PIDUM)')

@section('content')
<div class="space-y-6 max-w-3xl mx-auto">
    <div class="flex items-center space-x-3">
        <a href="{{ route('perkara.index') }}" class="text-gray-500 hover:text-gray-700">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="m15 18-6-6 6-6" />
            </svg>
        </a>
        <h3 class="text-xl font-semibold text-gray-900">Tambah Perkara Baru (PIDUM)</h3>
    </div>

    <div class="bg-white rounded-lg border border-gray-200 shadow-sm overflow-hidden p-6">
        <form action="{{ route('perkara.store') }}" method="POST" class="space-y-6">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <!-- Bidang dicatat otomatis di backend sbg PIDUM -->

                <div>
                    <label for="nomor_perkara" class="block text-sm font-medium text-gray-700 mb-1">
                        Nomor Perkara / SPDP <span class="text-rose-600 font-bold">*</span>
                    </label>
                    <input type="text" name="nomor_perkara" id="nomor_perkara" value="{{ old('nomor_perkara') }}" placeholder="Contoh: SPDP/12/X/2026/Reskrim" required class="flex h-10 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20 @error('nomor_perkara') border-red-500 @enderror">
                    @error('nomor_perkara')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="tanggal_spdp" class="block text-sm font-medium text-gray-700 mb-1">
                        Tanggal Diterima SPDP <span class="text-rose-600 font-bold">*</span>
                    </label>
                    <input type="date" name="tanggal_spdp" id="tanggal_spdp" value="{{ old('tanggal_spdp', date('Y-m-d')) }}" required class="flex h-10 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">
                    @error('tanggal_spdp')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="col-span-1 md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Daftar Tersangka <span class="text-rose-600 font-bold">*</span>
                    </label>

                    <div id="tersangka-container" class="space-y-2">
                        @if(old('tersangkas'))
                            @foreach(old('tersangkas') as $index => $tersangka)
                                <div class="tersangka-row flex gap-2 items-center">
                                    <input type="text" name="tersangkas[{{ $index }}][nama]" value="{{ is_array($tersangka) ? ($tersangka['nama'] ?? '') : $tersangka }}" placeholder="Nama tersangka" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">
                                    <button type="button" onclick="removeTersangkaRow(this)" title="Hapus tersangka" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            @endforeach
                        @else
                            <div class="tersangka-row flex gap-2 items-center">
                                <input type="text" name="tersangkas[0][nama]" value="" placeholder="Nama tersangka" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">
                                <button type="button" onclick="removeTersangkaRow(this)" title="Hapus tersangka" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                </button>
                            </div>
                        @endif
                    </div>

                    <button type="button" onclick="addTersangkaRow()" class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                        Tambah Tersangka
                    </button>
                    @error('tersangkas')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="col-span-1 md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-1">
                        Daftar Penyidik / Instansi Asal <span class="text-rose-600 font-bold">*</span>
                    </label>

                    <div id="penyidik-container" class="space-y-2">
                        @if(old('penyidiks'))
                            @foreach(old('penyidiks') as $pIndex => $pItem)
                                <div class="penyidik-row flex gap-2 items-center">
                                    <input type="text" name="penyidiks[{{ $pIndex }}][nama]" value="{{ is_array($pItem) ? ($pItem['nama'] ?? '') : $pItem }}" placeholder="Contoh: IPTU Bambang Wijaya / Polres OKU" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">
                                    <button type="button" onclick="removePenyidikRow(this)" title="Hapus penyidik" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                    </button>
                                </div>
                            @endforeach
                        @else
                            <div class="penyidik-row flex gap-2 items-center">
                                <input type="text" name="penyidiks[0][nama]" value="{{ old('penyidik') }}" placeholder="Contoh: IPTU Bambang Wijaya / Polres OKU" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">
                                <button type="button" onclick="removePenyidikRow(this)" title="Hapus penyidik" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                </button>
                            </div>
                        @endif
                    </div>

                    <button type="button" onclick="addPenyidikRow()" class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 transition-colors">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                        Tambah Penyidik
                    </button>
                    @error('penyidiks')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

                <div class="col-span-1 md:col-span-2">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1 mb-1.5">
                        <label class="block text-sm font-medium text-gray-700">
                            Jaksa Penuntut Umum <span class="text-xs font-normal text-slate-500">(Opsional / P-16)</span>
                        </label>
                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200/80 px-2 py-0.5 rounded-full">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                            Bisa dikosongkan jika Surat P-16 belum terbit
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mb-2">
                        Pilih satu atau lebih Jaksa Peneliti jika sudah ditunjuk. Jika Surat P-16 belum turun dari pimpinan, Anda dapat melewatinya dan menugaskannya nanti melalui menu <strong>Edit Perkara</strong>.
                    </p>
                    
                    <!-- Fitur Search Jaksa -->
                    <div class="relative mb-2">
                        <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                            <svg aria-hidden="true" class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>
                        <input type="text" id="searchJaksaInput" onkeyup="filterJaksa()" placeholder="Cari nama jaksa..." class="bg-slate-50 border border-gray-300 text-gray-900 text-sm rounded-lg focus:ring-red-600 focus:border-red-600 block w-full pl-9 p-2">
                    </div>

                    <div id="jaksaListContainer" class="max-h-48 overflow-y-auto p-2 border border-gray-200 rounded-lg bg-white divide-y divide-gray-100">
                        @foreach($jaksas as $j)
                            <div class="flex items-center p-2 rounded-md hover:bg-slate-50 transition-colors jaksa-item">
                                <input id="jaksa_{{ $j->id }}" name="jaksas[]" type="checkbox" value="{{ $j->id }}" 
                                    {{ (is_array(old('jaksas')) && in_array($j->id, old('jaksas'))) ? 'checked' : '' }}
                                    class="h-4 w-4 rounded border-gray-300 text-red-700 focus:ring-red-600 cursor-pointer">
                                <label for="jaksa_{{ $j->id }}" class="ml-3 block text-sm font-medium text-gray-700 cursor-pointer flex-1 jaksa-name">
                                    {{ $j->name }}
                                </label>
                            </div>
                        @endforeach
                        
                        <!-- Pesan 'Tidak Ditemukan' -->
                        <div id="jaksaEmptyMessage" class="hidden text-sm text-gray-500 text-center py-3">
                            Jaksa tidak ditemukan, Harap menambah jaksa pada halaman <a href="{{ route('users.create') }}" class="text-rose-600 hover:text-rose-900 hover:underline"><strong>Manajemen Pengguna</strong></a>.
                        </div>
                    </div>
                    @error('jaksas')
                    <p class="mt-1 text-sm text-red-500">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            <div class="bg-amber-50 text-amber-900 text-sm p-4 rounded-lg border border-amber-200 mt-4">
                <strong>Catatan:</strong> Setelah disimpan, perkara akan otomatis masuk ke tahap <strong>Koordinasi Awal</strong> dengan status awal <em>Menunggu Koordinasi</em>. Perhitungan batas waktu Koordinasi Awal (3 hari) dan Menunggu Berkas Tahap I (30 hari) dihitung sejak Tanggal Diterima SPDP.
            </div>

            <div class="flex justify-end pt-4 border-t border-gray-200 space-x-3">
                <a href="{{ route('perkara.index') }}" class="inline-flex h-9 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-2xs hover:bg-gray-50 transition-colors">
                    Batal
                </a>
                <button type="submit" class="inline-flex h-9 items-center justify-center rounded-lg bg-gradient-to-r from-[#881337] via-[#991b1b] to-[#7f1d1d] hover:from-[#700d1a] hover:via-[#881337] hover:to-[#5c0b15] px-4 py-2 text-sm font-semibold text-white shadow-2xs transition">
                    Simpan Perkara
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    let tersangkaRowIndex = document.querySelectorAll('.tersangka-row').length;

    function addTersangkaRow() {
        const container = document.getElementById('tersangka-container');
        const html = '<div class="tersangka-row flex gap-2 items-center">' +
            '<input type="text" name="tersangkas[' + tersangkaRowIndex + '][nama]" value="" placeholder="Nama tersangka" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">' +
            '<button type="button" onclick="removeTersangkaRow(this)" title="Hapus tersangka" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">' +
            '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>' +
            '</button></div>';
        container.insertAdjacentHTML('beforeend', html);
        tersangkaRowIndex++;
        container.lastElementChild.querySelector('input').focus();
    }

    function removeTersangkaRow(btn) {
        const container = document.getElementById('tersangka-container');
        if (container.querySelectorAll('.tersangka-row').length > 1) {
            btn.closest('.tersangka-row').remove();
        } else {
            alert('Minimal harus ada satu tersangka.');
        }
    }

    // Aliases for compatibility
    function addRow() { addTersangkaRow(); }
    function removeRow(btn) { removeTersangkaRow(btn); }

    let penyidikRowIndex = document.querySelectorAll('.penyidik-row').length;

    function addPenyidikRow() {
        const container = document.getElementById('penyidik-container');
        const html = '<div class="penyidik-row flex gap-2 items-center">' +
            '<input type="text" name="penyidiks[' + penyidikRowIndex + '][nama]" value="" placeholder="Contoh: IPTU Bambang Wijaya / Polres OKU" required class="flex h-10 flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus-visible:outline-none focus:border-red-600 focus-visible:ring-2 focus-visible:ring-red-600/20">' +
            '<button type="button" onclick="removePenyidikRow(this)" title="Hapus penyidik" class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 text-slate-400 hover:text-rose-600 hover:border-rose-200 hover:bg-rose-50 flex items-center justify-center transition-colors">' +
            '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 6 6 18M6 6l12 12"/></svg>' +
            '</button></div>';
        container.insertAdjacentHTML('beforeend', html);
        penyidikRowIndex++;
        container.lastElementChild.querySelector('input').focus();
    }

    function removePenyidikRow(btn) {
        const container = document.getElementById('penyidik-container');
        if (container.querySelectorAll('.penyidik-row').length > 1) {
            btn.closest('.penyidik-row').remove();
        } else {
            alert('Minimal harus ada satu penyidik.');
        }
    }

    function filterJaksa() {
        const input = document.getElementById('searchJaksaInput');
        const filter = input.value.toLowerCase();
        const container = document.getElementById('jaksaListContainer');
        const items = container.getElementsByClassName('jaksa-item');
        const emptyMessage = document.getElementById('jaksaEmptyMessage');
        let visibleCount = 0;

        for (let i = 0; i < items.length; i++) {
            const label = items[i].querySelector('.jaksa-name');
            const txtValue = label.textContent || label.innerText;
            if (txtValue.toLowerCase().indexOf(filter) > -1) {
                items[i].classList.remove('hidden');
                items[i].style.display = "";
                visibleCount++;
            } else {
                items[i].style.display = "none";
            }
        }

        if (visibleCount === 0) {
            emptyMessage.classList.remove('hidden');
        } else {
            emptyMessage.classList.add('hidden');
        }
    }
</script>
@endsection