<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\NotificationService;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\SupabaseApiException;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class PaymentConfirmationFlowTest extends TestCase
{
    private const ORDER_ID = 'c0d479d0-4820-4b89-9d6f-4e9088af4620';

    private const CUSTOMER_ID = 'a0d479d0-4820-4b89-9d6f-4e9088af4621';

    private const ORDER_REFERENCE = 'paystack-confirmation-test-1001';

    public function test_successful_callback_verifies_exact_payment_and_redirects_to_confirmed_order(): void
    {
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('verify')->once()->with(self::ORDER_REFERENCE)->andReturn([
            'status' => 'success',
            'currency' => 'NGN',
            'amount' => 150000,
            'reference' => self::ORDER_REFERENCE,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $this->expectOrderPaymentReads($db, self::ORDER_REFERENCE);
        $db->shouldReceive('adminRpc')
            ->once()
            ->with('confirm_paid_order_and_deduct_stock', ['p_order_id' => self::ORDER_ID])
            ->andReturn(['success' => true]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_items', ['select' => 'supplier_id', 'order_id' => 'eq.'.self::ORDER_ID])
            ->andReturn([]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', [
                'select' => 'id,customer_id,payment_status,order_number',
                'payment_reference' => 'eq.'.self::ORDER_REFERENCE,
                'limit' => 1,
            ])
            ->andReturn([[
                'id' => self::ORDER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'payment_status' => 'paid',
                'order_number' => 'VY-1001',
            ]]);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')
            ->once()
            ->with(
                self::CUSTOMER_ID,
                'Payment confirmed',
                'Your payment for order VY-1001 has been confirmed. We will keep you updated as it is prepared and shipped.',
                'payment',
                route('orders.show', self::ORDER_ID),
                'order-paid:'.self::ORDER_ID
            )
            ->andReturn(['in_app' => ['status' => 'created']]);

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->withSession(['supabase' => ['user' => ['id' => self::CUSTOMER_ID]]])
            ->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('orders.show', self::ORDER_ID))
            ->assertSessionHas('status', 'Payment successful. Order VY-1001 confirmed.');
    }

    public function test_pending_paystack_payment_does_not_confirm_or_notify_order(): void
    {
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('verify')->once()->with(self::ORDER_REFERENCE)->andReturn([
            'status' => 'pending',
            'currency' => 'NGN',
            'amount' => 150000,
            'reference' => self::ORDER_REFERENCE,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $this->expectOrderPaymentReads($db, self::ORDER_REFERENCE);
        $db->shouldNotReceive('adminRpc');
        $db->shouldNotReceive('adminUpdate');

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('account'))
            ->assertSessionHasErrors('payment');
    }

    public function test_failed_paystack_verification_marks_only_the_order_payment_failed(): void
    {
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('verify')->once()->with(self::ORDER_REFERENCE)->andReturn([
            'status' => 'failed',
            'currency' => 'NGN',
            'amount' => 150000,
            'reference' => self::ORDER_REFERENCE,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $this->expectOrderPaymentReads($db, self::ORDER_REFERENCE);
        $db->shouldReceive('adminUpdate')
            ->once()
            ->with('orders', ['id' => 'eq.'.self::ORDER_ID], ['payment_status' => 'failed'])
            ->andReturn([]);
        $db->shouldNotReceive('adminRpc');

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('account'))
            ->assertSessionHasErrors('payment');
    }

    public function test_callback_handles_missing_payment_reference_column_without_claiming_success(): void
    {
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldNotReceive('verify');

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', Mockery::type('array'))
            ->andThrow(new SupabaseApiException(
                'admin.select',
                'orders',
                400,
                'PGRST204',
                'Column payment_reference was not found.'
            ));

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);

        $this->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('account'))
            ->assertSessionHasErrors('payment');
    }

    public function test_supabase_rpc_failure_after_provider_success_does_not_report_payment_success(): void
    {
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('verify')->once()->with(self::ORDER_REFERENCE)->andReturn([
            'status' => 'success',
            'currency' => 'NGN',
            'amount' => 150000,
            'reference' => self::ORDER_REFERENCE,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $this->expectOrderPaymentReads($db, self::ORDER_REFERENCE);
        $db->shouldReceive('adminRpc')
            ->once()
            ->with('confirm_paid_order_and_deduct_stock', ['p_order_id' => self::ORDER_ID])
            ->andThrow(new SupabaseApiException('rpc:confirm_paid_order_and_deduct_stock', 'rpc', 403, '42501', 'permission denied'));

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('account'))
            ->assertSessionHasErrors('payment')
            ->assertSessionMissing('status');
    }

    public function test_disabled_payment_provider_returns_a_user_safe_callback_error_not_http_500(): void
    {
        config(['payment.providers.paystack.enabled' => false]);

        $db = Mockery::mock(SupabaseData::class);
        $this->expectOrderPaymentReads($db, self::ORDER_REFERENCE);
        $this->app->instance(SupabaseData::class, $db);

        $this->get(route('payments.paystack.callback', ['reference' => self::ORDER_REFERENCE]))
            ->assertRedirect(route('account'))
            ->assertSessionHasErrors('payment');
    }

    public function test_webhook_returns_service_unavailable_when_payment_provider_is_disabled(): void
    {
        config(['payment.providers.paystack.enabled' => false]);

        $this->postJson(route('payments.paystack.webhook'), [
            'event' => 'charge.success',
            'data' => ['reference' => self::ORDER_REFERENCE],
        ], ['x-paystack-signature' => 'test-signature'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Payment verification is temporarily unavailable.');
    }

    public function test_webhook_returns_service_unavailable_when_paystack_secret_is_missing(): void
    {
        config(['paystack.secret_key' => '']);

        $this->postJson(route('payments.paystack.webhook'), [
            'event' => 'charge.success',
            'data' => ['reference' => self::ORDER_REFERENCE],
        ], ['x-paystack-signature' => 'test-signature'])
            ->assertStatus(503)
            ->assertJsonPath('message', 'Payment verification is temporarily unavailable.');
    }

    public function test_pending_order_confirmation_page_displays_saved_status_without_mutating_payment(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', [
                'select' => '*',
                'id' => 'eq.'.self::ORDER_ID,
                'customer_id' => 'eq.'.self::CUSTOMER_ID,
                'limit' => 1,
            ], 'buyer-token')
            ->andReturn([[
                'id' => self::ORDER_ID,
                'order_number' => 'VY-PENDING',
                'status' => 'pending',
                'payment_status' => 'pending',
                'created_at' => now()->toIso8601String(),
                'subtotal' => 1500,
                'shipping_fee' => 0,
                'total' => 1500,
                'shipping_name' => 'Buyer',
                'shipping_phone' => '08000000000',
                'shipping_address' => 'Test Road',
                'shipping_city' => 'Ibadan',
                'shipping_state' => 'Oyo',
            ]]);
        $db->shouldReceive('select')->once()->with('order_items', ['select' => '*', 'order_id' => 'eq.'.self::ORDER_ID], 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')->once()->with('shipments', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')->once()->with('cj_fulfillment_orders', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->with('order_reviews', Mockery::type('array'))->andReturn([]);
        $db->shouldNotReceive('update');
        $db->shouldNotReceive('adminUpdate');
        $db->shouldNotReceive('adminRpc');
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase' => [
                'access_token' => 'buyer-token',
                'user' => ['id' => self::CUSTOMER_ID],
                'profile' => ['role' => 'customer', 'full_name' => 'Buyer'],
            ]])
            ->get(route('orders.show', self::ORDER_ID))
            ->assertOk()
            ->assertSee('Payment: Pending')
            ->assertSee('VY-PENDING');
    }

    public function test_order_confirmation_page_returns_503_when_required_orders_schema_is_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::type('array'), 'buyer-token')
            ->andThrow(new SupabaseApiException(
                'select',
                'orders',
                404,
                'PGRST205',
                "Could not find the table 'public.orders' in the schema cache"
            ));
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase' => [
                'access_token' => 'buyer-token',
                'user' => ['id' => self::CUSTOMER_ID],
                'profile' => ['role' => 'customer', 'full_name' => 'Buyer'],
            ]])
            ->get(route('orders.show', self::ORDER_ID))
            ->assertStatus(503)
            ->assertDontSee('Payment: Paid')
            ->assertSee('temporarily unavailable');
    }

    public function test_order_confirmation_page_keeps_payment_details_when_optional_cj_tracking_columns_are_missing(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::type('array'), 'buyer-token')
            ->andReturn([[
                'id' => self::ORDER_ID,
                'order_number' => 'VY-TRACKING-COLUMNS',
                'status' => 'pending',
                'payment_status' => 'pending',
                'created_at' => now()->toIso8601String(),
                'subtotal' => 1500,
                'shipping_fee' => 0,
                'total' => 1500,
                'shipping_name' => 'Buyer',
                'shipping_phone' => '08000000000',
                'shipping_address' => 'Test Road',
                'shipping_city' => 'Ibadan',
                'shipping_state' => 'Oyo',
            ]]);
        $db->shouldReceive('select')->once()->with('order_items', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')->once()->with('shipments', Mockery::type('array'), 'buyer-token')->andReturn([]);
        $db->shouldReceive('select')
            ->once()
            ->with('cj_fulfillment_orders', Mockery::type('array'), 'buyer-token')
            ->andThrow(new SupabaseApiException('select', 'cj_fulfillment_orders', 400, 'PGRST204', 'Column tracking_provider was not found.'));
        $db->shouldReceive('adminSelect')->once()->with('order_reviews', Mockery::type('array'))->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase' => [
                'access_token' => 'buyer-token',
                'user' => ['id' => self::CUSTOMER_ID],
                'profile' => ['role' => 'customer', 'full_name' => 'Buyer'],
            ]])
            ->get(route('orders.show', self::ORDER_ID))
            ->assertOk()
            ->assertSee('Payment: Pending')
            ->assertSee('International supplier tracking information is temporarily unavailable.');
    }

    private function expectOrderPaymentReads(SupabaseData $db, string $reference): void
    {
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', [
                'select' => 'id',
                'payment_reference' => 'eq.'.$reference,
                'limit' => 1,
            ])
            ->andReturn([['id' => self::ORDER_ID]]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', [
                'select' => 'id,customer_id,order_number,total,payment_status,payment_reference',
                'payment_reference' => 'eq.'.$reference,
                'limit' => 1,
            ])
            ->andReturn([[
                'id' => self::ORDER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'order_number' => 'VY-1001',
                'total' => '1500.00',
                'payment_status' => 'pending',
                'payment_reference' => $reference,
            ]]);
    }
}
