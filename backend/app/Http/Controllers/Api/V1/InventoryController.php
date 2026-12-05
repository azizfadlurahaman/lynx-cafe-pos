<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\ActivityLogger;
use App\Services\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly ActivityLogger $activityLogger,
    ) {
    }

    public function indexIngredients(Request $request): JsonResponse
    {
        $query = Ingredient::query();

        if ($request->boolean('low_stock_only')) {
            $query->whereColumn('current_stock', '<=', 'min_stock');
        }

        if ($search = $request->input('search')) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"));
        }

        $items = $query->orderBy('name')->get()->map(fn (Ingredient $i) => [
            ...$i->toArray(),
            'is_low_stock' => $i->is_low_stock,
        ]);

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function storeIngredient(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'unique:ingredients,sku'],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:30'],
            'current_stock' => ['nullable', 'numeric'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $ingredient = Ingredient::create($validated);
        $this->activityLogger->log('ingredient_created', 'inventory', "Menambahkan bahan baku: {$ingredient->name}.", $ingredient);

        return response()->json([
            'success' => true,
            'message' => 'Bahan baku berhasil ditambahkan.',
            'data' => $ingredient,
        ], 201);
    }

    public function updateIngredient(Request $request, Ingredient $ingredient): JsonResponse
    {
        $validated = $request->validate([
            'sku' => ['sometimes', 'required', 'string', 'max:80', Rule::unique('ingredients', 'sku')->ignore($ingredient->id)],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'unit' => ['sometimes', 'required', 'string', 'max:30'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'cost_per_unit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
        ]);

        $ingredient->update($validated);
        $this->activityLogger->log('ingredient_updated', 'inventory', "Memperbarui bahan baku: {$ingredient->name}.", $ingredient);

        return response()->json([
            'success' => true,
            'message' => 'Bahan baku berhasil diperbarui.',
            'data' => $ingredient->fresh(),
        ]);
    }

    public function destroyIngredient(Ingredient $ingredient): JsonResponse
    {
        if ($ingredient->recipes()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Bahan baku masih digunakan pada resep produk.',
            ], 422);
        }

        $ingredient->delete();

        return response()->json([
            'success' => true,
            'message' => 'Bahan baku berhasil dihapus.',
        ]);
    }

    public function adjustStock(Request $request, Ingredient $ingredient): JsonResponse
    {
        $validated = $request->validate([
            'new_stock' => ['required', 'numeric', 'min:0'],
            'reason' => ['required', 'in:opname,rusak,hilang,koreksi,lainnya'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adjustment = $this->inventoryService->adjustStock(
            $ingredient,
            (float) $validated['new_stock'],
            $validated['reason'],
            $validated['notes'] ?? null,
            $request->user()->id
        );

        $this->activityLogger->log(
            'stock_adjusted',
            'inventory',
            "Penyesuaian stok {$ingredient->name} menjadi {$validated['new_stock']} {$ingredient->unit}.",
            $adjustment
        );

        return response()->json([
            'success' => true,
            'message' => 'Stok bahan baku berhasil disesuaikan.',
            'data' => [
                'adjustment' => $adjustment,
                'ingredient' => $ingredient->fresh(),
            ],
        ]);
    }

    public function movements(Request $request): JsonResponse
    {
        $query = InventoryMovement::with(['ingredient:id,name,sku,unit', 'user:id,name']);

        if ($ingredientId = $request->input('ingredient_id')) {
            $query->where('ingredient_id', $ingredientId);
        }

        if ($type = $request->input('movement_type')) {
            $query->where('movement_type', $type);
        }

        return response()->json([
            'success' => true,
            'data' => $query->latest()->paginate(30),
        ]);
    }

    public function purchases(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Purchase::with(['supplier:id,name', 'user:id,name', 'items.ingredient:id,name,unit'])
                ->latest('purchase_date')
                ->paginate(25),
        ]);
    }

    public function storePurchase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'purchase_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'exists:ingredients,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => ['required', 'numeric', 'min:0'],
        ]);

        $purchase = $this->inventoryService->recordPurchase($validated, $request->user()->id);
        $this->activityLogger->log('purchase_recorded', 'inventory', "Mencatat pembelian stok {$purchase->purchase_number}.", $purchase);

        return response()->json([
            'success' => true,
            'message' => 'Pembelian bahan baku berhasil dicatat dan stok diperbarui.',
            'data' => $purchase,
        ], 201);
    }

    public function suppliers(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => Supplier::orderBy('name')->get(),
        ]);
    }

    public function storeSupplier(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string'],
        ]);

        $supplier = Supplier::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Pemasok berhasil ditambahkan.',
            'data' => $supplier,
        ], 201);
    }
}
