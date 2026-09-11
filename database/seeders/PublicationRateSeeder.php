<?php

namespace Database\Seeders;

use App\Models\PublicationRate;
use App\Models\Role;
use Illuminate\Database\Seeder;

class PublicationRateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $vehicleRole = Role::where('slug', 'vehicle_seller')->first();
        $applianceRole = Role::where('slug', 'appliance_seller')->first();
        $transporterRole = Role::where('slug', 'transporter')->first();

        $rates = [
            [
                'role_id' => $vehicleRole?->id,
                'amount' => 5000.00,
                'currency' => 'XOF',
            ],
            [
                'role_id' => $applianceRole?->id,
                'amount' => 2500.00,
                'currency' => 'XOF',
            ],
            [
                'role_id' => $transporterRole?->id,
                'amount' => 3000.00,
                'currency' => 'XOF',
            ],
        ];

        foreach ($rates as $rate) {
            if ($rate['role_id']) {
                PublicationRate::updateOrCreate(
                    ['role_id' => $rate['role_id']],
                    $rate
                );
            }
        }
    }
}
