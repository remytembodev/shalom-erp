<?php

namespace App\Support;

use App\Models\ActionProspection;
use App\Models\Interaction;
use App\Models\ProgrammeProspection;
use App\Models\Relance;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Programme de prospection des commerciaux : un mois découpé en semaines et en jours, des actions datées
 * et des objectifs. Partagé par l'écran web, l'API mobile et les rappels du matin.
 *
 * Droits : chacun gère son propre programme (droit d'écriture sur les prospects) ; la direction, ou un chef
 * de service selon la portée de son profil, voit et prépare celui des commerciaux de son périmètre.
 */
class Prospection
{
    public const JOURS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /** Répétitions proposées à la saisie, pour bâtir le programme vite. */
    public const REPETITIONS = ['non' => 'Une seule fois', 'semaine' => 'Chaque jour ouvré de la semaine', 'mois' => 'Chaque semaine du mois, même jour'];

    // --- Droits ---

    /** Commerciaux dont l'utilisateur peut voir et préparer le programme (lui-même compris). */
    public static function commerciaux(User $u): Collection
    {
        if (! $u->peut('prospects')) {
            return collect();
        }
        $ids = $u->perimetre('prospects');

        return User::where('actif', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get()
            ->filter(fn ($x) => $x->id === $u->id || $x->peut('prospects', 'w'))->values();
    }

    /** Peut voir la prospection d'un commercial : droit « prospects » et commercial dans son périmètre (null = toute l'équipe). */
    public static function peutVoir(User $u, int $commercial): bool
    {
        if (! $u->peut('prospects')) {
            return false;
        }
        $ids = $u->perimetre('prospects');

        return $ids === null || in_array($commercial, $ids, true);
    }

    /** Peut planifier ou modifier la prospection d'un commercial : droit d'écriture et visibilité. */
    public static function peutGerer(User $u, int $commercial): bool
    {
        return $u->peut('prospects', 'w') && self::peutVoir($u, $commercial);
    }

    // --- Calendrier ---

    /** « décembre 2026 » */
    public static function libelleMois(Carbon $mois): string
    {
        return self::MOIS[$mois->month - 1].' '.$mois->year;
    }

    /** « lundi 7 décembre » */
    public static function libelleJour(Carbon $d): string
    {
        return self::JOURS[$d->dayOfWeekIso - 1].' '.$d->day.' '.self::MOIS[$d->month - 1];
    }

    /** Mois demandé (AAAA-MM), le mois en cours par défaut. */
    public static function mois(?string $m): Carbon
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $m) ? Carbon::parse($m.'-01')->startOfDay() : today()->startOfMonth();
    }

    /**
     * Semaines du mois, du lundi au dimanche ; seuls les jours du mois y figurent.
     *
     * @return array<int, array{numero:int, debut:Carbon, fin:Carbon, jours:Carbon[]}>
     */
    public static function semaines(Carbon $mois): array
    {
        $fin = $mois->copy()->endOfMonth()->startOfDay();
        $semaines = [];
        for ($lundi = $mois->copy()->startOfWeek(Carbon::MONDAY); $lundi->lte($fin); $lundi->addWeek()) {
            $jours = [];
            for ($i = 0; $i < 7; $i++) {
                $j = $lundi->copy()->addDays($i);
                if ($j->month === $mois->month) {
                    $jours[] = $j;
                }
            }
            $semaines[] = ['numero' => count($semaines) + 1, 'debut' => $jours[0], 'fin' => end($jours), 'jours' => $jours];
        }

        return $semaines;
    }

    // --- Lecture ---

    /** Actions d'un commercial entre deux dates, rangées par jour puis par heure. */
    public static function actions(int $commercial, Carbon $du, Carbon $au): Collection
    {
        return ActionProspection::with('tiers')->where('user_id', $commercial)
            ->whereDate('date', '>=', $du->toDateString())->whereDate('date', '<=', $au->toDateString())
            ->orderBy('date')->orderByRaw('heure is null')->orderBy('heure')->orderBy('id')->get();
    }

    /** Relances (prochaines actions des fiches) d'un commercial entre deux dates : elles font partie de sa journée. */
    public static function relances(int $commercial, Carbon $du, Carbon $au): Collection
    {
        return Relance::with('tiers')->where('user_id', $commercial)->where('fait', false)
            ->whereDate('echeance', '>=', $du->toDateString())->whereDate('echeance', '<=', $au->toDateString())->orderBy('echeance')->get();
    }

    /** Actions prévues d'un jour, pour le tableau de bord et les rappels. */
    public static function duJour(int $commercial, Carbon $jour): Collection
    {
        return self::actions($commercial, $jour, $jour)->where('statut', 'Prévue')->values();
    }

    /** Actions restées « Prévue » après leur date (à faire, reporter ou annuler). */
    public static function enRetard(int $commercial): Collection
    {
        return ActionProspection::with('tiers')->where('user_id', $commercial)->where('statut', 'Prévue')
            ->whereDate('date', '<', today()->toDateString())->orderBy('date')->get();
    }

    /** Programme mensuel du commercial (créé à la volée, non enregistré tant qu'il est vide). */
    public static function programme(int $commercial, Carbon $mois): ProgrammeProspection
    {
        return ProgrammeProspection::firstOrNew(['user_id' => $commercial, 'mois' => $mois->format('Y-m')]);
    }

    /**
     * Objectifs du mois et réalisé : visites (visites, démarchage, rendez-vous faits), appels (appels et relances
     * faits), nouveaux prospects enregistrés à son nom, et part des actions du mois déjà faites.
     */
    public static function bilan(int $commercial, Carbon $mois): array
    {
        $p = self::programme($commercial, $mois);
        $actions = self::actions($commercial, $mois->copy()->startOfMonth(), $mois->copy()->endOfMonth());
        $faites = $actions->where('statut', 'Faite');
        $utiles = $actions->where('statut', '!=', 'Annulée');
        $prospects = Tiers::where('commercial_id', $commercial)->where('type', 'prospect')
            ->whereBetween('created_at', [$mois->copy()->startOfMonth(), $mois->copy()->endOfMonth()->endOfDay()])->count();

        return [
            'visites' => ['objectif' => $p->objectif_visites ?? 0, 'fait' => $faites->whereIn('type', ['Visite', 'Démarchage terrain', 'Rendez-vous'])->count()],
            'appels' => ['objectif' => $p->objectif_appels ?? 0, 'fait' => $faites->whereIn('type', ['Appel', 'Relance'])->count()],
            'prospects' => ['objectif' => $p->objectif_prospects ?? 0, 'fait' => $prospects],
            'actions' => ['prevues' => $utiles->count(), 'faites' => $faites->count(), 'en_retard' => $actions->filter->enRetard()->count()],
        ];
    }

    // --- Écriture ---

    /** Règles d'une action (création ou modification). */
    public static function regles(): array
    {
        return [
            'date' => 'required|date',
            'heure' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'type' => ['required', Rule::in(ActionProspection::TYPES)],
            'tiers_id' => 'nullable|integer|exists:tiers,id',
            'cible' => 'nullable|string|max:190',
            'objectif' => 'nullable|string|max:500',
        ];
    }

    /** Une action vise un prospect visible par l'auteur, ou à défaut une cible libre (entreprise, zone). */
    public static function verifierCible(User $auteur, array $d): void
    {
        if (empty($d['tiers_id']) && trim((string) ($d['cible'] ?? '')) === '') {
            throw ValidationException::withMessages(['cible' => 'Indiquez le prospect, ou à défaut l\'entreprise ou la zone visée.']);
        }
        if (! empty($d['tiers_id']) && ! Tiers::findOrFail($d['tiers_id'])->visiblePar($auteur)) {
            throw ValidationException::withMessages(['tiers_id' => 'Ce prospect n\'est pas dans votre portefeuille.']);
        }
    }

    /**
     * Ajoute une action au programme d'un commercial ; avec une répétition, une par jour ouvré de la semaine
     * (lundi à vendredi, à partir du jour choisi) ou une par semaine jusqu'à la fin du mois. Renvoie les actions créées.
     */
    public static function planifier(User $auteur, int $commercial, array $d, string $repeter = 'non'): Collection
    {
        abort_unless(self::peutGerer($auteur, $commercial), 403);
        self::verifierCible($auteur, $d);
        $depart = Carbon::parse($d['date'])->startOfDay();
        if ($depart->lt(today())) {
            throw ValidationException::withMessages(['date' => 'Le programme se prépare pour aujourd\'hui ou les jours à venir.']);
        }
        $dates = match ($repeter) {
            'semaine' => collect(range(0, 6))->map(fn ($i) => $depart->copy()->addDays($i))
                ->filter(fn ($j) => $j->dayOfWeekIso <= 5 && $j->weekOfYear === $depart->weekOfYear),
            'mois' => collect(range(0, 5))->map(fn ($i) => $depart->copy()->addWeeks($i))->filter(fn ($j) => $j->month === $depart->month),
            default => collect([$depart]),
        };
        $base = collect($d)->only(['heure', 'type', 'tiers_id', 'cible', 'objectif'])->map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v)->all();

        return DB::transaction(fn () => $dates->values()->map(fn ($j) => ActionProspection::create($base + [
            'user_id' => $commercial, 'auteur_id' => $auteur->id, 'date' => $j->toDateString(), 'statut' => 'Prévue',
        ])));
    }

    /**
     * Action faite : compte rendu obligatoire ; si elle vise un prospect enregistré, l'échange est aussi noté
     * sur sa fiche (toute l'équipe voit où en est la relation).
     */
    public static function terminer(ActionProspection $a, User $u, string $compteRendu): ActionProspection
    {
        abort_unless(self::peutGerer($u, $a->user_id), 403);
        if ($a->statut !== 'Prévue') {
            throw ValidationException::withMessages(['statut' => 'Cette action est déjà '.mb_strtolower($a->statut).'.']);
        }
        if ($a->date->gt(today())) {
            throw ValidationException::withMessages(['date' => 'Cette action est prévue le '.$a->date->format('d/m/Y').' : reportez-la à aujourd\'hui pour la marquer faite.']);
        }
        if (trim($compteRendu) === '') {
            throw ValidationException::withMessages(['compte_rendu' => 'Notez en quelques mots ce qui s\'est passé.']);
        }

        return DB::transaction(function () use ($a, $u, $compteRendu) {
            $echange = $a->tiers_id ? Interaction::create([
                'tiers_id' => $a->tiers_id, 'user_id' => $u->id, 'type' => ActionProspection::ECHANGE[$a->type] ?? 'Visite',
                'date' => today()->toDateString(), 'compte_rendu' => trim($compteRendu),
            ]) : null;
            $a->update(['statut' => 'Faite', 'compte_rendu' => trim($compteRendu), 'fait_le' => now(), 'interaction_id' => $echange?->id]);

            return $a;
        });
    }

    /** Déplace une action prévue à une autre date (et heure). */
    public static function reporter(ActionProspection $a, User $u, string $date, ?string $heure): ActionProspection
    {
        abort_unless(self::peutGerer($u, $a->user_id), 403);
        if ($a->statut !== 'Prévue') {
            throw ValidationException::withMessages(['statut' => 'Seule une action prévue peut être reportée.']);
        }
        $nouvelle = Carbon::parse($date)->startOfDay();
        if ($nouvelle->lt(today())) {
            throw ValidationException::withMessages(['date' => 'Choisissez aujourd\'hui ou une date à venir.']);
        }
        $a->update(['date' => $nouvelle->toDateString(), 'heure' => $heure ?: $a->heure, 'reports' => $a->reports + ($nouvelle->equalTo($a->date) ? 0 : 1)]);

        return $a;
    }

    /** Annule une action encore prévue ; une action faite ou déjà annulée ne change plus. */
    public static function annuler(ActionProspection $a, User $u): ActionProspection
    {
        abort_unless(self::peutGerer($u, $a->user_id), 403);
        if ($a->statut !== 'Prévue') {
            throw ValidationException::withMessages(['statut' => 'Seule une action prévue peut être annulée.']);
        }
        $a->update(['statut' => 'Annulée']);

        return $a;
    }

    /** Remet une action faite ou annulée par erreur dans le programme (l'échange noté sur la fiche reste). */
    public static function rouvrir(ActionProspection $a, User $u): ActionProspection
    {
        abort_unless(self::peutGerer($u, $a->user_id), 403);
        $a->update(['statut' => 'Prévue', 'fait_le' => null]);

        return $a;
    }

    // --- Rappels ---

    /**
     * Rappel du matin : actions et relances d'aujourd'hui et de demain ; null s'il n'y a rien.
     *
     * @return array{titre:string, aujourdhui:string[], demain:string[], retard:int}|null
     */
    public static function rappel(User $u): ?array
    {
        $auj = today();
        $dem = today()->addDay();
        $ligne = fn (ActionProspection $a) => $a->resume().($a->objectif ? ' — '.$a->objectif : '');
        $relance = fn (Relance $r) => 'Relance · '.($r->tiers?->nom ?? '').' : '.$r->libelle;
        $aujourdhui = [...self::duJour($u->id, $auj)->map($ligne), ...self::relances($u->id, $auj, $auj)->map($relance)];
        $demain = [...self::duJour($u->id, $dem)->map($ligne), ...self::relances($u->id, $dem, $dem)->map($relance)];
        $retard = self::enRetard($u->id)->count();
        // Les relances seules sont déjà dans le récapitulatif : le rappel de prospection part dès qu'un programme existe
        $programme = ActionProspection::where('user_id', $u->id)->whereDate('date', '>=', $auj->toDateString())->whereDate('date', '<=', $dem->toDateString())->exists();
        if (! $programme && ! $retard) {
            return null;
        }
        $titre = 'Programme de prospection : '.(count($aujourdhui) ? pluriel(count($aujourdhui), 'action(s)')." aujourd'hui" : "rien aujourd'hui")
            .', '.(count($demain) ? pluriel(count($demain), 'action(s)').' demain' : 'rien demain');

        return ['titre' => $titre, 'aujourdhui' => $aujourdhui, 'demain' => $demain, 'retard' => $retard];
    }
}
