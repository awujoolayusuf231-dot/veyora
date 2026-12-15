<?php

namespace App\Http\Middleware;

use App\Services\SupabaseAuth;
use Closure;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class EnsureSupabaseAuthenticated
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $session = $request->session()->get('supabase');
        if (!$session || empty($session['access_token'])) {
            return redirect()->guest(route('login'));
        }

        try {
            $auth = app(SupabaseAuth::class);
            if (($session['expires_at'] ?? 0) <= time() + 60) {
                if (empty($session['refresh_token'])) throw new RuntimeException('Session expired.');
                $fresh = $auth->refresh($session['refresh_token']);
                $session['access_token'] = $fresh['access_token'];
                $session['refresh_token'] = $fresh['refresh_token'] ?? $session['refresh_token'];
                $session['expires_at'] = time() + (int) ($fresh['expires_in'] ?? 3600);
                $session['user'] = $fresh['user'] ?? $session['user'];
            }

            $user = $auth->user($session['access_token']);
            $session['user'] = $user;
            $session['profile'] = $auth->profile($session['access_token'], $user['id']);
            $request->session()->put('supabase', $session);
        } catch (RuntimeException $e) {
            $request->session()->forget('supabase');
            return redirect()->route('login')->withErrors(['auth' => 'Please sign in again to continue.']);
        }

        $role = $session['profile']['role'] ?? 'customer';
        if ($roles && !in_array($role, $roles, true)) {
            abort(403, 'You do not have permission to access this area.');
        }

        view()->share('currentUser', $session['user']);
        view()->share('currentProfile', $session['profile']);
        return $next($request);
    }
}
