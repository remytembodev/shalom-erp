<?php

namespace App\Support;

use App\Models\Reunion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Règles de la salle de réunion, communes au site et à l'application : planifier, inviter, entrer, terminer.
 * Toute personne de l'équipe peut organiser une réunion et y inviter des collègues.
 */
class Reunions
{
    /** Durées proposées (minutes). */
    public const DUREES = [15, 30, 45, 60, 90, 120, 180, 240];

    /** Règles de saisie d'une réunion (immédiate : sans date ni heure). */
    public static function regles(bool $immediate = false): array
    {
        return [
            'titre' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
            'date' => $immediate ? 'nullable' : 'required|date_format:Y-m-d',
            'heure' => $immediate ? 'nullable' : 'required|date_format:H:i',
            'duree' => 'required|integer|in:'.implode(',', self::DUREES),
            'invites' => 'required|array|min:1|max:100',
            'invites.*' => 'integer|distinct',
        ];
    }

    public static function messages(): array
    {
        return [
            'titre.required' => 'Donnez un titre à la réunion.',
            'date.required' => 'Indiquez la date de la réunion.', 'heure.required' => "Indiquez l'heure de début.",
            'heure.date_format' => "L'heure doit être au format 14:30.",
            'duree.in' => 'Choisissez une durée dans la liste.',
            'invites.required' => 'Invitez au moins une personne.', 'invites.min' => 'Invitez au moins une personne.',
        ];
    }

    /** Collègues qu'on peut inviter : comptes actifs de l'équipe, sauf soi-même. */
    public static function invitables(User $u): Collection
    {
        return User::where('actif', true)->where('id', '!=', $u->id)->orderBy('name')->get(['id', 'name', 'role']);
    }

    /** Date et heure de début saisies ; pas dans le passé (5 minutes de tolérance). */
    private static function debut(array $d): Carbon
    {
        $debut = Carbon::createFromFormat('Y-m-d H:i', $d['date'].' '.$d['heure']);
        if ($debut->lessThan(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['heure' => 'Le début de la réunion est déjà passé : choisissez une date et une heure à venir.']);
        }

        return $debut;
    }

    /** Invités valides : comptes actifs, sans l'organisateur. */
    private static function invites(User $u, array $ids): array
    {
        $ids = User::whereIn('id', $ids)->where('actif', true)->where('id', '!=', $u->id)->pluck('id')->all();
        if (! $ids) {
            throw ValidationException::withMessages(['invites' => 'Invitez au moins une personne de l\'équipe.']);
        }

        return $ids;
    }

    /** Planifie une réunion (ou l'ouvre tout de suite) et prévient les invités. */
    public static function creer(User $u, array $d, bool $immediate = false): Reunion
    {
        $invites = self::invites($u, $d['invites']);
        $r = DB::transaction(function () use ($u, $d, $immediate, $invites) {
            $r = Reunion::create([
                'titre' => trim($d['titre']), 'description' => filled($d['description'] ?? null) ? trim($d['description']) : null,
                'organisateur_id' => $u->id, 'debut' => $immediate ? now()->startOfMinute() : self::debut($d), 'duree' => (int) $d['duree'],
                'salle' => 'reunion-'.Str::lower(Str::random(24)),
            ]);
            $r->invites()->sync($invites);

            return $r;
        });
        Erp::journal('Réunion planifiée', 'reunions', $r->id, $r->titre);

        $sujet = $immediate ? "{$u->name} vous attend en réunion" : "Réunion : {$r->titre}";
        $texte = $immediate
            ? "{$u->name} a ouvert la réunion « {$r->titre} » et vous invite à la rejoindre maintenant."
            : "{$u->name} vous invite à la réunion « {$r->titre} », {$r->horaire()}. La salle ouvre 15 minutes avant.";
        Notifier::prevenir($r->invites, $sujet, $texte, '/reunions/'.$r->id, $immediate ? 'Rejoindre' : 'Voir la réunion', [], null, $u);

        return $r;
    }

    /** Modifie une réunion à venir ; les invités (anciens et nouveaux) sont prévenus du changement. */
    public static function modifier(User $u, Reunion $r, array $d): void
    {
        if (in_array($r->statut(), ['Annulée', 'Terminée'], true)) {
            throw ValidationException::withMessages(['titre' => 'Cette réunion est '.mb_strtolower($r->statut()).' : elle ne peut plus être modifiée.']);
        }
        $avant = $r->invites()->pluck('users.id')->all();
        $invites = self::invites($u, $d['invites']);
        $debut = $r->debut->format('Y-m-d H:i') === $d['date'].' '.$d['heure'] ? $r->debut : self::debut($d);
        $horaireChange = ! $debut->equalTo($r->debut) || (int) $d['duree'] !== $r->duree;
        DB::transaction(function () use ($r, $d, $debut, $invites) {
            $r->update(['titre' => trim($d['titre']), 'description' => filled($d['description'] ?? null) ? trim($d['description']) : null,
                'debut' => $debut, 'duree' => (int) $d['duree']]);
            $r->invites()->sync($invites);
        });
        Erp::journal('Réunion modifiée', 'reunions', $r->id, $r->titre);

        $r->load('invites');
        $nouveaux = $r->invites->whereNotIn('id', $avant);
        Notifier::prevenir($nouveaux, "Réunion : {$r->titre}", "{$u->name} vous invite à la réunion « {$r->titre} », {$r->horaire()}.", '/reunions/'.$r->id, 'Voir la réunion', [], null, $u);
        if ($horaireChange) {
            Notifier::prevenir($r->invites->whereIn('id', $avant), "Réunion déplacée : {$r->titre}", "La réunion « {$r->titre} » a changé d'horaire : {$r->horaire()}.", '/reunions/'.$r->id, 'Voir la réunion', [], null, $u);
        }
    }

    /** Annule une réunion qui n'a pas encore commencé. */
    public static function annuler(User $u, Reunion $r): void
    {
        if ($r->statut() !== 'À venir' && ! ($r->statut() === 'Ouverte' && ! $r->ouverte_le)) {
            throw ValidationException::withMessages(['reunion' => 'La réunion a déjà commencé : terminez-la plutôt.']);
        }
        $r->forceFill(['annulee_le' => now()])->save();
        Erp::journal('Réunion annulée', 'reunions', $r->id, $r->titre);
        Notifier::prevenir($r->invites, "Réunion annulée : {$r->titre}", "{$u->name} a annulé la réunion « {$r->titre} » prévue {$r->horaire()}.", '/reunions/'.$r->id, 'Voir', [], null, $u);
    }

    /** Termine la réunion pour tout le monde : la salle est fermée sur le serveur de conférence. */
    public static function terminer(User $u, Reunion $r): void
    {
        // On ferme d'abord la salle : si le serveur ne répond pas, la réunion reste ouverte et on peut réessayer
        // (sinon elle paraîtrait terminée alors que les participants seraient toujours connectés).
        if (Visio::configuree() && ! Visio::fermer($r)) {
            throw ValidationException::withMessages(['reunion' => "Le serveur de conférence n'a pas répondu : la réunion n'a pas pu être terminée. Réessayez."]);
        }
        if (! $r->terminee_le) {
            $r->forceFill(['terminee_le' => now()])->save();
            Erp::journal('Réunion terminée', 'reunions', $r->id, $r->titre);
        }
    }

    /**
     * Entrée dans la salle : vérifie qu'elle est ouverte et que le serveur de conférence est configuré,
     * note la présence et renvoie l'adresse du serveur et le laissez-passer.
     *
     * @return array{url: string, jeton: string, identite: string}
     */
    public static function entrer(User $u, Reunion $r): array
    {
        $statut = $r->statut();
        if ($statut === 'Annulée' || $statut === 'Terminée') {
            throw ValidationException::withMessages(['reunion' => 'Cette réunion est '.mb_strtolower($statut).'.']);
        }
        if ($statut === 'À venir') {
            throw ValidationException::withMessages(['reunion' => 'La salle ouvrira à '.$r->debut->copy()->subMinutes(Reunion::AVANCE)->format('H:i').', 15 minutes avant le début.']);
        }
        if (! Visio::configuree()) {
            throw ValidationException::withMessages(['reunion' => "La salle de réunion n'est pas encore configurée sur le serveur. Prévenez l'administrateur (réglages LiveKit)."]);
        }
        $r->ouverte_le ??= now();
        $r->save();
        if ($r->organisateur_id !== $u->id) {
            $r->invites()->updateExistingPivot($u->id, ['rejoint_le' => now()]);
        }

        return ['url' => Visio::url(), 'jeton' => Visio::jeton($r, $u), 'identite' => Visio::identite($u)];
    }

    /** Format commun (application et page de la salle). */
    public static function json(Reunion $r, User $moi, bool $detail = false): array
    {
        $r->loadMissing(['organisateur:id,name,role', 'invites:id,name,role']);
        $base = [
            'id' => $r->id, 'titre' => $r->titre, 'statut' => $r->statut(), 'horaire' => $r->horaire(),
            'debut' => $r->debut->toIso8601String(), 'duree' => $r->duree,
            'organisateur' => ['id' => $r->organisateur_id, 'nom' => $r->organisateur?->name],
            'nb_invites' => $r->invites->count(), 'gere' => $r->geree($moi), 'ouverte' => $r->ouverte(),
            'ouvre_a' => $r->debut->copy()->subMinutes(Reunion::AVANCE)->format('H:i'),
        ];
        if (! $detail) {
            return $base;
        }

        return $base + [
            'description' => $r->description, 'date' => $r->debut->toDateString(), 'heure' => $r->debut->format('H:i'),
            'invites' => $r->invites->map(fn ($i) => ['id' => $i->id, 'nom' => $i->name, 'role' => $i->libelleRole(), 'identite' => Visio::identite($i),
                'present' => (bool) $i->pivot->rejoint_le])->values(),
            'identite_organisateur' => Visio::identite($r->organisateur),
            'configuree' => Visio::configuree(),
        ];
    }

    /** Réunions à venir et ouvertes (les plus proches d'abord), puis les passées (récentes d'abord). */
    public static function listes(User $u): array
    {
        $toutes = Reunion::pour($u)->with(['organisateur:id,name', 'invites:id,name'])
            ->where('debut', '>=', now()->subDays(90))->orderBy('debut')->get();
        [$passees, $prochaines] = $toutes->partition(fn (Reunion $r) => in_array($r->statut(), ['Terminée', 'Annulée'], true));

        return ['prochaines' => $prochaines->values(), 'passees' => $passees->sortByDesc('debut')->take(30)->values()];
    }
}
