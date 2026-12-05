<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductAddon;
use App\Models\ProductAddonOption;
use App\Models\ProductRecipe;
use App\Models\ProductVariant;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct(private readonly ActivityLogger $activityLogger)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = Product::with(['category', 'variants', 'addons.options', 'recipes.ingredient']);

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($request->boolean('available_only')) {
            $query->where('is_available', true);
        }

        if ($categoryId = $request->input('category_id')) {
            $query->where('category_id', $categoryId);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('sort_order')->orderBy('name')->get()->map(
            fn (Product $product) => $this->transformProduct($product)
        );

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'exists:categories,id'],
            'sku' => ['required', 'string', 'max:80', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'selling_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'track_stock' => ['boolean'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'use_recipe_stock' => ['boolean'],
            'is_available' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
            'variants' => ['nullable', 'array'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:100'],
            'variants.*.sku_suffix' => ['nullable', 'string', 'max:40'],
            'variants.*.price_adjustment' => ['nullable', 'numeric'],
            'variants.*.is_default' => ['boolean'],
            'addons' => ['nullable', 'array'],
            'addons.*.name' => ['required_with:addons', 'string', 'max:100'],
            'addons.*.is_required' => ['boolean'],
            'addons.*.max_selections' => ['nullable', 'integer', 'min:1'],
            'addons.*.options' => ['nullable', 'array'],
            'addons.*.options.*.name' => ['required', 'string', 'max:100'],
            'addons.*.options.*.price' => ['required', 'numeric', 'min:0'],
            'recipes' => ['nullable', 'array'],
            'recipes.*.ingredient_id' => ['required_with:recipes', 'exists:ingredients,id'],
            'recipes.*.quantity_required' => ['required_with:recipes', 'numeric', 'gt:0'],
        ]);

        $imagePath = $request->hasFile('image')
            ? $request->file('image')->store('products', 'public')
            : null;

        $product = DB::transaction(function () use ($validated, $imagePath) {
            $slug = Str::slug($validated['name']);
            if (Product::withTrashed()->where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }

            $product = Product::create([
                'category_id' => $validated['category_id'],
                'sku' => $validated['sku'],
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'image_path' => $imagePath,
                'selling_price' => $validated['selling_price'],
                'cost_price' => $validated['cost_price'] ?? 0,
                'track_stock' => $validated['track_stock'] ?? false,
                'stock_quantity' => $validated['stock_quantity'] ?? 0,
                'use_recipe_stock' => $validated['use_recipe_stock'] ?? false,
                'is_available' => $validated['is_available'] ?? true,
                'is_active' => $validated['is_active'] ?? true,
                'sort_order' => $validated['sort_order'] ?? 0,
            ]);

            $this->syncRelations($product, $validated);

            return $product->load(['category', 'variants', 'addons.options', 'recipes.ingredient']);
        });

        $this->activityLogger->log('product_created', 'catalog', "Menambahkan produk: {$product->name} ({$product->sku}).", $product);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $this->transformProduct($product),
        ], 201);
    }

    public function show(Product $product): JsonResponse
    {
        $product->load(['category', 'variants', 'addons.options', 'recipes.ingredient']);

        return response()->json([
            'success' => true,
            'data' => $this->transformProduct($product),
        ]);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'category_id' => ['sometimes', 'required', 'exists:categories,id'],
            'sku' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('products', 'sku')->ignore($product->id)],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'selling_price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'track_stock' => ['boolean'],
            'stock_quantity' => ['nullable', 'numeric', 'min:0'],
            'use_recipe_stock' => ['boolean'],
            'is_available' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'max:4096'],
            'variants' => ['nullable', 'array'],
            'addons' => ['nullable', 'array'],
            'recipes' => ['nullable', 'array'],
        ]);

        DB::transaction(function () use ($request, $product, $validated) {
            $data = collect($validated)->except(['image', 'variants', 'addons', 'recipes'])->toArray();

            if ($request->hasFile('image')) {
                if ($product->image_path) {
                    Storage::disk('public')->delete($product->image_path);
                }
                $data['image_path'] = $request->file('image')->store('products', 'public');
            }

            if (isset($data['name']) && $data['name'] !== $product->name) {
                $slug = Str::slug($data['name']);
                if (Product::withTrashed()->where('slug', $slug)->where('id', '!=', $product->id)->exists()) {
                    $slug .= '-'.Str::lower(Str::random(4));
                }
                $data['slug'] = $slug;
            }

            $product->update($data);
            $this->syncRelations($product, $validated, true);
        });

        $product->refresh()->load(['category', 'variants', 'addons.options', 'recipes.ingredient']);
        $this->activityLogger->log('product_updated', 'catalog', "Memperbarui produk: {$product->name}.", $product);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui.',
            'data' => $this->transformProduct($product),
        ]);
    }

    public function toggleAvailability(Product $product): JsonResponse
    {
        $product->update(['is_available' => ! $product->is_available]);

        return response()->json([
            'success' => true,
            'message' => $product->is_available ? 'Produk ditandai tersedia.' : 'Produk ditandai habis.',
            'data' => ['id' => $product->id, 'is_available' => $product->is_available],
        ]);
    }

    public function destroy(Product $product): JsonResponse
    {
        $product->delete();
        $this->activityLogger->log('product_deleted', 'catalog', "Menghapus produk: {$product->name}.", $product);

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil dihapus.',
        ]);
    }

    private function syncRelations(Product $product, array $validated, bool $replace = false): void
    {
        if (array_key_exists('variants', $validated)) {
            if ($replace) {
                $product->variants()->delete();
            }
            foreach ($validated['variants'] ?? [] as $v) {
                ProductVariant::create([
                    'product_id' => $product->id,
                    'name' => $v['name'],
                    'sku_suffix' => $v['sku_suffix'] ?? null,
                    'price_adjustment' => $v['price_adjustment'] ?? 0,
                    'is_default' => $v['is_default'] ?? false,
                    'is_available' => $v['is_available'] ?? true,
                ]);
            }
        }

        if (array_key_exists('addons', $validated)) {
            if ($replace) {
                $product->addons()->delete();
            }
            foreach ($validated['addons'] ?? [] as $a) {
                $addon = ProductAddon::create([
                    'product_id' => $product->id,
                    'name' => $a['name'],
                    'is_required' => $a['is_required'] ?? false,
                    'max_selections' => $a['max_selections'] ?? 5,
                ]);
                foreach ($a['options'] ?? [] as $opt) {
                    ProductAddonOption::create([
                        'product_addon_id' => $addon->id,
                        'name' => $opt['name'],
                        'price' => $opt['price'] ?? 0,
                        'is_available' => $opt['is_available'] ?? true,
                    ]);
                }
            }
        }

        if (array_key_exists('recipes', $validated)) {
            if ($replace) {
                $product->recipes()->delete();
            }
            foreach ($validated['recipes'] ?? [] as $rec) {
                ProductRecipe::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $rec['product_variant_id'] ?? null,
                    'ingredient_id' => $rec['ingredient_id'],
                    'quantity_required' => $rec['quantity_required'],
                ]);
            }
        }
    }

    private function transformProduct(Product $product): array
    {
        return [
            ...$product->toArray(),
            'image_url' => $product->image_path ? asset('storage/'.$product->image_path) : null,
        ];
    }
}
