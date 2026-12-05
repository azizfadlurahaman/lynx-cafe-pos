<?php

namespace Database\Seeders;

use App\Models\BusinessSetting;
use App\Models\CafeTable;
use App\Models\Category;
use App\Models\Ingredient;
use App\Models\Product;
use App\Models\ProductAddon;
use App\Models\ProductAddonOption;
use App\Models\ProductRecipe;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\TableQrToken;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CafeCatalogSeeder extends Seeder
{
    public function run(): void
    {
        BusinessSetting::current();

        // 1. Meja & Token QR Aman
        for ($i = 1; $i <= 10; $i++) {
            $num = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $table = CafeTable::updateOrCreate(
                ['table_number' => $num],
                [
                    'name' => "Meja {$num}",
                    'capacity' => $i <= 6 ? 4 : 6,
                    'zone' => $i <= 6 ? 'Indoor AC' : 'Outdoor Taman',
                    'status' => 'available',
                    'is_active' => true,
                ]
            );

            if (! $table->activeQrToken()->exists()) {
                TableQrToken::create([
                    'table_id' => $table->id,
                    'token' => hash('sha256', "lynx-table-{$num}-".Str::random(32)),
                    'is_active' => true,
                    'generated_at' => now(),
                ]);
            }
        }

        // 2. Bahan Baku (Ingredients)
        $ingredientsData = [
            ['sku' => 'ING-COF-ARAB', 'name' => 'Biji Kopi Arabika House Blend', 'unit' => 'gram', 'current_stock' => 5000, 'min_stock' => 500, 'cost_per_unit' => 280],
            ['sku' => 'ING-MILK-FRESH', 'name' => 'Susu Segar UHT Full Cream', 'unit' => 'ml', 'current_stock' => 15000, 'min_stock' => 2000, 'cost_per_unit' => 22],
            ['sku' => 'ING-SUGAR-AREN', 'name' => 'Gula Aren Cair Organik', 'unit' => 'gram', 'current_stock' => 4000, 'min_stock' => 500, 'cost_per_unit' => 45],
            ['sku' => 'ING-MATCHA-PWD', 'name' => 'Bubuk Matcha Uji Jepang', 'unit' => 'gram', 'current_stock' => 1500, 'min_stock' => 250, 'cost_per_unit' => 950],
            ['sku' => 'ING-CHOCO-PWD', 'name' => 'Bubuk Cokelat Belgia', 'unit' => 'gram', 'current_stock' => 2000, 'min_stock' => 300, 'cost_per_unit' => 320],
            ['sku' => 'ING-OAT-MILK', 'name' => 'Susu Oat Barista', 'unit' => 'ml', 'current_stock' => 6000, 'min_stock' => 1000, 'cost_per_unit' => 48],
            ['sku' => 'ING-BREAD-THICK', 'name' => 'Roti Tawar Tebal', 'unit' => 'pcs', 'current_stock' => 60, 'min_stock' => 10, 'cost_per_unit' => 4500],
            ['sku' => 'ING-FRIES-RAW', 'name' => 'Kentang Goreng Beku Shoestring', 'unit' => 'gram', 'current_stock' => 8000, 'min_stock' => 1000, 'cost_per_unit' => 55],
            ['sku' => 'ING-CROISSANT', 'name' => 'Butter Croissant Bake-Off', 'unit' => 'pcs', 'current_stock' => 40, 'min_stock' => 8, 'cost_per_unit' => 11000],
        ];

        $ingredients = [];
        foreach ($ingredientsData as $item) {
            $ingredients[$item['sku']] = Ingredient::updateOrCreate(['sku' => $item['sku']], $item);
        }

        Supplier::updateOrCreate(
            ['name' => 'PT Roastery Nusantara'],
            ['contact_person' => 'Andi Wijaya', 'phone' => '081290001122', 'email' => 'supply@roasterynusantara.id', 'address' => 'Jakarta Barat']
        );

        // 3. Kategori
        $categoriesData = [
            ['name' => 'Kopi Spesialti', 'slug' => 'kopi-spesialti', 'description' => 'Racikan espresso dan kopi susu signature LYNX.id', 'sort_order' => 1],
            ['name' => 'Non-Kopi', 'slug' => 'non-kopi', 'description' => 'Minuman matcha, cokelat, dan teh segar', 'sort_order' => 2],
            ['name' => 'Makanan & Snack', 'slug' => 'makanan-snack', 'description' => 'Hidangan pendamping hangat dan gurih', 'sort_order' => 3],
            ['name' => 'Pastry & Bakery', 'slug' => 'pastry-bakery', 'description' => 'Roti dan pastry panggang segar setiap hari', 'sort_order' => 4],
        ];

        $categories = [];
        foreach ($categoriesData as $cat) {
            $categories[$cat['slug']] = Category::updateOrCreate(['slug' => $cat['slug']], $cat);
        }

        // 4. Produk + Varian + Add-on + Resep
        $productsData = [
            [
                'sku' => 'KOPI-001',
                'category' => 'kopi-spesialti',
                'name' => 'Es Kopi Susu Gula Aren',
                'slug' => 'es-kopi-susu-gula-aren',
                'description' => 'Perpaduan espresso Arabika house blend, susu segar, dan gula aren organik.',
                'selling_price' => 20000,
                'cost_price' => 8400,
                'use_recipe_stock' => true,
                'variants' => [
                    ['name' => 'Regular (Ice)', 'price_adjustment' => 0, 'is_default' => true],
                    ['name' => 'Large (Ice)', 'price_adjustment' => 5000, 'is_default' => false],
                ],
                'addons' => [
                    'Tambahan Kopi & Susu' => [
                        ['name' => 'Extra Shot Espresso', 'price' => 6000],
                        ['name' => 'Ganti Oat Milk', 'price' => 8000],
                        ['name' => 'Less Sugar', 'price' => 0],
                    ],
                ],
                'recipes' => [
                    ['sku' => 'ING-COF-ARAB', 'qty' => 18],
                    ['sku' => 'ING-MILK-FRESH', 'qty' => 120],
                    ['sku' => 'ING-SUGAR-AREN', 'qty' => 15],
                ],
            ],
            [
                'sku' => 'KOPI-002',
                'category' => 'kopi-spesialti',
                'name' => 'Caffe Latte',
                'slug' => 'caffe-latte',
                'description' => 'Double shot espresso dengan steamed milk lembut.',
                'selling_price' => 26000,
                'cost_price' => 9200,
                'use_recipe_stock' => true,
                'variants' => [
                    ['name' => 'Hot', 'price_adjustment' => 0, 'is_default' => true],
                    ['name' => 'Ice', 'price_adjustment' => 2000, 'is_default' => false],
                ],
                'addons' => [
                    'Pilihan Tambahan' => [
                        ['name' => 'Extra Shot Espresso', 'price' => 6000],
                        ['name' => 'Ganti Oat Milk', 'price' => 8000],
                    ],
                ],
                'recipes' => [
                    ['sku' => 'ING-COF-ARAB', 'qty' => 18],
                    ['sku' => 'ING-MILK-FRESH', 'qty' => 180],
                ],
            ],
            [
                'sku' => 'KOPI-003',
                'category' => 'kopi-spesialti',
                'name' => 'Americano',
                'slug' => 'americano',
                'description' => 'Espresso double shot dengan air mineral pilihan.',
                'selling_price' => 22000,
                'cost_price' => 5500,
                'use_recipe_stock' => true,
                'variants' => [
                    ['name' => 'Hot', 'price_adjustment' => 0, 'is_default' => true],
                    ['name' => 'Ice', 'price_adjustment' => 2000, 'is_default' => false],
                ],
                'recipes' => [
                    ['sku' => 'ING-COF-ARAB', 'qty' => 18],
                ],
            ],
            [
                'sku' => 'NON-001',
                'category' => 'non-kopi',
                'name' => 'Matcha Latte',
                'slug' => 'matcha-latte',
                'description' => 'Bubuk matcha Uji Jepang autentik berpadu dengan susu segar creamy.',
                'selling_price' => 25000,
                'cost_price' => 11500,
                'use_recipe_stock' => true,
                'variants' => [
                    ['name' => 'Ice', 'price_adjustment' => 0, 'is_default' => true],
                    ['name' => 'Hot', 'price_adjustment' => 0, 'is_default' => false],
                ],
                'addons' => [
                    'Pilihan Susu & Topping' => [
                        ['name' => 'Ganti Oat Milk', 'price' => 8000],
                        ['name' => 'Less Ice', 'price' => 0],
                    ],
                ],
                'recipes' => [
                    ['sku' => 'ING-MATCHA-PWD', 'qty' => 10],
                    ['sku' => 'ING-MILK-FRESH', 'qty' => 160],
                ],
            ],
            [
                'sku' => 'NON-002',
                'category' => 'non-kopi',
                'name' => 'Signature Belgian Chocolate',
                'slug' => 'signature-belgian-chocolate',
                'description' => 'Cokelat Belgia pekat dan lembut untuk penyuka minuman manis.',
                'selling_price' => 27000,
                'cost_price' => 11000,
                'use_recipe_stock' => true,
                'variants' => [
                    ['name' => 'Ice', 'price_adjustment' => 0, 'is_default' => true],
                    ['name' => 'Hot', 'price_adjustment' => 0, 'is_default' => false],
                ],
                'recipes' => [
                    ['sku' => 'ING-CHOCO-PWD', 'qty' => 25],
                    ['sku' => 'ING-MILK-FRESH', 'qty' => 150],
                ],
            ],
            [
                'sku' => 'SNK-001',
                'category' => 'makanan-snack',
                'name' => 'Roti Bakar Cokelat Keju',
                'slug' => 'roti-bakar-cokelat-keju',
                'description' => 'Roti tawar tebal panggang mentega dengan selai cokelat dan keju parut.',
                'selling_price' => 15000,
                'cost_price' => 6500,
                'use_recipe_stock' => true,
                'recipes' => [
                    ['sku' => 'ING-BREAD-THICK', 'qty' => 1],
                ],
            ],
            [
                'sku' => 'SNK-002',
                'category' => 'makanan-snack',
                'name' => 'French Fries',
                'slug' => 'french-fries',
                'description' => 'Kentang goreng renyah disajikan dengan saus sambal dan tomat.',
                'selling_price' => 18000,
                'cost_price' => 8500,
                'use_recipe_stock' => true,
                'addons' => [
                    'Saus Tambahan' => [
                        ['name' => 'Saus Keju', 'price' => 4000],
                        ['name' => 'Truffle Mayo', 'price' => 6000],
                    ],
                ],
                'recipes' => [
                    ['sku' => 'ING-FRIES-RAW', 'qty' => 150],
                ],
            ],
            [
                'sku' => 'PST-001',
                'category' => 'pastry-bakery',
                'name' => 'Butter Croissant',
                'slug' => 'butter-croissant',
                'description' => 'Croissant renyah berlapis mentega Prancis, dipanggang hangat.',
                'selling_price' => 22000,
                'cost_price' => 11000,
                'use_recipe_stock' => true,
                'recipes' => [
                    ['sku' => 'ING-CROISSANT', 'qty' => 1],
                ],
            ],
        ];

        foreach ($productsData as $index => $p) {
            $product = Product::updateOrCreate(
                ['sku' => $p['sku']],
                [
                    'category_id' => $categories[$p['category']]->id,
                    'name' => $p['name'],
                    'slug' => $p['slug'],
                    'description' => $p['description'],
                    'selling_price' => $p['selling_price'],
                    'cost_price' => $p['cost_price'],
                    'track_stock' => false,
                    'use_recipe_stock' => $p['use_recipe_stock'] ?? false,
                    'is_available' => true,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                ]
            );

            if (! empty($p['variants']) && $product->variants()->count() === 0) {
                foreach ($p['variants'] as $v) {
                    ProductVariant::create([
                        'product_id' => $product->id,
                        'name' => $v['name'],
                        'price_adjustment' => $v['price_adjustment'],
                        'is_default' => $v['is_default'],
                        'is_available' => true,
                    ]);
                }
            }

            if (! empty($p['addons']) && $product->addons()->count() === 0) {
                foreach ($p['addons'] as $groupName => $options) {
                    $addon = ProductAddon::create([
                        'product_id' => $product->id,
                        'name' => $groupName,
                        'is_required' => false,
                        'max_selections' => 3,
                    ]);

                    foreach ($options as $opt) {
                        ProductAddonOption::create([
                            'product_addon_id' => $addon->id,
                            'name' => $opt['name'],
                            'price' => $opt['price'],
                            'is_available' => true,
                        ]);
                    }
                }
            }

            if (! empty($p['recipes']) && $product->recipes()->count() === 0) {
                foreach ($p['recipes'] as $rec) {
                    if (isset($ingredients[$rec['sku']])) {
                        ProductRecipe::create([
                            'product_id' => $product->id,
                            'ingredient_id' => $ingredients[$rec['sku']]->id,
                            'quantity_required' => $rec['qty'],
                        ]);
                    }
                }
            }
        }
    }
}
