<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // 1. Seed roles & permissions FIRST (user assignment depends on them)
        $this->call(RolesAndPermissionsSeeder::class);

        // 2. Ensure a super_admin user always exists for CMS access
        $admin = User::updateOrCreate(
            ['email' => 'admin@arabacademy.com'],
            [
                'name'      => 'Arab Academy Admin',
                'password'  => \Illuminate\Support\Facades\Hash::make('Admin@2024'),
                'role'      => 'super_admin',   // legacy column (keep during migration)
                'is_active' => true,
            ]
        );

        // Assign Spatie role (idempotent)
        $admin->syncRoles(['super_admin']);

        $this->call(PageTemplatesSeeder::class);
        $this->call(MenuPagesSeeder::class);
    }
}
