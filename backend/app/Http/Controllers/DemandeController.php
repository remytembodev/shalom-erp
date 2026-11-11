<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Projet;
use App\Support\Caisse;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DemandeController extends Controller
{
    public static function creer(array $d, $user): Demande
    {
        $d['montant'] = Erp::nombre($d['montant']);
        abort_if($d['montant'] <= 0, 422, 'Montant invalide.');
        if (! empty($d['projet_id'])) {
            abort_unless(Projet::find($d['projet_id'])->modifiablePar($user) || $user->peut('tresorerie', 'w'), 403);
        }
        // Sous le seuil, la demande est approuvée d'office ; au-delà, la direction doit valider
        $auto = ! Caisse::depasseSeuil($d['montant'], $d['devise']);
        $dem = Demande::create($d + ['date' => today(), 'demandeur_id' => $user->id, 'statut' => $auto ? 'Approuvée' : 'En attente']);
        Erp::journal('Demande de dépense', 'demande', $dem->id, Erp::fmt($dem->montant, $dem->devise).' — '.$dem->motif);
        \App\Support\Notifier::demandeCreee($dem);

        return $dem;
    }

    public const REGLES = [
        'montant' => 'required', 'devise' => 'required|in:USD,CDF', 'motif' => 'required|string|max:250', 'categorie_id' => 'nullable|exists:categories,id',
        'projet_id' => 'nullable|exists:projets,id', 'poste' => 'nullable|in:Main-d\'œuvre,Matériel,Transport,Sous-traitance,Divers',
    ];

    public function index(Request $r)
    {
        $u = $r->user();
        $tout = $u->peut('valider') || $u->peut('tresorerie');

        return view('tresorerie.demandes', [
            'demandes' => Demande::with(['demandeur', 'valideur', 'projet', 'categorie'])->when(! $tout, fn ($q) => $q->where('demandeur_id', $u->id))->orderByDesc('id')->limit(200)->get(),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get()->filter(fn ($p) => $p->modifiablePar($u) || $u->peut('tresorerie', 'w')),
            'categories' => Categorie::where('sens', 'depense')->orderBy('nom')->get(), 'comptes' => Compte::orderBy('nom')->get(),
        ]);
    }

    public function store(Request $r)
    {
        $dem = self::creer($r->validate(self::REGLES), $r->user());

        return back()->with('ok', $dem->statut === 'Approuvée' ? 'Demande approuvée automatiquement (sous le seuil de validation).' : 'Demande transmise à la direction pour validation.');
    }

    public function decision(Request $r, Demande $demande)
    {
        abort_unless($demande->statut === 'En attente', 422, 'Cette demande a déjà été traitée.');
        $d = $r->validate(['decision' => 'required|in:Approuvée,Rejetée']);
        $demande->update(['statut' => $d['decision'], 'valideur_id' => $r->user()->id]);
        Erp::journal('Décision sur demande de dépense', 'demande', $demande->id, $d['decision']);
        \App\Support\Notifier::demandeDecidee($demande);

        return back()->with('ok', "Demande {$d['decision']}.");
    }

    public function payer(Request $r, Demande $demande)
    {
        abort_unless($demande->statut === 'Approuvée', 422, 'Seule une demande approuvée peut être décaissée.');
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id']);
        $compte = Compte::find($d['compte_id']);
        DB::transaction(function () use ($demande, $compte) {
            $op = Caisse::enregistrer(['compte_id' => $compte->id, 'sens' => 'sortie', 'montant' => Erp::convertir($demande->montant, $demande->devise, $compte->devise),
                'categorie_id' => $demande->categorie_id, 'projet_id' => $demande->projet_id, 'poste' => $demande->poste,
                'libelle' => "Demande n° {$demande->id} : {$demande->motif}"]);
            $demande->update(['statut' => 'Payée', 'operation_id' => $op->id]);
        });

        return back()->with('ok', 'Dépense décaissée.');
    }
}
