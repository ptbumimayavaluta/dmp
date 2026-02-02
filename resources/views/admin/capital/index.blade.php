@extends('layouts.app')

@section('content')
<div class="max-w-7xl mx-auto">
    
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-primary flex items-center gap-2">
                <svg class="w-8 h-8 text-secondary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Set Modal Awal Harian
            </h1>
            <p class="text-gray-500 text-sm">Input Saldo Kas Rupiah & Stok Awal Valas untuk memulai hari.</p>
        </div>
    </div>

    {{-- FILTER UNTUK MEMILIH TANGGAL & CABANG YANG AKAN DI-SET --}}
    <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-200 mb-6">
        <form action="{{ route('admin.capital.index') }}" method="GET" class="flex flex-col md:flex-row gap-4 items-end">
            <div class="w-full md:w-auto">
                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase">Pilih Tanggal</label>
                <input type="date" name="date" value="{{ $selectedDate }}" class="border-gray-300 rounded-lg text-sm w-full md:w-40" onchange="this.form.submit()">
            </div>
            <div class="w-full md:w-auto">
                <label class="block text-xs font-bold text-gray-500 mb-1 uppercase">Pilih Cabang</label>
                <select name="branch_id" class="border-gray-300 rounded-lg text-sm w-full md:w-64" onchange="this.form.submit()">
                    <option value="" disabled {{ !$selectedBranch ? 'selected' : '' }}>-- Pilih Cabang Dulu --</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch->id }}" {{ $selectedBranch == $branch->id ? 'selected' : '' }}>
                            {{ $branch->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="pb-2 text-xs text-gray-400 italic">
                *Pilih cabang untuk mulai mengisi data.
            </div>
        </form>
    </div>

    @if($selectedBranch)
    <form action="{{ route('admin.capital.store') }}" method="POST">
        @csrf
        <input type="hidden" name="date" value="{{ $selectedDate }}">
        <input type="hidden" name="branch_id" value="{{ $selectedBranch }}">

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            
            {{-- BAGIAN 1: MODAL RUPIAH --}}
            <div class="lg:col-span-1">
                <div class="bg-white rounded-xl shadow-lg border-t-4 border-secondary p-6 sticky top-6">
                    <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        1. Modal Rupiah (IDR)
                    </h3>
                    <div class="mb-4">
                        <label class="block text-sm font-bold text-gray-600 mb-1">Saldo Awal Brankas</label>
                        <div class="relative">
                            <span class="absolute left-3 top-2.5 text-gray-500 font-bold">Rp</span>
                            <input type="number" name="amount_idr" 
                                   value="{{ $existingCapital ? $existingCapital->amount : 0 }}" 
                                   class="w-full border-gray-300 rounded-lg pl-10 p-2.5 font-mono font-bold text-lg text-gray-800 focus:ring-secondary focus:border-secondary" 
                                   placeholder="0">
                        </div>
                        <p class="text-xs text-gray-400 mt-1">Masukkan jumlah uang tunai IDR fisik yang ada di brankas pagi ini.</p>
                    </div>
                    
                    <div class="border-t pt-4 mt-4">
                        <button type="submit" class="w-full bg-primary text-white font-bold py-3 rounded-lg hover:bg-blue-900 transition shadow-lg transform hover:-translate-y-1 flex justify-center items-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                            SIMPAN SEMUA DATA
                        </button>
                    </div>
                </div>
            </div>

            {{-- BAGIAN 2: STOK VALAS --}}
            <div class="lg:col-span-2">
                <div class="bg-white rounded-xl shadow border border-gray-200 overflow-hidden">
                    <div class="bg-gray-100 px-6 py-4 border-b">
                        <h3 class="font-bold text-gray-700 flex items-center gap-2">
                            <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                            2. Stok Awal Valas (Fisik)
                        </h3>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left">
                            <thead class="bg-primary text-white text-xs uppercase">
                                <tr>
                                    <th class="p-3 w-20 text-center">Mata Uang</th>
                                    <th class="p-3 w-40 text-center">Qty (Lembar)</th>
                                    <th class="p-3 w-40 text-center">Rate Modal</th>
                                    <th class="p-3 text-right">Total Valuasi (IDR)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($currencies as $curr)
                                    @php
                                        // Ambil data lama jika ada
                                        $stockData = $existingStocks->get($curr->code);
                                        $qty = $stockData ? $stockData->amount : 0;
                                        $rate = $stockData ? $stockData->average_rate : 0;
                                    @endphp
                                <tr class="hover:bg-blue-50/20 transition">
                                    <td class="p-3 text-center font-bold bg-gray-50 text-gray-800 border-r">
                                        {{ $curr->code }}
                                    </td>
                                    <td class="p-3">
                                        <input type="number" step="0.01" 
                                               name="stocks[{{ $curr->code }}][qty]" 
                                               value="{{ $qty }}" 
                                               class="w-full text-center border-gray-300 rounded focus:ring-secondary focus:border-secondary font-mono input-qty"
                                               data-code="{{ $curr->code }}">
                                    </td>
                                    <td class="p-3">
                                        <input type="number" step="0.01" 
                                               name="stocks[{{ $curr->code }}][rate]" 
                                               value="{{ $rate }}" 
                                               class="w-full text-center border-gray-300 rounded focus:ring-secondary focus:border-secondary font-mono input-rate"
                                               data-code="{{ $curr->code }}">
                                    </td>
                                    <td class="p-3 text-right font-bold text-gray-600 font-mono total-row" id="total-{{ $curr->code }}">
                                        Rp {{ number_format($qty * $rate, 0, ',', '.') }}
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </form>
    
    {{-- Script Hitung Otomatis (Total Valuasi) --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const inputs = document.querySelectorAll('.input-qty, .input-rate');
            
            inputs.forEach(input => {
                input.addEventListener('input', function() {
                    const code = this.dataset.code;
                    const qtyInput = document.querySelector(`input[name="stocks[${code}][qty]"]`);
                    const rateInput = document.querySelector(`input[name="stocks[${code}][rate]"]`);
                    const totalEl = document.getElementById(`total-${code}`);
                    
                    const qty = parseFloat(qtyInput.value) || 0;
                    const rate = parseFloat(rateInput.value) || 0;
                    const total = qty * rate;
                    
                    // Format Rupiah
                    totalEl.innerText = 'Rp ' + new Intl.NumberFormat('id-ID').format(total);
                });
            });
        });
    </script>

    @else
        {{-- Tampilan Kosong Jika Belum Pilih Cabang --}}
        <div class="text-center py-20 bg-white rounded-xl border border-dashed border-gray-300">
            <svg class="w-16 h-16 text-gray-300 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"></path></svg>
            <h3 class="text-lg font-bold text-gray-500">Silakan Pilih Cabang Terlebih Dahulu</h3>
            <p class="text-gray-400">Pilih cabang di atas untuk mulai menginput modal & stok awal.</p>
        </div>
    @endif

</div>
@endsection