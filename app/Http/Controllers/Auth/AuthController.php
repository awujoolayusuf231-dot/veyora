<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SupabaseAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use RuntimeException;

class AuthController extends Controller
{
    public function showRegister(): View { return view('auth.register'); }
    public function showLogin(): View { return view('auth.login', ['adminLogin' => false]); }
    public function showAdminLogin(): View { return view('auth.login', ['adminLogin' => true]); }

    public function register(Request $request, SupabaseAuth $supabase): RedirectResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        try {
            $result = $supabase->signUp($data['email'], $data['password'], $data['full_name']);
            if (empty($result['access_token'])) {
                return redirect()->route('login')->with('status', 'Account created. Check your email to verify your address, then sign in.');
            }
            $this->storeSession($request, $result, $supabase);
            return redirect()->route('account')->with('status', 'Welcome! Your account is ready.');
        } catch (RuntimeException $e) {
            return back()->withInput($request->only('full_name', 'email'))->withErrors(['auth' => $e->getMessage()]);
        }
    }

    public function login(Request $request, SupabaseAuth $supabase): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        try {
            $result = $supabase->signIn($data['email'], $data['password']);
            $this->storeSession($request, $result, $supabase);
            $role = session('supabase.profile.role', 'customer');
            if ($request->input('login_mode') === 'admin' && $role !== 'admin') {
                $request->session()->forget('supabase');
                return back()->withInput($request->only('email'))->withErrors(['auth' => 'This account does not have administrator access.']);
            }
            $destination = match ($role) {
                'admin' => route('admin.dashboard'),
                'supplier' => route('supplier.dashboard'),
                'support' => route('support.dashboard'),
                default => route('account'),
            };
            return redirect()->intended($destination)->with('status', 'You are now signed in.');
        } catch (RuntimeException $e) {
            return back()->withInput($request->only('email'))->withErrors(['auth' => $e->getMessage()]);
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home')->with('status', 'You have been signed out.');
    }

    private function storeSession(Request $request, array $result, SupabaseAuth $supabase): void
    {
        $user = $result['user'] ?? [];
        if (empty($result['access_token']) || empty($user['id'])) {
            throw new RuntimeException('Email verification may be required before you can sign in. Check your inbox.');
        }

        $profile = $supabase->profile($result['access_token'], $user['id']);
        $request->session()->regenerate();
        $request->session()->put('supabase', [
            'access_token' => $result['access_token'],
            'refresh_token' => $result['refresh_token'] ?? null,
            'expires_at' => time() + (int) ($result['expires_in'] ?? 3600),
            'user' => $user,
            'profile' => $profile,
        ]);
    }
}
