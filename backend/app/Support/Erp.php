<?php

namespace App\Support;

use App\Models\Journal;
use App\Models\Parametre;
use App\Models\Taux;
use Illuminate\Database\Eloquent\Model;

/** Fonctions communes de l'ERP : paramètres, devises, numérotation, journal d'audit. */
class Erp
{
    public const DEVISES = ['USD', 'CDF'];

    /** Nom de l'application métier (le nom de l'entreprise, lui, est un paramètre et figure sur les devis, factures et reçus). */
    public const APPLICATION = 'Ekenge Pilote';

    public const DEFAUTS = [
        'entreprise' => 'Shalom Ekenge Services', 'adresse' => '', 'telephone' => '', 'email' => '', 'mentions' => '',
        'seuil_validation_usd' => '200', 'taux_defaut' => '2800', 'delai_paiement_jours' => '30',
        // Séparation des tâches sur les dépenses : par défaut, on ne décaisse ni sa propre demande ni une demande qu'on a approuvée
        'caissier_decaisse_sa_demande' => '0', 'valideur_peut_decaisser' => '0',
        // Contrôle des décaissements directs (hors demandes) : pièce justificative exigée
        'justificatif_sorties_directes' => '1',
        // Double authentification obligatoire pour tous les profils (sinon seulement direction, financier, admin)
        'deux_facteurs_tous' => '0',
        // Déconnexion automatique après ce nombre de minutes sans activité (web et mobile)
        'inactivite_minutes' => '30',
    ];

    private static ?array $cache = null;

    /** Vide le cache des paramètres (entre deux tests, ou après une modification directe en base). */
    public static function oublier(): void
    {
        self::$cache = null;
    }

    /** Tous les paramètres de l'entreprise (valeurs par défaut + base), mis en cache pour la requête. */
    public static function params(): array
    {
        return self::$cache ??= array_merge(self::DEFAUTS, Parametre::pluck('valeur', 'cle')->all());
    }

    /** Valeur d'un paramètre. */
    public static function param(string $cle): string
    {
        return (string) (self::params()[$cle] ?? '');
    }

    /** Enregistre un paramètre. */
    public static function definir(string $cle, ?string $valeur): void
    {
        Parametre::updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
        self::$cache = null;
    }

    /** Taux USD → CDF applicable à une date : dernier taux saisi, sinon taux par défaut. */
    public static function taux(?string $date = null): float
    {
        $t = Taux::whereDate('date', '<=', $date ?? today()->toDateString())->orderByDesc('date')->value('usd_cdf');

        return (float) ($t ?: (self::param('taux_defaut') ?: 2800));
    }

    /** Convertit un montant en USD au taux du jour (ou d'une date). */
    public static function versUsd(float $montant, string $devise, ?string $date = null): float
    {
        return round($devise === 'USD' ? $montant : $montant / self::taux($date), 2);
    }

    /** Convertit un montant d'une devise à l'autre (USD / CDF). */
    public static function convertir(float $montant, string $de, string $vers, ?string $date = null): float
    {
        if ($de === $vers) {
            return round($montant, 2);
        }
        $usd = self::versUsd($montant, $de, $date);

        return round($vers === 'USD' ? $usd : $usd * self::taux($date), 2);
    }

    /** Numérotation automatique : D-2026-0001, F-2026-0001. */
    public static function numero(string $prefixe): string
    {
        $cle = "seq_{$prefixe}_".today()->year;
        $n = ((int) Parametre::where('cle', $cle)->value('valeur')) + 1;
        self::definir($cle, (string) $n);

        return sprintf('%s-%d-%04d', $prefixe, today()->year, $n);
    }

    /** Formate un montant : 1 234,50 USD. */
    public static function fmt($montant, ?string $devise = null): string
    {
        return number_format((float) $montant, 2, ',', ' ').($devise ? ' '.$devise : '');
    }

    /** Lit un nombre saisi à la française (virgule, espaces). */
    public static function nombre($v): float
    {
        return (float) str_replace([' ', "\u{a0}", ','], ['', '', '.'], (string) $v);
    }

    /** Trace une action sensible dans le journal (utilisateur, objet, détail). */
    public static function journal(string $action, ?string $entite = null, ?int $id = null, ?string $detail = null): void
    {
        Journal::create([
            'user_id' => auth()->id(), 'action' => $action, 'entite' => $entite, 'entite_id' => $id,
            'detail' => $detail ? mb_substr($detail, 0, 4000) : null, 'created_at' => now(),
        ]);
    }

    /**
     * Changements d'un modèle pas encore enregistré, lisibles : « objet : "ancien" → "nouveau" ; … ».
     * À appeler avant save() : le journal garde ainsi l'ancienne valeur, que l'administrateur peut remettre.
     */
    public static function ecarts(Model $m, array $ignorer = ['updated_at', 'password', 'remember_token']): string
    {
        $court = fn ($v) => $v === null || $v === '' ? '(vide)' : '« '.mb_strimwidth(is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), 0, 300, '…').' »';

        return collect($m->getDirty())->except($ignorer)
            ->map(fn ($nouveau, $champ) => $champ.' : '.$court($m->getRawOriginal($champ)).' → '.$court($nouveau))
            ->implode(' ; ');
    }
}
