<?php

namespace App\Support;

use App\Models\Compte;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Reunion;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;

/** Indicateurs du tableau de bord, filtrés selon le profil (utilisés par le web et le mobile). */
class TableauDeBord
{
    public const PERIODES = ['mois' => 'Ce mois', 'trimestre' => 'Trimestre', 'annee' => 'Année'];

    /** Bornes de la période en cours et de la période précédente de même durée. */
    public static function bornes(string $periode): array
    {
        $debut = match ($periode) {
            'trimestre' => today()->firstOfQuarter(),
            'annee' => today()->startOfYear(),
            default => today()->startOfMonth(),
        };
        $fin = match ($periode) {
            'trimestre' => today()->lastOfQuarter(),
            'annee' => today()->endOfYear(),
            default => today()->endOfMonth(),
        };
        $prec = match ($periode) {
            'trimestre' => [$debut->copy()->subMonthsNoOverflow(3), $debut->copy()->subDay()],
            'annee' => [$debut->copy()->subYear(), $debut->copy()->subDay()],
            default => [$debut->copy()->subMonthNoOverflow(), $debut->copy()->subDay()],
        };

        return [[$debut->toDateString(), $fin->toDateString()], [$prec[0]->toDateString(), $prec[1]->toDateString()]];
    }

    /** Données du tableau de bord d'un utilisateur selon ses droits (web et mobile). */
    public static function pour(User $u, string $periode = 'mois'): array
    {
        $periode = array_key_exists($periode, self::PERIODES) ? $periode : 'mois';
        $d = ['tresorerie' => null, 'pipeline' => null, 'projets' => null, 'alertes' => [], 'periode' => $periode, 'periode_libelle' => self::PERIODES[$periode]];
        $d['messages_non_lus'] = Messagerie::nonLus($u);
        $d['reunions_ouvertes'] = Reunion::ouvertesPour($u);

        if ($u->peut('tresorerie')) {
            $comptes = Compte::orderBy('type')->orderBy('nom')->get()->map(fn ($c) => [
                'id' => $c->id, 'nom' => $c->nom, 'type' => Compte::TYPES[$c->type] ?? $c->type, 'devise' => $c->devise,
                'solde' => $c->solde(), 'solde_usd' => Erp::versUsd($c->solde(), $c->devise), 'alerte' => $c->sousSeuil(),
            ]);
            $mois = fn ($debut, $fin, $sens) => round((float) Operation::reelles()->where('sens', $sens)->whereDate('date', '>=', $debut)->whereDate('date', '<=', $fin)->sum('montant_usd'), 2);
            [$m0, $m1] = self::bornes($periode);
            $impayees = Facture::aEncaisser()->get();
            $d['tresorerie'] = [
                'comptes' => $comptes->all(), 'total_usd' => round($comptes->sum('solde_usd'), 2),
                'entrees_mois' => $mois(...[...$m0, 'entree']), 'sorties_mois' => $mois(...[...$m0, 'sortie']),
                'entrees_mois_prec' => $mois(...[...$m1, 'entree']), 'sorties_mois_prec' => $mois(...[...$m1, 'sortie']),
                'a_recouvrer_usd' => round($impayees->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2),
                'en_retard_usd' => round($impayees->filter->enRetard()->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2),
                'nb_en_retard' => $impayees->filter->enRetard()->count(),
            ];
            foreach ($comptes->where('alerte', true) as $c) {
                $d['alertes'][] = "Le solde du compte {$c['nom']} est sous le seuil d'alerte.";
            }
        }

        $m0p = self::bornes($periode)[0];
        if ($u->peut('prospects')) {
            $q = Opportunite::query()->whereIn('tiers_id', Tiers::visibles($u)->select('id'));
            $opps = $q->get();
            $gagnees = $opps->where('etape', 'Gagné')->count();
            $perdues = $opps->where('etape', 'Perdu')->count();
            $d['pipeline'] = [
                'etapes' => collect(Opportunite::ETAPES)->map(fn ($e) => [
                    'etape' => $e, 'nombre' => $opps->where('etape', $e)->count(),
                    'valeur_usd' => round($opps->where('etape', $e)->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise)), 2),
                ])->all(),
                'taux_conversion' => $gagnees + $perdues ? (int) round(100 * $gagnees / ($gagnees + $perdues)) : null,
                'gagne_periode_usd' => round($opps->where('etape', 'Gagné')->filter(fn ($o) => $o->clos_le && $o->clos_le->toDateString() >= $m0p[0] && $o->clos_le->toDateString() <= $m0p[1])->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise)), 2),
                'previsionnel_usd' => round($opps->filter->ouverte()->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise) * $o->probabilite / 100), 2),
            ];
        }

        $relances = Relance::with('tiers')->where('fait', false)->where('echeance', '<=', today())
            ->when(! $u->peut('valider'), fn ($q) => $q->where('user_id', $u->id))->orderBy('echeance')->limit(20)->get();
        $d['relances'] = $relances->map(fn ($x) => [
            'id' => $x->id, 'libelle' => $x->libelle, 'echeance' => $x->echeance->toDateString(), 'retard' => $x->enRetard(),
            'tiers_id' => $x->tiers_id, 'tiers' => $x->tiers->nom,
        ])->all();

        // Programme de prospection du jour (le sien) et actions restées en retard
        $d['prospection'] = $u->peut('prospects', 'w') ? [
            'aujourdhui' => Prospection::duJour($u->id, today())->map(fn ($a) => [
                'id' => $a->id, 'heure' => $a->heure, 'type' => $a->type, 'cible' => $a->libelleCible(), 'tiers_id' => $a->tiers_id, 'objectif' => $a->objectif,
            ])->values()->all(),
            'demain' => Prospection::duJour($u->id, today()->addDay())->count(),
            'en_retard' => Prospection::enRetard($u->id)->count(),
        ] : null;

        if ($u->peut('projets')) {
            $projets = Projet::with(['tiers', 'taches', 'budgets', 'chef'])->where('statut', 'En cours')->get()->filter->visiblePar($u);
            $finances = $u->peut('finances_projets'); // coûts internes : seulement pour les profils qui y ont droit
            // Alertes calculées sur tous les projets (rapide : le budget est déjà chargé) ; détail financier
            // calculé seulement pour les 8 projets affichés, ceux qui demandent le plus d'attention
            $suivis = $projets->map(function ($p) use (&$d, $finances) {
                $alerte = $finances ? $p->alerteBudget() : null;
                if ($alerte) {
                    $d['alertes'][] = $alerte === 'depasse' ? "Projet {$p->nom} : le budget est dépassé." : "Projet {$p->nom} : 80 % du budget est consommé.";
                }

                return ['p' => $p, 'alerte' => $alerte, 'retards' => $p->taches->filter->enRetard()->count()];
            })->sortByDesc(fn ($x) => ($x['alerte'] === 'depasse' ? 2000 : ($x['alerte'] ? 1000 : 0)) + $x['retards'])->take(8);
            $d['projets'] = $suivis->map(fn ($x) => [
                'id' => $x['p']->id, 'nom' => $x['p']->nom, 'client' => $x['p']->tiers?->nom, 'avancement' => $x['p']->avancement(), 'retards' => $x['retards'],
                'budget' => $finances ? $x['p']->budgetTotal() : null, 'depenses' => $finances ? $x['p']->depenses() : null, 'devise' => $x['p']->devise,
                'alerte_budget' => $x['alerte'], 'fin' => $x['p']->fin?->toDateString(),
            ])->values()->all();
            $d['nb_projets'] = $projets->count();
        }

        $d['mes_taches'] = Tache::with('projet')->where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')->orderBy('echeance')->limit(20)->get()
            ->map(fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'projet_id' => $t->projet_id, 'projet' => $t->projet->nom, 'statut' => $t->statut,
                'echeance' => $t->echeance?->toDateString(), 'retard' => $t->enRetard()])->all();

        // Maintenance : mes interventions du jour (tout profil), et pour qui a le module, les points d'attention
        $m = Maintenance::aSurveiller($u);
        $d['mes_interventions'] = $m['mes_interventions']->map(fn ($i) => ['id' => $i->id, 'numero' => $i->numero, 'titre' => $i->titre, 'client' => $i->tiers->nom,
            'statut' => $i->statut, 'urgente' => $i->priorite === 'Urgente', 'date_prevue' => $i->date_prevue?->format('Y-m-d H:i'), 'retard' => $i->enRetard()])->all();
        $d['maintenance'] = $u->peut('maintenance') ? [
            'ouvertes' => $m['ouvertes'], 'en_retard' => $m['retards']->count(), 'delais_depasses' => $m['delais']->count(),
            'contrats_fin' => $m['contrats_fin']->map(fn ($c) => ['id' => $c->id, 'reference' => $c->reference, 'client' => $c->tiers->nom,
                'date_fin' => $c->date_fin->toDateString(), 'echu' => $c->echu()])->all(),
            'a_facturer' => $m['a_facturer']->map(fn ($c) => ['id' => $c->id, 'reference' => $c->reference, 'client' => $c->tiers->nom, 'periodes' => $c->periodesAFacturer()])->all(),
        ] : null;
        if ($m['delais']->isNotEmpty()) {
            $d['alertes'][] = pluriel($m['delais']->count(), 'dépannage(s) sous contrat').($m['delais']->count() > 1 ? ' ont' : ' a').' dépassé le délai d\'intervention promis.';
        }

        if ($u->peut('valider')) {
            $n = Demande::where('statut', 'En attente')->count();
            if ($n) {
                $d['alertes'][] = pluriel($n, 'demande(s) de dépense en attente de validation.');
            }
        }

        return $d;
    }
}
