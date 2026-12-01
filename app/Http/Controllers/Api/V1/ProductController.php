<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Schema;

class ProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $table = (new Product())->getTable();
        $priceCol = Schema::hasColumn($table, 'price') ? 'price' : (Schema::hasColumn($table, 'harga') ? 'harga' : 'price');
        $stockCol = Schema::hasColumn($table, 'stock') ? 'stock' : (Schema::hasColumn($table, 'stok') ? 'stok' : 'stock');
        $nameCol = Schema::hasColumn($table, 'name') ? 'name' : (Schema::hasColumn($table, 'nama') ? 'nama' : 'name');

        $query = Product::query()->with('category');

        // 1. Filter keyword (nama / sku / deskripsi)
        $keyword = $request->input('keyword', $request->input('search'));
        if (filled($keyword)) {
            $query->where(function ($q) use ($keyword, $nameCol, $table) {
                $q->where($nameCol, 'like', "%{$keyword}%");
                if (Schema::hasColumn($table, 'sku')) {
                    $q->orWhere('sku', 'like', "%{$keyword}%");
                }
                if (Schema::hasColumn($table, 'description')) {
                    $q->orWhere('description', 'like', "%{$keyword}%");
                }
            });
        }

        // 2. Filter kategori (slug atau id)
        $category = $request->input('category');
        if (filled($category)) {
            $query->where(function ($q) use ($category, $table) {
                $q->whereHas('category', function ($catQuery) use ($category) {
                    $catQuery->where('slug', $category);
                    if (is_numeric($category)) {
                        $catQuery->orWhere('id', (int) $category);
                    }
                });

                if (is_numeric($category) && Schema::hasColumn($table, 'category_id')) {
                    $q->orWhere('category_id', (int) $category);
                }
            });
        }

        // 3. Filter harga minimum / maksimum
        $minPrice = $request->input('min_price', $request->input('harga_min'));
        if ($minPrice !== null && $minPrice !== '' && is_numeric($minPrice)) {
            $query->where($priceCol, '>=', (float) $minPrice);
        }

        $maxPrice = $request->input('max_price', $request->input('harga_max'));
        if ($maxPrice !== null && $maxPrice !== '' && is_numeric($maxPrice)) {
            $query->where($priceCol, '<=', (float) $maxPrice);
        }

        // 4. Filter ready stock
        $readyStock = $request->input('ready_stock', $request->input('in_stock'));
        if ($readyStock !== null && $readyStock !== '') {
            $isReady = filter_var($readyStock, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isReady === true || (string) $readyStock === '1') {
                $query->where($stockCol, '>', 0);
            }
        }

        // 5. Sorting (samakan opsi sort dengan katalog web)
        $sort = $request->input('sort', 'latest');
        match ($sort) {
            'price_asc', 'harga_asc', 'termurah' => $query->orderBy($priceCol, 'asc'),
            'price_desc', 'harga_desc', 'termahal' => $query->orderBy($priceCol, 'desc'),
            'name_asc', 'nama_asc', 'az' => $query->orderBy($nameCol, 'asc'),
            'name_desc', 'nama_desc', 'za' => $query->orderBy($nameCol, 'desc'),
            'oldest', 'terlama' => $query->oldest(),
            default => $query->latest(),
        };

        $perPage = min(max((int) $request->input('per_page', 12), 1), 50);

        return ProductResource::collection($query->paginate($perPage));
    }

    public function show(string $identifier): ProductResource|JsonResponse
    {
        $product = Product::query()
            ->with('category')
            ->where('slug', $identifier)
            ->when(is_numeric($identifier), fn ($q) => $q->orWhere('id', (int) $identifier))
            ->first();

        if (! $product) {
            return response()->json([
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        return new ProductResource($product);
    }

    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->withCount('products')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $categories,
        ]);
    }

    public function couriers(): JsonResponse
    {
        $couriers = [
            [
                'code' => 'jne',
                'name' => 'JNE Express',
                'service' => 'REG',
                'estimated_days' => '2-3 hari',
                'base_cost' => 12000,
            ],
            [
                'code' => 'jnt',
                'name' => 'J&T Express',
                'service' => 'EZ',
                'estimated_days' => '2-4 hari',
                'base_cost' => 11000,
            ],
            [
                'code' => 'sicepat',
                'name' => 'SiCepat Ekspres',
                'service' => 'REG',
                'estimated_days' => '2-3 hari',
                'base_cost' => 11500,
            ],
            [
                'code' => 'pickup',
                'name' => 'Ambil di Toko / Kurir Internal',
                'service' => 'PICKUP',
                'estimated_days' => 'Hari yang sama',
                'base_cost' => 0,
            ],
        ];

        return response()->json([
            'data' => $couriers,
        ]);
    }

    public function shippingServices(): JsonResponse
    {
        return $this->couriers();
    }
}
