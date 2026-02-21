<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buka Shift Kasir - PT. DINAR MITRA PRATAMA</title>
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
    </style>
</head>
<body class="bg-gradient-to-br from-primary to-[#051a33] h-screen flex flex-col items-center justify-center relative overflow-hidden text-white">

    {{-- Latar Belakang (Pattern Grid) --}}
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

    <div class="z-10 w-full max-w-md px-6">
        
        <div class="bg-white rounded-2xl shadow-2xl overflow-hidden relative">
            
            {{-- HEADER INFO CABANG --}}
            <div class="bg-gray-50 p-8 text-center border-b border-gray-100">
                <h2 class="text-xl font-bold text-primary mb-2 tracking-tight uppercase">Mulai Shift Baru</h2>
                <div class="inline-flex items-center gap-2 bg-primary/10 px-3 py-1 rounded-full text-primary text-xs font-bold border border-primary/20">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                    {{ $branch->name }}
                </div>
            </div>

            {{-- INFORMASI SALDO FISIK --}}
            <div class="p-8">
                <p class="text-gray-400 text-xs font-bold uppercase tracking-wider text-center mb-4">Saldo Awal Laci (Kas Fisik)</p>
                
                <div class="bg-blue-50/50 border border-blue-100 rounded-xl p-6 mb-8 text-center relative overflow-hidden group">
                    <div class="absolute -right-6 -top-6 w-16 h-16 bg-blue-100 rounded-full opacity-50 group-hover:scale-110 transition-transform"></div>
                    
                    <span class="block text-3xl font-extrabold text-primary tracking-tight relative z-10 font-mono">
                        Rp {{ number_format($currentSaldo, 0, ',', '.') }}
                    </span>
                    <span class="text-[10px] text-blue-400 font-bold mt-1 block uppercase tracking-wide relative z-10">
                        Siap Digunakan Untuk Transaksi
                    </span>
                </div>

                {{-- TOMBOL BUKA SHIFT --}}
                <form action="{{ route('cashier.shift.store') }}" method="POST">
                    @csrf
                    <button type="submit" class="group w-full flex justify-center items-center gap-3 py-3.5 px-4 border border-transparent text-sm font-bold rounded-xl text-white bg-primary hover:bg-[#071d36] focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary transition-all duration-200 shadow-lg transform active:scale-[0.99]">
                        <span>BUKA KASIR SEKARANG</span>
                        <svg class="w-5 h-5 text-blue-300 group-hover:translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"></path></svg>
                    </button>
                </form>

                <p class="text-[10px] text-gray-400 mt-6 text-center leading-relaxed px-4">
                    Dengan melanjutkan, Anda menyatakan bertanggung jawab penuh atas saldo kas dan pencatatan transaksi selama sesi ini berlangsung.
                </p>
            </div>

            {{-- TOMBOL GANTI CABANG / KEMBALI --}}
            <div class="bg-gray-50 p-4 text-center border-t border-gray-100">
                <a href="{{ route('cashier.dashboard') }}" class="text-xs text-gray-400 hover:text-primary font-bold transition flex items-center justify-center gap-2 group">
                    <svg class="w-3 h-3 group-hover:-translate-x-1 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                    Kembali / Ganti Lokasi Kerja
                </a>
            </div>
        </div>
    </div>

</body>
</html>