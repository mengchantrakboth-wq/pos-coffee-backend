<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_require_authentication(): void
    {
        $this->getJson('/api/products')->assertStatus(401);
    }

    public function test_catalog_write_roles_and_product_crud(): void
    {
        $category = $this->createCategory('Drinks');
        $cashier = $this->createUser(3, 'cashier');
        $inventory = $this->createUser(4, 'inventory');

        $payload = [
            'name'        => 'Latte',
            'category_id' => $category->category_id,
            'base_price'  => 3.50,
        ];

        $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/products', $payload)
            ->assertStatus(403);

        $productId = $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/products', $payload)
            ->assertCreated()
            ->json('data.product_id');

        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/products')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeaders($this->bearer($inventory))
            ->putJson("/api/products/{$productId}", ['base_price' => 4.00])
            ->assertOk()
            ->assertJsonPath('data.base_price', '4.00');

        $this->withHeaders($this->bearer($inventory))
            ->deleteJson("/api/products/{$productId}")
            ->assertOk();

        $this->assertDatabaseMissing('products', ['product_id' => $productId]);
    }

    public function test_product_show_loads_relations(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $this->createVariant($product);
        $user = $this->createUser(3, 'cashier');

        $this->withHeaders($this->bearer($user))
            ->getJson("/api/products/{$product->product_id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['product_id', 'categories', 'variants', 'recipe_items']]);
    }

public function test_guest_cannot_write_products_and_missing_product_returns_404(): void
    {
        $this->postJson('/api/products', [])->assertStatus(401);
        $this->putJson('/api/products/1', [])->assertStatus(401);
        $this->deleteJson('/api/products/1')->assertStatus(401);

        $admin = $this->createUser(1, 'admin');
        $this->withHeaders($this->bearer($admin))->getJson('/api/products/99999')->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->deleteJson('/api/products/99999')->assertStatus(404);
    }

    public function test_product_validation_and_admin_manager_write_access(): void
    {
        $category = $this->createCategory();
        $admin = $this->createUser(1, 'admin');

        $this->withHeaders($this->bearer($admin))
            ->postJson('/api/products', [
                'name'        => '',
                'category_id' => 99999,
                'base_price'  => -5,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['name', 'category_id', 'base_price']]);

        foreach ([1, 2] as $roleId) {
            $user = $this->createUser($roleId, 'pwriter'.$roleId);

            $this->withHeaders($this->bearer($user))
                ->postJson('/api/products', [
                    'name'        => 'Product'.$roleId,
                    'category_id' => $category->category_id,
                    'base_price'  => 2.00,
                ])
                ->assertCreated()
                ->assertJsonPath('data.is_active', true);
        }
    }
}
