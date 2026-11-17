<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index sur les colonnes de liaison qui n'en avaient pas : les listes, filtres et contrôles de droits
 * restent rapides quand les données grossissent.
 */
return new class extends Migration
{
    private const COLONNES = [
        'users' => ['departement_id'],
        'journal' => [['entite', 'entite_id'], 'user_id'],
        'interactions' => ['user_id'],
        'relances' => ['user_id'],
        'devis' => ['opportunite_id'],
        'factures' => ['projet_id', 'devis_id', 'jalon_id'],
        'dettes' => ['tiers_id', 'projet_id'],
        'operations' => ['categorie_id', 'tiers_id', 'dette_id', 'transfert_id', 'user_id'],
        'demandes' => ['categorie_id', 'projet_id', 'valideur_id', 'operation_id'],
        'clotures' => ['user_id'],
        'projets' => ['opportunite_id', 'devis_id'],
        'taches' => ['phase_id'],
        'jalons' => ['facture_id'],
        'documents' => ['projet_id', 'tiers_id', 'user_id'],
        'releve_lignes' => ['operation_id'],
        'courriers' => ['tiers_id', 'projet_id', 'user_id'],
        'mouvements_stock' => ['tiers_id', 'user_id'],
        'departements' => ['responsable_id'],
        'courrier_annotations' => ['user_id', 'departement_id'],
    ];

    private function nom(string $table, array $colonnes): string
    {
        return $table.'_'.implode('_', $colonnes).'_idx';
    }

    public function up(): void
    {
        foreach (self::COLONNES as $table => $liste) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($liste as $colonnes) {
                $colonnes = (array) $colonnes;
                $nom = $this->nom($table, $colonnes);
                if (array_diff($colonnes, Schema::getColumnListing($table)) || Schema::hasIndex($table, $nom)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($colonnes, $nom));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLONNES as $table => $liste) {
            foreach ($liste as $colonnes) {
                $nom = $this->nom($table, (array) $colonnes);
                if (Schema::hasTable($table) && Schema::hasIndex($table, $nom)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($nom));
                }
            }
        }
    }
};
