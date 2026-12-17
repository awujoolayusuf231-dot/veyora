<?php

namespace Tests\Feature;

use App\Services\NotificationService;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class AdminOrderNotificationsTest extends TestCase
{
    private const ADMIN_TOKEN = 'admin-access-token';

    private const ORDER_ID = 'c0d479d0-4820-4b89-9d6f-4e9088af4620';

    private const CUSTOMER_ID = 'a0d479d0-4820-4b89-9d6f-4e9088af4621';

    public function test_admin_order_status_transition_notifies_the_customer_idempotently(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')
            ->once()
            ->with('orders', Mockery::on(fn (array $query) => ($query['id'] ?? null) === 'eq.'.self::ORDER_ID), self::ADMIN_TOKEN)
            ->andReturn([[
                'id' => self::ORDER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'order_number' => 'VY-1001',
                'payment_status' => 'paid',
                'status' => 'processing',
            ]]);
        $db->shouldReceive('update')
            ->once()
            ->with('orders', ['id' => 'eq.'.self::ORDER_ID], Mockery::on(fn (array $payload) => $payload['status'] === 'shipped'), self::ADMIN_TOKEN)
            ->andReturn([]);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')
            ->once()
            ->with(
                self::CUSTOMER_ID,
                'Your order has shipped',
                'Your order is on its way. Order VY-1001.',
                'shipping',
                route('orders.show', self::ORDER_ID),
                'order-status:'.self::ORDER_ID.':processing:shipped'
            )
            ->andReturn(['in_app' => ['status' => 'created']]);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $response = $this->withoutMiddleware()
            ->withSession($this->adminSession())
            ->patch(route('admin.orders.update', self::ORDER_ID), ['status' => 'shipped']);

        $response->assertRedirect()
            ->assertSessionHas('status', 'Order status and delivery details updated.');
    }

    public function test_unchanged_admin_order_status_does_not_send_duplicate_notification(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id' => self::ORDER_ID,
            'customer_id' => self::CUSTOMER_ID,
            'order_number' => 'VY-1001',
            'payment_status' => 'paid',
            'status' => 'shipped',
        ]]);
        $db->shouldReceive('update')->once()->andReturn([]);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldNotReceive('notify');
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $this->withoutMiddleware()
            ->withSession($this->adminSession())
            ->patch(route('admin.orders.update', self::ORDER_ID), ['status' => 'shipped'])
            ->assertRedirect();
    }

    public function test_admin_shipment_assignment_uses_the_shared_notification_service(): void
    {
        $supplierId = 'b0d479d0-4820-4b89-9d6f-4e9088af4622';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('orders', Mockery::type('array'))
            ->andReturn([[
                'id' => self::ORDER_ID,
                'customer_id' => self::CUSTOMER_ID,
                'order_number' => 'VY-1001',
                'payment_status' => 'paid',
            ]]);
        $db->shouldReceive('select')
            ->once()
            ->with('order_items', Mockery::type('array'), self::ADMIN_TOKEN)
            ->andReturn([['id' => 'item-1', 'supplier_id' => $supplierId]]);
        $db->shouldReceive('adminSelect')
            ->once()
            ->with('shipments', Mockery::type('array'))
            ->andReturn([]);
        $db->shouldReceive('insert')
            ->once()
            ->with('shipments', Mockery::on(fn (array $payload) => $payload['order_id'] === self::ORDER_ID
                && $payload['supplier_id'] === $supplierId), self::ADMIN_TOKEN)
            ->andReturn([]);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')
            ->once()
            ->with(
                self::CUSTOMER_ID,
                'Shipment assigned to your order',
                'A delivery partner has been assigned to order VY-1001. Tracking details will appear as soon as they are available.',
                'order',
                route('orders.show', self::ORDER_ID),
                'shipment-assigned:'.self::ORDER_ID.':'.$supplierId
            )
            ->andReturn(['in_app' => ['status' => 'created']]);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $response = $this->withoutMiddleware()
            ->withSession($this->adminSession())
            ->post(route('admin.shipments.store', self::ORDER_ID), ['supplier_id' => $supplierId]);

        $response->assertRedirect()
            ->assertSessionHas('status', 'Shipment assigned and the customer inbox was updated.');
    }

    private function adminSession(): array
    {
        return [
            'supabase' => [
                'access_token' => self::ADMIN_TOKEN,
                'user' => ['id' => 'admin-user'],
                'profile' => ['role' => 'admin'],
            ],
        ];
    }
}
