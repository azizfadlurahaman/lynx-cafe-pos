<?php

namespace App\Services;

use App\Events\LowStockAlert;
use App\Models\Ingredient;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockAdjustment;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryService
{
    public function deductForTransaction(Transaction $transaction, ?int $userId = null): array
    {
        if ($transaction->inventory_deducted_at !== null) {
            return ['deducted' => false, 'conflicts' => []];
        }

        $conflicts = [];
        $lowStockIngredients = [];

        DB::transaction(function () use ($transaction, $userId, &$conflicts, &$lowStockIngredients) {
            $lockedTransaction = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $lockedTransaction || $lockedTransaction->inventory_deducted_at !== null) {
                return;
            }

            $lockedTransaction->load('items.product');

            foreach ($lockedTransaction->items as $item) {
                $product = Product::whereKey($item->product_id)->lockForUpdate()->first();
                if (! $product) {
                    continue;
                }

                if ($product->track_stock) {
                    $product->stock_quantity = max(0, (float) $product->stock_quantity - $item->quantity);
                    $product->save();
                }

                $recipes = ProductRecipe::query()
                    ->where('product_id', $item->product_id)
                    ->where(function ($q) use ($item) {
                        if ($item->product_variant_id) {
                            $q->where('product_variant_id', $item->product_variant_id)
                                ->orWhereNull('product_variant_id');
                        } else {
                            $q->whereNull('product_variant_id');
                        }
                    })
                    ->get();

                // Prefer variant-specific recipe when defined for the same ingredient
                $effectiveRecipes = $recipes->groupBy('ingredient_id')->map(function ($group) use ($item) {
                    if ($item->product_variant_id) {
                        $variantSpecific = $group->firstWhere('product_variant_id', $item->product_variant_id);
                        if ($variantSpecific) {
                            return $variantSpecific;
                        }
                    }

                    return $group->first();
                });

                foreach ($effectiveRecipes as $recipe) {
                    $ingredient = Ingredient::whereKey($recipe->ingredient_id)->lockForUpdate()->first();
                    if (! $ingredient) {
                        continue;
                    }

                    $deductQty = round((float) $recipe->quantity_required * $item->quantity, 3);
                    $before = (float) $ingredient->current_stock;
                    $after = round($before - $deductQty, 3);
                    $hasConflict = $after < 0;

                    if ($hasConflict) {
                        $conflicts[] = [
                            'ingredient_id' => $ingredient->id,
                            'ingredient_name' => $ingredient->name,
                            'required' => $deductQty,
                            'available' => $before,
                            'resulting_stock' => $after,
                        ];
                    }

                    $ingredient->update(['current_stock' => $after]);

                    InventoryMovement::create([
                        'ingredient_id' => $ingredient->id,
                        'user_id' => $userId ?? $lockedTransaction->user_id,
                        'movement_type' => 'sale_deduction',
                        'quantity_change' => -$deductQty,
                        'stock_before' => $before,
                        'stock_after' => $after,
                        'reference_type' => Transaction::class,
                        'reference_id' => $lockedTransaction->id,
                        'notes' => "Pemakaian resep untuk {$lockedTransaction->transaction_number} ({$item->product_name} x{$item->quantity})",
                        'has_conflict' => $hasConflict,
                    ]);

                    if ($after <= (float) $ingredient->min_stock) {
                        $lowStockIngredients[$ingredient->id] = $ingredient->fresh();
                    }
                }
            }

            $lockedTransaction->update(['inventory_deducted_at' => now()]);
        });

        foreach ($lowStockIngredients as $ingredient) {
            broadcast(new LowStockAlert($ingredient))->toOthers();
        }

        return [
            'deducted' => true,
            'conflicts' => $conflicts,
        ];
    }

    public function restoreForRefund(Transaction $transaction, ?int $userId = null): void
    {
        if ($transaction->inventory_deducted_at === null) {
            return;
        }

        DB::transaction(function () use ($transaction, $userId) {
            $movements = InventoryMovement::where('reference_type', Transaction::class)
                ->where('reference_id', $transaction->id)
                ->where('movement_type', 'sale_deduction')
                ->get();

            foreach ($movements as $movement) {
                $ingredient = Ingredient::whereKey($movement->ingredient_id)->lockForUpdate()->first();
                if (! $ingredient) {
                    continue;
                }

                $restoreQty = abs((float) $movement->quantity_change);
                $before = (float) $ingredient->current_stock;
                $after = round($before + $restoreQty, 3);

                $ingredient->update(['current_stock' => $after]);

                InventoryMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'user_id' => $userId,
                    'movement_type' => 'refund_restore',
                    'quantity_change' => $restoreQty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'reference_type' => Transaction::class,
                    'reference_id' => $transaction->id,
                    'notes' => "Pengembalian stok karena refund transaksi {$transaction->transaction_number}",
                    'has_conflict' => false,
                ]);
            }
        });
    }

    public function adjustStock(Ingredient $ingredient, float $newStock, string $reason, ?string $notes, int $userId): StockAdjustment
    {
        return DB::transaction(function () use ($ingredient, $newStock, $reason, $notes, $userId) {
            $locked = Ingredient::whereKey($ingredient->id)->lockForUpdate()->firstOrFail();
            $before = (float) $locked->current_stock;
            $delta = round($newStock - $before, 3);

            $locked->update(['current_stock' => $newStock]);

            $adjustment = StockAdjustment::create([
                'adjustment_number' => 'ADJ-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'user_id' => $userId,
                'reason' => $reason,
                'notes' => $notes,
                'adjusted_at' => now(),
            ]);

            InventoryMovement::create([
                'ingredient_id' => $locked->id,
                'user_id' => $userId,
                'movement_type' => 'adjustment',
                'quantity_change' => $delta,
                'stock_before' => $before,
                'stock_after' => $newStock,
                'reference_type' => StockAdjustment::class,
                'reference_id' => $adjustment->id,
                'notes' => "Penyesuaian stok ({$reason}): ".($notes ?? '-'),
                'has_conflict' => false,
            ]);

            return $adjustment;
        });
    }

    public function recordPurchase(array $data, int $userId): Purchase
    {
        return DB::transaction(function () use ($data, $userId) {
            $purchase = Purchase::create([
                'purchase_number' => 'PO-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
                'supplier_id' => $data['supplier_id'] ?? null,
                'user_id' => $userId,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'total_amount' => 0,
                'notes' => $data['notes'] ?? null,
                'status' => 'received',
            ]);

            $total = 0;

            foreach ($data['items'] as $itemData) {
                $ingredient = Ingredient::whereKey($itemData['ingredient_id'])->lockForUpdate()->firstOrFail();
                $qty = round((float) $itemData['quantity'], 3);
                $unitCost = round((float) $itemData['unit_cost'], 2);
                $subtotal = round($qty * $unitCost, 2);
                $total += $subtotal;

                PurchaseItem::create([
                    'purchase_id' => $purchase->id,
                    'ingredient_id' => $ingredient->id,
                    'quantity' => $qty,
                    'unit_cost' => $unitCost,
                    'subtotal' => $subtotal,
                ]);

                $before = (float) $ingredient->current_stock;
                $after = round($before + $qty, 3);

                $ingredient->update([
                    'current_stock' => $after,
                    'cost_per_unit' => $unitCost,
                ]);

                InventoryMovement::create([
                    'ingredient_id' => $ingredient->id,
                    'user_id' => $userId,
                    'movement_type' => 'in',
                    'quantity_change' => $qty,
                    'stock_before' => $before,
                    'stock_after' => $after,
                    'reference_type' => Purchase::class,
                    'reference_id' => $purchase->id,
                    'notes' => "Pembelian bahan baku ({$purchase->purchase_number})",
                    'has_conflict' => false,
                ]);
            }

            $purchase->update(['total_amount' => $total]);

            return $purchase->load(['supplier', 'items.ingredient']);
        });
    }
}
