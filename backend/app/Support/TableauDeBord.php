<?php

namespace App\Support;

use App\Models\Compte;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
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

    public static function pour(User $u, string $periode = 'mois'): array
    {
        $periode = array_key_exists($periode, self::PERIODES) ? $periode : 'mois';
        $d = ['tresorerie' => null, 'pipeline' => null, 'projets' => null, 'alertes' => [], 'periode' => $periode, 'periode_libelle' => self::PERIODES[$periode]];

        if ($u->peut('tresorerie')) {
            $comptes = Compte::orderBy('type')->orderBy('nom')->get()->map(fn ($c) => [
                'id' => $c->id, 'nom' => $c->nom, 'type' => Compte::TYPES[$c->type] ?? $c->type, 'devise' => $c->devise,
                'solde' => $c->solde(), 'solde_usd' => Erp::versUsd($c->solde(), $c->devise), 'alerte' => $c->sousSeuil(),
            ]);
            $mois = fn ($debut, $fin, $sens) => round((float) Operation::reelles()->where('sens', $sens)->whereDate('date', '>=', $debut)->whereDate('date', '<=', $fin)->sum('montant_usd'), 2);
            [$m0, $m1] = self::bornes($periode);
            $impayees = Facture::where('annulee', false)->get()->filter(fn ($f) => $f->reste() > 0.005);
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
            $q = Opportunite::query();
            if ($u->role === 'commercial') {
                $q->where('commercial_id', $u->id);
            }
            $opps = $q->get();
            $gagnees = $opps->where('etape', 'Gagné')->count();
            $perdues = $opps->where('etape', 'Perdu')->count();
            $d['pipeline'] = [
                'etapes' => collect(Opportunite::ETAPES)->map(fn ($e) => [
                    'etape' => $e, 'nombre' => $opps->where('etape', $e)->count(),
                    'valeur_usd' => round($opps->where('etape', $e)->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise)), 2),
                ])->all(),
                'taux_conversion' => $gagnees + $perdues ? (int) round(100 * $gagnees / ($gagnees + $perdues)) : null,
                'gagne_periode_usd' => round($opps->where('etape', 'Gagné')->filter(fn ($o) => $o->clos_le && $o->clos_le->toDateString() >= $m0p[0] && $o->clos_le->toDateString() <= $m0p[1])->sum(fn ($o) => \App\Support\Erp::versUsd($o->montant, $o->devise)), 2),
                'previsionnel_usd' => round($opps->filter->ouverte()->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise) * $o->probabilite / 100), 2),
            ];
        }

        $relances = Relance::with('tiers')->where('fait', false)->where('echeance', '<=', today())
            ->when(! $u->peut('valider'), fn ($q) => $q->where('user_id', $u->id))->orderBy('echeance')->limit(20)->get();
        $d['relances'] = $relances->map(fn ($x) => [
            'id' => $x->id, 'libelle' => $x->libelle, 'echeance' => $x->echeance->toDateString(), 'retard' => $x->enRetard(),
            'tiers_id' => $x->tiers_id, 'tiers' => $x->tiers->nom,
        ])->all();

        if ($u->peut('projets')) {
            $projets = Projet::with(['tiers', 'taches', 'budgets', 'chef'])->where('statut', 'En cours')->get()->filter->visiblePar($u);
            $finances = $u->role !== 'commercial'; // les coûts internes ne sont pas montrés au profil commercial
            $d['projets'] = $projets->map(function ($p) use (&$d, $finances) {
                $retards = $p->taches->filter->enRetard()->count();
                $alerte = $finances ? $p->alerteBudget() : null;
                if ($alerte) {
                    $d['alertes'][] = $alerte === 'depasse' ? "Projet {$p->nom} : le budget est dépassé." : "Projet {$p->nom} : 80 % du budget est consommé.";
                }

                return [
                    'id' => $p->id, 'nom' => $p->nom, 'client' => $p->tiers?->nom, 'avancement' => $p->avancement(), 'retards' => $retards,
                    'budget' => $finances ? $p->budgetTotal() : null, 'depenses' => $finances ? $p->depenses() : null, 'devise' => $p->devise, 'alerte_budget' => $alerte,
                    'fin' => $p->fin?->toDateString(),
                ];
            })->values()->all();
        }

        $d['mes_taches'] = Tache::with('projet')->where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')->orderBy('echeance')->limit(20)->get()
            ->map(fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'projet_id' => $t->projet_id, 'projet' => $t->projet->nom, 'statut' => $t->statut,
                'echeance' => $t->echeance?->toDateString(), 'retard' => $t->enRetard()])->all();

        if ($u->peut('valider')) {
            $n = Demande::where('statut', 'En attente')->count();
            if ($n) {
                $d['alertes'][] = "{$n} demande(s) de dépense en attente de validation.";
            }
        }

        return $d;
    }
}
