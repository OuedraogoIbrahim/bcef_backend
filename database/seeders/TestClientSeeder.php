<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class TestClientSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::where('slug', 'client')->first();

        $user = User::firstOrCreate(
            ['email' => 'client@test.bf'],
            [
                'first_name' => 'Moussa',
                'last_name'  => 'Traore',
                'phone'      => '70000003',
                'password'   => Hash::make('Password123!'),
                'is_active'  => true,
            ]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);

        $this->command->info("Fournisseur de test: {$user->email} / Password123! (rôle: {$role->slug})");
    }
}