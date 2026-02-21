@extends('layouts.app')

@section('content')

{{-- CSS SAKTI: HILANGKAN SIDEBAR & BIKIN FULLSCREEN --}}
    <style>
        aside, .sidebar { display: none !important; }
        main, .main-content, #main-content, .flex-1, .w-full { 
            margin-left: 0 !important; 
            padding-left: 2rem !important; 
            padding-right: 2rem !important;
            max-width: 100% !important;
            width: 100% !important;
        }
    </style>

    {{-- ================================================================= --}}
    {{-- BAGIAN 1: MODAL & NOTIFIKASI --}}
    {{-- ================================================================= --}}

    {{-- DTTOT BLOCK --}}
    @if(session('dttot_block'))
    <div class="fixed inset-0 z-[999] bg-red-900/90 backdrop-blur-sm flex items-center justify-center p-4 animate-pulse">
        <div class="bg-white rounded-2xl shadow-2xl max-w-lg w-full overflow-hidden border-t-8 border-red-600 text-center p-8">
            <div class="mx-auto flex items-center justify-center h-20 w-20 rounded-full bg-red-100 mb-6">
                <svg class="h-12 w-12 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
            </div>
            <h1 class="text-2xl font-black text-red-600 uppercase tracking-widest mb-2">TRANSAKSI DITOLAK!</h1>
            <p class="text-gray-600 text-sm mb-4">Nasabah terdaftar dalam Database Teroris (DTTOT).</p>
            <h2 class="text-xl font-bold text-gray-800 uppercase mb-8 bg-red-50 p-3 rounded-lg border border-red-100">{{ session('dttot_block')['name'] }}</h2>
            <button onclick="window.location.reload()" class="block w-full bg-gray-900 hover:bg-black text-white font-bold py-3.5 rounded-lg text-sm transition shadow-lg">KEMBALI KE FORM</button>
        </div>
    </div>
    @endif

    {{-- SUCCESS POPUP --}}
    @if(session('success'))
    <div class="fixed inset-0 z-[50] bg-black/50 backdrop-blur-sm flex items-center justify-center p-4" id="successPopup">
        <div class="bg-white rounded-2xl shadow-2xl max-w-sm w-full p-8 text-center transform transition-all border-t-8 border-green-500">
            <div class="w-16 h-16 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg class="w-8 h-8 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            </div>
            <h2 class="text-xl font-bold text-gray-800 mb-2">Berhasil Dikirim!</h2>
            <p class="text-sm text-gray-500 mb-8">{{ session('success') }}</p>
            
            <button onclick="document.getElementById('successPopup').remove()" class="w-full bg-primary text-white font-bold py-3.5 rounded-lg hover:opacity-90 transition shadow-lg text-sm uppercase tracking-wide flex items-center justify-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                Input Nasabah Baru
            </button>
        </div>
    </div>
    @endif

    {{-- ================================================================= --}}
    {{-- BAGIAN 2: HEADER MODERN --}}
    {{-- ================================================================= --}}
    <div class="flex flex-col md:flex-row justify-between items-center bg-primary text-white p-4 rounded-xl shadow-md mb-6 no-print">
        
        {{-- Kiri: Logo & Nama PT --}}
        <div class="flex items-center gap-3 mb-4 md:mb-0 w-full md:w-auto justify-center md:justify-start border-b md:border-b-0 border-white/20 pb-4 md:pb-0">
            <div class="w-8 h-8 bg-white/20 backdrop-blur-sm text-white rounded-lg flex items-center justify-center font-bold text-xs border border-white/30">
                MC
            </div>
            <span class="font-bold tracking-widest text-sm uppercase text-white">PT. Dinar Mitra Pratama</span>
        </div>

        {{-- Kanan: Tombol Sistem --}}
        <div class="flex flex-wrap justify-center items-center gap-2 w-full md:w-auto">
            {{-- Tombol Ganti Cabang --}}
            <a href="{{ route('cashier.dashboard') }}" class="flex items-center gap-1.5 bg-white/10 hover:bg-white/20 px-3 py-2 rounded-lg text-xs font-bold transition border border-white/10" title="Kembali / Ganti Lokasi Kantor">
                <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"></path></svg>
                <span class="hidden sm:inline">Lokasi:</span> {{ session('branch_name') ?? 'PUSAT' }}
            </a>
            
            {{-- Tombol Ubah Password --}}
            <a href="{{ route('settings.index') }}" class="flex items-center gap-1.5 bg-white/10 hover:bg-white/20 px-3 py-2 rounded-lg text-xs font-bold transition border border-white/10" title="Ubah Password Akun">
                <svg class="w-4 h-4 text-yellow-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"></path></svg>
                <span class="hidden sm:inline">Password</span>
            </a>

            {{-- Tombol Logout --}}
            <form action="{{ route('logout') }}" method="POST" class="m-0">
                @csrf
                <button type="submit" class="flex items-center gap-1.5 bg-white text-primary hover:bg-gray-100 px-3 py-2 rounded-lg text-xs font-bold transition shadow-sm" title="Keluar Aplikasi">
                    <svg class="w-4 h-4 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    Logout
                </button>
            </form>
        </div>
    </div>

    {{-- ================================================================= --}}
    {{-- BAGIAN 2B: HEADER FORM & TANGGAL (FOKUS UTAMA CS) --}}
    {{-- ================================================================= --}}
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-3 md:gap-4 mb-6 bg-white p-4 md:p-6 rounded-2xl shadow-sm border border-gray-100 no-print">
        
        {{-- Sisi Kiri: Judul Form --}}
        <div class="flex items-center gap-3 w-full md:w-auto border-b md:border-none border-gray-100 pb-3 md:pb-0">
            {{-- Ikon mengecil di HP (w-10), normal di PC (md:w-12) --}}
            <div class="w-10 h-10 md:w-12 md:h-12 shrink-0 bg-primary/10 rounded-xl flex items-center justify-center text-primary shadow-inner">
                <svg class="w-5 h-5 md:w-6 md:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
            </div>
            <div>
                {{-- Teks mengecil di HP (text-lg), normal di PC (md:text-xl) --}}
                <h2 class="font-black text-lg md:text-xl text-gray-800 tracking-tight leading-tight">Formulir Input</h2>
                <p class="text-[10px] md:text-xs text-gray-500 mt-0.5">Petugas: <span class="font-bold text-primary uppercase">{{ Auth::user()->name }}</span></p>
            </div>
        </div>

        {{-- Sisi Kanan: Input Tanggal (Tetap mencolok tapi berjejer rapi ke samping di HP) --}}
        <div class="w-full md:w-auto bg-yellow-50 border-2 border-yellow-300 p-2 md:p-3 rounded-xl flex flex-row items-center justify-between md:justify-start gap-2 md:gap-3 shadow-sm">
            <label class="text-[10px] md:text-xs font-black text-yellow-800 uppercase tracking-wider flex items-center gap-1 md:gap-1.5 shrink-0">
                <svg class="w-4 h-4 animate-pulse text-yellow-600 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                <span class="sm:hidden">Tanggal:</span>
                <span class="hidden sm:inline">Tgl Transaksi:</span>
            </label>
            {{-- Lebar kotak input dilimit di HP (w-[130px]) agar tidak bertumpuk --}}
            <input type="date" value="{{ date('Y-m-d') }}" onchange="document.getElementById('hiddenDate').value = this.value" class="w-[130px] sm:w-48 border-2 border-yellow-400 rounded-lg p-1.5 md:p-2 text-xs md:text-sm font-black text-gray-900 bg-white shadow-inner focus:ring-yellow-500 focus:border-yellow-500 transition cursor-pointer" title="Pastikan tanggal sesuai dengan nota">
        </div>

    </div>

    @if ($errors->any())
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 rounded-lg mb-6 shadow-sm" role="alert">
            <strong class="font-bold text-sm flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Terdapat Kesalahan Pengisian:
            </strong>
            <ul class="mt-2 list-disc list-inside text-xs space-y-1">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    {{-- ================================================================= --}}
    {{-- FORMULIR UTAMA --}}
    {{-- ================================================================= --}}
    <form action="{{ route('cs.transaction.store') }}" method="POST" id="transactionForm" class="no-print">
        @csrf
        <input type="hidden" name="transaction_date" id="hiddenDate" value="{{ date('Y-m-d') }}">
        
        {{-- CARD 1: DATA NASABAH (MODERN GRID) --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 mb-6 overflow-hidden" x-data="customerAutocomplete()">
            
            {{-- Header Step 1 --}}
            <div class="bg-gradient-to-r from-gray-50 to-white px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="bg-primary text-white text-xs font-black px-2.5 py-1 rounded-md shadow-sm">1</div>
                <h3 class="font-bold text-gray-800 text-base tracking-wide">Data Nasabah</h3>
            </div>

            <div class="p-6 space-y-8">
                
                {{-- SECTION A: TIPE NASABAH --}}
                <div class="pb-6 border-b border-gray-100">
                    <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Pilih Tipe Nasabah <span class="text-red-500">*</span></label>
                    
                    {{-- PERBAIKAN: Gunakan grid-cols-2 agar di HP otomatis membagi 2 rata, md:flex untuk PC --}}
                    <div class="grid grid-cols-2 md:flex p-1 bg-gray-100 rounded-lg w-full md:w-fit gap-1">
                        <label class="cursor-pointer w-full md:w-auto text-center">
                            <input type="radio" name="customer_type" value="INDIVIDUAL" x-model="custType" class="peer sr-only">
                            {{-- PERBAIKAN: peer-checked:bg-primary peer-checked:text-white --}}
                            <div class="px-2 md:px-6 py-2.5 md:py-2 rounded-md text-[10px] md:text-xs font-bold text-gray-500 peer-checked:bg-primary peer-checked:text-white peer-checked:shadow-md transition">PERORANGAN</div>
                        </label>
                        <label class="cursor-pointer w-full md:w-auto text-center">
                            <input type="radio" name="customer_type" value="CORPORATE" x-model="custType" class="peer sr-only">
                            {{-- PERBAIKAN: peer-checked:bg-primary peer-checked:text-white --}}
                            <div class="px-2 md:px-6 py-2.5 md:py-2 rounded-md text-[10px] md:text-xs font-bold text-gray-500 peer-checked:bg-primary peer-checked:text-white peer-checked:shadow-md transition">KORPORASI (PT/CV)</div>
                        </label>
                    </div>
                    <p class="text-[10px] text-gray-400 mt-2 italic">*Nomor Nota akan di-generate otomatis oleh sistem saat data dikirim.</p>
                </div>

                {{-- SECTION B: IDENTITAS UTAMA (GRID) --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    {{-- Nama dengan Autocomplete --}}
                    <div class="relative">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">
                            <span x-text="custType == 'INDIVIDUAL' ? 'Nama Lengkap (Sesuai ID)' : 'Nama Perusahaan'"></span> <span class="text-red-500">*</span>
                        </label>
                        <input type="text" name="customer_name" x-model="search" @input.debounce.300ms="fetchCustomers()" @click.away="open = false" autocomplete="off" class="w-full bg-gray-50 border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary focus:bg-white p-2.5 transition" placeholder="Ketik nama untuk cari data lama..." required>
                        
                        {{-- Dropdown Autocomplete Cantik --}}
                        <div x-show="open && filteredList.length > 0" class="absolute z-50 bg-white w-full border border-gray-200 rounded-xl shadow-2xl mt-2 max-h-56 overflow-y-auto" style="display: none;">
                            <div class="p-2 text-[10px] font-bold text-gray-400 bg-gray-50 border-b uppercase">Hasil Pencarian Nasabah</div>
                            <ul>
                                <template x-for="cust in filteredList" :key="cust.customer_identity_no">
                                    <li @click="selectCustomer(cust)" class="p-3 hover:bg-primary/5 cursor-pointer border-b border-gray-50 last:border-0 transition group">
                                        <div class="font-bold text-gray-800 text-sm uppercase group-hover:text-primary" x-text="cust.customer_name"></div>
                                        <div class="flex items-center gap-2 mt-1">
                                            <span class="text-[10px] bg-gray-100 text-gray-600 px-2 py-0.5 rounded font-mono" x-text="cust.customer_identity_no"></span>
                                            <span x-show="cust.customer_type == 'CORPORATE'" class="text-[9px] bg-blue-100 text-blue-700 px-2 py-0.5 rounded font-bold">KORPORASI</span>
                                        </div>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    {{-- Identitas (SUDAH DIPERBAIKI: TANPA TEMPLATE) --}}
                    <div>
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Nomor Identitas <span class="text-red-500">*</span></label>
                        <div class="flex gap-2">
                            {{-- Dropdown Perorangan --}}
                            <select x-show="custType == 'INDIVIDUAL'" x-bind:disabled="custType == 'CORPORATE'" name="customer_id_type" x-model="formData.type" class="w-1/3 bg-gray-50 border border-gray-200 text-gray-800 text-sm font-bold rounded-lg focus:ring-primary focus:border-primary focus:bg-white p-2.5 transition cursor-pointer">
                                <option value="KTP">KTP</option>
                                <option value="PASPOR">PASPOR</option>
                                <option value="SIM">SIM</option>
                                <option value="KITAS">KITAS</option>
                                <option value="Lainnya">Lainnya</option>
                            </select>

                            {{-- Dropdown Korporasi --}}
                            <select x-show="custType == 'CORPORATE'" x-bind:disabled="custType == 'INDIVIDUAL'" style="display: none;" name="customer_id_type" x-model="formData.type" class="w-1/3 bg-gray-50 border border-gray-200 text-gray-800 text-sm font-bold rounded-lg focus:ring-primary focus:border-primary focus:bg-white p-2.5 transition cursor-pointer">
                                <option value="KPmIU">KPmIU</option>
                                <option value="NIB">NIB</option>
                                <option value="NPWP">NPWP</option>
                                <option value="SK">SK MENKUMHAM</option>
                            </select>

                            <input type="text" name="customer_identity_no" x-model="formData.identity" class="w-2/3 bg-gray-50 border border-gray-200 text-gray-800 text-sm font-bold font-mono uppercase rounded-lg focus:ring-primary focus:border-primary focus:bg-white p-2.5 transition" placeholder="NO. IDENTITAS" required>
                        </div>
                    </div>
                </div>

                {{-- SECTION C: DETAIL PERSONAL & ALAMAT --}}
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 bg-gray-50/50 p-4 rounded-xl border border-gray-100">
                    
                    {{-- Gender --}}
                    <div x-show="custType == 'INDIVIDUAL'">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Jenis Kelamin <span class="text-red-500">*</span></label>
                        <div class="flex gap-4 p-2.5 bg-white border border-gray-200 rounded-lg">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="customer_gender" value="L" x-model="formData.gender" class="w-4 h-4 text-primary focus:ring-primary">
                                <span class="text-xs font-bold text-gray-700">PRIA</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="customer_gender" value="P" x-model="formData.gender" class="w-4 h-4 text-primary focus:ring-primary">
                                <span class="text-xs font-bold text-gray-700">WANITA</span>
                            </label>
                        </div>
                    </div>

                    {{-- Tanggal Lahir --}}
                    <div :class="custType == 'CORPORATE' ? 'md:col-span-1' : ''">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2" x-text="custType == 'INDIVIDUAL' ? 'Tgl Lahir (DD-MM-YYYY)' : 'Tgl Berdiri (DD-MM-YYYY)'"></label>
                        <input type="text" name="customer_dob" x-model="formData.dob" inputmode="numeric" maxlength="10" placeholder="Contoh: 31-12-1997" oninput="autoFormatDateID(this)" class="w-full bg-white border border-gray-200 text-gray-700 text-sm rounded-lg focus:ring-primary focus:border-primary p-2.5 transition font-mono" title="Ketik: Tanggal-Bulan-Tahun">
                        <p class="text-[9px] text-gray-400 mt-1 italic hidden md:block">*Ketik angka saja, format otomatis</p>
                    </div>

                    {{-- Pekerjaan --}}
                    <div :class="custType == 'CORPORATE' ? 'md:col-span-2' : ''">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2" x-text="custType == 'INDIVIDUAL' ? 'Pekerjaan' : 'Bidang Usaha'"></label>
                        <input type="text" name="customer_job" x-model="formData.job" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary p-2.5 transition" placeholder="Pekerjaan" required>
                    </div>

                    {{-- Alamat --}}
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Alamat Domisili <span class="text-red-500">*</span></label>
                        <input type="text" name="customer_address" x-model="formData.address" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary p-2.5 transition" placeholder="Alamat Lengkap....." required>
                    </div>

                    {{-- Negara --}}
                    <div>
                        <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Negara Asal <span class="text-red-500">*</span></label>
                        <input type="text" name="customer_country" x-model="formData.country" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary p-2.5 transition" placeholder="Negara Asal" required>
                    </div>
                </div>

                {{-- SECTION D: APU-PPT --}}
                <div class="bg-yellow-50/50 border border-yellow-100 p-5 rounded-xl">
                    <h4 class="text-xs font-bold text-yellow-800 uppercase tracking-wider mb-4 flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Wajib Isi (Aturan APU-PPT)
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Sumber Dana <span class="text-red-500">*</span></label>
                            <select name="source_of_funds" x-model="formData.source" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold rounded-lg focus:ring-primary focus:border-primary p-2.5 transition cursor-pointer" required>
                                <option value="">-- Pilih Sumber --</option>
                                <option value="GAJI">GAJI / UPAH</option>
                                <option value="HASIL USAHA">HASIL USAHA</option>
                                <option value="WARISAN">WARISAN</option>
                                <option value="TABUNGAN">TABUNGAN</option>
                                <option value="JUAL ASET">PENJUALAN ASET</option>
                                <option value="LAINNYA">LAINNYA</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Tujuan Transaksi <span class="text-red-500">*</span></label>
                            <select name="transaction_purpose" x-model="formData.purpose" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold rounded-lg focus:ring-primary focus:border-primary p-2.5 transition cursor-pointer" required>
                                <option value="">-- Pilih Tujuan --</option>
                                <option value="LIVING COST">BIAYA HIDUP</option>
                                <option value="BISNIS">BISNIS</option>
                                <option value="WISATA">WISATA / TRAVEL</option>
                                <option value="PENDIDIKAN">PENDIDIKAN</option>
                                <option value="INVESTASI">INVESTASI</option>
                                <option value="LAINNYA">LAINNYA</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- SECTION E: PIC (KHUSUS KORPORASI) --}}
                <div x-show="custType == 'CORPORATE'" x-transition class="bg-blue-50/40 border border-blue-100 p-5 rounded-xl" style="display: none;">
                    <h4 class="text-xs font-bold text-blue-800 uppercase tracking-wider mb-4 flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                        Data Pengurus (Perwakilan)
                    </h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div>
                            <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Nama Pengurus <span class="text-red-500">*</span></label>
                            <input type="text" name="representative_name" x-model="formData.pic_name" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary p-2.5 transition" placeholder="NAMA SESUAI ID">
                        </div>
                        <div class="flex gap-2">
                            <div class="w-1/3">
                                <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Tipe ID</label>
                                <select name="representative_id_type" x-model="formData.pic_id_type" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold rounded-lg focus:ring-primary focus:border-primary p-2.5 transition cursor-pointer">
                                    <option value="KTP">KTP</option>
                                    <option value="PASPOR">PASPOR</option>
                                    <option value="SIM">SIM</option>
                                </select>
                            </div>
                            <div class="w-2/3">
                                <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">No. Identitas <span class="text-red-500">*</span></label>
                                <input type="text" name="representative_id_no" x-model="formData.pic_id_no" class="w-full bg-white border border-gray-200 text-gray-800 text-sm font-bold uppercase rounded-lg focus:ring-primary focus:border-primary p-2.5 transition" placeholder="NOMOR IDENTITAS PIC">
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        {{-- CARD 2: RINCIAN VALAS (STEP 2) --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-6">
            
            <div class="bg-gradient-to-r from-gray-50 to-white px-6 py-4 border-b border-gray-100 flex justify-between items-center">
                <div class="flex items-center gap-3">
                    <div class="bg-primary text-white text-xs font-black px-2.5 py-1 rounded-md shadow-sm">2</div>
                    <h3 class="font-bold text-gray-800 text-base tracking-wide">Rincian Transaksi Valas</h3>
                </div>
                <button type="button" onclick="addRow()" class="bg-primary/10 text-primary hover:bg-primary hover:text-white px-4 py-2 rounded-lg transition text-xs font-bold uppercase tracking-wider flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                    <span class="hidden md:inline">Tambah Baris Valas</span>
                </button>
            </div>
            
            {{-- TIPE TRANSAKSI (STYLING KUNING MENCOLOK & KOMPAK) --}}
            <div class="px-6 py-4 border-b border-gray-100 bg-white">
                <div class="w-full md:w-fit bg-yellow-50 border-2 border-yellow-300 p-2 md:p-3 rounded-xl flex flex-row items-center justify-between md:justify-start gap-3 shadow-sm">
                    
                    {{-- Label dengan Icon Peringatan Berdenyut --}}
                    <label class="text-[10px] md:text-xs font-black text-yellow-800 uppercase tracking-wider flex items-center gap-2 shrink-0">
                        <svg class="w-5 h-5 text-yellow-600 animate-pulse" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                        <span class="md:hidden">TIPE:</span>
                        <span class="hidden md:inline">TIPE TRANSAKSI:</span>
                    </label>

                    {{-- Dropdown Switch --}}
                    <div class="relative">
                        <select id="globalType" onchange="updateAllRowsType()" class="w-40 md:w-48 bg-white border-2 border-yellow-400 text-gray-900 font-black text-sm rounded-lg focus:ring-yellow-500 focus:border-yellow-500 p-2 pr-8 appearance-none cursor-pointer transition shadow-inner" required>
                            <option value="" selected disabled>-- PILIH TIPE --</option>
                            <option value="buy">🔴 BUY (BELI)</option>
                            <option value="sell">🟢 SELL (JUAL)</option>
                        </select>
                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-yellow-600">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 9l-7 7-7-7"></path></svg>
                        </div>
                    </div>

                </div>
                <p class="text-[10px] text-gray-400 italic mt-2 ml-1 hidden md:block">*Otomatis mengubah semua baris di bawah.</p>
            </div>

            <div class="w-full p-4 md:p-6">
                <table class="w-full text-sm text-left block md:table">
                    <thead class="text-[11px] text-gray-500 uppercase tracking-wider hidden md:table-header-group border-b-2 border-gray-100">
                        <tr>
                            <th class="pb-3 px-2 font-bold w-1/5">Currency</th>
                            <th class="pb-3 px-2 text-right font-bold w-1/4">Amount</th>
                            <th class="pb-3 px-2 text-right font-bold w-1/4">Rate</th>
                            <th class="pb-3 px-2 text-right font-bold w-1/4">Total IDR</th>
                            <th class="pb-3 px-2 text-center font-bold w-16">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tableBody" class="block md:table-row-group">
                        
                        {{-- BARIS INPUT PERTAMA --}}
                        <tr class="block md:table-row bg-white border border-gray-200 md:border-none rounded-xl md:rounded-none mb-4 md:mb-0 p-4 md:p-0 shadow-sm md:shadow-none group">
                            <input type="hidden" name="items[0][type]" class="item-type" value="">

                            <td class="block md:table-cell p-2 align-top">
                                <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Kode Valas</label>
                                <input list="currencyOptions" name="items[0][currency_code]" class="w-full bg-gray-50 border border-gray-200 rounded-lg font-bold text-gray-800 uppercase text-sm focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" placeholder="Currency" required>
                            </td>
                            <td class="block md:table-cell p-2 align-top">
                                <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Nominal (Amount)</label>
                                <input type="text" inputmode="numeric" name="items[0][amount_foreign]" placeholder="0" class="w-full bg-gray-50 border border-gray-200 rounded-lg text-right font-mono text-sm font-bold text-blue-600 focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" onkeyup="formatNumber(this)" required>
                            </td>
                            <td class="block md:table-cell p-2 align-top">
                                <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Rate (Harga)</label>
                                <input type="number" step="any" name="items[0][rate]" placeholder="0" class="w-full bg-gray-50 border border-gray-200 rounded-lg text-right font-mono text-sm font-bold focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" oninput="calculateRow(this)" required>
                            </td>
                            <td class="block md:table-cell p-2 align-top">
                                <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Total (IDR)</label>
                                <input type="text" readonly class="w-full bg-gray-100 border border-gray-200 rounded-lg text-right font-bold text-gray-900 total-display text-sm px-3 py-2.5 font-mono outline-none" value="0">
                            </td>
                            <td class="block md:table-cell p-2 text-center align-top border-t md:border-none mt-2 md:mt-0 pt-3 md:pt-2">
                                <button type="button" onclick="removeRow(this)" class="hidden md:flex mx-auto bg-gray-50 border border-gray-200 text-red-400 p-2 rounded-lg hover:bg-red-50 hover:text-red-600 hover:border-red-200 transition h-10 w-10 items-center justify-center">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                </button>
                                <button type="button" onclick="removeRow(this)" class="md:hidden w-full bg-red-50 text-red-600 font-bold py-2.5 rounded-lg text-xs flex items-center justify-center gap-2 border border-red-100">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                    Hapus Baris Ini
                                </button>
                            </td>
                        </tr>
                    </tbody>
                    
                    {{-- TOTAL KESELURUHAN --}}
                    <tfoot class="block md:table-footer-group border-t-2 border-gray-100">
                        <tr class="block md:table-row">
                            <td colspan="3" class="hidden md:table-cell p-4 text-right font-bold text-gray-500 uppercase text-xs tracking-wider">Total (IDR)</td>
                            <td class="block md:table-cell p-4 bg-primary/5 rounded-xl md:rounded-none flex justify-between md:block items-center">
                                <span class="md:hidden font-bold text-gray-600 uppercase text-xs text-left">Total Keseluruhan</span>
                                <span id="grandTotal" class="text-xl md:text-2xl font-black text-primary font-mono md:text-right block">Rp 0</span>
                            </td>
                            <td class="hidden md:table-cell"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- CARD 3: METODE PEMBAYARAN (STEP 3) --}}
        <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-8" x-data="{ method: 'CASH' }">
            <div class="bg-gradient-to-r from-gray-50 to-white px-6 py-4 border-b border-gray-100 flex items-center gap-3">
                <div class="bg-primary text-white text-xs font-black px-2.5 py-1 rounded-md shadow-sm">3</div>
                <h3 class="font-bold text-gray-800 text-base tracking-wide">Penyelesaian Pembayaran</h3>
            </div>

            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-8">
                <div>
                    <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-3">Metode Penerimaan Dana <span class="text-red-500">*</span></label>
                    <div class="flex flex-col sm:flex-row gap-4">
                        <label class="cursor-pointer w-full relative">
                            <input type="radio" name="payment_method" value="CASH" class="peer opacity-0 absolute -z-10" x-model="method">
                            <div class="px-6 py-4 rounded-xl border-2 border-gray-200 text-gray-400 font-bold peer-checked:border-green-500 peer-checked:text-green-700 peer-checked:bg-green-50 peer-checked:shadow-sm transition flex flex-col items-center gap-2 justify-center h-full">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                                <span>TUNAI (KAS)</span>
                            </div>
                        </label>
                        <label class="cursor-pointer w-full relative">
                            <input type="radio" name="payment_method" value="TRANSFER" class="peer opacity-0 absolute -z-10" x-model="method">
                            <div class="px-6 py-4 rounded-xl border-2 border-gray-200 text-gray-400 font-bold peer-checked:border-blue-500 peer-checked:text-blue-700 peer-checked:bg-blue-50 peer-checked:shadow-sm transition flex flex-col items-center gap-2 justify-center h-full">
                                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"></path></svg>
                                <span>TRANSFER BANK</span>
                            </div>
                        </label>
                    </div>
                </div>

                {{-- Muncul Hanya Jika Transfer --}}
                <div x-show="method == 'TRANSFER'" style="display: none;" x-transition>
                    <label class="block text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-3">Pilih Rekening Tujuan <span class="text-red-500">*</span></label>
                    <select name="bank_account_id" class="w-full p-3.5 border-2 border-gray-200 bg-gray-50 rounded-xl font-bold text-gray-700 focus:bg-white focus:ring-blue-500 focus:border-blue-500 transition cursor-pointer">
                        <option value="">-- PILIH REKENING BANK --</option>
                        @foreach($bankAccounts as $bank)
                            <option value="{{ $bank->id }}">{{ $bank->name }} ({{ $bank->code }})</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-blue-500 mt-3 font-medium bg-blue-50 p-3 rounded-lg border border-blue-100 flex items-center gap-2">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        Pastikan nasabah mentransfer ke rekening perusahaan yang benar.
                    </p>
                </div>
            </div>
        </div>

        {{-- TOMBOL SUBMIT RAKSASA --}}
        <div class="mt-6 pb-4">
            {{-- Tambahkan id="submitBtn" dan pisahkan icon dengan text pakai <span> --}}
            <button type="submit" id="submitBtn" class="w-full bg-primary text-white font-black py-4 md:py-5 rounded-2xl shadow-xl shadow-primary/30 hover:opacity-90 transition transform active:scale-[0.99] text-base md:text-lg uppercase tracking-widest flex justify-center items-center gap-3">
                <span id="btnIcon">
                    <svg class="w-6 h-6 animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                </span>
                <span id="btnText">KIRIM DATA KE ANTREAN KASIR SEKARANG</span>
            </button>
            <p class="text-center text-xs text-gray-400 mt-3 font-bold">*Data akan masuk ke antrean Kasir dan menunggu konfirmasi kasir</p>
        </div>
    </form>
    
    <datalist id="currencyOptions">
        @foreach($currencies as $curr)
            <option value="{{ $curr->code }}">{{ $curr->name }}</option>
        @endforeach
    </datalist>

    {{-- ================================================================= --}}
    {{-- TABEL RIWAYAT INPUT CS HARI INI --}}
    {{-- ================================================================= --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden mb-6 mt-4 no-print">
        <div class="bg-gray-50 px-6 py-5 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-gray-700 text-sm uppercase tracking-widest flex items-center gap-2">
                <svg class="w-5 h-5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                Riwayat Transaksi Anda Hari Ini
            </h3>
        </div>
        <div class="overflow-hidden p-4 md:p-0">
            <table class="w-full text-sm text-left block md:table">
                <thead class="bg-white text-gray-400 font-bold text-[10px] uppercase tracking-wider hidden md:table-header-group border-b border-gray-100">
                    <tr>
                        <th class="p-4 pl-6">Status Kasir</th>
                        <th class="p-4">Waktu</th>
                        <th class="p-4">No. Nota</th>
                        <th class="p-4">Nama Nasabah</th>
                        <th class="p-4 pr-6 text-right">Nilai Transaksi (IDR)</th>
                    </tr>
                </thead>
                <tbody class="text-xs font-bold text-gray-600 block md:table-row-group">
                    @forelse($todayTransactions as $trx)
                    <tr class="block md:table-row bg-white md:hover:bg-primary/5 transition border border-gray-200 md:border-b md:border-x-0 md:border-t-0 rounded-xl md:rounded-none mb-4 md:mb-0 p-4 md:p-0 shadow-sm md:shadow-none">
                        
                        <td class="block md:table-cell md:p-4 md:pl-6 pb-3 md:pb-4 border-b md:border-none border-gray-100 mb-3 md:mb-0">
                            @if($trx->status === 'pending') 
                                <span class="bg-yellow-100 text-yellow-800 px-3 py-1.5 rounded-md shadow-sm border border-yellow-200 inline-flex items-center w-fit gap-1 text-[10px] uppercase"><svg class="w-3 h-3 animate-spin-slow" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg> MENUNGGU KASIR</span>
                            @else 
                                <span class="bg-green-100 text-green-800 px-3 py-1.5 rounded-md shadow-sm border border-green-200 inline-flex items-center w-fit gap-1 text-[10px] uppercase"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> SELESAI (ACC)</span> 
                            @endif
                        </td>
                        
                        <td class="block md:table-cell p-1.5 md:p-4 font-mono font-normal text-gray-500 flex justify-between md:table-cell">
                            <span class="md:hidden text-[10px] font-bold text-gray-400 uppercase">Waktu:</span>
                            <span>{{ $trx->created_at->format('H:i') }} WITA</span>
                        </td>
                        
                        <td class="block md:table-cell p-1.5 md:p-4 text-primary flex justify-between md:table-cell">
                            <span class="md:hidden text-[10px] font-bold text-gray-400 uppercase">No. Nota:</span>
                            <span>{{ $trx->no_nota }}</span>
                        </td>
                        
                        <td class="block md:table-cell p-1.5 md:p-4 uppercase flex justify-between md:table-cell">
                            <span class="md:hidden text-[10px] font-bold text-gray-400 uppercase">Nasabah:</span>
                            <span>{{ $trx->customer_name }}</span>
                        </td>
                        
                        <td class="block md:table-cell p-1.5 md:p-4 md:pr-6 md:text-right font-mono text-gray-900 text-sm flex justify-between md:table-cell border-t md:border-none border-gray-100 mt-2 md:mt-0 pt-3 md:pt-4">
                            <span class="md:hidden text-[10px] font-bold text-gray-400 uppercase mt-0.5">Total IDR:</span>
                            <span class="text-primary font-black md:text-gray-900 md:font-bold">Rp {{ number_format($trx->total_idr) }}</span>
                        </td>
                        
                    </tr>
                    @empty
                    <tr class="block md:table-row"><td colspan="5" class="block md:table-cell p-6 text-center text-gray-400 italic font-normal bg-gray-50/50 rounded-xl md:rounded-none">Belum ada data nasabah yang Anda input hari ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ================================================================= --}}
    {{-- SCRIPT JAVASCRIPT --}}
    {{-- ================================================================= --}}
    <script>
        function formatNumber(input) {
            let value = input.value.replace(/\D/g, '');
            if (value !== '') value = new Intl.NumberFormat('id-ID').format(value);
            input.value = value;
            calculateRow(input); 
        }

        function parseNumber(str) {
            if (!str) return 0;
            return parseFloat(str.replace(/\./g, '').replace(/,/g, '.')) || 0;
        }

        function customerAutocomplete() {
            return {
                custType: 'INDIVIDUAL', 
                search: '',
                open: false,
                filteredList: [],
                formData: {
                    type: 'KTP', identity: '', address: '', job: '', country: '',
                    gender: '', dob: '', pic_name: '', pic_id_type: 'KTP', pic_id_no: '',
                    source: '', purpose: ''
                },
                async fetchCustomers() {
                    if (this.search.length < 2) { 
                        this.open = false; 
                        return; 
                    }
                    try {
                        let response = await fetch(`{{ route('cs.search.customers') }}?q=${this.search}`);
                        let data = await response.json();
                        this.filteredList = data;
                        this.open = data.length > 0;
                    } catch (error) {
                        console.error('Gagal mengambil data:', error);
                    }
                },
                selectCustomer(c) {
                    this.search = c.customer_name;
                    this.custType = c.customer_type || 'INDIVIDUAL';
                    this.formData.type = c.customer_id_type || 'KTP';
                    this.formData.identity = c.customer_identity_no || '';
                    this.formData.address = c.customer_address || '';
                    this.formData.job = c.customer_job || '';
                    this.formData.country = c.customer_country || '';
                    this.formData.gender = c.customer_gender || '';
                    
                    // Penerjemah Tanggal
                    let formattedDob = '';
                    if (c.customer_dob) {
                        let rawDate = c.customer_dob.split(' ')[0]; 
                        let parts = rawDate.split('-');
                        if (parts.length === 3) {
                            formattedDob = `${parts[2]}-${parts[1]}-${parts[0]}`;
                        } else {
                            formattedDob = rawDate;
                        }
                    }
                    this.formData.dob = formattedDob;
                    this.formData.source = c.source_of_funds || '';
                    this.formData.purpose = c.transaction_purpose || '';
                    this.formData.pic_name = c.representative_name || '';
                    this.formData.pic_id_type = c.representative_id_type || 'KTP';
                    this.formData.pic_id_no = c.representative_id_no || '';
                    this.open = false;
                }
            }
        }

        let rowCount = 1;
        
        function addRow() {
            let currentType = document.getElementById('globalType').value;
            if (!currentType) {
                alert("⚠️ SILAKAN PILIH TIPE TRANSAKSI (BUY / SELL) TERLEBIH DAHULU!");
                document.getElementById('globalType').focus();
                return; // Batalkan penambahan baris
            }
            const tbody = document.getElementById('tableBody');
            const newRow = document.createElement('tr');
            
            newRow.className = "block md:table-row bg-white border border-gray-200 md:border-none rounded-xl md:rounded-none mb-4 md:mb-0 p-4 md:p-0 shadow-sm md:shadow-none group";

            newRow.innerHTML = `
                <input type="hidden" name="items[${rowCount}][type]" class="item-type" value="${currentType}">
                
                <td class="block md:table-cell p-2 align-top">
                    <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Kode Valas</label>
                    <input list="currencyOptions" name="items[${rowCount}][currency_code]" class="w-full bg-gray-50 border border-gray-200 rounded-lg font-bold text-gray-800 uppercase text-sm focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" placeholder="KODE" required>
                </td>
                <td class="block md:table-cell p-2 align-top">
                    <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Nominal Asing</label>
                    <input type="text" inputmode="numeric" name="items[${rowCount}][amount_foreign]" placeholder="0" class="w-full bg-gray-50 border border-gray-200 rounded-lg text-right font-mono text-sm font-bold text-blue-600 focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" onkeyup="formatNumber(this)" required>
                </td>
                <td class="block md:table-cell p-2 align-top">
                    <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Rate</label>
                    <input type="number" step="any" name="items[${rowCount}][rate]" placeholder="0" class="w-full bg-gray-50 border border-gray-200 rounded-lg text-right font-mono text-sm font-bold focus:bg-white focus:border-primary focus:ring-1 focus:ring-primary outline-none p-2.5 transition" oninput="calculateRow(this)" required>
                </td>
                <td class="block md:table-cell p-2 align-top">
                    <label class="md:hidden block text-[10px] font-bold text-gray-400 uppercase mb-1">Total</label>
                    <input type="text" readonly class="w-full bg-gray-100 border border-gray-200 rounded-lg text-right font-bold text-gray-900 total-display text-sm px-3 py-2.5 font-mono outline-none" value="0">
                </td>
                <td class="block md:table-cell p-2 text-center align-top border-t md:border-none mt-2 md:mt-0 pt-3 md:pt-2">
                    <button type="button" onclick="removeRow(this)" class="hidden md:flex mx-auto bg-gray-50 border border-gray-200 text-red-400 p-2 rounded-lg hover:bg-red-50 hover:text-red-600 hover:border-red-200 transition h-10 w-10 items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                    </button>
                    <button type="button" onclick="removeRow(this)" class="md:hidden w-full bg-red-50 text-red-600 font-bold py-2.5 rounded-lg text-xs flex items-center justify-center gap-2 border border-red-100">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                        Hapus Baris Ini
                    </button>
                </td>
            `;
            tbody.appendChild(newRow); 
            rowCount++;
        }

        function updateAllRowsType() {
            let type = document.getElementById('globalType').value;
            document.querySelectorAll('.item-type').forEach(input => {
                input.value = type;
            });
        }

        function removeRow(btn) {
            const row = btn.closest('tr');
            if (document.getElementById('tableBody').rows.length > 1) {
                row.remove();
                calculateGrandTotal();
            } else {
                alert("Minimal harus ada satu baris transaksi valas!");
            }
        }

        function calculateRow(element) {
            const row = element.closest('tr');
            let amount = parseNumber(row.querySelector('input[name*="[amount_foreign]"]').value);
            let rateInput = row.querySelector('input[name*="[rate]"]');
            let rate = parseFloat(rateInput.value) || 0;
            
            let total = amount * rate;
            row.querySelector('.total-display').value = new Intl.NumberFormat('id-ID').format(total);
            calculateGrandTotal();
        }

        function calculateGrandTotal() {
            let grandTotal = 0;
            document.querySelectorAll('#tableBody tr').forEach(row => {
                let amount = parseNumber(row.querySelector('input[name*="[amount_foreign]"]').value);
                let rateInput = row.querySelector('input[name*="[rate]"]');
                let rate = parseFloat(rateInput.value) || 0;
                grandTotal += (amount * rate);
            });
            document.getElementById('grandTotal').innerText = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(grandTotal);
        }

        function autoFormatDateID(input) {
            let cursorPosition = input.selectionStart;
            let originalValue = input.value;
            let v = originalValue.replace(/\D/g, '');
            
            if (v.length > 8) v = v.substring(0, 8);

            let formatted = '';
            if (v.length > 2) {
                formatted = v.substring(0, 2) + '-' + v.substring(2);
            } else {
                formatted = v;
            }
            if (v.length > 4) {
                formatted = formatted.substring(0, 5) + '-' + formatted.substring(5);
            }

            if (input.value !== formatted) {
                input.value = formatted;
                
                if(input._x_model) {
                    input._x_model.set(formatted);
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('transactionForm');
            const submitBtn = document.getElementById('submitBtn');
            const btnIcon = document.getElementById('btnIcon');
            const btnText = document.getElementById('btnText');

            form.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    return false;
                }
            });

            form.addEventListener('submit', function(e) {
                let currentType = document.getElementById('globalType').value;
                
                // Validasi Tipe
                if (!currentType) {
                    e.preventDefault(); 
                    alert("⚠️ GAGAL KIRIM: ANDA BELUM MEMILIH TIPE TRANSAKSI (BUY/SELL)!");
                    document.getElementById('globalType').focus();
                    return;
                }

                submitBtn.disabled = true; // Kunci tombol agar tidak bisa diklik 2x
                submitBtn.classList.remove('hover:opacity-90', 'active:scale-[0.99]');
                submitBtn.classList.add('opacity-70', 'cursor-not-allowed');
                btnIcon.innerHTML = `<svg class="w-6 h-6 animate-spin text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>`;
                btnText.innerText = "MEMPROSES DATA...";
                let inputs = this.querySelectorAll('input[name*="amount_foreign"]');
                inputs.forEach(input => {
                    input.value = parseNumber(input.value); 
                });
            });
        });
    </script>
@endsection