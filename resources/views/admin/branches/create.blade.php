@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto">
    
    <a href="{{ route('admin.branches.index') }}" class="text-gray-500 hover:text-primary mb-4 inline-flex items-center text-sm font-bold">
        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
        Kembali
    </a>

    <div class="bg-white rounded-2xl shadow-lg border-t-4 border-secondary p-8">
        <h1 class="text-2xl font-bold text-primary mb-6">Tambah Kantor Cabang</h1>
        
        <form action="{{ route('cabang.store') }}" method="POST">
            @csrf
            
            <div class="mb-5">
                <label class="block text-sm font-bold text-gray-700 mb-2">Nama Kantor / Outlet</label>
                <input type="text" name="name" class="w-full border-gray-300 rounded-lg p-3 focus:ring-secondary focus:border-secondary shadow-sm uppercase" placeholder="CONTOH: KANTOR PUSAT DENPASAR" required>
                @error('name') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="mb-6">
                <label class="block text-sm font-bold text-gray-700 mb-2">Alamat Lengkap</label>
                <textarea name="address" rows="3" class="w-full border-gray-300 rounded-lg p-3 focus:ring-secondary focus:border-secondary shadow-sm uppercase" placeholder="ALAMAT LENGKAP KANTOR..." required></textarea>
                @error('address') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <button type="submit" class="w-full bg-primary text-white font-bold py-3 rounded-lg hover:bg-blue-900 transition shadow-md">
                SIMPAN DATA CABANG
            </button>
        </form>
    </div>
</div>
@endsection