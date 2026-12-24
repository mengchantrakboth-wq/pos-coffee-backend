<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_orders_require_authentication(): void
    {
        $this->getJson('/api/orders')->assertStatus(401);
    }

    public function test_cashier_can_create_list_show_and_update_order(): void
    {
        $cashier = $this->createUser(3, 'cashier');
        $customer = $this->createCustomer();

        $orderId = $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/orders', [
                'customer_id'  => $customer->customer_id,
                'order_type'   => 'dine-in',
                'total_amount' => 0,
            ])
            ->assertCreated()
            ->json('order.order_id');

        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/orders')
            ->assertOk()
            ->assertJsonPath('data.0.order_id', $orderId);

        $this->withHeaders($this->bearer($cashier))
            ->getJson("/api/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('order_id', $orderId);

        $this->withHeaders($this->bearer($cashier))
            ->putJson("/api/orders/{$orderId}", ['order_status' => 'preparing'])
            ->assertOk()
            ->assertJsonPath('order.order_status', 'preparing');

        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/orders/today')
            ->assertOk()
            ->assertJsonCount(1);

        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/orders/status/preparing')
            ->assertOk()
            ->assertJsonCount(1);
    }

    public function test_inventory_role_cannot_create_order(): void
    {
        $inventory = $this->createUser(4, 'inventory');
        $customer = $this->createCustomer();

        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/orders', [
                'customer_id'  => $customer->customer_id,
                'order_type'   => 'takeaway',
                'total_amount' => 0,
            ])
            ->assertStatus(403);
    }

    public function test_only_admin_or_manager_can_delete_order(): void
    {
        $cashier = $this->createUser(3, 'cashier');
        $manager = $this->createUser(2, 'manager');
        $customer = $this->createCustomer();
        $order = $this->createOrder($cashier, $customer);

        $this->withHeaders($this->bearer($cashier))
            ->deleteJson("/api/orders/{$order->order_id}")
            ->assertStatus(403);

        $this->withHeaders($this->bearer($manager))
            ->deleteJson("/api/orders/{$order->order_id}")
            ->assertOk();
    }

    public function test_order_validation_returns_standard_json(): void
    {
        $cashier = $this->createUser(3, 'cashier');

        $this->withHeaders($this->bearer($cashier))
            ->post('/api/orders', ['order_type' => 'invalid-type'])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['order_type', 'total_amount']]);
    }

public function test_guest_cannot_access_orders_and_inventory_cannot_modify(): void
    {
        $this->getJson('/api/orders')->assertStatus(401);
        $this->postJson('/api/orders', [])->assertStatus(401);
        $this->putJson('/api/orders/1', [])->assertStatus(401);
        $this->deleteJson('/api/orders/1')->assertStatus(401);

        $inventory = $this->createUser(4, 'inventory');
        $customer = $this->createCustomer();
        $cashier = $this->createUser(3, 'cashier');
        $order = $this->createOrder($cashier, $customer);

        // Inventory can read orders but not modify them.
        $this->withHeaders($this->bearer($inventory))->getJson('/api/orders')->assertOk();
        $this->withHeaders($this->bearer($inventory))
            ->putJson("/api/orders/{$order->order_id}", ['order_status' => 'preparing'])
            ->assertStatus(403);
        $this->withHeaders($this->bearer($inventory))
            ->deleteJson("/api/orders/{$order->order_id}")
            ->assertStatus(403);
    }

    public function test_missing_order_returns_404_and_status_validation(): void
    {
        $admin = $this->createUser(1, 'admin');
        $customer = $this->createCustomer();
        $order = $this->createOrder($admin, $customer);

        $this->withHeaders($this->bearer($admin))->getJson('/api/orders/99999')->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->putJson('/api/orders/99999', ['order_status' => 'ready'])->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->deleteJson('/api/orders/99999')->assertStatus(404);

        $this->withHeaders($this->bearer($admin))
            ->putJson("/api/orders/{$order->order_id}", ['order_status' => 'not-a-status'])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['order_status']]);
    }
}
