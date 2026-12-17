<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\CJdropshipping;
use App\Services\SupabaseApiException;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class AdminCJPaymentConfirmationTest extends TestCase
{
    private const CJ_ORDER_ID = 'd0d479d0-4820-4b89-9d6f-4e9088af4620';

    public function test_admin_confirms_and_pays_a_created_cj_order_after_claiming_it(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', ['select' => '*', 'id' => 'eq.'.self::CJ_ORDER_ID, 'limit' => 1])
            ->andReturn([$this->cjRow('created')]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function ($table, $filters, $payload): bool {
            return $table === 'cj_fulfillment_orders'
                && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID]
                && ($payload['status'] ?? null) === 'confirmed'
                && isset($payload['confirmed_at'], $payload['updated_at']);
        })->andReturn([['id' => self::CJ_ORDER_ID]]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function ($table, $filters, $payload): bool {
            return $table === 'cj_fulfillment_orders'
                && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID, 'status' => 'eq.confirmed']
                && ($payload['status'] ?? null) === 'payment_submitting';
        })->andReturn([['id' => self::CJ_ORDER_ID]]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function ($table, $filters, $payload): bool {
            return $table === 'cj_fulfillment_orders'
                && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID]
                && ($payload['status'] ?? null) === 'paid'
                && isset($payload['paid_at'], $payload['updated_at'])
                && array_key_exists('last_error', $payload);
        })->andReturn([['id' => self::CJ_ORDER_ID]]);

        $cj = Mockery::mock(CJdropshipping::class);
        $cj->shouldReceive('confirmOrder')->once()->with('cj-order-1001')->andReturn([]);
        $cj->shouldReceive('payBalance')->once()->with('shipment-order-1001')->andReturn([]);

        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(CJdropshipping::class, $cj);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->from(route('admin.orders'))
            ->post(route('admin.cj.confirm-pay', self::CJ_ORDER_ID))
            ->assertRedirect(route('admin.orders'))
            ->assertSessionHas('status', 'CJ supplier payment submitted successfully.');
    }

    public function test_admin_action_does_not_pay_an_order_already_being_submitted(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', ['select' => '*', 'id' => 'eq.'.self::CJ_ORDER_ID, 'limit' => 1])
            ->andReturn([$this->cjRow('payment_submitting')]);
        $db->shouldNotReceive('adminUpdate');

        $cj = Mockery::mock(CJdropshipping::class);
        $cj->shouldNotReceive('confirmOrder');
        $cj->shouldNotReceive('payBalance');

        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(CJdropshipping::class, $cj);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->from(route('admin.orders'))
            ->post(route('admin.cj.confirm-pay', self::CJ_ORDER_ID))
            ->assertRedirect(route('admin.orders'))
            ->assertSessionHasErrors('cj')
            ->assertSessionMissing('status');
    }

    public function test_missing_cj_fulfillment_table_does_not_trigger_supplier_payment(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', Mockery::type('array'))
            ->andThrow(new SupabaseApiException(
                'admin.select',
                'cj_fulfillment_orders',
                404,
                'PGRST205',
                "Could not find the table 'public.cj_fulfillment_orders' in the schema cache"
            ));

        $cj = Mockery::mock(CJdropshipping::class);
        $cj->shouldNotReceive('confirmOrder');
        $cj->shouldNotReceive('payBalance');

        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(CJdropshipping::class, $cj);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->from(route('admin.orders'))
            ->post(route('admin.cj.confirm-pay', self::CJ_ORDER_ID))
            ->assertRedirect(route('admin.orders'))
            ->assertSessionHasErrors('cj')
            ->assertSessionMissing('status');
    }

    public function test_missing_payment_workflow_status_constraint_does_not_call_cj_payment(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', ['select' => '*', 'id' => 'eq.'.self::CJ_ORDER_ID, 'limit' => 1])
            ->andReturn([$this->cjRow('confirmed')]);
        $db->shouldReceive('adminUpdate')
            ->once()
            ->withArgs(function ($table, $filters, $payload): bool {
                return $table === 'cj_fulfillment_orders'
                    && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID, 'status' => 'eq.confirmed']
                    && ($payload['status'] ?? null) === 'payment_submitting';
            })
            ->andThrow(new SupabaseApiException(
                'admin.update',
                'cj_fulfillment_orders',
                400,
                '23514',
                'The status check constraint rejected payment_submitting.'
            ));

        $cj = Mockery::mock(CJdropshipping::class);
        $cj->shouldNotReceive('confirmOrder');
        $cj->shouldNotReceive('payBalance');

        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(CJdropshipping::class, $cj);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->from(route('admin.orders'))
            ->post(route('admin.cj.confirm-pay', self::CJ_ORDER_ID))
            ->assertRedirect(route('admin.orders'))
            ->assertSessionHasErrors('cj')
            ->assertSessionHas('errors', fn ($errors) => str_contains($errors->first('cj'), 'Apply the CJ payment reconciliation SQL'))
            ->assertSessionMissing('status');
    }

    public function test_database_failure_after_cj_payment_starts_records_unknown_and_never_reports_success(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', ['select' => '*', 'id' => 'eq.'.self::CJ_ORDER_ID, 'limit' => 1])
            ->andReturn([$this->cjRow('confirmed')]);
        $db->shouldReceive('adminUpdate')->once()->andReturn([['id' => self::CJ_ORDER_ID]]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function ($table, $filters, $payload): bool {
            return $table === 'cj_fulfillment_orders'
                && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID]
                && ($payload['status'] ?? null) === 'paid';
        })->andReturn([]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function ($table, $filters, $payload): bool {
            return $table === 'cj_fulfillment_orders'
                && $filters === ['id' => 'eq.'.self::CJ_ORDER_ID]
                && ($payload['status'] ?? null) === 'payment_unknown';
        })->andReturn([['id' => self::CJ_ORDER_ID]]);

        $cj = Mockery::mock(CJdropshipping::class);
        $cj->shouldNotReceive('confirmOrder');
        $cj->shouldReceive('payBalance')->once()->with('shipment-order-1001')->andReturn([]);

        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(CJdropshipping::class, $cj);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->from(route('admin.orders'))
            ->post(route('admin.cj.confirm-pay', self::CJ_ORDER_ID))
            ->assertRedirect(route('admin.orders'))
            ->assertSessionHasErrors('cj')
            ->assertSessionMissing('status');
    }

    public function test_admin_orders_page_keeps_regular_orders_when_cj_table_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->with('orders', Mockery::type('array'), 'admin-token')->andReturn([[
            'id' => 'e0d479d0-4820-4b89-9d6f-4e9088af4620',
            'order_number' => 'VY-ADMIN-PENDING',
            'status' => 'pending',
            'payment_status' => 'pending',
            'currency' => 'NGN',
            'total' => 1500,
            'customer_id' => 'f0d479d0-4820-4b89-9d6f-4e9088af4620',
            'created_at' => now()->toIso8601String(),
            'shipping_name' => 'Buyer',
            'shipping_phone' => '08000000000',
            'shipping_address' => 'Test Road',
            'shipping_city' => 'Ibadan',
            'shipping_state' => 'Oyo',
            'shipping_country' => 'Nigeria',
            'shipping_estimate' => '',
            'delivery_fee_on_arrival' => 0,
        ]]);
        $db->shouldReceive('select')->once()->with('order_items', Mockery::type('array'), 'admin-token')->andReturn([]);
        $db->shouldReceive('select')->once()->with('shipments', Mockery::type('array'), 'admin-token')->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('cj_fulfillment_orders', Mockery::type('array'))
            ->andThrow(new SupabaseApiException(
                'admin.select',
                'cj_fulfillment_orders',
                404,
                'PGRST205',
                "Could not find the table 'public.cj_fulfillment_orders' in the schema cache"
            ));

        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->adminSession())
            ->get(route('admin.orders'))
            ->assertOk()
            ->assertSee('CJ supplier payment and tracking are unavailable')
            ->assertSee('Existing customer order payment status is unchanged.')
            ->assertSee('VY-ADMIN-PENDING')
            ->assertSee('Payment: Pending');
    }

    private function cjRow(string $status): array
    {
        return [
            'id' => self::CJ_ORDER_ID,
            'status' => $status,
            'cj_order_id' => 'cj-order-1001',
            'cj_shipment_order_id' => 'shipment-order-1001',
            'supplier_amount_usd' => '24.50',
        ];
    }

    private function adminSession(): array
    {
        return ['supabase' => [
            'access_token' => 'admin-token',
            'user' => ['id' => 'admin-user'],
            'profile' => ['role' => 'admin', 'full_name' => 'Admin'],
        ]];
    }
}
