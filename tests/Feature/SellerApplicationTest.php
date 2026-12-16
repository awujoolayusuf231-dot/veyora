<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\SupabaseData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SellerApplicationTest extends TestCase
{
    public function test_customer_can_submit_application_without_being_promoted_to_seller(): void
    {
        Storage::fake('local');
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([]);
        $db->shouldReceive('insert')->once()->withArgs(function($table,$payload,$token): bool {
            return $table === 'supplier_profiles'
                && $payload['id'] === 'customer-1'
                && $payload['verification_status'] === 'pending'
                && isset($payload['identity_document_path'])
                && $token === 'customer-token'
                && !array_key_exists('role', $payload);
        })->andReturn([]);
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>[
                'access_token'=>'customer-token',
                'user'=>['id'=>'customer-1','email'=>'customer@example.test'],
                'profile'=>['role'=>'customer','full_name'=>'Test Customer'],
            ]])
            ->post(route('seller.application.submit'), [
                'account_type'=>'individual','legal_name'=>'Test Customer','business_name'=>'Test Store',
                'country'=>'Nigeria','supplier_type'=>'local','phone'=>'08000000000',
                'business_address'=>'Lagos, Nigeria',
                'identity_document'=>UploadedFile::fake()->create('identity.pdf',100,'application/pdf'),
            ]);

        $response->assertRedirect(route('seller.application'));
        $response->assertSessionHas('status');
    }

    public function test_business_application_requires_registration_document(): void
    {
        Storage::fake('local');
        $db = Mockery::mock(SupabaseData::class);
        $db->shouldReceive('select')->once()->andReturn([]);
        $db->shouldNotReceive('insert');
        $this->app->instance(SupabaseData::class, $db);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession(['supabase'=>[
                'access_token'=>'customer-token',
                'user'=>['id'=>'customer-1'],
                'profile'=>['role'=>'customer'],
            ]])
            ->from(route('seller.application'))
            ->post(route('seller.application.submit'), [
                'account_type'=>'business','legal_name'=>'Test Owner','country'=>'Nigeria',
                'supplier_type'=>'local','phone'=>'08000000000','business_address'=>'Lagos',
                'business_registration_number'=>'BN12345',
                'identity_document'=>UploadedFile::fake()->create('identity.pdf',100,'application/pdf'),
            ]);

        $response->assertRedirect(route('seller.application'));
        $response->assertSessionHasErrors('business_document');
    }
}
