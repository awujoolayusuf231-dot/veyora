<?php

namespace Tests\Feature;

use App\Services\SupabaseData;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class SupabaseDataTest extends TestCase
{
    public function test_count_uses_a_bounded_exact_count_request(): void
    {
        config([
            'supabase.url' => 'https://veyora-test.supabase.co',
            'supabase.key' => 'test-anon-key',
        ]);
        Http::fake([
            'https://veyora-test.supabase.co/rest/v1/user_notifications*' => Http::response([], 200, [
                'Content-Range' => '0-0/7',
            ]),
        ]);

        $count = app(SupabaseData::class)->count(
            'user_notifications',
            ['select' => 'id', 'user_id' => 'eq.buyer-1', 'is_read' => 'eq.false'],
            'buyer-access-token'
        );

        $this->assertSame(7, $count);
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->hasHeader('Prefer', 'count=exact')
            && $request->hasHeader('Range', '0-0')
            && str_contains($request->url(), 'user_id=eq.buyer-1')
        );
    }

    public function test_count_reports_an_invalid_content_range(): void
    {
        config([
            'supabase.url' => 'https://veyora-test.supabase.co',
            'supabase.key' => 'test-anon-key',
        ]);
        Http::fake([
            'https://veyora-test.supabase.co/rest/v1/user_notifications*' => Http::response([], 200),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The database did not return a valid row count');

        app(SupabaseData::class)->count('user_notifications', ['select' => 'id'], 'buyer-access-token');
    }
    public function test_admin_delete_uses_server_credentials_and_applies_exact_filters(): void
    {
        config([
            'supabase.url' => 'https://veyora-test.supabase.co',
            'supabase.secret_key' => 'test-service-role-key',
        ]);
        Http::fake([
            'https://veyora-test.supabase.co/rest/v1/orders*' => Http::response([['id' => 'order-1']], 200),
        ]);

        $deleted = app(SupabaseData::class)->adminDelete('orders', [
            'id' => 'eq.order-1',
            'customer_id' => 'eq.buyer-1',
            'payment_status' => 'eq.pending',
        ]);

        $this->assertSame([['id' => 'order-1']], $deleted);
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && $request->hasHeader('apikey', 'test-service-role-key')
            && str_contains($request->url(), 'id=eq.order-1')
            && str_contains($request->url(), 'customer_id=eq.buyer-1')
            && str_contains($request->url(), 'payment_status=eq.pending')
        );
    }

}
