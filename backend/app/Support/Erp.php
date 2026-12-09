<?php

namespace App\Support;

use App\Models\Journal;
use App\Models\Parametre;
use App\Models\Taux;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Fonctions communes de l'ERP : paramètres, devises, numérotation, journal d'audit. */
class Erp
{
    public const DEVISES = ['USD', 'CDF'];

    /** Nom de l'application métier (le nom de l'entreprise, lui, est un paramètre et figure sur les devis, factures et reçus). */
    public const APPLICATION = 'Ekenge Pilote';

    public const DEFAUTS = [
        'entreprise' => 'Shalom Ekenge Services', 'adresse' => '', 'telephone' => '', 'email' => '', 'mentions' => '',
        'seuil_validation_usd' => '200', 'taux_defaut' => '2800', 'delai_paiement_jours' => '30',
        // Conditions commerciales par défaut (modifiables par client) : acompte à la commande, validité des devis
        'acompte_pct' => '30', 'validite_devis_jours' => '30',
        // Catégorie de recette des encaissements de factures (vide : « Prestations de services », sinon la première recette)
        'categorie_encaissement' => '',
        // Séparation des tâches sur les dépenses : par défaut, on ne décaisse ni sa propre demande ni une demande qu'on a approuvée
        'caissier_decaisse_sa_demande' => '0', 'valideur_peut_decaisser' => '0',
        // Contrôle des décaissements directs (hors demandes) : pièce justificative exigée
        'justificatif_sorties_directes' => '1',
        // Double authentification obligatoire pour tous les profils (sinon seulement direction, financier, admin)
        'deux_facteurs_tous' => '0',
        // Déconnexion automatique après ce nombre de minutes sans activité (web et mobile)
        'inactivite_minutes' => '30',
        // Lien de téléchargement de l'application mobile, donné aux clients (espace client sur le téléphone)
        'lien_application' => '',
    ];

    private static ?array $cache = null;

    /** Taux déjà lus pendant la requête, par date. */
    private static array $taux = [];

    /** Vide le cache des paramètres (entre deux tests, ou après une modification directe en base). */
    public static function oublier(): void
    {
        self::$cache = null;
        self::$taux = [];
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

    /** Nombre suivi du texte accordé : chaque « (s) » devient « s » au-delà de 1, disparaît sinon (« 1 tâche », « 4 tâches »). */
    public static function pluriel(int|float $n, string $texte): string
    {
        return self::fmtEntier($n).' '.str_replace('(s)', abs($n) >= 2 ? 's' : '', $texte);
    }

    private static function fmtEntier(int|float $n): string
    {
        return number_format($n, 0, ',', ' ');
    }

    /** Taux USD → CDF applicable à une date : dernier taux saisi, sinon taux par défaut. */
    public static function taux(?string $date = null): float
    {
        $date = substr($date ?? today()->toDateString(), 0, 10);

        return self::$taux[$date] ??= (function () use ($date) {
            $t = Taux::whereDate('date', '<=', $date)->orderByDesc('date')->value('usd_cdf');

            return (float) ($t ?: (self::param('taux_defaut') ?: 2800));
        })();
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

    /**
     * Numérotation automatique : D-2026-0001, F-2026-0001, une suite par préfixe et par année du document.
     *
     * Le compteur est verrouillé pendant la lecture et l'écriture : deux documents créés au même instant
     * (web et mobile) ne peuvent pas recevoir le même numéro. Appelée dans la transaction qui crée le document,
     * elle ne laisse aucun trou : si la création échoue, le compteur revient en arrière avec elle
     * (numérotation chronologique et continue exigée pour les factures).
     */
    public static function numero(string $prefixe, $date = null): string
    {
        $annee = $date ? Carbon::parse($date)->year : today()->year;
        $cle = "seq_{$prefixe}_{$annee}";

        return DB::transaction(function () use ($cle, $prefixe, $annee) {
            // Une seule instruction atomique (INSERT … ON DUPLICATE KEY UPDATE valeur = valeur + 1) : elle crée
            // le compteur de l'année ou l'incrémente, et garde la ligne verrouillée jusqu'à la fin de la transaction.
            Parametre::query()->upsert([['cle' => $cle, 'valeur' => '1']], ['cle'], ['valeur' => DB::raw('valeur + 1')]);
            $n = (int) Parametre::whereKey($cle)->value('valeur');
            self::$cache = null;

            return sprintf('%s-%d-%04d', $prefixe, $annee, $n);
        });
    }

    /** Formate un montant : 1 234,50 USD. */
    public static function fmt($montant, ?string $devise = null): string
    {
        return number_format((float) $montant, 2, ',', ' ').($devise ? ' '.$devise : '');
    }

    /**
     * Lit un nombre saisi par un utilisateur, sans jamais se tromper d'un facteur 1 000.
     *
     * Acceptés : « 1234,56 », « 1 234,56 », « 1.234,56 », « 1,234.56 », « 1.234.567 », « 12.5 ».
     * Quand les deux séparateurs sont présents, le dernier est la virgule décimale et l'autre sépare les milliers.
     * Refusés (ValidationException sur $champ) : le texte qui n'est pas un nombre, les groupes de milliers mal formés,
     * et en mode strict (montants, taux) la forme ambiguë « 1.500 » ou « 1,500 » : mille cinq cents ou un et demi ?
     * Les quantités (jusqu'à 3 décimales) se lisent en mode non strict : « 1,500 » = 1,5.
     */
    public static function nombre($v, string $champ = 'montant', bool $strict = true): float
    {
        if ($v === null || is_bool($v) || $v === '') {
            return 0.0;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $brut = trim((string) $v);
        $s = str_replace([' ', "\u{a0}", "\u{202f}", "'"], '', $brut);
        if ($s === '') {
            return 0.0;
        }
        $refus = fn (string $message) => throw ValidationException::withMessages([$champ => $message]);
        $negatif = str_starts_with($s, '-') || str_starts_with($s, '−');
        $s = ltrim($s, '-−');
        if (! preg_match('/^[0-9.,]*[0-9][0-9.,]*$/', $s)) {
            $refus("« {$brut} » n'est pas un nombre valide.");
        }
        $groupes = fn (string $entier, string $sep) => (bool) preg_match('/^\d{1,3}('.preg_quote($sep, '/').'\d{3})*$/', $entier);
        $point = strrpos($s, '.');
        $virgule = strrpos($s, ',');

        if ($point !== false && $virgule !== false) {
            // Les deux séparateurs : le dernier est décimal, l'autre groupe les milliers
            $dec = max($point, $virgule);
            $mil = $dec === $point ? ',' : '.';
            $entier = substr($s, 0, $dec);
            $frac = substr($s, $dec + 1);
            if ($frac === '' || ! ctype_digit($frac) || ! $groupes($entier, $mil)) {
                $refus("« {$brut} » est mal écrit : utilisez par exemple 1 234,56.");
            }
            $n = str_replace($mil, '', $entier).'.'.$frac;
        } elseif ($point !== false || $virgule !== false) {
            $sep = $point !== false ? '.' : ',';
            if (substr_count($s, $sep) > 1) {
                // Plusieurs fois le même séparateur : ce sont des milliers (1.234.567)
                if (! $groupes($s, $sep)) {
                    $refus("« {$brut} » est mal écrit : utilisez par exemple 1 234 567.");
                }
                $n = str_replace($sep, '', $s);
            } else {
                if ($strict && preg_match('/^\d{1,3}'.preg_quote($sep, '/').'\d{3}$/', $s)) {
                    [$a, $b] = explode($sep, $s);
                    $refus("« {$brut} » est ambigu : écrivez {$a}{$b} pour ".number_format((int) ($a.$b), 0, ',', ' ').', ou '.$a.','.rtrim($b, '0').' pour la valeur décimale.');
                }
                $n = str_replace(',', '.', $s);
                if (str_starts_with($n, '.') || str_ends_with($n, '.')) {
                    $refus("« {$brut} » n'est pas un nombre valide.");
                }
            }
        } else {
            $n = $s;
        }

        return $negatif ? -(float) $n : (float) $n;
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
