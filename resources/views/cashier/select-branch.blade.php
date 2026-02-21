<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Lokasi Kerja - PT. DINAR MITRA PRATAMA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: '#6f0380', 
                        secondary: '#D4AF37',
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;700&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { width: 4px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: rgba(255,255,255,0.1); }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: rgba(212, 175, 55, 0.5); border-radius: 10px; }
    </style>
</head>
<body class="bg-gradient-to-br from-primary to-[#051a33] h-screen flex flex-col items-center justify-center relative overflow-hidden text-white">

    {{-- Efek Pattern Grid Latar Belakang --}}
    <div class="absolute inset-0 opacity-5 pointer-events-none">
        <svg class="w-full h-full" xmlns="http://www.w3.org/2000/svg">
            <defs>
                <pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse">
                    <path d="M 40 0 L 0 0 0 40" fill="none" stroke="white" stroke-width="0.5"/>
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill="url(#grid)" />
        </svg>
    </div>

    <div class="z-10 w-full max-w-5xl px-6 flex flex-col h-full py-10">
        
        {{-- HEADER WELCOME --}}
        <div class="text-center mb-10 flex-none">
            <div class="inline-flex items-center justify-center w-16 h-16 bg-white/5 backdrop-blur-sm border border-white/10 rounded-2xl shadow-2xl mb-6">
                <img src="{{ asset('img/dmp.png') }}" alt="Logo" class="w-10 h-10 object-contain drop-shadow-md">
            </div>
            
            <h1 class="text-3xl md:text-4xl font-bold tracking-tight mb-3 flex flex-col md:flex-row items-center justify-center gap-3">
                <span>Halo, <span class="text-secondary">{{ Auth::user()->name }}</span></span>
                
                {{-- BADGE JABATAN DINAMIS --}}
                @if(Auth::user()->role === 'cs')
                    <span class="text-[10px] bg-green-500/20 text-green-400 border border-green-500/30 px-3 py-1.5 rounded-md tracking-widest uppercase">CUSTOMER SERVICE</span>
                @else
                    <span class="text-[10px] bg-blue-500/20 text-blue-400 border border-blue-500/30 px-3 py-1.5 rounded-md tracking-widest uppercase">STAFF KASIR</span>
                @endif
            </h1>
            
            <p class="text-blue-200/80 text-sm md:text-base font-light max-w-lg mx-auto">
                Silakan pilih lokasi kantor cabang tempat Anda bertugas hari ini.
            </p>
        </div>

        {{-- GRID PILIHAN CABANG --}}
        <div class="flex-1 overflow-y-auto custom-scrollbar px-2 -mx-2">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-5 pb-4">
                @foreach($branches as $branch)
                <form action="{{ route('cashier.store-branch') }}" method="POST" class="h-full">
                    @csrf
                    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    
                    <button type="submit" class="w-full h-full group relative bg-white/5 hover:bg-white border border-white/10 hover:border-white rounded-xl p-6 transition-all duration-300 text-left flex flex-col justify-between hover:shadow-[0_0_30px_rgba(255,255,255,0.1)] hover:-translate-y-1">
                        
                        <div class="flex justify-between items-start mb-4">
                            <div class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center text-white group-hover:bg-primary group-hover:text-secondary transition-colors duration-300">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-green-400 shadow-[0_0_10px_rgba(74,222,128,0.5)]"></span>
                                <span class="text-[10px] font-semibold text-green-400 tracking-wider group-hover:text-green-600">OPEN</span>
                            </div>
                        </div>
                        
                        <div class="mb-4">
                            <h3 class="text-lg font-bold text-white group-hover:text-primary transition-colors mb-1">
                                {{ $branch->name }}
                            </h3>
                            <p class="text-xs text-blue-200/60 group-hover:text-gray-500 line-clamp-2 leading-relaxed">
                                {{ $branch->address ?? 'Lokasi Cabang Utama' }}
                            </p>
                        </div>

                        <div class="pt-4 border-t border-white/10 group-hover:border-gray-100 flex items-center text-xs font-bold text-secondary group-hover:text-primary transition-colors">
                            {{-- TEKS TOMBOL DINAMIS SESUAI JABATAN --}}
                            @if(Auth::user()->role === 'cs')
                                <span>Buka Layar Input CS</span>
                            @else
                                <span>Buka Shift Kasir</span>
                            @endif
                            <svg class="w-3 h-3 ml-2 transform group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                        </div>
                    </button>
                </form>
                @endforeach
            </div>
        </div>

        {{-- FOOTER / LOGOUT --}}
        <div class="flex-none pt-8 text-center">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-white/5 hover:bg-white/10 text-xs font-semibold text-white/70 hover:text-white transition-all border border-white/10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    <span>Bukan akun Anda? Logout</span>
                </button>
            </form>
            <p class="mt-6 text-[10px] text-blue-200/20 font-mono tracking-widest">
                PT. DINAR MITRA PRATAMA &copy; {{ date('Y') }}
            </p>
        </div>

    </div>

</body>
</html>