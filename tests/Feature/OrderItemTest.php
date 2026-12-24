<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderItemTest extends TestCase
{
    use RefreshDatabase;

    private function setupOrder(): array
    {
        $admin = $this->createUser(1, 'admin');
        $customer = $this->createCustomer();
        $order = $this->createOrder($admin, $customer);
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $variant = $this->createVariant($product);

        return [$admin, $order, $variant];
    }

    public function test_adding_item_computes_subtotal_and_recalculates_order_total(): void
    {
        [$admin, $order, $variant] = $this->setupOrder();

        $itemId = $this->withHeaders($this->bearer($admin))
            ->postJson("/api/orders/{$order->order_id}/items", [
                'variant_id' => $variant->variant_id,
                'quantity'   => 2,
                'unit_price' => 3.25,
            ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '6.50')
            ->json('data.order_item_id');

        $this->assertEquals(6.50, (float) $order->fresh()->total_amount);

        $this->withHeaders($this->bearer($admin))
            ->getJson("/api/orders/{$order->order_id}/items")
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_updating_and_deleting_item_recalculates_total(): void
    {
        [$admin, $order, $variant] = $this->setupOrder();

        $itemId = $this->withHeaders($this->bearer($admin))
            ->postJson("/api/orders/{$order->order_id}/items", [
                'variant_id' => $variant->variant_id,
                'quantity'   => 2,
                'unit_price' => 3.00,
            ])
            ->json('data.order_item_id');

        $this->withHeaders($this->bearer($admin))
            ->putJson("/api/orders/{$order->order_id}/items/{$itemId}", ['quantity' => 3])
            ->assertOk();

        $this->assertEquals(9.00, (float) $order->fresh()->total_amount);

        $this->withHeaders($this->bearer($admin))
            ->deleteJson("/api/orders/{$order->order_id}/items/{$itemId}")
            ->assertOk();

        $this->assertEquals(0.00, (float) $order->fresh()->total_amount);
    }

    public function test_invalid_payload_returns_validation_error(): void
    {
        [$admin, $order] = $this->setupOrder();

        $this->withHeaders($this->bearer($admin))
            ->postJson("/api/orders/{$order->order_id}/items", [
                'variant_id' => 99999,
                'quantity'   => 0,
                'unit_price' => -1,
            ])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['variant_id', 'quantity', 'unit_price']]);
    }

public function test_guest_and_inventory_cannot_write_items(): void
    {
        [$admin, $order, $variant] = $this->setupOrder();

        $this->getJson("/api/orders/{$order->order_id}/items")->assertStatus(401);
        $this->postJson("/api/orders/{$order->order_id}/items", [])->assertStatus(401);
        $this->putJson("/api/orders/{$order->order_id}/items/1", [])->assertStatus(401);
        $this->deleteJson("/api/orders/{$order->order_id}/items/1")->assertStatus(401);

        $inventory = $this->createUser(4, 'inventory');

        // Inventory can read items but not modify them.
        $this->withHeaders($this->bearer($inventory))
            ->getJson("/api/orders/{$order->order_id}/items")
            ->assertOk();

        $this->withHeaders($this->bearer($inventory))
            ->postJson("/api/orders/{$order->order_id}/items", [
                'variant_id' => $variant->variant_id,
                'quantity'   => 1,
                'unit_price' => 2.50,
            ])
            ->assertStatus(403);

        $this->withHeaders($this->bearer($inventory))
            ->putJson("/api/orders/{$order->order_id}/items/1", ['quantity' => 2])
            ->assertStatus(403);

        $this->withHeaders($this->bearer($inventory))
            ->deleteJson("/api/orders/{$order->order_id}/items/1")
            ->assertStatus(403);
    }

    public function test_cashier_can_manage_items_and_missing_resources_return_404(): void
    {
        $category = $this->createCategory();
        $product = $this->createProduct($category);
        $variant = $this->createVariant($product);
        $cashier = $this->createUser(3, 'cashier');
        $customer = $this->createCustomer();
        $order = $this->createOrder($cashier, $customer);

        $itemId = $this->withHeaders($this->bearer($cashier))
            ->postJson("/api/orders/{$order->order_id}/items", [
                'variant_id' => $variant->variant_id,
                'quantity'   => 1,
                'unit_price' => 2.00,
            ])
            ->assertCreated()
            ->json('data.order_item_id');

        $this->withHeaders($this->bearer($cashier))
            ->putJson("/api/orders/{$order->order_id}/items/{$itemId}", ['quantity' => 2])
            ->assertOk();

        $this->withHeaders($this->bearer($cashier))
            ->deleteJson("/api/orders/{$order->order_id}/items/{$itemId}")
            ->assertOk();

        // Missing order / item -> 404.
        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/orders/99999/items')
            ->assertStatus(404);
        $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/orders/99999/items', [
                'variant_id' => $variant->variant_id,
                'quantity'   => 1,
                'unit_price' => 1,
            ])
            ->assertStatus(404);
        $this->withHeaders($this->bearer($cashier))
            ->putJson("/api/orders/{$order->order_id}/items/99999", ['quantity' => 2])
            ->assertStatus(404);
        $this->withHeaders($this->bearer($cashier))
            ->deleteJson("/api/orders/{$order->order_id}/items/99999")
            ->assertStatus(404);
    }
}
