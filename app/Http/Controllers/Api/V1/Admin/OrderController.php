<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private const ALLOWED_STATUSES = [
        'pending',
        'confirmed',
        'processed',
        'shipped',
        'completed',
        'cancelled',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = Order::query()
            ->with(['user', 'items'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $keyword = $request->string('q')->toString();
                $q->where(function ($sub) use ($keyword) {
                    $sub->where('code', 'like', "%{$keyword}%")
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$keyword}%"));
                });
            })
            ->latest('ordered_at')
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load(['user', 'items']));
    }

    public function confirm(Request $request, Order $order): JsonResponse
    {
        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Hanya pesanan pending yang dapat divalidasi.'], 409);
        }

        $updates = ['status' => 'confirmed'];
        $orderTable = (new Order())->getTable();
        if (Schema::hasColumn($orderTable, 'confirmed_at')) {
            $updates['confirmed_at'] = now();
        }
        if (Schema::hasColumn($orderTable, 'confirmed_by') && $request->user()) {
            $updates['confirmed_by'] = $request->user()->id;
        }

        $order->update($updates);

        return response()->json([
            'message' => 'Pesanan berhasil dikonfirmasi.',
            'data' => new OrderResource($order->fresh(['user', 'items'])),
        ]);
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(self::ALLOWED_STATUSES)],
        ]);

        $targetStatus = $data['status'];

        if ($targetStatus === 'cancelled') {
            return $this->cancel($request, $order);
        }

        if (in_array($order->status, ['cancelled', 'completed'], true)) {
            return response()->json(['message' => 'Status pesanan tidak dapat diubah lagi.'], 409);
        }

        $order->update(['status' => $targetStatus]);

        return response()->json([
            'message' => 'Status pesanan berhasil diperbarui.',
            'data' => new OrderResource($order->fresh(['user', 'items'])),
        ]);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        if (! in_array($order->status, ['pending', 'confirmed'], true)) {
            return response()->json(['message' => 'Hanya pesanan pending atau confirmed yang dapat dibatalkan.'], 409);
        }

        $productTable = (new Product())->getTable();
        $stockCol = Schema::hasColumn($productTable, 'stock') ? 'stock' : 'stok';
        $movementTable = (new StockMovement())->getTable();

        DB::transaction(function () use ($order, $request, $stockCol, $movementTable) {
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->first();
            if (! $lockedOrder || ! in_array($lockedOrder->status, ['pending', 'confirmed'], true)) {
                return;
            }

            $lockedOrder->load('items');

            foreach ($lockedOrder->items as $item) {
                $qty = (int) ($item->quantity ?? $item->qty ?? 0);
                if (! $item->product_id || $qty <= 0) {
                    continue;
                }

                $product = Product::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if ($product) {
                    $product->update([
                        $stockCol => (int) ($product->{$stockCol} ?? 0) + $qty,
                    ]);
                }

                if (class_exists(StockMovement::class) && Schema::hasTable($movementTable)) {
                    $movementData = [];
                    if (Schema::hasColumn($movementTable, 'product_id')) {
                        $movementData['product_id'] = $item->product_id;
                    }
                    if (Schema::hasColumn($movementTable, 'type')) {
                        $movementData['type'] = 'in';
                    }
                    if (Schema::hasColumn($movementTable, 'quantity')) {
                        $movementData['quantity'] = $qty;
                    } elseif (Schema::hasColumn($movementTable, 'qty')) {
                        $movementData['qty'] = $qty;
                    }
                    if (Schema::hasColumn($movementTable, 'reference_type')) {
                        $movementData['reference_type'] = Order::class;
                    }
                    if (Schema::hasColumn($movementTable, 'reference_id')) {
                        $movementData['reference_id'] = $lockedOrder->id;
                    }
                    if (Schema::hasColumn($movementTable, 'order_id')) {
                        $movementData['order_id'] = $lockedOrder->id;
                    }
                    if (Schema::hasColumn($movementTable, 'notes')) {
                        $movementData['notes'] = 'Pembatalan order #' . ($lockedOrder->code ?? $lockedOrder->id);
                    }
                    if (Schema::hasColumn($movementTable, 'user_id') && $request->user()) {
                        $movementData['user_id'] = $request->user()->id;
                    }

                    if (! empty($movementData)) {
                        StockMovement::query()->create($movementData);
                    }
                }
            }

            $cancelUpdates = ['status' => 'cancelled'];
            $orderTable = $lockedOrder->getTable();
            if (Schema::hasColumn($orderTable, 'cancelled_at')) {
                $cancelUpdates['cancelled_at'] = now();
            }

            $lockedOrder->update($cancelUpdates);
        });

        return response()->json([
            'message' => 'Pesanan dibatalkan dan stok dikembalikan.',
            'data' => new OrderResource($order->fresh(['user', 'items'])),
        ]);
    }
}