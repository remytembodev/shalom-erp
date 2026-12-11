<?php

namespace App\Console\Commands;

use App\Mail\MessageErp;
use App\Models\Compte;
use App\Models\Courrier;
use App\Models\Demande;
use App\Models\Dette;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\User;
use App\Support\Erp;
use App\Support\Maintenance;
use App\Support\Notifier;
use App\Support\Prospection;
use Illuminate\Console\Command;

/** Récapitulatif quotidien envoyé à chaque utilisateur : seulement ce qui le concerne, et rien s'il n'y a rien à signaler. */
class EnvoyerRappels extends Command
{
    protected $signature = 'erp:rappels {--apercu : affiche les e-mails sans les envoyer}';

    protected $description = 'Envoie le récapitulatif quotidien par e-mail et WhatsApp (relances, tâches, factures, budgets)';

    /** Envoie à chacun son récapitulatif du jour : relances, tâches, alertes, et pour la direction les décaissements directs. */
    public function handle(): int
    {
        $jour = today();
        $finance = $this->blocsFinance();
        $controle = self::sortiesDirectes();
        $envoyes = 0;
        foreach (User::where('actif', true)->where(fn ($q) => $q->where('notifications_email', true)->orWhere('notifications_whatsapp', true)->orWhere('notifications_push', true))->get() as $u) {
            $blocs = [];

            $relances = Relance::with('tiers')->where('user_id', $u->id)->where('fait', false)->where('echeance', '<=', $jour)->orderBy('echeance')->get();
            if ($relances->isNotEmpty()) {
                $blocs['Relances à faire'] = $relances->map(fn ($r) => "{$r->tiers->nom} : {$r->libelle}".($r->echeance->lt($jour) ? ' (en retard depuis le '.$r->echeance->format('d/m/Y').')' : " (aujourd'hui)"))->all();
            }

            $taches = Tache::with('projet')->where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')->whereNotNull('echeance')->where('echeance', '<=', $jour)->orderBy('echeance')->get();
            if ($taches->isNotEmpty()) {
                $blocs['Mes tâches'] = $taches->map(fn ($t) => "{$t->titre} — {$t->projet->nom}".($t->echeance->lt($jour) ? ' (en retard depuis le '.$t->echeance->format('d/m/Y').')' : " (échéance aujourd'hui)"))->all();
            }

            $projets = Projet::with('budgets')->where('statut', 'En cours')
                ->when(! $u->peut('valider'), fn ($q) => $q->where('chef_id', $u->id))->get()
                ->filter(fn ($p) => $u->peut('finances_projets') && $p->alerteBudget());
            if ($projets->isNotEmpty()) {
                $blocs['Budgets de projets'] = $projets->map(fn ($p) => "{$p->nom} : ".($p->alerteBudget() === 'depasse' ? 'budget dépassé' : '80 % du budget consommé').' ('.Erp::fmt($p->depenses()).' / '.Erp::fmt($p->budgetTotal(), $p->devise).')')->values()->all();
            }

            if ($u->peut('prospects', 'w') && ($programme = Prospection::rappel($u))) {
                $blocs["Prospection aujourd'hui"] = $programme['aujourdhui'] ?: ['Rien de prévu'];
                $blocs['Prospection demain'] = $programme['demain'] ?: ['Rien de prévu'];
                if ($programme['retard']) {
                    $blocs["Prospection aujourd'hui"][] = pluriel($programme['retard'], 'action(s) en retard').' à reporter';
                }
            }

            if ($u->peut('courrier')) {
                $accuses = Courrier::accusesARelancer($u)->with('tiers')->limit(10)->get();
                if ($accuses->isNotEmpty()) {
                    $blocs['Accusés de réception à relancer'] = $accuses->map(fn ($c) => "{$c->numero} — {$c->nomCorrespondant()} : "
                        .($c->confidentiel ? 'courrier confidentiel' : $c->objet).' (parti le '.($c->envoye_le ?? $c->date)->format('d/m/Y').')')->all();
                }
            }

            $blocs += self::blocsMaintenance($u, $jour);

            if ($u->peut('tresorerie')) {
                $blocs += $finance;
            }
            if ($u->peut('valider') && $controle) {
                $blocs['Décaissements directs depuis hier'] = $controle;
            }
            if ($u->peut('valider') && ($n = Demande::where('statut', 'En attente')->count())) {
                $blocs['Validation'] = [pluriel($n, 'demande(s) de dépense en attente de votre décision')];
            }

            if (! $blocs) {
                continue;
            }
            $message = new MessageErp('Votre récapitulatif du '.$jour->format('d/m/Y'), "Bonjour {$u->name}, voici ce qui demande votre attention aujourd'hui.", $blocs, Notifier::url('/'), 'Ouvrir le tableau de bord');
            if ($this->option('apercu')) {
                $this->line("== {$u->email}");
                foreach ($blocs as $titre => $lignes) {
                    $this->line("  {$titre}");
                    foreach ($lignes as $l) {
                        $this->line("   - {$l}");
                    }
                }
            } elseif (Notifier::utilisateur($u, $message, self::resumeMobile($blocs), historique: false)) {
                $envoyes++;
            }
        }
        if (! $this->option('apercu')) {
            $this->info(pluriel($envoyes, 'récapitulatif(s) envoyé(s).'));
            Erp::journal('Envoi des récapitulatifs quotidiens', null, null, pluriel($envoyes, 'destinataire(s)'));
        }

        return self::SUCCESS;
    }

    /**
     * Ce qu'affiche la barre de notifications du téléphone : des nombres seulement (rien de confidentiel sur l'écran
     * verrouillé), les relances en premier. Ex. : « Aujourd'hui : 2 relances à faire, 1 tâche, 3 autres points ».
     */
    public static function resumeMobile(array $blocs): string
    {
        $parties = [];
        if ($n = count($blocs['Relances à faire'] ?? [])) {
            $parties[] = pluriel($n, 'relance(s) à faire');
        }
        if ($n = count($blocs['Mes tâches'] ?? [])) {
            $parties[] = pluriel($n, 'tâche(s)');
        }
        $autres = count(array_diff_key($blocs, array_flip(['Relances à faire', 'Mes tâches'])));
        if ($autres) {
            $parties[] = pluriel($autres, $parties ? 'autre(s) point(s)' : 'point(s) à voir');
        }

        return "Aujourd'hui : ".implode(', ', $parties);
    }

    /** Blocs maintenance : mes interventions du jour ou en retard ; pour qui a le module, délais dépassés, contrats à renouveler ou à facturer. */
    private static function blocsMaintenance(User $u, $jour): array
    {
        $m = Maintenance::aSurveiller($u);
        $b = [];
        if ($m['mes_interventions']->isNotEmpty()) {
            $b['Mes interventions'] = $m['mes_interventions']->map(fn ($i) => "{$i->numero} · {$i->tiers->nom} : {$i->titre}"
                .($i->priorite === 'Urgente' ? ' (urgent)' : '')
                .($i->date_prevue ? ($i->enRetard() ? ' (prévue le '.$i->date_prevue->format('d/m/Y').', en retard)' : ' (à '.$i->date_prevue->format('H:i').')') : ' (à planifier)'))->all();
        }
        if ($m['delais']->isNotEmpty()) {
            $b['Délai de dépannage promis dépassé'] = $m['delais']->map(fn ($i) => "{$i->numero} · {$i->tiers->nom} : arrivée promise avant le ".$i->echeanceDelai()->format('d/m/Y à H:i'))->all();
        }
        $autres = $m['retards']->reject(fn ($i) => $i->technicien_id === $u->id);
        if ($autres->isNotEmpty()) {
            $b['Interventions en retard'] = $autres->map(fn ($i) => "{$i->numero} · {$i->tiers->nom} : prévue le ".$i->date_prevue->format('d/m/Y').' ('.($i->technicien?->name ?? 'à confier').')')->values()->all();
        }
        if ($m['contrats_fin']->isNotEmpty()) {
            $b['Contrats de maintenance à renouveler'] = $m['contrats_fin']->map(fn ($c) => "{$c->reference} · {$c->tiers->nom} : ".($c->echu() ? 'échu le ' : 'échéance le ').$c->date_fin->format('d/m/Y'))->all();
        }
        if ($m['a_facturer']->isNotEmpty()) {
            $b['Contrats de maintenance à facturer'] = $m['a_facturer']->map(fn ($c) => "{$c->reference} · {$c->tiers->nom} : ".pluriel($c->periodesAFacturer(), 'période(s)'))->all();
        }

        return $b;
    }

    /** Blocs du récapitulatif pour la finance : factures en retard, dettes fournisseurs à payer, dépenses approuvées à décaisser. */
    private function blocsFinance(): array
    {
        $b = [];
        $retards = Facture::with('tiers')->aEncaisser()->where('echeance', '<', today())->get();
        if ($retards->isNotEmpty()) {
            $b['Factures en retard'] = $retards->map(fn ($f) => "{$f->numero} — {$f->tiers->nom} : ".Erp::fmt($f->reste(), $f->devise).' (échue le '.$f->echeance->format('d/m/Y').')')->values()->all();
        }
        $dettes = Dette::with('tiers')->where('payee', false)->where('echeance', '<=', today()->addDays(3))->orderBy('echeance')->get();
        if ($dettes->isNotEmpty()) {
            $b['Dettes fournisseurs à payer'] = $dettes->map(fn ($d) => ($d->tiers?->nom ?? 'Fournisseur').' : '.$d->libelle.' — '.Erp::fmt($d->montant, $d->devise).' (échéance '.$d->echeance->format('d/m/Y').')')->all();
        }
        $comptes = Compte::all()->filter->sousSeuil();
        if ($comptes->isNotEmpty()) {
            $b['Comptes sous le seuil d\'alerte'] = $comptes->map(fn ($c) => "{$c->nom} : ".Erp::fmt($c->solde(), $c->devise).' (seuil '.Erp::fmt($c->seuil, $c->devise).')')->values()->all();
        }
        $aDecaisser = Demande::where('statut', 'Approuvée')->count();
        if ($aDecaisser) {
            $b['Dépenses approuvées à décaisser'] = [pluriel($aDecaisser, 'demande(s)')];
        }

        return $b;
    }

    /**
     * Décaissements saisis directement en trésorerie (hors demandes de dépense) au cours des dernières 24 heures,
     * y compris ceux antidatés : la direction voit qui a sorti quoi, et sans quelle pièce.
     *
     * @return list<string>
     */
    public static function sortiesDirectes(): array
    {
        $ops = Operation::with(['compte', 'user'])->where('sens', 'sortie')->where('annulee', false)->whereNull('annule_de')->whereNull('transfert_id')
            ->where('created_at', '>=', now()->subDay())
            ->whereNotIn('id', Demande::whereNotNull('operation_id')->select('operation_id'))
            ->orderBy('id')->get();
        if ($ops->isEmpty()) {
            return [];
        }
        $lignes = $ops->map(fn ($o) => Erp::fmt($o->montant, $o->compte->devise).' · '.$o->libelle.' · '.$o->compte->nom.' · saisi par '.($o->user?->name ?? '?')
            .($o->date->isToday() || $o->date->isYesterday() ? '' : ' (daté du '.$o->date->format('d/m/Y').')')
            .($o->justificatif ? '' : ' · SANS PIÈCE'))->all();
        $sans = $ops->whereNull('justificatif')->count();
        $total = round($ops->sum('montant_usd'), 2);
        array_unshift($lignes, pluriel($ops->count(), 'décaissement(s)').' pour '.Erp::fmt($total, 'USD').($sans ? ", dont {$sans} sans pièce justificative" : ', tous justifiés'));

        return $lignes;
    }
}
