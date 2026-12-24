<?php

namespace Tests;

use App\Models\Categories;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tymon\JWTAuth\Facades\JWTAuth;

abstract class TestCase extends BaseTestCase
{
    protected function ensureRoles(): void
    {
        $now = now();

        DB::table('roles')->insertOrIgnore([
            ['role_id' => 1, 'name' => 'Super Admin', 'created_at' => $now, 'updated_at' => $now],
            ['role_id' => 2, 'name' => 'Manager', 'created_at' => $now, 'updated_at' => $now],
            ['role_id' => 3, 'name' => 'Cashier', 'created_at' => $now, 'updated_at' => $now],
            ['role_id' => 4, 'name' => 'Inventory', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    protected function createUser(int $roleId = 1, ?string $username = null): User
    {
        $this->ensureRoles();
        $username ??= 'user'.$roleId.'_'.uniqid();

        return User::create([
            'full_name'     => ucfirst($username),
            'username'      => $username,
            'email'         => $username.'@example.com',
            'phone'         => '012345678',
            'password_hash' => Hash::make('secret123'),
            'role_id'       => $roleId,
        ]);
    }

    protected function bearer(User $user): array
    {
        // Feature tests reuse the app instance. Clear cached guard users and the
        // JWT singleton's cached token so a different bearer is re-parsed.
        $this->app['auth']->forgetGuards();
        app('tymon.jwt')->unsetToken();

        return ['Authorization' => 'Bearer '.JWTAuth::fromUser($user)];
    }

    protected function createCategory(string $name = 'Drinks'): Categories
    {
        return Categories::create(['name' => $name]);
    }

    protected function createProduct(Categories $category, string $name = 'Coffee'): Product
    {
        return Product::create([
            'name'        => $name,
            'category_id' => $category->category_id,
            'base_price'  => 2.50,
            'is_active'   => true,
        ]);
    }

    protected function createVariant(Product $product, string $size = 'Large'): ProductVariant
    {
        return ProductVariant::create([
            'product_id'     => $product->product_id,
            'size_name'      => $size,
            'price_modifier' => 0.50,
        ]);
    }

    protected function createCustomer(string $phone = '010000001'): Customer
    {
        return Customer::create([
            'name'  => 'Walk-in',
            'phone' => $phone,
        ]);
    }

    protected function createOrder(User $user, Customer $customer, string $status = 'pending'): Order
    {
        return Order::create([
            'customer_id'  => $customer->customer_id,
            'user_id'      => $user->user_id,
            'order_date'   => now(),
            'order_type'   => 'dine-in',
            'order_status' => $status,
            'total_amount' => 0,
        ]);
    }
}
