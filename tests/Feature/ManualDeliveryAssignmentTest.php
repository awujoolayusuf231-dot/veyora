<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\NotificationService;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class ManualDeliveryAssignmentTest extends TestCase
{
    public function test_admin_can_assign_a_driver_and_set_a_route_specific_fee_below_five_thousand(): void
    {
        $orderId = '11111111-1111-4111-8111-111111111111';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([[
            'id'=>$orderId,
            'customer_id'=>'22222222-2222-4222-8222-222222222222',
            'order_number'=>'ORD-DELIVERY',
            'payment_status'=>'paid',
            'delivery_fee_on_arrival'=>0,
            'delivery_provider'=>null,
            'delivery_assigned_name'=>null,
            'delivery_assigned_phone'=>null,
        ]]);
        $db->shouldReceive('update')->once()->withArgs(function ($table, $filters, $payload, $token) use ($orderId): bool {
            return $table === 'orders'
                && $filters === ['id'=>'eq.'.$orderId]
                && $payload['delivery_fee_on_arrival'] === 1250.0
                && $payload['delivery_fee_collection_status'] === 'pending'
                && $payload['delivery_provider'] === 'Local Courier'
                && $payload['delivery_assigned_name'] === 'Driver One'
                && $payload['delivery_assigned_phone'] === '08000000000'
                && $token === 'admin-token';
        })->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')
            ->once()
            ->with(
                '22222222-2222-4222-8222-222222222222',
                'Order is being prepared',
                'Your order is now being prepared. Order ORD-DELIVERY.',
                'order',
                route('orders.show', $orderId),
                'order-status:'.$orderId.'::processing'
            )
            ->andReturn(['in_app' => ['status' => 'created']]);
        $notifications->shouldReceive('notify')
            ->once()
            ->withArgs(function (
                string $userId,
                string $title,
                string $message,
                string $type,
                string $actionUrl,
                string $eventKey
            ) use ($orderId): bool {
                return $userId === '22222222-2222-4222-8222-222222222222'
                    && $title === 'Delivery partner and fee update · ORD-DELIVERY'
                    && str_contains($message, 'Logistics: Local Courier.')
                    && str_contains($message, 'Assigned contact: Driver One.')
                    && str_contains($message, 'Phone: 08000000000.')
                    && str_contains($message, 'NGN 1,250.00.')
                    && $type === 'shipping'
                    && $actionUrl === route('orders.show', $orderId)
                    && str_starts_with($eventKey, 'delivery-assignment:'.$orderId.':');
            })
            ->andReturn(['in_app' => ['status' => 'created']]);
        $this->app->instance(NotificationService::class, $notifications);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>[
                'access_token'=>'admin-token',
                'user'=>['id'=>'admin-user'],
                'profile'=>['role'=>'admin'],
            ]])
            ->patch(route('admin.orders.update',$orderId), [
                'status'=>'processing',
                'delivery_fee_on_arrival'=>'1250',
                'delivery_provider'=>'Local Courier',
                'delivery_assigned_name'=>'Driver One',
                'delivery_assigned_phone'=>'08000000000',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');
    }
}
