<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Véhicules',
                'slug' => 'vehicules',
                'description' => 'Vente de véhicules neufs et d\'occasion (voitures, camions, motos, engins)',
                'type' => 'product',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'name' => 'Électroménager',
                'slug' => 'electromenager',
                'description' => 'Vente d\'appareils électroménagers pour particuliers et entreprises',
                'type' => 'product',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'name' => 'Transport de marchandises',
                'slug' => 'transport-marchandises',
                'description' => 'Prestations de transport de fret et de marchandises d\'un point A à un point B',
                'type' => 'service',
                'is_active' => true,
                'is_system' => true,
            ],
            [
                'name' => 'Location de véhicules',
                'slug' => 'location-vehicules',
                'description' => 'Location de véhicules légers, utilitaires et engins avec ou sans chauffeur',
                'type' => 'rental',
                'is_active' => true,
                'is_system' => true,
            ],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}
