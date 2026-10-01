<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            SettingSeeder::class,
            RolePermissionSeeder::class,
            CategorySeeder::class,
            // PublicationRateSeeder::class,
            AdminUserSeeder::class,
            TestProviderSeeder::class,
            TestClientSeeder::class,

        ]);
    }
}
