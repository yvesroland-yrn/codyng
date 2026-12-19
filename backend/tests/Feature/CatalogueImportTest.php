<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\CatalogueImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class CatalogueImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    public function test_official_file_is_valid_and_complete(): void
    {
        $data = app(CatalogueImporter::class)->load();

        $this->assertStringStartsWith('https://cdn.foreverliving.com/', $data['source']['url']);
        $this->assertCount(84, $data['products']);
        foreach ($data['products'] as $row) {
            $this->assertIsInt($row['price_fcfa'], $row['reference']);
            $this->assertNotEmpty($row['description'], $row['reference']);
            $this->assertNull($row['image_url'], 'aucune URL d\'image officielle connue');
        }
    }

    public function test_command_imports_catalogue_and_removes_demo_products(): void
    {
        $category = ProductCategory::first();
        Product::factory()->for($category, 'category')->create(['reference' => 'DEMO-ALOE-01', 'name' => 'DÉMO']);

        $this->artisan('codyng:import-catalogue')->assertSuccessful();

        $this->assertSame(84, Product::count());
        $this->assertSoftDeleted('products', ['reference' => 'DEMO-ALOE-01']);

        $gel = Product::where('reference', '015')->firstOrFail();
        $this->assertSame('Forever Aloe Vera Gel', $gel->name);
        $this->assertSame('20000.00', $gel->price);
        $this->assertSame('XOF', $gel->currency);
        $this->assertSame('1 L', $gel->format);
        $this->assertSame('Boissons', $gel->category->name);
        $this->assertSame([], $gel->selling_points);
        $this->assertNotNull($gel->last_verified_at);
    }

    public function test_import_is_idempotent_and_keeps_admin_selling_points(): void
    {
        $this->artisan('codyng:import-catalogue')->assertSuccessful();
        Product::where('reference', '015')->first()->update(['selling_points' => ['Validé par l\'admin']]);
        $categories = ProductCategory::count();

        $this->artisan('codyng:import-catalogue')->assertSuccessful();

        $this->assertSame(84, Product::count());
        $this->assertSame($categories, ProductCategory::count());
        $this->assertSame(['Validé par l\'admin'], Product::where('reference', '015')->first()->selling_points);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('codyng:import-catalogue', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, Product::count());
    }

    public function test_invalid_file_is_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'cat');
        file_put_contents($path, json_encode(['source' => [], 'products' => [
            ['reference' => 'A1', 'name' => 'X', 'category' => 'C', 'category_slug' => 'c', 'price_fcfa' => 10],
            ['reference' => 'A1', 'name' => 'Y', 'category' => 'C', 'category_slug' => 'c', 'price_fcfa' => 10],
        ]]));

        $this->expectException(InvalidArgumentException::class);
        app(CatalogueImporter::class)->load($path);
    }
}
