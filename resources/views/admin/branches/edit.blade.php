@extends('layouts.app')

@section('content')
<div class="max-w-2xl mx-auto">
    
    <a href="{{ route('admin.branches.index') }}" class="text-gray-500 hover:text-primary mb-4 inline-flex items-center text-sm font-bold">
        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
        Kembali
    </a>

    <div class="bg-white rounded-2xl shadow-lg border-t-4 border-yellow-500 p-8">
        <h1 class="text-2xl font-bold text-primary mb-6">Edit Kantor Cabang</h1>
        
        <form action="{{ route('cabang.update', $branch->id) }}" method="POST">
            @csrf
            @method('PUT')
            
            <div class="mb-5">
                <label class="block text-sm font-bold text-gray-700 mb-2">Nama Kantor / Outlet</label>
                <input type="text" name="name" value="{{ old('name', $branch->name) }}" class="w-full border-gray-300 rounded-lg p-3 focus:ring-secondary focus:border-secondary shadow-sm uppercase" required>
            </div>

            <div class="mb-6">
                <label class="block text-sm font-bold text-gray-700 mb-2">Alamat Lengkap</label>
                <textarea name="address" rows="3" class="w-full border-gray-300 rounded-lg p-3 focus:ring-secondary focus:border-secondary shadow-sm uppercase" required>{{ old('address', $branch->address) }}</textarea>
            </div>

            <button type="submit" class="w-full bg-yellow-500 text-primary font-bold py-3 rounded-lg hover:bg-yellow-400 transition shadow-md">
                UPDATE DATA
            </button>
        </form>
    </div>
</div>
@endsection