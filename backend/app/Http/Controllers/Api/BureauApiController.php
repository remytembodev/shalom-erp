<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DemandeController;
use App\Http\Requests\PaiementFactureRequest;
use App\Http\Requests\TiersRequest;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Reunion;
use App\Models\Tiers;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Messagerie;
use App\Support\Notifications;
use App\Support\Vente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Fonctions du web reprises dans l'application mobile : notifications, pipeline, décaissement des demandes,
 * factures, modification d'une fiche prospect. Mêmes droits et mêmes règles que le web.
 */
class BureauApiController extends Controller
{
    // --- Cloche ---

    /** Les mêmes notifications que sous la cloche du web, avec l'écran mobile à ouvrir. */
    public function notifications(Request $r)
    {
        $u = $r->user();
        $liste = Notifications::pour($u);
        $nouvelles = array_flip(array_map([Notifications::class, 'cle'], Notifications::nouvelles($u, $liste)));

        return collect($liste)->map(function ($n) use ($nouvelles) {
            $cible = null;
            $n['url'] = $n['lien'] ?? $n['url']; // un avis « Pour vous » mène à la page concernée
            if (preg_match('#^/(prospects|taches|courriers|stock|factures|opportunites|projets|interventions)/(\d+)$#', (string) $n['url'], $m)) {
                $cible = ['nom' => ['prospects' => 'prospect', 'taches' => 'tache', 'courriers' => 'courrier', 'stock' => 'article', 'factures' => 'facture',
                    'opportunites' => 'opportunite', 'projets' => 'projet', 'interventions' => 'intervention'][$m[1]], 'id' => (int) $m[2]];
            } elseif ($n['url'] === '/demandes') {
                $cible = ['nom' => 'demandes'];
            } elseif ($n['url'] === '/prospection') {
                $cible = ['nom' => 'prospection'];
            } elseif (preg_match('#^/reunions/(\d+)$#', $n['url'], $m)) {
                $cible = ['nom' => 'reunion', 'id' => (int) $m[1]];
            } elseif (preg_match('#^/messagerie/(\d+)$#', $n['url'], $m)) {
                $cible = ['nom' => 'conversation', 'id' => (int) $m[1]];
            }

            return ['groupe' => $n['groupe'], 'titre' => $n['titre'], 'sous' => $n['sous'], 'ton' => $n['ton'], 'cible' => $cible, 'avis' => $n['avis'] ?? null,
                'nouvelle' => isset($nouvelles[Notifications::cle($n)])];
        })->values();
    }

    /**
     * La liste des notifications a été ouverte : le compteur de la cloche revient à 0.
     * POST /api/notifications/vues
     */
    public function notificationsVues(Request $r)
    {
        Notifications::marquerVues($r->user());

        return ['ok' => true];
    }

    /**
     * Compteurs des pastilles (cloche et messagerie), interrogés souvent : réponse légère.
     * GET /api/compteurs
     */
    public function compteurs(Request $r)
    {
        $u = $r->user();

        return ['notifications' => count(Notifications::nouvelles($u)), 'messages' => Messagerie::nonLus($u), 'reunions' => Reunion::ouvertesPour($u)];
    }

    // --- Pipeline ---

    /** Format JSON d'une opportunité pour le mobile. */
    private static function opportunite(Opportunite $o): array
    {
        return ['id' => $o->id, 'titre' => $o->titre, 'tiers' => $o->tiers?->nom, 'tiers_id' => $o->tiers_id, 'montant' => $o->montant, 'devise' => $o->devise,
            'probabilite' => $o->probabilite, 'etape' => $o->etape, 'date_prevue' => $o->date_prevue?->toDateString(), 'commercial' => $o->commercial?->name,
            'motif_perte' => $o->motif_perte, 'service' => $o->service];
    }

    /**
     * Pipeline commercial pour le mobile (opportunités ouvertes et closes depuis peu).
     * GET /api/pipeline
     */
    public function pipeline(Request $r)
    {
        $opps = Opportunite::with(['tiers', 'commercial'])->whereIn('tiers_id', Tiers::visibles($r->user())->select('id'))
            ->where(fn ($q) => $q->whereNotIn('etape', ['Gagné', 'Perdu'])->orWhere('clos_le', '>=', today()->subDays(60)))
            ->orderBy('date_prevue')->get();

        return [
            'etapes' => collect(Opportunite::ETAPES)->map(fn ($e) => [
                'etape' => $e, 'nombre' => $opps->where('etape', $e)->count(),
                'valeur_usd' => round($opps->where('etape', $e)->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise)), 2),
                'opportunites' => $opps->where('etape', $e)->map(fn ($o) => self::opportunite($o))->values(),
            ])->values(),
            'motifs' => Opportunite::MOTIFS,
        ];
    }

    /**
     * Détail d'une opportunité.
     * GET /api/opportunites/{opportunite}
     */
    public function opportunite_(Request $r, Opportunite $opportunite)
    {
        Gate::authorize('view', $opportunite->tiers);
        $opportunite->load(['tiers', 'commercial']);

        return self::opportunite($opportunite) + ['modifiable' => $opportunite->tiers->modifiablePar($r->user()), 'etapes' => Opportunite::ETAPES, 'motifs' => Opportunite::MOTIFS];
    }

    /** Changement d'étape, comme le glisser-déposer du web ; « Gagné » crée le client et le projet. */
    public function etape(Request $r, Opportunite $opportunite)
    {
        Gate::authorize('update', $opportunite->tiers);
        $d = $r->validate([
            'etape' => 'required|in:'.implode(',', Opportunite::ETAPES),
            'motif_perte' => 'required_if:etape,Perdu|nullable|in:'.implode(',', Opportunite::MOTIFS),
        ], ['motif_perte.required_if' => 'Indiquez le motif de la perte.']);
        if ($d['etape'] === 'Gagné') {
            $projet = Vente::gagner($opportunite);
            Erp::journal('Opportunité gagnée', 'opportunite', $opportunite->id, $opportunite->titre.' (mobile)');

            return ['message' => "Opportunité gagnée : le projet « {$projet->nom} » a été créé.", 'projet_id' => $projet->id] + self::opportunite($opportunite->fresh(['tiers', 'commercial']));
        }
        $perdu = $d['etape'] === 'Perdu';
        $opportunite->update(['etape' => $d['etape'], 'motif_perte' => $perdu ? $d['motif_perte'] : null, 'clos_le' => $perdu ? today() : null]);
        Erp::journal('Changement d\'étape', 'opportunite', $opportunite->id, $d['etape'].($perdu ? " ({$d['motif_perte']})" : '').' (mobile)');

        return ['message' => "« {$opportunite->titre} » passe à l'étape {$d['etape']}."] + self::opportunite($opportunite->fresh(['tiers', 'commercial']));
    }

    // --- Fiche prospect ---

    /**
     * Modifie une fiche client ou prospect depuis le mobile.
     * POST /api/prospects/{tiers}
     */
    public function modifierProspect(TiersRequest $r, Tiers $tiers)
    {
        Gate::authorize('update', $tiers);
        $tiers->update($r->donnees());
        Erp::journal('Modification de tiers', 'tiers', $tiers->id, $tiers->nom.' (mobile)');

        return ['message' => 'Fiche mise à jour.', 'id' => $tiers->id];
    }

    // --- Décaissement des demandes approuvées ---

    /**
     * Comptes de trésorerie et soldes (pour choisir le compte d'un décaissement ou d'un encaissement).
     * GET /api/comptes
     */
    public function comptes()
    {
        return Compte::orderBy('nom')->get()->map(fn ($c) => ['id' => $c->id, 'nom' => $c->nom, 'devise' => $c->devise, 'solde' => $c->solde()])->values();
    }

    /**
     * Décaisse une demande approuvée (mêmes règles de séparation des tâches que le web).
     * POST /api/demandes/{demande}/payer
     */
    public function decaisser(Request $r, Demande $demande)
    {
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id']);
        abort_if($refus = DemandeController::decaisser($demande, Compte::find($d['compte_id']), $r->user()), 422, $refus ?? '');

        return ['message' => 'Dépense décaissée : '.Erp::fmt($demande->montant, $demande->devise).'.', 'statut' => 'Payée'];
    }

    // --- Factures ---

    /** Format JSON d'une facture pour le mobile. */
    private static function facture(Facture $f): array
    {
        return ['id' => $f->id, 'numero' => $f->numero, 'client' => $f->tiers?->nom, 'date' => $f->date->toDateString(), 'echeance' => $f->echeance?->toDateString(),
            'total' => $f->total, 'paye' => $f->paye(), 'reste' => $f->reste(), 'devise' => $f->devise, 'statut' => $f->statut(), 'retard' => $f->enRetard()];
    }

    /**
     * Factures à encaisser, en retard ou toutes.
     * GET /api/factures
     */
    public function factures(Request $r)
    {
        $vue = $r->query('vue', 'impayees');
        // Filtre et recherche en base : un vieil impayé reste trouvable, quel que soit le nombre de factures
        $factures = Facture::with('tiers')
            ->when($vue === 'impayees', fn ($q) => $q->aEncaisser())
            ->when($vue === 'retard', fn ($q) => $q->auStatut('En retard'))
            ->when($r->filled('q'), function ($q) use ($r) {
                $comme = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('numero', 'like', $comme)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme)));
            })
            ->orderByDesc('id')->limit(100)->get();

        return $factures->map(fn ($f) => self::facture($f))->values();
    }

    /**
     * Détail d'une facture et de ses paiements.
     * GET /api/factures/{facture}
     */
    public function facture_(Request $r, Facture $facture)
    {
        $facture->load(['lignes', 'tiers', 'projet']);

        return self::facture($facture) + [
            'projet' => $facture->projet?->nom, 'annulee' => (bool) $facture->annulee,
            'lignes' => $facture->lignes->map(fn ($l) => ['designation' => $l->designation, 'quantite' => $l->quantite, 'prix' => $l->prix])->values(),
            'paiements' => $facture->paiements()->with('compte')->orderBy('date')->get()->map(fn ($p) => ['date' => $p->date->toDateString(), 'montant' => $p->montant, 'devise' => $p->compte->devise, 'compte' => $p->compte->nom, 'mode' => $p->mode])->values(),
            'encaissable' => $r->user()->peut('tresorerie', 'w') && ! $facture->annulee && $facture->reste() > 0.005,
            'modes' => Operation::MODES,
        ];
    }

    /**
     * Enregistre un encaissement depuis le mobile.
     * POST /api/factures/{facture}/paiements
     */
    public function paiement(PaiementFactureRequest $r, Facture $facture)
    {
        abort_if($facture->annulee, 422, 'Facture annulée.');
        $d = $r->validated();
        Caisse::payerFacture($facture, Compte::find($d['compte_id']), Erp::nombre($d['montant']), $d['date'] ?? today()->toDateString(), $d['mode'] ?? null);

        return ['message' => 'Paiement enregistré.'] + self::facture($facture->fresh('tiers'));
    }
}
