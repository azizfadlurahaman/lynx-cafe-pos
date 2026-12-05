<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            [
                'name' => 'Super Admin LYNX',
                'email' => 'superadmin@lynx.id',
                'phone' => '081100000001',
                'password' => 'LynxAdmin#2026',
                'pin_code' => '111111',
                'role' => Role::SUPER_ADMIN,
            ],
            [
                'name' => 'Admin Operasional',
                'email' => 'admin@lynx.id',
                'phone' => '081100000002',
                'password' => 'LynxAdmin#2026',
                'pin_code' => '222222',
                'role' => Role::ADMIN,
            ],
            [
                'name' => 'Kasir Utama (Rina)',
                'email' => 'kasir@lynx.id',
                'phone' => '081100000003',
                'password' => 'LynxKasir#2026',
                'pin_code' => '333333',
                'role' => Role::CASHIER,
            ],
            [
                'name' => 'Barista Kepala (Bima)',
                'email' => 'barista@lynx.id',
                'phone' => '081100000004',
                'password' => 'LynxBarista#2026',
                'pin_code' => '444444',
                'role' => Role::BARISTA,
            ],
        ];

        foreach ($accounts as $account) {
            $user = User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'phone' => $account['phone'],
                    'password' => Hash::make($account['password']),
                    'pin_code' => Hash::make($account['pin_code']),
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );

            $role = Role::where('name', $account['role'])->first();
            if ($role) {
                $user->roles()->sync([$role->id]);
            }
        }
    }
}
