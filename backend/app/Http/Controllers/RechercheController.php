<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Courrier;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Recherche globale, limitée à ce que le profil a le droit de voir. */
class RechercheController extends Controller
{
    /** GET /recherche — résultats regroupés par type, limités à ce que l'utilisateur a le droit de voir. */
    public function __invoke(Request $r)
    {
        $q = trim((string) $r->query('q'));

        return view('recherche', ['q' => $q, 'groupes' => self::chercher($r->user(), $q)]);
    }

    /** @return array<string, Collection> résultats groupés par type */
    public static function chercher(User $u, string $q): array
    {
        $groupes = [];
        if (mb_strlen($q) >= 2) {
            $comme = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $q).'%';
            $l = fn ($titre, $detail, $lien) => ['titre' => $titre, 'detail' => $detail, 'lien' => $lien];

            if ($u->peut('prospects')) {
                $visibles = Tiers::visibles($u)->select('id');
                $groupes['Prospects, clients et fournisseurs'] = Tiers::visibles($u)->where(fn ($w) => $w->where('nom', 'like', $comme)->orWhere('contact', 'like', $comme)->orWhere('telephone', 'like', $comme)->orWhere('email', 'like', $comme))
                    ->limit(15)->get()->map(fn ($t) => $l($t->nom, ucfirst($t->type).($t->contact ? ' · '.$t->contact : '').($t->telephone ? ' · '.$t->telephone : ''), "/prospects/{$t->id}"));
                $groupes['Opportunités'] = Opportunite::with('tiers')->whereIn('tiers_id', $visibles)->where(fn ($w) => $w->where('titre', 'like', $comme)->orWhere('service', 'like', $comme))
                    ->limit(15)->get()->map(fn ($o) => $l($o->titre, $o->tiers->nom.' · '.$o->etape, "/opportunites/{$o->id}"));
                $groupes['Devis'] = Devis::with('tiers')->whereIn('tiers_id', $visibles)->where('numero', 'like', $comme)->limit(10)->get()->map(fn ($d) => $l($d->numero, $d->tiers->nom.' · '.fmt($d->total, $d->devise), "/devis/{$d->id}"));
            }
            if ($u->peut('projets')) {
                $projets = Projet::with('tiers')->get()->filter->visiblePar($u);
                $groupes['Projets'] = $projets->filter(fn ($p) => mb_stripos($p->nom.' '.$p->description, $q) !== false)->take(15)
                    ->map(fn ($p) => $l($p->nom, ($p->tiers?->nom ? $p->tiers->nom.' · ' : '').$p->statut, "/projets/{$p->id}"))->values();
                $groupes['Tâches'] = Tache::with('projet')->whereIn('projet_id', $projets->pluck('id'))->where('titre', 'like', $comme)->limit(15)->get()
                    ->map(fn ($t) => $l($t->titre, $t->projet->nom.' · '.$t->statut, "/taches/{$t->id}"));
            }
            if (! $u->peut('projets')) {
                // Sans le module Projets : seulement les tâches qui lui sont confiées
                $groupes['Mes tâches'] = Tache::with('projet')->where('responsable_id', $u->id)->where('titre', 'like', $comme)->limit(15)->get()
                    ->map(fn ($t) => $l($t->titre, $t->projet->nom.' · '.$t->statut, "/taches/{$t->id}"));
            }
            if ($u->peut('tresorerie')) {
                $groupes['Factures'] = Facture::with('tiers')->where(fn ($w) => $w->where('numero', 'like', $comme)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme)))
                    ->orderByDesc('id')->limit(15)->get()->map(fn ($f) => $l($f->numero, $f->tiers->nom.' · '.fmt($f->total, $f->devise).' · '.$f->statut(), "/factures/{$f->id}"));
                $groupes['Opérations de trésorerie'] = Operation::with('compte')->where('libelle', 'like', $comme)->orderByDesc('id')->limit(15)->get()
                    ->map(fn ($o) => $l($o->libelle, jour($o->date).' · '.$o->compte->nom.' · '.($o->sens === 'entree' ? '+' : '−').fmt($o->montant, $o->compte->devise), '/tresorerie/operations?compte='.$o->compte_id.'&du='.$o->date->toDateString().'&au='.$o->date->toDateString()));
            }
            if ($u->peut('courrier')) {
                $groupes['Courrier'] = Courrier::visibles($u)->with('tiers')
                    ->where(fn ($w) => $w->where('numero', 'like', $comme)->orWhere('objet', 'like', $comme)->orWhere('reference_externe', 'like', $comme)
                        ->orWhere('correspondant', 'like', $comme)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme)))
                    ->orderByDesc('date')->limit(15)->get()
                    ->map(fn ($c) => $l($c->numero.' · '.$c->objet, ($c->sens === 'entrant' ? 'Reçu de ' : 'Envoyé à ').$c->nomCorrespondant().' · '.jour($c->date).' · '.$c->statut, "/courriers/{$c->id}"));
            }
            if ($u->peut('stock')) {
                $groupes['Articles en stock'] = Article::where(fn ($w) => $w->where('nom', 'like', $comme)->orWhere('reference', 'like', $comme))
                    ->orderBy('nom')->limit(15)->get()
                    ->map(fn ($a) => $l($a->nom, $a->reference.' · '.Stock::qte($a->quantite).' '.$a->unite.' en stock', "/stock/{$a->id}"));
            }
            $groupes = array_filter(array_map(fn ($g) => collect($g), $groupes), fn ($g) => $g->isNotEmpty());
        }

        return $groupes;
    }
}
