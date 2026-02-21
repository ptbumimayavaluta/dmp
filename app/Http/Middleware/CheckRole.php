<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    public function handle(Request $request, Closure $next, ...$roles): Response
    {
        // 1. Cek Login
        if (!Auth::check()) {
            return redirect('login');
        }

        $user = Auth::user();

        // 2. Jika role sesuai dengan rute yang diminta, persilakan masuk
        if (in_array($user->role, $roles)) {
            return $next($request);
        }

        // 3. JIKA DITOLAK (NYASAR), KEMBALIKAN KE RUANGAN MASING-MASING
        if ($user->role === 'cs') {
            return redirect()->route('cashier.dashboard');
        }
        
        if ($user->role === 'cashier') {
            return redirect()->route('cashier.dashboard');
        } 
        
        if ($user->role === 'admin' || $user->role === 'owner') {
            return redirect()->route('admin.dashboard');
        }

        // Default (Jika rolenya tidak dikenali) -> Logout
        return redirect('logout');
    }
}