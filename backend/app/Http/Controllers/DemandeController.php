<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Projet;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Demandes de dépense : création, validation et décaissement avec séparation des tâches (le demandeur ne valide ni ne décaisse).
 */
class DemandeController extends Controller
{
    /** Pièce jointe à une demande : photo du devis, du reçu… (10 Mo au plus). */
    public const REGLE_JUSTIFICATIF = ['justificatif' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,heic,pdf'];

    /** Crée une demande de dépense (partagé avec l'API) : approuvée d'office sous le seuil, sinon en attente de validation. */
    public static function creer(array $d, $user, ?UploadedFile $fichier = null): Demande
    {
        unset($d['justificatif']);
        if ($fichier) {
            $d['justificatif'] = $fichier->store('justificatifs');
        }
        $d['montant'] = Erp::nombre($d['montant']);
        abort_if($d['montant'] <= 0, 422, 'Montant invalide.');
        if (! empty($d['projet_id'])) {
            abort_unless(Projet::find($d['projet_id'])->modifiablePar($user) || $user->peut('tresorerie', 'w'), 403);
        }
        // Sous le seuil, la demande est approuvée d'office ; au-delà, ou si le demandeur tient la caisse, un valideur doit l'approuver
        $auto = Demande::approuveeDoffice($user, $d['montant'], $d['devise']);
        $dem = Demande::create($d + ['date' => today(), 'demandeur_id' => $user->id, 'statut' => $auto ? 'Approuvée' : 'En attente']);
        Erp::journal('Demande de dépense', 'demande', $dem->id, Erp::fmt($dem->montant, $dem->devise).' — '.$dem->motif);
        Notifier::demandeCreee($dem);

        return $dem;
    }

    public const REGLES = [
        'montant' => 'required', 'devise' => 'required|in:USD,CDF', 'motif' => 'required|string|max:250', 'categorie_id' => 'nullable|exists:categories,id',
        'projet_id' => 'nullable|exists:projets,id', 'poste' => 'nullable|in:Main-d\'œuvre,Matériel,Transport,Sous-traitance,Divers',
    ];

    /**
     * Demandes de dépense : les siennes, ou toutes pour qui valide ou tient la caisse.
     * GET /demandes
     */
    public function index(Request $r)
    {
        $u = $r->user();
        $tout = $u->peut('valider') || $u->peut('tresorerie');

        return view('tresorerie.demandes', [
            'demandes' => Demande::with(['demandeur', 'valideur', 'projet', 'categorie', 'operation.user'])->when(! $tout, fn ($q) => $q->where('demandeur_id', $u->id))->orderByDesc('id')->limit(200)->get(),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get()->filter(fn ($p) => $p->modifiablePar($u) || $u->peut('tresorerie', 'w')),
            'categories' => Categorie::where('sens', 'depense')->orderBy('nom')->get(), 'comptes' => Compte::orderBy('nom')->get(),
        ]);
    }

    /**
     * Enregistre une nouvelle demande avec son justificatif éventuel.
     * POST /demandes
     */
    public function store(Request $r)
    {
        $dem = self::creer($r->validate(self::REGLES + self::REGLE_JUSTIFICATIF), $r->user(), $r->file('justificatif'));

        return back()->with('ok', $dem->statut === 'Approuvée' ? 'Demande approuvée automatiquement (sous le seuil de validation).' : 'Demande transmise à la direction pour validation.');
    }

    /**
     * Approuve ou rejette une demande (séparation des tâches : jamais sa propre demande).
     * POST /demandes/{demande}/decision
     */
    public function decision(Request $r, Demande $demande)
    {
        if ($refus = $demande->refusValidation($r->user())) {
            return back()->withErrors(['decision' => $refus]);
        }
        $d = $r->validate(['decision' => 'required|in:Approuvée,Rejetée', 'motif_rejet' => 'nullable|string|max:250']);
        $demande->update(['statut' => $d['decision'], 'valideur_id' => $r->user()->id, 'motif_rejet' => $d['decision'] === 'Rejetée' ? ($d['motif_rejet'] ?? null) : null]);
        Erp::journal('Décision sur demande de dépense', 'demande', $demande->id, $d['decision']);
        Notifier::demandeDecidee($demande);

        return back()->with('ok', "Demande {$d['decision']}.");
    }

    /**
     * Décaisse une demande approuvée depuis un compte de trésorerie (règles de séparation dans decaisser()).
     * POST /demandes/{demande}/payer
     */
    public function payer(Request $r, Demande $demande)
    {
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id']);
        if ($refus = self::decaisser($demande, Compte::find($d['compte_id']), $r->user())) {
            return back()->withErrors(['compte_id' => $refus]);
        }

        return back()->with('ok', 'Dépense décaissée.');
    }

    /** Décaisse une demande approuvée (web et mobile). Renvoie le motif du refus, ou null si c'est fait. */
    public static function decaisser(Demande $demande, Compte $compte, User $u): ?string
    {
        if ($refus = $demande->refusDecaissement($u)) {
            Erp::journal('Décaissement refusé', 'demande', $demande->id, $refus);

            return $refus;
        }
        DB::transaction(function () use ($demande, $compte) {
            $op = Caisse::enregistrer(['compte_id' => $compte->id, 'sens' => 'sortie', 'montant' => Erp::convertir($demande->montant, $demande->devise, $compte->devise),
                'categorie_id' => $demande->categorie_id, 'projet_id' => $demande->projet_id, 'poste' => $demande->poste,
                'libelle' => "Demande n° {$demande->id} : {$demande->motif}", 'justificatif' => $demande->justificatif]);
            $demande->update(['statut' => 'Payée', 'operation_id' => $op->id]);
        });
        Erp::journal('Décaissement de demande', 'demande', $demande->id, Erp::fmt($demande->montant, $demande->devise).' — demandé par '.($demande->demandeur?->name ?? '?'));

        return null;
    }

    /** Visible par le demandeur, la direction et le service financier. */
    public function justificatif(Request $r, Demande $demande)
    {
        $u = $r->user();
        abort_unless($demande->justificatif && ($demande->demandeur_id === $u->id || $u->peut('valider') || $u->peut('tresorerie')), 404);

        return Storage::response($demande->justificatif);
    }
}
