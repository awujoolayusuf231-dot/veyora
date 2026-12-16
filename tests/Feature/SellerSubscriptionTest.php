<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\Paystack;
use App\Services\SupabaseData;
use Mockery;
use Tests\TestCase;

class SellerSubscriptionTest extends TestCase
{
    public function test_unverified_seller_cannot_start_a_subscription(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([['verification_status'=>'pending']]);
        $db->shouldNotReceive('adminSelect');
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(Paystack::class, Mockery::mock(Paystack::class));

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->from(route('supplier.subscription'))
            ->post(route('supplier.subscription.checkout'), ['plan_id'=>'8c9d4b4d-6d5a-4c63-8dcb-7bcb3b7a9f10']);

        $response->assertRedirect(route('supplier.subscription'));
        $response->assertSessionHasErrors('subscription');
    }

    public function test_seller_cannot_start_a_second_checkout_while_one_is_pending(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([['verification_status'=>'verified']]);
        $db->shouldReceive('adminSelect')->twice()->andReturn(
            [],
            [['id'=>'pending-subscription-1']]
        );
        $db->shouldNotReceive('adminInsert');
        $paystack = Mockery::mock(Paystack::class);
        $paystack->shouldNotReceive('createOrRetrievePlan');
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(Paystack::class, $paystack);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->from(route('supplier.subscription'))
            ->post(route('supplier.subscription.checkout'), ['plan_id'=>'8c9d4b4d-6d5a-4c63-8dcb-7bcb3b7a9f10']);

        $response->assertRedirect(route('supplier.subscription'));
        $response->assertSessionHasErrors('subscription');
    }

    public function test_new_product_listing_requires_an_active_seller_plan(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('seller_subscriptions', Mockery::type('array'))->andReturn([]);
        $db->shouldNotReceive('insert');
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->from(route('supplier.products.create'))
            ->post(route('supplier.products.store'), []);

        $response->assertRedirect(route('supplier.subscription'));
        $response->assertSessionHasErrors('subscription');
    }

    public function test_admin_price_change_clears_immutable_paystack_plan_code(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->andReturn([[
            'id'=>'plan-1','code'=>'growth','amount_ngn'=>10000,'paystack_plan_code'=>'PLN_existing',
        ]]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function($table,$query,$payload): bool {
            return $table === 'seller_subscription_plans'
                && $payload['amount_ngn'] === 12000.0
                && $payload['paystack_plan_code'] === null
                && $payload['product_limit'] === 100
                && $payload['analytics_enabled'] === true;
        })->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>'admin-1']]])
            ->patch(route('admin.subscription-plans.update','plan-1'), [
                'name'=>'Growth','description'=>'Growth tools','amount_ngn'=>12000,
                'product_limit'=>100,'featured_products'=>5,'analytics_enabled'=>1,
                'priority_support'=>0,'active'=>1,'sort_order'=>2,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
    }

    public function test_recurring_webhook_audit_redacts_reusable_authorization_details(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->andReturn([[
            'id'=>'subscription-1','amount_ngn'=>5000,'current_period_end'=>null,
        ]]);
        $db->shouldReceive('adminRpc')->once()->withArgs(function($function,$payload): bool {
            $safe = $payload['p_provider_response'] ?? [];
            return $function === 'confirm_seller_subscription_renewal'
                && ($safe['reference'] ?? '') === 'renewal-ref-1'
                && ($safe['subscription_code'] ?? '') === 'SUB_test'
                && !array_key_exists('authorization', $safe)
                && !array_key_exists('customer', $safe)
                && !array_key_exists('metadata', $safe);
        })->andReturn(['success'=>true]);

        $handled = app(\App\Http\Controllers\SellerSubscriptionController::class)->handleRenewalEvent([
            'event'=>'charge.success',
            'data'=>[
                'reference'=>'renewal-ref-1',
                'amount'=>500000,
                'currency'=>'NGN',
                'status'=>'success',
                'subscription'=>['subscription_code'=>'SUB_test','email_token'=>'private-token'],
                'authorization'=>['authorization_code'=>'AUTH_reusable_secret'],
                'customer'=>['customer_code'=>'CUS_test'],
                'metadata'=>['supplier_id'=>'seller-1'],
            ],
        ], $db);

        self::assertTrue($handled);
    }

    public function test_failed_invoice_webhook_uses_invoice_code_and_redacts_authorization(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->andReturn([[
            'id'=>'subscription-1','amount_ngn'=>5000,'current_period_end'=>null,
        ]]);
        $db->shouldReceive('adminRpc')->once()->withArgs(function($function,$payload): bool {
            $safe = $payload['p_provider_response'] ?? [];
            return $function === 'fail_seller_subscription_renewal'
                && $payload['p_reference'] === 'PAYSTACK-INV-INV_test_123'
                && !array_key_exists('authorization', $safe)
                && !array_key_exists('customer', $safe)
                && !array_key_exists('subscription', $safe);
        })->andReturn(['success'=>true]);

        $handled = app(\App\Http\Controllers\SellerSubscriptionController::class)->handleRenewalEvent([
            'event'=>'invoice.payment_failed',
            'data'=>[
                'invoice_code'=>'INV_test_123',
                'subscription'=>['subscription_code'=>'SUB_test','email_token'=>'private-token'],
                'authorization'=>['authorization_code'=>'AUTH_reusable_secret'],
                'customer'=>['customer_code'=>'CUS_test'],
            ],
        ], $db);

        self::assertTrue($handled);
    }

    public function test_seller_can_cancel_expired_remote_auto_renewal(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->andReturn([[
            'id'=>'subscription-1',
            'current_period_end'=>'2026-12-01T00:00:00Z',
            'paystack_subscription_code'=>'SUB_test',
            'paystack_email_token'=>'email-token',
        ]]);
        $db->shouldReceive('adminUpdate')->once()->withArgs(function($table,$query,$payload): bool {
            return $table === 'seller_subscriptions'
                && $payload['auto_renew'] === false
                && $payload['status'] === 'expired'
                && $payload['cancel_at_period_end'] === false;
        })->andReturn([]);
        $paystack = Mockery::mock(Paystack::class);
        $paystack->shouldReceive('disableSubscription')->once()->with('SUB_test','email-token')->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(Paystack::class, $paystack);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->sellerSession())
            ->from(route('supplier.subscription'))
            ->post(route('supplier.subscription.cancel'));

        $response->assertRedirect(route('supplier.subscription'));
        $response->assertSessionHas('status');
    }

    private function sellerSession(): array
    {
        return ['supabase'=>[
            'access_token'=>'seller-token',
            'user'=>['id'=>'seller-1','email'=>'seller@example.test'],
        ]];
    }
}
