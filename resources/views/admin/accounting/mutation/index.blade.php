@extends('layouts.app')

@section('content')
<div class="max-w-4xl mx-auto">
    
    {{-- Header Halaman --}}
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800 flex items-center gap-2">
                {{-- Ikon Biru --}}
                <svg class="w-8 h-8 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
                Mutasi Internal (Kas & Bank)
            </h1>
            <p class="text-gray-500 text-sm mt-1">Catat pemindahan dana antar akun sendiri (Restocking Kas / Setor ke Bank).</p>
        </div>
    </div>

    {{-- Alert Sukses --}}
    @if(session('success'))
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow-sm flex items-start gap-3" role="alert">
        <svg class="w-5 h-5 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
        <div>
            <p class="font-bold">Berhasil!</p>
            <p>{{ session('success') }}</p>
        </div>
    </div>
    @endif

    {{-- Card Form --}}
    <div class="bg-white rounded-xl shadow-lg border border-gray-200 overflow-hidden">
        {{-- Header Form Biru --}}
        <div class="bg-primary px-6 py-4 border-b border-white/10">
            <h3 class="font-bold text-white flex items-center gap-2 text-lg">
                <svg class="w-5 h-5 text-white/80" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                Formulir Perpindahan Dana
            </h3>
        </div>
        
        <form action="{{ route('internal-mutation.store') }}" method="POST" class="p-8">
            @csrf
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                
                {{-- Tanggal --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Tanggal Transaksi</label>
                    <input type="date" name="date" value="{{ date('Y-m-d') }}" class="w-full border-gray-300 rounded-lg focus:ring-primary focus:border-primary p-2.5 text-sm" required>
                </div>

                {{-- Jenis Mutasi --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Jenis Transaksi</label>
                    <select name="type" class="w-full border-gray-300 rounded-lg focus:ring-primary focus:border-primary p-2.5 text-sm font-bold text-gray-700" required>
                        <option value="bank_to_cash">Tarik Tunai Bank (Bank -> Kas Fisik)</option>
                        <option value="cash_to_bank">Setor Tunai (Kas Fisik -> Bank)</option>
                    </select>
                    <p class="text-[10px] text-gray-400 mt-1 italic">*Pilih "Tarik Tunai" jika mengambil uang Bank untuk isi Laci.</p>
                </div>

                {{-- Cabang --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Cabang (Kas Fisik)</label>
                    <select name="branch_id" class="w-full border-gray-300 rounded-lg focus:ring-primary focus:border-primary p-2.5 text-sm" required>
                        @foreach($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Akun Bank --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Akun Bank</label>
                    <select name="bank_account_id" class="w-full border-gray-300 rounded-lg focus:ring-primary focus:border-primary p-2.5 text-sm" required>
                        @foreach($banks as $bank)
                            <option value="{{ $bank->id }}">{{ $bank->code }} - {{ $bank->name }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Nominal --}}
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Nominal (IDR)</label>
                    <div class="relative">
                        <span class="absolute left-3 top-3 text-gray-500 font-bold">Rp</span>
                        <input type="number" name="amount" class="w-full pl-10 py-3 border-gray-300 rounded-lg focus:ring-primary focus:border-primary font-mono text-xl font-bold text-gray-800" placeholder="0" min="1" required>
                    </div>
                </div>

                {{-- Keterangan --}}
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-2">Keterangan (Opsional)</label>
                    <textarea name="description" rows="2" class="w-full border-gray-300 rounded-lg focus:ring-primary focus:border-primary p-2.5 text-sm" placeholder="Contoh: Pengisian kas untuk operasional hari ini..."></textarea>
                </div>

            </div>

            <div class="flex justify-end pt-6 border-t border-gray-100">
                {{-- TOMBOL SIMPAN BIRU --}}
                <button type="submit" class="bg-primary hover:opacity-90 text-white font-bold py-3 px-8 rounded-lg shadow-lg transition transform active:scale-95 flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                    Simpan Transaksi
                </button>
            </div>

        </form>
    </div>
</div>
@endsection