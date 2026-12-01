<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CheckoutApiRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function store(CheckoutApiRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $orderTable = (new Order())->getTable();
        $productTable = (new Product())->getTable();

        $priceCol = Schema::hasColumn($productTable, 'price') ? 'price' : 'harga';
        $stockCol = Schema::hasColumn($productTable, 'stock') ? 'stock' : 'stok';
        $nameCol = Schema::hasColumn($productTable, 'name') ? 'name' : 'nama';

        $order = DB::transaction(function () use (
            $data,
            $user,
            $orderTable,
            $priceCol,
            $stockCol,
            $nameCol
        ) {
            $subtotal = 0;
            $preparedItems = [];

            $groupedQty = [];
            foreach ($data['items'] as $item) {
                $pid = (int) $item['product_id'];
                $groupedQty[$pid] = ($groupedQty[$pid] ?? 0) + (int) $item['quantity'];
            }

            foreach ($groupedQty as $productId => $qty) {
                $product = Product::query()
                    ->whereKey($productId)
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => ["Produk dengan ID {$productId} tidak ditemukan."],
                    ]);
                }

                $currentStock = (int) ($product->{$stockCol} ?? 0);
                if ($currentStock < $qty) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok produk {$product->{$nameCol}} tidak mencukupi (tersisa {$currentStock})."],
                    ]);
                }

                $unitPrice = (float) ($product->{$priceCol} ?? 0);
                $lineSubtotal = $unitPrice * $qty;
                $subtotal += $lineSubtotal;

                $product->update([
                    $stockCol => $currentStock - $qty,
                ]);

                $preparedItems[] = [
                    'product' => $product,
                    'quantity' => $qty,
                    'price' => $unitPrice,
                    'subtotal' => $lineSubtotal,
                ];
            }

            $shippingCost = isset($data['shipping_cost'])
                ? (float) $data['shipping_cost']
                : $this->resolveCourierCost($data['courier']);

            $totalAmount = $subtotal + $shippingCost;

            $orderAttributes = [
                'user_id' => $user->id,
                'status' => 'pending',
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'total_amount' => $totalAmount,
            ];

            if (Schema::hasColumn($orderTable, 'grand_total')) {
                $orderAttributes['grand_total'] = $totalAmount;
            }
            if (Schema::hasColumn($orderTable, 'ordered_at')) {
                $orderAttributes['ordered_at'] = now();
            }
            if (Schema::hasColumn($orderTable, 'order_number')) {
                $orderAttributes['order_number'] = 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
            }
            if (Schema::hasColumn($orderTable, 'code')) {
                $orderAttributes['code'] = 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
            }
            if (Schema::hasColumn($orderTable, 'payment_status')) {
                $orderAttributes['payment_status'] = 'unpaid';
            }
            if (Schema::hasColumn($orderTable, 'payment_method')) {
                $orderAttributes['payment_method'] = $data['payment_method'] ?? 'transfer';
            }
            if (Schema::hasColumn($orderTable, 'courier')) {
                $orderAttributes['courier'] = $data['courier'];
            }
            if (Schema::hasColumn($orderTable, 'shipping_courier')) {
                $orderAttributes['shipping_courier'] = $data['courier'];
            }
            if (Schema::hasColumn($orderTable, 'shipping_service')) {
                $orderAttributes['shipping_service'] = $data['shipping_service'] ?? 'REG';
            }
            if (Schema::hasColumn($orderTable, 'shipping_address')) {
                $orderAttributes['shipping_address'] = $data['shipping_address'];
            }
            if (Schema::hasColumn($orderTable, 'address')) {
                $orderAttributes['address'] = $data['shipping_address'];
            }
            if (Schema::hasColumn($orderTable, 'recipient_name')) {
                $orderAttributes['recipient_name'] = $data['recipient_name'] ?? $user->name;
            }
            if (Schema::hasColumn($orderTable, 'recipient_phone')) {
                $orderAttributes['recipient_phone'] = $data['recipient_phone'] ?? ($data['phone'] ?? ($user->phone ?? null));
            }
            if (Schema::hasColumn($orderTable, 'phone')) {
                $orderAttributes['phone'] = $data['phone'] ?? ($data['recipient_phone'] ?? ($user->phone ?? '080000000000'));
            }
            if (Schema::hasColumn($orderTable, 'notes')) {
                $orderAttributes['notes'] = $data['notes'] ?? null;
            }

            /** @var Order $order */
            $order = Order::query()->create($orderAttributes);

            if (method_exists($order, 'items')) {
                foreach ($preparedItems as $row) {
                    $itemTable = $order->items()->getRelated()->getTable();
                    $itemPriceCol = Schema::hasColumn($itemTable, 'price') ? 'price' : 'unit_price';
                    $itemQtyCol = Schema::hasColumn($itemTable, 'quantity') ? 'quantity' : 'qty';

                    $itemData = [
                        'product_id' => $row['product']->id,
                        $itemPriceCol => $row['price'],
                        $itemQtyCol => $row['quantity'],
                    ];

                    if (Schema::hasColumn($itemTable, 'subtotal')) {
                        $itemData['subtotal'] = $row['subtotal'];
                    }
                    if (Schema::hasColumn($itemTable, 'product_name')) {
                        $itemData['product_name'] = $row['product']->{$nameCol};
                    }

                    $order->items()->create($itemData);
                }
            }

            $relations = ['user'];
            if (method_exists($order, 'items')) {
                $relations[] = 'items.product';
            }

            return $order->load($relations);
        });

        return (new OrderResource($order))
            ->additional([
                'message' => 'Checkout API berhasil diproses.',
            ])
            ->response()
            ->setStatusCode(201);
    }

    private function resolveCourierCost(string $courier): float
    {
        return match (strtolower($courier)) {
            'pickup' => 0.0,
            'jnt' => 11000.0,
            'sicepat' => 11500.0,
            default => 12000.0,
        };
    }
}