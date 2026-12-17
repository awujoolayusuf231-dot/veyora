<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\NotificationService;
use App\Services\SupabaseData;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class AdminSellerApplicationTest extends TestCase
{
    public function test_only_admin_approval_promotes_customer_to_supplier(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('supplier-verification/customer-1/identity.pdf', 'identity');
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('supplier_profiles', Mockery::type('array'))->andReturn([[
            'id'=>'customer-1','account_type'=>'individual','legal_name'=>'Test Customer',
            'phone'=>'08000000000','business_address'=>'Lagos',
            'identity_document_path'=>'supplier-verification/customer-1/identity.pdf',
            'business_document_path'=>null,'verification_status'=>'pending',
        ]]);
        $db->shouldReceive('adminSelect')->once()->with('profiles', Mockery::type('array'))->andReturn([[
            'id'=>'customer-1','role'=>'customer',
        ]]);
        $db->shouldReceive('adminUpdate')->once()->with('profiles', ['id'=>'eq.customer-1'], ['role'=>'supplier'])->andReturn([]);
        $db->shouldReceive('adminUpdate')->once()->with('supplier_profiles', ['id'=>'eq.customer-1'], Mockery::on(fn($payload) => $payload['verification_status']==='verified' && $payload['verification_reviewed_by']==='admin-1'))->andReturn([]);
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')->once()->with(
            'customer-1',
            'Seller application approved',
            'Your Veyora seller application has been approved. Seller tools are now available in your account.',
            'supplier',
            route('supplier.dashboard'),
            'seller-application:customer-1:pending:verified'
        )->andReturn(['in_app' => ['status' => 'created']]);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>'admin-1']]])
            ->patch(route('admin.suppliers.update','customer-1'), [
                'verification_status'=>'verified','verification_notes'=>'Documents checked',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
    }

    public function test_rejection_does_not_grant_seller_role(): void
    {
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('adminSelect')->once()->with('supplier_profiles', Mockery::type('array'))->andReturn([[
            'id'=>'customer-1','account_type'=>'individual','legal_name'=>'Test Customer',
            'phone'=>'08000000000','business_address'=>'Lagos',
            'identity_document_path'=>null,'business_document_path'=>null,'verification_status'=>'pending',
        ]]);
        $db->shouldReceive('adminUpdate')->once()->with('supplier_profiles', ['id'=>'eq.customer-1'], Mockery::on(fn($payload) => $payload['verification_status']==='rejected'))->andReturn([]);
        $db->shouldReceive('adminSelect')->once()->with('profiles', Mockery::type('array'))->andReturn([['id'=>'customer-1','role'=>'customer']]);
        $db->shouldNotReceive('adminUpdate')->with('profiles', Mockery::any(), Mockery::any());
        $notifications = Mockery::mock(NotificationService::class);
        $notifications->shouldReceive('notify')->once()->with(
            'customer-1',
            'Seller application update',
            'Your seller application needs attention. Unable to verify identity',
            'supplier',
            route('seller.application'),
            'seller-application:customer-1:pending:rejected'
        )->andReturn(['in_app' => ['status' => 'created']]);
        $this->app->instance(SupabaseData::class, $db);
        $this->app->instance(NotificationService::class, $notifications);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>['user'=>['id'=>'admin-1']]])
            ->patch(route('admin.suppliers.update','customer-1'), [
                'verification_status'=>'rejected','verification_notes'=>'Unable to verify identity',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');
    }
}
