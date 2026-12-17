<?php

namespace Tests\Feature;

use App\Services\SupabaseData;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Mockery;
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

    public function test_missing_supabase_configuration_is_logged_and_rendered_as_service_unavailable(): void
    {
        config([
            'supabase.url' => '',
            'supabase.key' => '',
        ]);
        Log::spy();
        Route::get('/test/supabase-configuration', function () {
            return app(SupabaseData::class)->select('orders');
        })->name('test.supabase-configuration');

        $this->get('/test/supabase-configuration')
            ->assertStatus(503)
            ->assertSee('temporarily unavailable')
            ->assertDontSee('SUPABASE_PUBLISHABLE_KEY');

        Log::shouldHaveReceived('error')
            ->with('Supabase REST request failed.', Mockery::on(fn (array $context) => $context['route_name'] === 'test.supabase-configuration'
                && $context['operation'] === 'select'
                && $context['table'] === 'orders'
                && str_contains($context['message'], 'SUPABASE_URL')))
            ->once();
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

    public function test_schema_errors_are_logged_with_safe_context_and_render_as_service_unavailable(): void
    {
        config([
            'supabase.url' => 'https://veyora-test.supabase.co',
            'supabase.key' => 'test-publishable-key',
        ]);
        $uuid = '11111111-2222-4333-8444-555555555555';
        $email = 'private@example.test';
        $token = 'eyJabcdefghijk.abcdefghijk.abcdefghijk';
        Http::fake([
            'https://veyora-test.supabase.co/rest/v1/order_reviews*' => Http::response([
                'code' => 'PGRST205',
                'message' => "Could not find the table 'public.order_reviews' in the schema cache. Reviewer {$uuid} {$email} {$token}",
                'details' => "Missing relation for {$uuid}",
            ], 404),
        ]);
        Log::spy();
        Route::get('/test/supabase-diagnostic/{id}', function (string $id) {
            return app(SupabaseData::class)->select('order_reviews', ['id' => 'eq.'.$id], 'test-user-token');
        })->name('test.supabase-diagnostic');

        $response = $this->get('/test/supabase-diagnostic/'.$uuid);

        $response->assertStatus(503)
            ->assertSee('temporarily unavailable')
            ->assertDontSee($uuid)
            ->assertDontSee($email)
            ->assertDontSee($token);
        Log::shouldHaveReceived('error')
            ->with('Supabase REST request failed.', Mockery::on(fn (array $context) => $context['route_name'] === 'test.supabase-diagnostic'
                && $context['request_path'] === '/test/supabase-diagnostic/{id}'
                && $context['http_status'] === 404
                && $context['supabase_code'] === 'PGRST205'
                && str_contains($context['message'], 'order_reviews')
                && ! str_contains($context['message'], $uuid)
                && ! str_contains($context['message'], $email)
                && ! str_contains($context['message'], $token)))
            ->once();

        Http::assertSent(fn ($request) => $request->hasHeader('apikey', 'test-publishable-key')
            && $request->hasHeader('Authorization', 'Bearer test-user-token'));
    }

    public function test_supabase_api_exception_only_classifies_known_missing_table_or_column_codes(): void
    {
        $missingTable = new \App\Services\SupabaseApiException(
            'admin.select',
            'order_reviews',
            404,
            'PGRST205',
            "Could not find the table 'public.order_reviews' in the schema cache"
        );
        $missingColumn = new \App\Services\SupabaseApiException(
            'select',
            'orders',
            400,
            'PGRST204',
            'Column not found'
        );

        $this->assertTrue($missingTable->isMissingTable('order_reviews'));
        $this->assertFalse($missingTable->isMissingTable('orders'));
        $this->assertTrue($missingColumn->isMissingColumn('orders'));
        $this->assertFalse($missingColumn->isMissingColumn('order_reviews'));
    }

}
