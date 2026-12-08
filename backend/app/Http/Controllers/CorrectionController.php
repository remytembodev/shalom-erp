<?php

namespace App\Http\Controllers;

use App\Models\Cloture;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Jalon;
use App\Models\Modele;
use App\Models\MouvementStock;
use App\Models\Operation;
use App\Models\Phase;
use App\Models\Tache;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Permissions;
use App\Support\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Corrections et retours en arrière, réservés à l'administrateur (route droit:admin) :
 * pour lui, aucune action n'est définitive. Les autres profils signalent l'erreur à l'administrateur.
 * Chaque correction est inscrite au journal d'audit avec son motif.
 */
class CorrectionController extends Controller
{
    /** Rétablit une opération annulée par erreur. POST /tresorerie/operations/{operation}/retablir */
    public function retablirOperation(Request $r, Operation $operation)
    {
        $d = $r->validate(['motif' => 'required|string|max:200']);
        Caisse::retablir($operation, $d['motif']);

        return back()->with('ok', "Écriture n° {$operation->id} rétablie.");
    }

    /** Rétablit une facture annulée (et son lien avec le jalon facturé). POST /factures/{facture}/retablir */
    public function retablirFacture(Facture $facture)
    {
        abort_unless($facture->annulee, 422, "Cette facture n'est pas annulée.");
        $facture->update(['annulee' => false, 'motif_annulation' => null]);
        if ($facture->jalon_id) {
            Jalon::whereKey($facture->jalon_id)->whereNull('facture_id')->update(['facture_id' => $facture->id]);
        }
        Erp::journal('Rétablissement de facture', 'facture', $facture->id, $facture->numero);

        return back()->with('ok', "Facture {$facture->numero} rétablie.");
    }

    /** Remet en attente une demande approuvée ou rejetée (pas encore payée). POST /demandes/{demande}/rouvrir */
    public function rouvrirDemande(Demande $demande)
    {
        abort_if($demande->operation_id, 422, 'Cette demande est payée : annulez d\'abord le décaissement.');
        abort_unless(in_array($demande->statut, ['Approuvée', 'Rejetée'], true), 422, 'Cette demande est déjà en attente.');
        $avant = $demande->statut;
        $demande->update(['statut' => 'En attente', 'valideur_id' => null, 'motif_rejet' => null]);
        Erp::journal('Demande remise en attente', 'demande', $demande->id, "Statut : « {$avant} » → « En attente »");

        return back()->with('ok', 'Demande remise en attente de validation.');
    }

    /** Annule un mouvement de stock (ou une annulation : le mouvement d'origine revaut). POST /stock/mouvements/{mouvement}/annuler */
    public function annulerMouvement(Request $r, MouvementStock $mouvement)
    {
        $d = $r->validate(['motif' => 'required|string|max:200']);
        Stock::annuler($mouvement, $d['motif']);

        return back()->with('ok', $mouvement->annule_de ? "Mouvement n° {$mouvement->annule_de} rétabli." : "Mouvement n° {$mouvement->id} annulé.");
    }

    /** Annule ou rétablit une clôture de caisse. POST /tresorerie/clotures/{cloture}/annuler */
    public function basculerCloture(Request $r, Cloture $cloture)
    {
        $d = $r->validate(['motif' => $cloture->annulee ? 'nullable|string|max:250' : 'required|string|max:250']);
        if ($cloture->annulee) {
            // Des écritures ont pu être passées sur la période rouverte : on ne refige pas un solde devenu faux
            $solde = $cloture->compte->solde($cloture->date->toDateString());
            if (abs($solde - $cloture->theorique) > 0.005) {
                return back()->withErrors(['motif' => 'Le solde du '.$cloture->date->format('d/m/Y').' a changé depuis cette clôture ('
                    .Erp::fmt($cloture->theorique).' → '.Erp::fmt($solde).') : faites une nouvelle clôture avec le comptage réel.']);
            }
        }
        $cloture->update(['annulee' => ! $cloture->annulee, 'motif_annulation' => $cloture->annulee ? null : $d['motif']]);
        Erp::journal($cloture->annulee ? 'Annulation de clôture' : 'Rétablissement de clôture', 'cloture', $cloture->id, $d['motif'] ?? null);

        return back()->with('ok', $cloture->annulee ? 'Clôture annulée.' : 'Clôture rétablie.');
    }

    /** Restaure une phase supprimée et y rattache ses tâches d'alors. POST /phases/{id}/retablir */
    public function retablirPhase(int $id)
    {
        $phase = Phase::onlyTrashed()->findOrFail($id);
        DB::transaction(function () use ($phase) {
            $phase->restore();
            Tache::whereIn('id', $phase->taches_detachees ?? [])->where('projet_id', $phase->projet_id)->whereNull('phase_id')->update(['phase_id' => $phase->id]);
            $phase->update(['taches_detachees' => null]);
        });
        Erp::journal('Rétablissement de phase', 'projet', $phase->projet_id, $phase->nom);

        return back()->with('ok', "Phase « {$phase->nom} » rétablie avec ses tâches.");
    }

    /** Restaure un modèle de projet supprimé. POST /modeles/{id}/retablir */
    public function retablirModele(int $id)
    {
        $modele = Modele::onlyTrashed()->findOrFail($id);
        $modele->restore();
        Erp::journal('Rétablissement de modèle', 'modele', $modele->id, $modele->nom);

        return back()->with('ok', "Modèle « {$modele->nom} » rétabli.");
    }

    /** Revient à la matrice des droits d'avant le dernier enregistrement ou la dernière réinitialisation. POST /admin/droits/precedents */
    public function droitsPrecedents()
    {
        abort_unless(Permissions::aUnePrecedente(), 422, 'Aucune version précédente des droits.');
        Permissions::revenir();
        Erp::journal('Retour aux droits précédents', 'permissions');

        return back()->with('ok', "Droits d'accès remis à leur version précédente.");
    }
}
