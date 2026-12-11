<?php

namespace App\Support;

use App\Models\Departement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Qui voit quoi. Principe du moindre privilège : chaque profil n'accède qu'à ce qui sert à son travail.
 *
 * Pour chaque profil et chaque module : un niveau (aucun, lecture, écriture — ou oui/non pour une autorisation simple)
 * et, pour les modules qui contiennent des dossiers, une portée : ses propres dossiers, ceux de son service, ou tout.
 * Les valeurs ci-dessous s'appliquent tant que l'administrateur ne les a pas modifiées (table « permissions »).
 */
class Permissions
{
    /** clé => [libellé, explication, type, avec portée ?] ; type : niveaux (aucun/lecture/ecriture), lecture (aucun/lecture), oui (aucun/oui) */
    public const MODULES = [
        'prospects' => ['Prospects, clients et pipeline', 'Fiches clients, échanges, relances, opportunités et devis.', 'niveaux', true],
        'rapports_commerciaux' => ['Rapports commerciaux', 'Taux de conversion, chiffre gagné et statistiques par commercial.', 'lecture', true],
        'projets' => ['Projets et tâches', 'Planning, tâches, Gantt, documents et jalons des projets. Une tâche reste toujours accessible à la personne à qui elle est confiée.', 'niveaux', true],
        'finances_projets' => ['Budget et marge des projets', 'Coûts internes, budget, dépenses réelles et marge de chaque projet visible.', 'lecture', false],
        'charge' => ['Charge par personne', "Heures et tâches de chaque membre de l'équipe.", 'lecture', false],
        'calendrier_equipe' => ["Calendrier de toute l'équipe", 'Sans ce droit, le calendrier ne montre que ses propres échéances.', 'oui', false],
        'tresorerie' => ['Trésorerie et factures', 'Soldes des comptes, opérations, factures, échéancier, rapports financiers.', 'niveaux', false],
        'demandes' => ['Demandes de dépense', 'Faire ses propres demandes de dépense.', 'oui', false],
        'valider' => ['Validation des dépenses', 'Voir toutes les demandes et les approuver ou les rejeter.', 'oui', false],
        'stock' => ['Stock', 'Articles, quantités et mouvements de stock.', 'niveaux', false],
        'couts_stock' => ['Prix et valeur du stock', "Prix d'achat, coût moyen et valeur du stock.", 'lecture', false],
        'maintenance' => ['Maintenance et SAV', "Contrats de maintenance, parc d'équipements chez les clients, interventions et bons signés. Une intervention reste toujours accessible au technicien à qui elle est confiée.", 'niveaux', true],
        'achats' => ['Achats et fournisseurs', 'Fiches fournisseurs, bons de commande, réceptions de marchandise et factures fournisseur (qui créent les dettes à payer).', 'niveaux', false],
        'courrier' => ['Courrier', 'Lecture : seulement les courriers confiés à la personne ou à son service. Écriture : tout le registre (hors confidentiel).', 'niveaux', false],
    ];

    public const NIVEAUX = ['aucun' => 'Aucun accès', 'lecture' => 'Lecture', 'ecriture' => 'Modification', 'oui' => 'Autorisé'];

    public const PORTEES = ['miens' => 'Ses dossiers', 'service' => 'Son service', 'tout' => 'Tout'];

    private const A = ['niveau' => 'aucun'];

    /** Valeurs par défaut, au plus juste pour chaque métier. */
    public const DEFAUTS = [
        'direction' => [
            'prospects' => ['niveau' => 'ecriture', 'portee' => 'tout'], 'rapports_commerciaux' => ['niveau' => 'lecture', 'portee' => 'tout'],
            'projets' => ['niveau' => 'ecriture', 'portee' => 'tout'], 'finances_projets' => ['niveau' => 'lecture'], 'charge' => ['niveau' => 'lecture'],
            'calendrier_equipe' => ['niveau' => 'oui'],
            'tresorerie' => ['niveau' => 'lecture'], 'demandes' => ['niveau' => 'oui'], 'valider' => ['niveau' => 'oui'],
            // La direction contrôle le stock, elle ne le manipule pas
            'stock' => ['niveau' => 'lecture'], 'couts_stock' => ['niveau' => 'lecture'], 'courrier' => ['niveau' => 'ecriture'],
            'maintenance' => ['niveau' => 'ecriture', 'portee' => 'tout'],
            // Pour l'instant réservé à la direction
            'achats' => ['niveau' => 'ecriture'],
        ],
        'commercial' => [
            // Ses propres clients (et les prospects pas encore attribués), ses propres chiffres
            'prospects' => ['niveau' => 'ecriture', 'portee' => 'miens'], 'rapports_commerciaux' => ['niveau' => 'lecture', 'portee' => 'miens'],
            'projets' => ['niveau' => 'lecture', 'portee' => 'miens'], 'finances_projets' => self::A, 'charge' => self::A,
            'tresorerie' => self::A, 'demandes' => self::A, 'valider' => self::A,
            'stock' => self::A, 'couts_stock' => self::A, 'courrier' => ['niveau' => 'lecture'],
            // Les contrats et le parc de ses propres clients
            'maintenance' => ['niveau' => 'lecture', 'portee' => 'miens'],
            'achats' => self::A,
        ],
        'financier' => [
            'prospects' => self::A, 'rapports_commerciaux' => self::A,
            'projets' => ['niveau' => 'lecture', 'portee' => 'tout'], 'finances_projets' => ['niveau' => 'lecture'], 'charge' => self::A,
            'tresorerie' => ['niveau' => 'ecriture'], 'demandes' => ['niveau' => 'oui'], 'valider' => self::A,
            'stock' => ['niveau' => 'ecriture'], 'couts_stock' => ['niveau' => 'lecture'], 'courrier' => ['niveau' => 'lecture'],
            // Pour facturer les contrats et les dépannages
            'maintenance' => ['niveau' => 'lecture', 'portee' => 'tout'],
            'achats' => self::A,
        ],
        'chef_projet' => [
            // Les projets qu'il dirige ou sur lesquels il a des tâches
            'prospects' => self::A, 'rapports_commerciaux' => self::A,
            'projets' => ['niveau' => 'ecriture', 'portee' => 'miens'], 'finances_projets' => ['niveau' => 'lecture'], 'charge' => ['niveau' => 'lecture'],
            'tresorerie' => self::A, 'demandes' => ['niveau' => 'oui'], 'valider' => self::A,
            // Sort le matériel pour ses chantiers, sans voir les prix d'achat
            'stock' => ['niveau' => 'ecriture'], 'couts_stock' => self::A, 'courrier' => ['niveau' => 'lecture'],
            // Responsable technique : planifie les visites et les dépannages
            'maintenance' => ['niveau' => 'ecriture', 'portee' => 'tout'],
            'achats' => self::A,
        ],
        'technicien' => [
            // Uniquement les tâches qui lui sont confiées (accès accordé tâche par tâche, sans le module Projets)
            'prospects' => self::A, 'rapports_commerciaux' => self::A, 'projets' => self::A, 'finances_projets' => self::A, 'charge' => self::A,
            'calendrier_equipe' => self::A, 'tresorerie' => self::A, 'demandes' => ['niveau' => 'oui'], 'valider' => self::A,
            'stock' => self::A, 'couts_stock' => self::A, 'courrier' => self::A,
            // Seulement les interventions qui lui sont confiées (accès accordé intervention par intervention)
            'maintenance' => self::A,
            'achats' => self::A,
        ],
        'secretariat' => [
            'prospects' => self::A, 'rapports_commerciaux' => self::A, 'projets' => self::A, 'finances_projets' => self::A, 'charge' => self::A,
            'tresorerie' => self::A, 'demandes' => ['niveau' => 'oui'], 'valider' => self::A,
            'stock' => self::A, 'couts_stock' => self::A, 'courrier' => ['niveau' => 'ecriture'],
            // Reçoit les appels de panne : enregistre les dépannages
            'maintenance' => ['niveau' => 'ecriture', 'portee' => 'tout'],
            'achats' => self::A,
        ],
    ];

    /**
     * Profils qui voient tout ce qui se passe dans l'entreprise : au moins la lecture de chaque module, sur tous les
     * dossiers (portée « Tout »), quels que soient les réglages de l'administrateur. Seul le droit de modifier se règle.
     */
    public const VOIT_TOUT = ['direction'];

    /** Autorisations d'agir (pas de consultation) : non concernées par VOIT_TOUT. */
    public const ACTIONS = ['demandes', 'valider'];

    /** Ce module est toujours visible en entier pour ce profil (réglage verrouillé dans l'écran des droits). */
    public static function verrouille(string $role, string $module): bool
    {
        return in_array($role, self::VOIT_TOUT, true) && ! in_array($module, self::ACTIONS, true) && isset(self::MODULES[$module]);
    }

    /** Applique VOIT_TOUT à une matrice : lecture au minimum (ou autorisé), portée « Tout ». */
    private static function voirTout(array $m): array
    {
        foreach (self::VOIT_TOUT as $role) {
            foreach (self::MODULES as $module => [, , $type, $avecPortee]) {
                if (! self::verrouille($role, $module)) {
                    continue;
                }
                $niveau = $m[$role][$module]['niveau'] ?? 'aucun';
                $m[$role][$module] = [
                    'niveau' => $niveau !== 'aucun' ? $niveau : ($type === 'oui' ? 'oui' : 'lecture'),
                    'portee' => $avecPortee ? 'tout' : null,
                ];
            }
        }

        return $m;
    }

    private static ?array $matrice = null;

    /** Matrice effective : valeurs par défaut, remplacées par les choix de l'administrateur. */
    public static function matrice(): array
    {
        if (self::$matrice !== null) {
            return self::$matrice;
        }
        $m = self::DEFAUTS;
        try {
            if (Schema::hasTable('permissions')) {
                foreach (DB::table('permissions')->get() as $p) {
                    if (isset($m[$p->role]) && isset(self::MODULES[$p->module])) {
                        $m[$p->role][$p->module] = ['niveau' => $p->niveau, 'portee' => $p->portee];
                    }
                }
            }
        } catch (\Throwable) {
            // Base injoignable : aucun accès (on ne retombe jamais sur des droits plus larges), sans mise en cache
            return array_map(fn ($modules) => array_map(fn ($v) => ['niveau' => 'aucun'] + $v, $modules), self::DEFAUTS);
        }

        return self::$matrice = self::voirTout($m);
    }

    /** Vide le cache de la matrice (après un changement, et dans les tests). */
    public static function oublier(): void
    {
        self::$matrice = null;
    }

    /** Droit au format historique : null (aucun), 'r' (lecture), 'rw' (écriture) ou true (autorisation simple). */
    public static function droit(string $role, string $module): string|bool|null
    {
        if ($module === 'admin') {
            return $role === 'admin' ? true : null;
        }
        if (! isset(self::MODULES[$module])) {
            return null;
        }
        if ($role === 'admin') {
            return ['oui' => true, 'lecture' => 'r', 'niveaux' => 'rw'][self::MODULES[$module][2]];
        }
        $n = self::matrice()[$role][$module]['niveau'] ?? 'aucun';

        return ['lecture' => 'r', 'ecriture' => 'rw', 'oui' => true][$n] ?? null;
    }

    /** Tous les droits d'un profil (transmis à l'application mobile). */
    public static function droits(string $role): array
    {
        $d = [];
        foreach ([...array_keys(self::MODULES), 'admin'] as $module) {
            if (($v = self::droit($role, $module)) !== null) {
                $d[$module] = $v;
            }
        }

        return $d;
    }

    /** Portée d'un droit pour un profil : miens, service ou tout. */
    public static function portee(string $role, string $module): string
    {
        if ($role === 'admin' || ! (self::MODULES[$module][3] ?? false)) {
            return 'tout';
        }

        return self::matrice()[$role][$module]['portee'] ?? 'miens';
    }

    /**
     * Personnes dont l'utilisateur voit les dossiers pour un module : null = tout le monde ;
     * sinon lui-même, ou les membres des services dont il fait partie ou qu'il dirige.
     */
    public static function perimetre(User $u, string $module): ?array
    {
        $portee = self::portee($u->role, $module);
        if ($portee === 'tout') {
            return null;
        }
        if ($portee === 'service') {
            $services = Departement::where('responsable_id', $u->id)->pluck('id')->push($u->departement_id)->filter()->unique();
            if ($services->isNotEmpty()) {
                $ids = User::whereIn('departement_id', $services)->pluck('id')
                    ->merge(Departement::whereIn('id', $services)->pluck('responsable_id'))->filter()->push($u->id);

                return $ids->unique()->values()->all();
            }
        }

        return [$u->id];
    }

    /** Enregistre la matrice choisie par l'administrateur (le profil administrateur n'est jamais modifiable). */
    public static function enregistrer(array $choix): void
    {
        self::garderPrecedente();
        DB::transaction(function () use ($choix) {
            foreach (self::DEFAUTS as $role => $modules) {
                foreach (self::MODULES as $module => [, , $type, $avecPortee]) {
                    $permis = ['niveaux' => ['aucun', 'lecture', 'ecriture'], 'lecture' => ['aucun', 'lecture'], 'oui' => ['aucun', 'oui']][$type];
                    $niveau = $choix[$role][$module]['niveau'] ?? null;
                    if (! in_array($niveau, $permis, true)) {
                        continue;
                    }
                    $portee = $avecPortee ? ($choix[$role][$module]['portee'] ?? 'miens') : null;
                    $portee = $portee && array_key_exists($portee, self::PORTEES) ? $portee : ($avecPortee ? 'miens' : null);
                    DB::table('permissions')->updateOrInsert(['role' => $role, 'module' => $module],
                        ['niveau' => $niveau, 'portee' => $portee, 'updated_at' => now(), 'created_at' => now()]);
                }
            }
        });
        self::oublier();
    }

    /** Supprime les choix de l'administrateur : retour aux valeurs par défaut. */
    public static function reinitialiser(): void
    {
        self::garderPrecedente();
        DB::table('permissions')->delete();
        self::oublier();
    }

    /** Garde la matrice actuelle (choix enregistrés) pour pouvoir y revenir. */
    private static function garderPrecedente(): void
    {
        $lignes = DB::table('permissions')->get(['role', 'module', 'niveau', 'portee'])->map(fn ($p) => (array) $p)->all();
        Erp::definir('droits_precedents', json_encode($lignes));
    }

    /** Une version précédente des droits est-elle gardée ? */
    public static function aUnePrecedente(): bool
    {
        return Erp::param('droits_precedents') !== '';
    }

    /** Revient à la version précédente (et garde l'actuelle : on peut faire l'aller-retour). */
    public static function revenir(): void
    {
        $precedente = json_decode((string) Erp::param('droits_precedents'), true) ?: [];
        DB::transaction(function () use ($precedente) {
            self::garderPrecedente();
            DB::table('permissions')->delete();
            foreach ($precedente as $p) {
                DB::table('permissions')->insert($p + ['created_at' => now(), 'updated_at' => now()]);
            }
        });
        self::oublier();
    }
}
