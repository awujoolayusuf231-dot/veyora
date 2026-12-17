<?php

namespace Tests\Feature;

use App\Services\NotificationService;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class PaystackNotificationRetryTest extends TestCase
{
    private const ORDER_ID = 'c0d479d0-4820-4b89-9d6f-4e9088af4620';

    private const CUSTOMER_ID = 'a0d479d0-4820-4b89-9d6f-4e9088af4621';

    private const SUPPLIER_ID = 'b0d479d0-4820-4b89-9d6f-4e9088af4622';

    protected function setUp(): void
    {
        parent::setUp();

        // The webhook requires a configured secret before it will accept a signature.
        // Use a fake test-only value; the gateway itself is mocked in these tests.
        config(['paystack.secret_key' => 'sk_test_veyora_webhook_tests_only']);
    }

    public function test_repeated_successful_payment_webhook_retries_idempotent_order_notifications(): void
    {
        $reference = 'paystack-reference-1001';
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('validWebhookSignature')->once()->andReturn(true);
        $gateway->shouldNotReceive('verify');

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', Mockery::on(fn (array $query) => ($query['select'] ?? null) === 'id'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference))
            ->andReturn([['id' => self::ORDER_ID]]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', Mockery::on(fn (array $query) => ($query['select'] ?? null) === 'id,customer_id,order_number,total,payment_status,payment_reference'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference))
            ->andReturn([[
                'id' => self::ORDER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'order_number' => 'VY-1001',
                'total' => '1500.00',
                'payment_status' => 'paid',
                'payment_reference' => $reference,
            ]]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('order_items', Mockery::type('array'))
            ->andReturn([['supplier_id' => self::SUPPLIER_ID]]);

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
            ->andReturn(['in_app' => ['status' => 'duplicate']]);
        $notifications->shouldReceive('notify')
            ->once()
            ->with(
                self::SUPPLIER_ID,
                'You have a new paid order',
                'Order VY-1001 includes one or more of your products. Open your seller workspace to review fulfilment.',
                'order',
                route('supplier.orders'),
                'new-paid-order:'.self::ORDER_ID
            )
            ->andReturn(['in_app' => ['status' => 'duplicate']]);

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->postJson(route('payments.paystack.webhook'), [
            'event' => 'charge.success',
            'data' => ['reference' => $reference],
        ], ['x-paystack-signature' => 'test-signature'])
            ->assertOk()
            ->assertJsonPath('received', true);
    }

    public function test_failed_payment_webhook_never_confirms_or_notifies_the_order(): void
    {
        $reference = 'paystack-reference-failed-1002';
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('validWebhookSignature')->once()->andReturn(true);
        $gateway->shouldReceive('verify')->once()->with($reference)->andReturn([
            'status' => 'failed',
            'currency' => 'NGN',
            'amount' => 150000,
            'reference' => $reference,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('orders', Mockery::on(
            fn (array $query) => ($query['select'] ?? null) === 'id'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference
        ))->andReturn([['id' => self::ORDER_ID]]);
        $db->shouldReceive('adminSelect')->once()->with('orders', Mockery::on(
            fn (array $query) => ($query['select'] ?? null) === 'id,customer_id,order_number,total,payment_status,payment_reference'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference
        ))->andReturn([[
            'id' => self::ORDER_ID,
            'customer_id' => self::CUSTOMER_ID,
            'order_number' => 'VY-1002',
            'total' => '1500.00',
            'payment_status' => 'pending',
            'payment_reference' => $reference,
        ]]);
        $db->shouldReceive('adminUpdate')
            ->once()
            ->with('orders', ['id' => 'eq.'.self::ORDER_ID], ['payment_status' => 'failed']);
        $db->shouldNotReceive('adminRpc');

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->postJson(route('payments.paystack.webhook'), [
            'event' => 'charge.success',
            'data' => ['reference' => $reference],
        ], ['x-paystack-signature' => 'test-signature'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Payment could not be verified.');
    }

    public function test_successful_provider_response_with_wrong_amount_is_not_confirmed(): void
    {
        $reference = 'paystack-reference-wrong-amount-1003';
        $gateway = Mockery::mock(PaymentGatewayInterface::class);
        $gateway->shouldReceive('validWebhookSignature')->once()->andReturn(true);
        $gateway->shouldReceive('verify')->once()->with($reference)->andReturn([
            'status' => 'success',
            'currency' => 'NGN',
            'amount' => 149999,
            'reference' => $reference,
        ]);

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('orders', Mockery::on(
            fn (array $query) => ($query['select'] ?? null) === 'id'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference
        ))->andReturn([['id' => self::ORDER_ID]]);
        $db->shouldReceive('adminSelect')->once()->with('orders', Mockery::on(
            fn (array $query) => ($query['select'] ?? null) === 'id,customer_id,order_number,total,payment_status,payment_reference'
                && ($query['payment_reference'] ?? null) === 'eq.'.$reference
        ))->andReturn([[
            'id' => self::ORDER_ID,
            'customer_id' => self::CUSTOMER_ID,
            'order_number' => 'VY-1003',
            'total' => '1500.00',
            'payment_status' => 'pending',
            'payment_reference' => $reference,
        ]]);
        $db->shouldNotReceive('adminUpdate');
        $db->shouldNotReceive('adminRpc');

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');

        $this->app->instance(PaymentGatewayInterface::class, $gateway);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->postJson(route('payments.paystack.webhook'), [
            'event' => 'charge.success',
            'data' => ['reference' => $reference],
        ], ['x-paystack-signature' => 'test-signature'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Payment could not be verified.');
    }
}
