<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_require_authentication(): void
    {
        $this->getJson('/api/categories')->assertStatus(401);
    }

    public function test_can_list_and_create_category(): void
    {
        $cashier = $this->createUser(3, 'cashier');

        $this->createCategory('Drinks');

        $this->withHeaders($this->bearer($cashier))
            ->getJson('/api/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Cashier cannot write catalog.
        $this->withHeaders($this->bearer($cashier))
            ->postJson('/api/categories', ['name' => 'Food'])
            ->assertStatus(403);

        $inventory = $this->createUser(4, 'inventory');

        $this->withHeaders($this->bearer($inventory))
            ->postJson('/api/categories', ['name' => 'Food'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Food');
    }

    public function test_category_validation_returns_standard_json(): void
    {
        $admin = $this->createUser(1, 'admin');
        $this->createCategory('Drinks');

        // No Accept header on purpose: api/* must still render JSON.
        $this->withHeaders($this->bearer($admin))
            ->post('/api/categories', ['name' => 'Drinks'])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors' => ['name']]);
    }

    public function test_category_update_and_delete_guard(): void
    {
        $admin = $this->createUser(1, 'admin');
        $category = $this->createCategory('Drinks');

        $this->withHeaders($this->bearer($admin))
            ->putJson("/api/categories/{$category->category_id}", ['name' => 'Beverages'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Beverages');

        $this->createProduct($category);

        $this->withHeaders($this->bearer($admin))
            ->deleteJson("/api/categories/{$category->category_id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('categories', ['category_id' => $category->category_id]);
    }

public function test_guest_cannot_write_categories_and_missing_category_returns_404(): void
    {
        $this->postJson('/api/categories', ['name' => 'X'])->assertStatus(401);
        $this->putJson('/api/categories/1', ['name' => 'X'])->assertStatus(401);
        $this->deleteJson('/api/categories/1')->assertStatus(401);

        $admin = $this->createUser(1, 'admin');
        $this->withHeaders($this->bearer($admin))->getJson('/api/categories/99999')->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->putJson('/api/categories/99999', ['name' => 'X'])->assertStatus(404);
        $this->withHeaders($this->bearer($admin))->deleteJson('/api/categories/99999')->assertStatus(404);
    }

    public function test_manager_and_admin_can_write_and_duplicate_name_is_rejected(): void
    {
        $this->createCategory('Drinks');

        foreach ([1, 2] as $roleId) {
            $user = $this->createUser($roleId, 'catwriter'.$roleId);

            $this->withHeaders($this->bearer($user))
                ->postJson('/api/categories', ['name' => 'Food'.$roleId])
                ->assertCreated();
        }

        $admin = $this->createUser(1, 'admin2');
        $category = $this->createCategory('Snacks');

        $this->withHeaders($this->bearer($admin))
            ->putJson("/api/categories/{$category->category_id}", ['name' => 'Drinks'])
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['name']]);
    }
}
