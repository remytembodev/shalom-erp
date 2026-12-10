<?php

namespace App\Support;

use App\Models\ActionProspection;
use App\Models\ContratMaintenance;
use App\Models\Demande;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\ProgrammeProspection;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Prévient chaque personne quand quelque chose lui est confié ou la concerne : tâche, projet, client, affaire,
 * relance, contrat, action de prospection, devis accepté, dépense payée, facture réglée…
 *
 * Branché sur les enregistrements eux-mêmes : la même règle vaut que l'action vienne du site ou de l'application.
 * Seules les actions d'un membre du personnel connecté déclenchent un envoi (pas les tâches planifiées ni les
 * imports), et jamais vers celui qui fait l'action. Envoi : historique « Pour vous », e-mail et téléphone
 * selon les préférences de chacun (Notifier::prevenir).
 */
class Attributions
{
    /**
     * Branche les écouteurs de modèles qui préviennent chacun quand quelque chose lui est confié ou le concerne (appelé au démarrage par AppServiceProvider).
     */
    public static function brancher(): void
    {
        // « created » et « updated » séparés : wasRecentlyCreated reste vrai sur un objet créé puis modifié dans la même requête
        $regles = [
            Tache::class => fn (Tache $t, User $a, bool $c) => self::tache($t, $a, $c),
            Projet::class => fn (Projet $p, User $a, bool $c) => self::projet($p, $c),
            Tiers::class => fn (Tiers $t, User $a, bool $c) => self::tiers($t, $c),
            Opportunite::class => fn (Opportunite $o, User $a, bool $c) => self::opportunite($o, $a, $c),
            Relance::class => fn (Relance $r, User $a, bool $c) => self::relance($r, $c),
            ContratMaintenance::class => fn (ContratMaintenance $m, User $a, bool $c) => self::contrat($m, $c),
            ActionProspection::class => fn (ActionProspection $x, User $a, bool $c) => self::actionProspection($x, $c),
            ProgrammeProspection::class => fn (ProgrammeProspection $p, User $a, bool $c) => self::programme($p, $c),
            Devis::class => fn (Devis $d, User $a, bool $c) => $c ? null : self::devis($d),
            Demande::class => fn (Demande $d, User $a, bool $c) => $c ? null : self::demandePayee($d),
            Operation::class => fn (Operation $o, User $a, bool $c) => $c ? self::paiementFacture($o) : null,
        ];
        foreach ($regles as $classe => $regle) {
            $classe::created(fn (Model $m) => self::quand(fn (User $a) => $regle($m, $a, true)));
            $classe::updated(fn (Model $m) => self::quand(fn (User $a) => $regle($m, $a, false)));
        }
    }

    /** N'agit que pour une action d'un membre du personnel connecté ; une erreur n'empêche jamais l'enregistrement. */
    private static function quand(\Closure $faire): void
    {
        $auteur = auth()->user();
        if (! $auteur instanceof User) {
            return;
        }
        try {
            $faire($auteur);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Vrai si le champ vient d'être rempli (création) ou changé (modification) et contient une valeur. */
    private static function nouveau(Model $m, string $champ, bool $creation): bool
    {
        return $m->getAttribute($champ) && ($creation || $m->wasChanged($champ));
    }

    /** Vrai si le champ vient de passer à cette valeur lors d'une modification. */
    private static function devenu(Model $m, string $champ, string $valeur, bool $creation): bool
    {
        return ! $creation && $m->getAttribute($champ) === $valeur && $m->wasChanged($champ);
    }

    private static function date($d): string
    {
        return $d ? jour($d) : '';
    }

    private static function tache(Tache $t, User $auteur, bool $creation): void
    {
        $t->loadMissing('projet');
        $projet = $t->projet?->nom;
        if (self::nouveau($t, 'responsable_id', $creation)) {
            Notifier::prevenir(User::find($t->responsable_id), "Tâche confiée : {$t->titre}",
                "{$auteur->name} vous a confié la tâche « {$t->titre} »".($projet ? " du projet {$projet}" : '').($t->echeance ? ', à terminer pour le '.self::date($t->echeance) : '').'.',
                "/taches/{$t->id}", 'Voir la tâche', [], 'Tâche confiée');
        }
        // Le chef de projet apprend qu'une tâche de son projet est terminée
        if (self::devenu($t, 'statut', 'Terminé', $creation) && $t->projet?->chef_id) {
            Notifier::prevenir(User::find($t->projet->chef_id), "Tâche terminée : {$t->titre}",
                "{$auteur->name} a terminé la tâche « {$t->titre} » du projet {$projet}.", "/taches/{$t->id}", 'Voir la tâche', [], 'Tâche terminée');
        }
    }

    private static function projet(Projet $p, bool $creation): void
    {
        if (self::nouveau($p, 'chef_id', $creation)) {
            $p->loadMissing('tiers');
            Notifier::prevenir(User::find($p->chef_id), "Projet confié : {$p->nom}",
                "Vous êtes désigné chef du projet {$p->nom}".($p->tiers ? " (client {$p->tiers->nom})" : '').'.',
                "/projets/{$p->id}", 'Ouvrir le projet', [], 'Projet confié');
        }
    }

    private static function tiers(Tiers $t, bool $creation): void
    {
        if (self::nouveau($t, 'commercial_id', $creation)) {
            $quoi = $t->type === 'client' ? 'Client' : 'Prospect';
            Notifier::prevenir(User::find($t->commercial_id), "{$quoi} confié : {$t->nom}",
                'Vous suivez désormais le '.mb_strtolower($quoi)." {$t->nom}.",
                "/prospects/{$t->id}", 'Ouvrir la fiche', [], "{$quoi} confié");
        }
    }

    private static function opportunite(Opportunite $o, User $auteur, bool $creation): void
    {
        $o->loadMissing('tiers');
        $client = $o->tiers?->nom;
        if (self::nouveau($o, 'commercial_id', $creation)) {
            Notifier::prevenir(User::find($o->commercial_id), "Affaire confiée : {$o->titre}",
                "Vous suivez l'affaire « {$o->titre} »".($client ? " ({$client})" : '').', '.Erp::fmt($o->montant, $o->devise).'.',
                "/opportunites/{$o->id}", "Ouvrir l'affaire", [], 'Affaire confiée');
        }
        if (self::devenu($o, 'etape', 'Gagné', $creation)) {
            // La direction et le commercial apprennent la bonne nouvelle
            Notifier::prevenir(Notifier::profils(['direction'])->push(User::find($o->commercial_id)), "Affaire gagnée : {$o->titre}",
                "{$auteur->name} a marqué l'affaire « {$o->titre} »".($client ? " ({$client})" : '').' comme gagnée : '.Erp::fmt($o->montant, $o->devise).'.',
                "/opportunites/{$o->id}", "Ouvrir l'affaire", [], 'Affaire gagnée');
        }
    }

    private static function relance(Relance $r, bool $creation): void
    {
        if (self::nouveau($r, 'user_id', $creation) && ! $r->fait) {
            $r->loadMissing('tiers');
            Notifier::prevenir(User::find($r->user_id), "Relance à faire : {$r->libelle}",
                'Une relance vous est confiée'.($r->tiers ? " pour {$r->tiers->nom}" : '').', prévue le '.self::date($r->echeance).'.',
                "/prospects/{$r->tiers_id}", 'Ouvrir la fiche', [], 'Relance à faire');
        }
    }

    private static function contrat(ContratMaintenance $c, bool $creation): void
    {
        if (self::nouveau($c, 'technicien_id', $creation)) {
            $c->loadMissing('tiers');
            Notifier::prevenir(User::find($c->technicien_id), "Contrat de maintenance confié : {$c->reference}",
                "Vous êtes le technicien du contrat {$c->reference} ({$c->objet})".($c->tiers ? " chez {$c->tiers->nom}" : '')
                .($c->prochaine_visite ? '. Prochaine visite : '.self::date($c->prochaine_visite) : '').'.',
                "/maintenance/contrats/{$c->id}", 'Voir le contrat', [], 'Contrat confié');
        }
    }

    /** Action planifiée par la direction pour un commercial (le commercial qui planifie pour lui-même n'est pas prévenu). */
    private static function actionProspection(ActionProspection $a, bool $creation): void
    {
        if (self::nouveau($a, 'user_id', $creation) && $a->statut === 'Prévue') {
            Notifier::prevenir(User::find($a->user_id), 'Action de prospection planifiée',
                $a->resume().' — prévue le '.self::date($a->date).($a->heure ? ' à '.$a->heure : '').($a->objectif ? '. Objectif : '.$a->objectif : '').'.',
                '/prospection', 'Voir mon programme', [], 'Prospection planifiée');
        }
    }

    private static function programme(ProgrammeProspection $p, bool $creation): void
    {
        $change = $creation || $p->wasChanged(['objectif_visites', 'objectif_appels', 'objectif_prospects', 'orientations']);
        if ($change && $p->user_id) {
            Notifier::prevenir(User::find($p->user_id), 'Votre programme de prospection ('.$p->mois.')',
                "Objectifs du mois : {$p->objectif_visites} visites, {$p->objectif_appels} appels, {$p->objectif_prospects} nouveaux prospects."
                .($p->orientations ? ' Orientations : '.mb_strimwidth($p->orientations, 0, 300, '…') : ''),
                '/prospection', 'Voir mon programme', [], 'Programme de prospection');
        }
    }

    /** Devis accepté ou refusé : le commercial qui suit le client (ou l'affaire) est prévenu. */
    private static function devis(Devis $d): void
    {
        if (! $d->wasChanged('statut') || ! in_array($d->statut, ['Accepté', 'Refusé'], true)) {
            return;
        }
        $d->loadMissing(['tiers', 'opportunite']);
        $commercial = $d->opportunite?->commercial_id ?: $d->tiers?->commercial_id;
        Notifier::prevenir(User::find($commercial), "Devis {$d->numero} ".mb_strtolower($d->statut),
            "Le devis {$d->numero}".($d->tiers ? " de {$d->tiers->nom}" : '').' ('.Erp::fmt($d->total, $d->devise).') est '.mb_strtolower($d->statut).'.',
            "/devis/{$d->id}", 'Voir le devis', [], 'Devis '.mb_strtolower($d->statut));
    }

    private static function demandePayee(Demande $d): void
    {
        if (self::devenu($d, 'statut', 'Payée', false)) {
            Notifier::prevenir(User::find($d->demandeur_id), 'Votre dépense est payée',
                'Votre demande de '.Erp::fmt($d->montant, $d->devise)." ({$d->motif}) a été décaissée par le service financier.",
                '/demandes', 'Voir mes demandes', [], 'Dépense payée');
        }
    }

    /** Paiement reçu sur une facture : le commercial du client et le chef du projet sont prévenus. */
    private static function paiementFacture(Operation $o): void
    {
        if (! $o->facture_id || $o->sens !== 'entree') {
            return;
        }
        $f = Facture::with(['tiers', 'projet'])->find($o->facture_id);
        if (! $f) {
            return;
        }
        $reste = $f->reste();
        Notifier::prevenir([User::find($f->tiers?->commercial_id), User::find($f->projet?->chef_id)], "Paiement reçu : facture {$f->numero}",
            ($f->tiers?->nom ?? 'Le client').' a payé '.Erp::fmt((float) ($o->montant_facture ?? $o->montant), $f->devise)." sur la facture {$f->numero}."
            .($reste > 0.005 ? ' Reste à payer : '.Erp::fmt($reste, $f->devise).'.' : ' La facture est entièrement payée.'),
            "/factures/{$f->id}", 'Voir la facture', [], 'Paiement reçu');
    }
}
