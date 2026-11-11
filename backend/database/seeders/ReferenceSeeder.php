<?php

namespace Database\Seeders;

use App\Models\Categorie;
use Illuminate\Database\Seeder;

/** Données de référence : catégories de recettes et de dépenses par défaut. */
class ReferenceSeeder extends Seeder
{
    public static function semer(): void
    {
        if (Categorie::exists()) {
            return;
        }
        foreach (['Prestations de services', 'Acomptes clients', 'Autres recettes'] as $n) {
            Categorie::create(['nom' => $n, 'sens' => 'recette']);
        }
        foreach (['Loyer', 'Salaires', 'Carburant et transport', 'Achats projet', 'Sous-traitance', 'Taxes et impôts', 'Communication', 'Fournitures', 'Autres dépenses'] as $n) {
            Categorie::create(['nom' => $n, 'sens' => 'depense']);
        }
    }

    public function run(): void
    {
        self::semer();
    }
}
