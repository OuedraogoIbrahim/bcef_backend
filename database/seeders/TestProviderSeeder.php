<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TestProviderSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('slug', 'vehicle_seller')->first();

        $user = User::firstOrCreate(
            ['email' => 'fournisseur@test.bf'],
            [
                'first_name' => 'Moussa',
                'last_name'  => 'Traore',
                'phone'      => '70000001',
                'password'   => Hash::make('Password123!'),
                'is_active'  => true,
            ]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->command->info("Fournisseur de test: {$user->email} / Password123! (rôle: {$role->slug})");
    }
}
