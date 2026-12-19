<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    public function test_any_user_can_browse_and_search_catalog(): void
    {
        $this->actingAsRole(Role::User);
        $category = ProductCategory::first();
        Product::factory()->for($category, 'category')->create(['name' => 'Gel test Aloe']);
        Product::factory()->count(2)->for($category, 'category')->create();

        $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/products?search=Aloe')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/product-categories')->assertOk()->assertJsonCount(7, 'data');
    }

    public function test_regular_user_cannot_modify_catalog(): void
    {
        $this->actingAsRole(Role::SalesRep);
        $category = ProductCategory::first();

        $this->postJson('/api/v1/products', [
            'product_category_id' => $category->id, 'reference' => 'X1', 'name' => 'Interdit',
        ])->assertForbidden();
        $this->postJson('/api/v1/product-categories', ['name' => 'Nouvelle'])->assertForbidden();
    }

    public function test_admin_manages_products_with_unique_reference(): void
    {
        $this->actingAsRole(Role::Admin);
        $category = ProductCategory::first();

        $id = $this->postJson('/api/v1/products', [
            'product_category_id' => $category->id,
            'reference' => 'REF-001',
            'name' => 'Produit officiel',
            'price' => 15000,
            'selling_points' => ['Argument validé par la fiche officielle'],
        ])->assertCreated()->assertJsonPath('data.slug', 'produit-officiel')->json('data.id');

        $this->postJson('/api/v1/products', [
            'product_category_id' => $category->id, 'reference' => 'REF-001', 'name' => 'Doublon',
        ])->assertUnprocessable()->assertJsonValidationErrors('reference');

        $this->patchJson("/api/v1/products/{$id}", ['is_available' => false])
            ->assertOk()->assertJsonPath('data.is_available', false);
        $this->deleteJson("/api/v1/products/{$id}")->assertOk();
    }

    public function test_category_with_products_cannot_be_deleted(): void
    {
        $this->actingAsRole(Role::Admin);
        $product = Product::factory()->create();

        $this->deleteJson("/api/v1/product-categories/{$product->product_category_id}")->assertUnprocessable();
    }

    public function test_activity_logs_are_admin_only(): void
    {
        $this->actingAsRole(Role::SalesRep);
        $this->getJson('/api/v1/activity-logs')->assertForbidden();

        $this->actingAsRole(Role::Admin);
        $this->getJson('/api/v1/activity-logs')->assertOk();
    }

    public function test_reference_data_lists_enums_with_labels(): void
    {
        $this->actingAsRole();
        $this->getJson('/api/v1/reference-data')
            ->assertOk()
            ->assertJsonPath('stages.0.label', 'Nouveau prospect')
            ->assertJsonCount(7, 'message_tones')
            ->assertJsonCount(6, 'sources');
    }
}
