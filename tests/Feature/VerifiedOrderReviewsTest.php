<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\NotificationService;
use App\Services\SupabaseData;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class VerifiedOrderReviewsTest extends TestCase
{
    public function test_buyer_can_review_only_a_seller_in_their_paid_delivered_order(): void
    {
        $orderId = '11111111-1111-4111-8111-111111111111';
        $buyerId = '22222222-2222-4222-8222-222222222222';
        $sellerId = '33333333-3333-4333-8333-333333333333';

        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->andReturnUsing(function (string $table) use ($orderId, $buyerId) {
            return match ($table) {
                'orders'=>[[
                    'id'=>$orderId,'customer_id'=>$buyerId,'status'=>'delivered','payment_status'=>'paid','order_number'=>'ORD-TEST',
                ]],
                'order_items'=>[['id'=>'item-1']],
                'order_reviews'=>[],
                default=>[],
            };
        });
        $db->shouldReceive('adminInsert')->once()->with('order_reviews', Mockery::on(fn($payload) =>
            $payload['order_id']===$orderId
            && $payload['reviewer_id']===$buyerId
            && $payload['reviewee_id']===$sellerId
            && $payload['reviewer_role']==='buyer'
            && $payload['reviewee_role']==='seller'
            && $payload['rating']===5
            && $payload['verified_delivery']===true
        ))->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')->once();
        $this->app->instance(NotificationService::class, $notifications);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>$buyerId],'access_token'=>'buyer-token']])
            ->post(route('orders.reviews.seller',[$orderId,$sellerId]), ['rating'=>5,'review'=>'Excellent service'])
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_reviews_are_rejected_before_order_is_marked_delivered(): void
    {
        $orderId = '11111111-1111-4111-8111-111111111111';
        $buyerId = '22222222-2222-4222-8222-222222222222';
        $sellerId = '33333333-3333-4333-8333-333333333333';
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->andReturn([[
            'id'=>$orderId,'customer_id'=>$buyerId,'status'=>'shipped','payment_status'=>'paid','order_number'=>'ORD-TEST',
        ]]);
        $db->shouldNotReceive('adminInsert');
        $this->app->instance(SupabaseData::class, $db);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>$buyerId],'access_token'=>'buyer-token']])
            ->from('/account')
            ->post(route('orders.reviews.seller',[$orderId,$sellerId]), ['rating'=>4,'review'=>'Not delivered yet'])
            ->assertRedirect('/account')
            ->assertSessionHasErrors('review');
    }

    public function test_rating_must_be_between_one_and_five_stars(): void
    {
        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>'22222222-2222-4222-8222-222222222222']]])
            ->post(route('orders.reviews.seller',[
                '11111111-1111-4111-8111-111111111111',
                '33333333-3333-4333-8333-333333333333',
            ]), ['rating'=>6])
            ->assertSessionHasErrors('rating');
    }
}
