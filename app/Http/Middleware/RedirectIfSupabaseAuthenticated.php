<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfSupabaseAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->has('supabase.access_token')) {
            return redirect()->route('account');
        }
        return $next($request);
    }
}
