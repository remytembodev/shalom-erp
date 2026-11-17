<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Index composés pour les requêtes les plus fréquentes : relances à faire, tâches d'une personne. */
return new class extends Migration
{
    private const INDEX = [
        'relances' => [['tiers_id', 'fait', 'echeance'], ['user_id', 'fait', 'echeance']],
        'taches' => [['responsable_id', 'statut'], ['projet_id', 'statut']],
        'operations' => [['compte_id', 'annulee'], ['projet_id', 'sens']],
    ];

    private function nom(string $table, array $colonnes): string
    {
        return $table.'_'.implode('_', $colonnes).'_idx';
    }

    public function up(): void
    {
        foreach (self::INDEX as $table => $liste) {
            foreach ($liste as $colonnes) {
                if (Schema::hasTable($table) && ! Schema::hasIndex($table, $this->nom($table, $colonnes))) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($colonnes, $this->nom($table, $colonnes)));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEX as $table => $liste) {
            foreach ($liste as $colonnes) {
                if (Schema::hasTable($table) && Schema::hasIndex($table, $this->nom($table, $colonnes))) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($this->nom($table, $colonnes)));
                }
            }
        }
    }
};
