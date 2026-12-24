<?php

namespace Tests\Feature;

use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductVariantTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_variant_routes_require_authentication(): void
    {
        $this->getJson('/api/variants')->assertStatus(401);
        $this->getJson('/api/variants/1')->assertStatus(401);
        $this->postJson('/api/variants', [])->assertStatus(401);
        $this->putJson('/api/variants/1', [])->assertStatus(401);
        $this->patchJson('/api/variants/1', [])->assertStatus(401);
        $this->deleteJson('/api/variants/1')->assertStatus(401);
    }

    public function test_every_role_can_read_variants(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $variant = $this->createVariant($product);

        foreach ([1, 2, 3, 4] as $roleId) {
            $user = $this->createUser($roleId, 'role'.$roleId);

            $this->withHeaders($this->bearer($user))
                ->getJson('/api/variants?product_id='.$product->product_id)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.variant_id', $variant->variant_id);

            $this->withHeaders($this->bearer($user))
                ->getJson("/api/variants/{$variant->variant_id}")
                ->assertOk()
                ->assertJsonPath('data.product.product_id', $product->product_id);
        }
    }

    public function test_variant_creation_allowed_for_admin_manager_and_inventory_only(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);

        // Cashier is forbidden from writing catalog.
        $cashier = $this->createUser(3, 'cashier');
        $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/variants', [
                'product_id' => $product->product_id,
                'size_name'  => 'Large',
            ])
            ->assertStatus(403);

        foreach ([1, 2, 4] as $i => $roleId) {
            $user = $this->createUser($roleId, 'writer'.$roleId);

            $this->withHeaders($this->bearer($user))
                ->postJson('/api/variants', [
                    'product_id'     => $product->product_id,
                    'size_name'      => 'Size'.$roleId,
                    'price_modifier' => 0.50 * ($i + 1),
                ])
                ->assertCreated()
                ->assertJsonPath('data.size_name', 'Size'.$roleId)
                ->assertJsonPath('data.product.product_id', $product->product_id);
        }
    }

    public function test_cashier_cannot_update_or_delete_variant(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $variant = $this->createVariant($product);
        $cashier = $this->createUser(3, 'cashier');

        $this->withHeaders($this->bearer($cashier))
            ->putJson("/api/variants/{$variant->variant_id}", ['price_modifier' => 1])
            ->assertStatus(403);

        $this->withHeaders($this->bearer($cashier))
            ->patchJson("/api/variants/{$variant->variant_id}", ['price_modifier' => 1])
            ->assertStatus(403);

        $this->withHeaders($this->bearer($cashier))
            ->deleteJson("/api/variants/{$variant->variant_id}")
            ->assertStatus(403);
    }

    public function test_variant_validation_rules(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $inventory = $this->createUser(4, 'inventory');

        // Missing fields.
        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/variants', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['product_id', 'size_name']]);

        // Non-existent product.
        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/variants', [
                'product_id' => 99999,
                'size_name'  => 'Large',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.product_id.0', 'The selected product id is invalid.');

        // Null price_modifier must be a validation error, not a 500 from NOT NULL column.
        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/variants', [
                'product_id'     => $product->product_id,
                'size_name'      => 'Medium',
                'price_modifier' => null,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['price_modifier']]);

        // Omitted price_modifier defaults to 0.00.
        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/variants', [
                'product_id' => $product->product_id,
                'size_name'  => 'Medium',
            ])
            ->assertCreated()
            ->assertJsonPath('data.price_modifier', '0.00');

        // Duplicate size per product.
        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/variants', [
                'product_id' => $product->product_id,
                'size_name'  => 'Medium',
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['size_name']]);
    }

    public function test_variant_update_and_duplicate_size_guard(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $small = $this->createVariant($product, 'Small');
        $large = $this->createVariant($product, 'Large');
        $inventory = $this->createUser(4, 'inventory');

        // PATCH works and keeps product relation.
        $this->withHeaders($this->bearer($inventory))
            ->patchJson("/api/variants/{$large->variant_id}", ['price_modifier' => 1.25])
            ->assertOk()
            ->assertJsonPath('data.price_modifier', '1.25')
            ->assertJsonPath('data.product.product_id', $product->product_id);

        // Updating to a size that already exists for the product fails.
        $this->withHeaders($this->bearer($inventory))
            ->putJson("/api/variants/{$large->variant_id}", ['size_name' => 'Small'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['size_name']]);

        // Updating a variant with its own current size is allowed (unique ignore works).
        $this->withHeaders($this->bearer($inventory))
            ->putJson("/api/variants/{$small->variant_id}", [
                'size_name'      => 'Small',
                'price_modifier' => 0.10,
            ])
            ->assertOk();
    }

    public function test_missing_variant_returns_404_for_show_update_delete(): void
    {
        $admin = $this->createUser(1, 'admin');

        $this->withHeaders($this->bearer($admin))->getJson('/api/variants/99999')->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->putJson('/api/variants/99999', ['size_name' => 'X'])->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->deleteJson('/api/variants/99999')->assertStatus(404);
    }

    public function test_index_filters_by_product(): void
    {
        $category = $this->createCategory();
        $productA = $this->createProduct($category, 'Coffee');
        $productB = $this->createProduct($category, 'Tea');
        $this->createVariant($productA, 'Small');
        $this->createVariant($productB, 'Small');
        $admin = $this->createUser(1, 'admin');

        $this->withHeaders($this->bearer($admin))
            ->getJson('/api/variants?product_id='.$productA->product_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_id', $productA->product_id);

        $this->withHeaders($this->bearer($admin))
            ->getJson('/api/variants')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_delete_variant_and_guard_when_used_in_order(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $unused = $this->createVariant($product, 'Small');
        $used = $this->createVariant($product, 'Large');
        $inventory = $this->createUser(4, 'inventory');

        $this->withHeaders($this->bearer($inventory))
            ->deleteJson("/api/variants/{$unused->variant_id}")
            ->assertOk();
        $this->assertDatabaseMissing('product_variants', ['variant_id' => $unused->variant_id]);

        $admin = $this->createUser(1, 'admin');
        $customer = $this->createCustomer();
        $order = $this->createOrder($admin, $customer);

        OrderItem::create([
            'order_id'   => $order->order_id,
            'variant_id' => $used->variant_id,
            'quantity'   => 1,
            'unit_price' => 2.50,
            'subtotal'   => 2.50,
        ]);

        $this->withHeaders($this->bearer($inventory))
            ->deleteJson("/api/variants/{$used->variant_id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('product_variants', ['variant_id' => $used->variant_id]);
    }
}
