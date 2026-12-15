<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SupabaseAuth
{
    private function baseUrl(): string
    {
        return rtrim((string) config('supabase.url'), '/');
    }

    private function apiKey(): string
    {
        return (string) config('supabase.key');
    }

    private function request(?string $accessToken = null): PendingRequest
    {
        if ($this->baseUrl() === '' || $this->apiKey() === '') {
            throw new RuntimeException('Supabase configuration is missing. Set SUPABASE_URL and SUPABASE_PUBLISHABLE_KEY.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->withHeaders(['apikey' => $this->apiKey()]);

        return $accessToken ? $request->withToken($accessToken) : $request;
    }

    public function signUp(string $email, string $password, string $fullName): array
    {
        $response = $this->request()->post($this->baseUrl().'/auth/v1/signup', [
            'email' => $email,
            'password' => $password,
            'data' => ['full_name' => $fullName],
        ]);

        if ($response->failed()) {
            throw new RuntimeException($response->json('msg') ?? $response->json('message') ?? 'Unable to create your account.');
        }

        return $response->json() ?? [];
    }

    public function signIn(string $email, string $password): array
    {
        $response = $this->request()->post($this->baseUrl().'/auth/v1/token?grant_type=password', [
            'email' => $email,
            'password' => $password,
        ]);

        if ($response->failed()) {
            throw new RuntimeException($response->json('msg') ?? $response->json('message') ?? 'Invalid email or password.');
        }

        return $response->json() ?? [];
    }

    public function refresh(string $refreshToken): array
    {
        $response = $this->request()->post($this->baseUrl().'/auth/v1/token?grant_type=refresh_token', [
            'refresh_token' => $refreshToken,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Your session has expired. Please sign in again.');
        }

        return $response->json() ?? [];
    }

    public function user(string $accessToken): array
    {
        $response = $this->request($accessToken)->get($this->baseUrl().'/auth/v1/user');
        if ($response->failed()) {
            throw new RuntimeException('Your session is no longer valid. Please sign in again.');
        }
        return $response->json() ?? [];
    }

    public function profile(string $accessToken, string $userId): array
    {
        $response = $this->request($accessToken)
            ->get($this->baseUrl().'/rest/v1/profiles', [
                'id' => 'eq.'.$userId,
                'select' => 'id,full_name,role',
                'limit' => 1,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Unable to load your account profile.');
        }

        return $response->json()[0] ?? ['id' => $userId, 'full_name' => null, 'role' => 'customer'];
    }
}
