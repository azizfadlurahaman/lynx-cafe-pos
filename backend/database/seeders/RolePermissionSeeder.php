<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'dashboard.view', 'display_name' => 'Lihat Dashboard', 'module' => 'dashboard'],
            ['name' => 'users.manage', 'display_name' => 'Kelola Pengguna & Peran', 'module' => 'users'],
            ['name' => 'settings.manage', 'display_name' => 'Kelola Pengaturan Kafe & Payment', 'module' => 'settings'],
            ['name' => 'products.manage', 'display_name' => 'Kelola Produk', 'module' => 'catalog'],
            ['name' => 'categories.manage', 'display_name' => 'Kelola Kategori', 'module' => 'catalog'],
            ['name' => 'tables.manage', 'display_name' => 'Kelola Meja & QR Code', 'module' => 'tables'],
            ['name' => 'inventory.manage', 'display_name' => 'Kelola Bahan Baku & Resep', 'module' => 'inventory'],
            ['name' => 'pos.operate', 'display_name' => 'Operasikan Kasir POS', 'module' => 'pos'],
            ['name' => 'orders.manage', 'display_name' => 'Kelola Pesanan & Pembayaran', 'module' => 'orders'],
            ['name' => 'kitchen.operate', 'display_name' => 'Operasikan Layar Dapur (KDS)', 'module' => 'kitchen'],
            ['name' => 'payments.manage', 'display_name' => 'Kelola Pembayaran & Refund', 'module' => 'payments'],
            ['name' => 'reports.view', 'display_name' => 'Lihat & Ekspor Laporan', 'module' => 'reports'],
            ['name' => 'sync.operate', 'display_name' => 'Sinkronisasi Data Offline', 'module' => 'sync'],
        ];

        $permissionModels = collect($permissions)->mapWithKeys(function (array $item) {
            $perm = Permission::updateOrCreate(
                ['name' => $item['name']],
                ['display_name' => $item['display_name'], 'module' => $item['module']]
            );

            return [$item['name'] => $perm->id];
        });

        $roles = [
            Role::SUPER_ADMIN => [
                'display_name' => 'Super Admin',
                'description' => 'Akses penuh ke seluruh modul sistem, pengguna, dan konfigurasi.',
                'permissions' => $permissionModels->keys()->all(),
            ],
            Role::ADMIN => [
                'display_name' => 'Admin',
                'description' => 'Mengelola produk, kategori, meja, inventori, transaksi, dan laporan.',
                'permissions' => [
                    'dashboard.view',
                    'products.manage',
                    'categories.manage',
                    'tables.manage',
                    'inventory.manage',
                    'orders.manage',
                    'payments.manage',
                    'reports.view',
                    'sync.operate',
                ],
            ],
            Role::CASHIER => [
                'display_name' => 'Kasir',
                'description' => 'Membuat transaksi POS, menerima pesanan pelanggan, memproses pembayaran, dan mencetak struk.',
                'permissions' => [
                    'dashboard.view',
                    'pos.operate',
                    'orders.manage',
                    'payments.manage',
                    'tables.manage',
                    'sync.operate',
                ],
            ],
            Role::BARISTA => [
                'display_name' => 'Barista / Dapur',
                'description' => 'Melihat pesanan masuk di KDS, memproses, dan memperbarui status pesanan.',
                'permissions' => [
                    'kitchen.operate',
                    'orders.manage',
                ],
            ],
        ];

        foreach ($roles as $roleName => $config) {
            $role = Role::updateOrCreate(
                ['name' => $roleName],
                [
                    'display_name' => $config['display_name'],
                    'description' => $config['description'],
                ]
            );

            $permIds = collect($config['permissions'])
                ->map(fn ($name) => $permissionModels[$name] ?? null)
                ->filter()
                ->values()
                ->all();

            $role->permissions()->sync($permIds);
        }
    }
}
