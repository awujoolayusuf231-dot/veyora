<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\SupabaseData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SupplierProfileVerificationTest extends TestCase
{
    public function test_individual_seller_can_submit_private_identity_document(): void
    {
        Storage::fake('local');
        $inserted = null;
        $database = Mockery::mock(SupabaseData::class);
        $database->shouldReceive('select')->once()->andReturn([]);
        $database->shouldReceive('insert')->once()->withArgs(function ($table, $payload, $token) use (&$inserted): bool {
            $inserted = $payload;
            return $table === 'supplier_profiles'
                && $token === 'supplier-test-token'
                && $payload['account_type'] === 'individual'
                && $payload['verification_status'] === 'pending'
                && isset($payload['identity_document_path']);
        })->andReturn([]);
        $this->app->instance(SupabaseData::class, $database);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->supplierSession())
            ->post(route('supplier.profile.save'), [
                'account_type'=>'individual',
                'legal_name'=>'Ada Seller',
                'business_name'=>'Ada Finds',
                'country'=>'Nigeria',
                'supplier_type'=>'local',
                'business_email'=>'ada@example.test',
                'phone'=>'08012345678',
                'business_address'=>'Ibadan, Oyo State',
                'identity_document'=>UploadedFile::fake()->createWithContent('identity.pdf', "%PDF-1.4\nSeller ID\n"),
            ]);

        $response->assertRedirect(route('supplier.dashboard'));
        self::assertIsArray($inserted);
        self::assertTrue(Storage::disk('local')->exists($inserted['identity_document_path']));
        self::assertStringStartsWith('supplier-verification/supplier-1/', $inserted['identity_document_path']);
    }

    public function test_business_seller_cannot_submit_without_registration_document(): void
    {
        Storage::fake('local');
        $database = Mockery::mock(SupabaseData::class);
        $database->shouldReceive('select')->once()->andReturn([]);
        $database->shouldNotReceive('insert');
        $this->app->instance(SupabaseData::class, $database);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->supplierSession())
            ->from(route('supplier.profile'))
            ->post(route('supplier.profile.save'), [
                'account_type'=>'business',
                'legal_name'=>'Ada Ventures Ltd',
                'business_name'=>'Ada Ventures',
                'country'=>'Nigeria',
                'supplier_type'=>'local',
                'phone'=>'08012345678',
                'business_address'=>'Ibadan, Oyo State',
                'business_registration_number'=>'RC123456',
                'identity_document'=>UploadedFile::fake()->createWithContent('identity.pdf', "%PDF-1.4\nSeller ID\n"),
            ]);

        $response->assertRedirect(route('supplier.profile'));
        $response->assertSessionHasErrors('business_document');
    }

    private function supplierSession(): array
    {
        return [
            'supabase'=>[
                'access_token'=>'supplier-test-token',
                'user'=>['id'=>'supplier-1'],
            ],
        ];
    }
}
