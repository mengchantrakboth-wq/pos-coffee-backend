<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class OrderItemController extends Controller
{
    // GET /api/orders/{order_id}/items
    public function index($order_id): JsonResponse
    {
        try {
            $order = Order::find($order_id);
            if (! $order) {
                return response()->json(['error' => 'Order not found'], 404);
            }

            $items = OrderItem::with('variant')->where('order_id', $order_id)->get();

            return response()->json(['data' => $items]);
        } catch (Throwable $e) {
            return $this->errorResponse($e, 'Failed to fetch items');
        }
    }

    // POST /api/orders/{order_id}/items
    public function store(Request $request, $order_id): JsonResponse
    {
        $order = Order::find($order_id);
        if (! $order) {
            return response()->json(['error' => 'Order not found'], 404);
        }

        $validated = $request->validate([
            'variant_id' => 'required|integer|exists:product_variants,variant_id',
            'quantity'   => 'required|integer|min:1',
            'unit_price' => 'required|numeric|min:0',
        ]);

        try {
            $item = DB::transaction(function () use ($order_id, $validated) {
                // Lock the order row so concurrent item writes cannot race the total.
                $lockedOrder = Order::whereKey($order_id)->lockForUpdate()->firstOrFail();

                $item = OrderItem::create([
                    'order_id'   => $order_id,
                    'variant_id' => $validated['variant_id'],
                    'quantity'   => $validated['quantity'],
                    'unit_price' => $validated['unit_price'],
                    'subtotal'   => $validated['quantity'] * $validated['unit_price'],
                ]);

                $this->updateOrderTotal($lockedOrder);

                return $item;
            });

            return response()->json([
                'message' => 'Item added to order',
                'data'    => $item->load('variant'),
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->errorResponse($e, 'Failed to add item');
        }
    }

    // PUT/PATCH /api/orders/{order_id}/items/{item_id}
    public function update(Request $request, $order_id, $item_id): JsonResponse
    {
        $item = OrderItem::where('order_id', $order_id)
            ->where('order_item_id', $item_id)
            ->first();

        if (! $item) {
            return response()->json(['error' => 'Item not found'], 404);
        }

        $validated = $request->validate([
            'quantity'   => 'nullable|integer|min:1',
            'unit_price' => 'nullable|numeric|min:0',
        ]);

        try {
            $item = DB::transaction(function () use ($order_id, $item, $validated) {
                $lockedOrder = Order::whereKey($order_id)->lockForUpdate()->firstOrFail();
                $lockedItem = OrderItem::where('order_id', $order_id)
                    ->where('order_item_id', $item->order_item_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $quantity   = $validated['quantity'] ?? $lockedItem->quantity;
                $unit_price = $validated['unit_price'] ?? $lockedItem->unit_price;

                $lockedItem->update([
                    'quantity'   => $quantity,
                    'unit_price' => $unit_price,
                    'subtotal'   => $quantity * $unit_price,
                ]);

                $this->updateOrderTotal($lockedOrder);

                return $lockedItem;
            });

            return response()->json(['message' => 'Item updated', 'data' => $item]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->errorResponse($e, 'Failed to update item');
        }
    }

    // DELETE /api/orders/{order_id}/items/{item_id}
    public function destroy($order_id, $item_id): JsonResponse
    {
        $item = OrderItem::where('order_id', $order_id)
            ->where('order_item_id', $item_id)
            ->first();

        if (! $item) {
            return response()->json(['error' => 'Item not found'], 404);
        }

        try {
            DB::transaction(function () use ($order_id, $item) {
                $lockedOrder = Order::whereKey($order_id)->lockForUpdate()->firstOrFail();

                OrderItem::where('order_id', $order_id)
                    ->where('order_item_id', $item->order_item_id)
                    ->delete();

                $this->updateOrderTotal($lockedOrder);
            });

            return response()->json(['message' => 'Item removed']);
        } catch (Throwable $e) {
            return $this->errorResponse($e, 'Failed to delete item');
        }
    }

    // keeps orders.total_amount equal to the sum of its items (call inside a transaction)
    private function updateOrderTotal(Order $order): void
    {
        $order->update([
            'total_amount' => OrderItem::where('order_id', $order->order_id)->sum('subtotal'),
        ]);
    }

    private function errorResponse(Throwable $e, string $message): JsonResponse
    {
        return response()->json([
            'error'   => $message,
            'message' => config('app.debug') ? $e->getMessage() : null,
        ], 500);
    }
}
