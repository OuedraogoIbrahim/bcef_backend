<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $adminUser = User::updateOrCreate(
            ['email' => 'admin@bcef.bf'],
            [
                'first_name' => 'Super',
                'last_name' => 'Admin',
                'phone' => '+22670000000',
                'password' => Hash::make('Password123!'),
                'has_lifetime_access' => true,
                'is_identity_verified' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $adminRole = Role::where('slug', 'admin')->first();
        if ($adminRole) {
            $adminUser->roles()->syncWithoutDetaching([$adminRole->id]);
        }
    }
}
