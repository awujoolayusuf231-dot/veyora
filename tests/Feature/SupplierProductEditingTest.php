<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureSupabaseAuthenticated;
use App\Services\SupabaseData;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class SupplierProductEditingTest extends TestCase
{
    public function test_update_keeps_safe_urls_and_adds_validated_uploaded_images(): void
    {
        Storage::fake('public');
        $updated = null;
        $this->bindUpdateDatabase([
            'id' => 'product-1',
            'image_url' => 'https://images.example.test/existing.jpg',
            'gallery_images' => ['https://images.example.test/existing.jpg'],
        ], $updated);

        $response = $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->supplierSession())
            ->patch('/supplier/products/product-1', $this->validProductInput([
                'image_urls' => "https://images.example.test/existing.jpg\njavascript:alert(1)",
                'images' => [$this->pngUpload()],
            ]));

        $response->assertRedirect(route('supplier.products'));
        self::assertIsArray($updated);
        self::assertSame('https://images.example.test/existing.jpg', $updated['image_url']);
        self::assertCount(2, $updated['gallery_images']);
        self::assertContains('https://images.example.test/existing.jpg', $updated['gallery_images']);
        self::assertStringNotContainsString('javascript:', implode("\n", $updated['gallery_images']));
        self::assertCount(1, Storage::disk('public')->allFiles('products'));
    }

    public function test_update_preserves_existing_gallery_when_image_urls_are_omitted(): void
    {
        $updated = null;
        $existingGallery = [
            'https://images.example.test/main.jpg',
            '/storage/products/secondary.jpg',
        ];
        $this->bindUpdateDatabase([
            'id' => 'product-1',
            'image_url' => $existingGallery[0],
            'gallery_images' => json_encode($existingGallery),
        ], $updated);

        $this->withoutMiddleware(EnsureSupabaseAuthenticated::class)
            ->withSession($this->supplierSession())
            ->patch('/supplier/products/product-1', $this->validProductInput())
            ->assertRedirect(route('supplier.products'));

        self::assertIsArray($updated);
        self::assertSame($existingGallery, $updated['gallery_images']);
        self::assertSame($existingGallery[0], $updated['image_url']);
    }

    private function bindUpdateDatabase(array $product, ?array &$updated): void
    {
        $database = Mockery::mock(SupabaseData::class);
        $database->shouldReceive('select')
            ->once()
            ->with('products', Mockery::type('array'), 'supplier-test-token')
            ->andReturn([$product]);
        $database->shouldReceive('update')
            ->once()
            ->withArgs(function ($table, $query, $payload, $token) use (&$updated): bool {
                $updated = $payload;

                return $table === 'products'
                    && $query === ['id' => 'eq.product-1', 'supplier_id' => 'eq.supplier-1']
                    && $token === 'supplier-test-token';
            })
            ->andReturn([]);

        $this->app->instance(SupabaseData::class, $database);
    }

    private function supplierSession(): array
    {
        return [
            'supabase' => [
                'access_token' => 'supplier-test-token',
                'user' => ['id' => 'supplier-1'],
            ],
        ];
    }

    private function validProductInput(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Updated product',
            'description' => 'Updated description',
            'price' => 2500,
            'stock_quantity' => 4,
            'origin_country' => 'Nigeria',
            'shipping_info' => 'Ships in 3 days',
            'variant_lines' => 'Size: S, M',
        ], $overrides);
    }

    private function pngUpload(): UploadedFile
    {
        $content = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC');

        return UploadedFile::fake()->createWithContent('uploaded.png', $content);
    }
}
