<?php

namespace App\Http\Controllers;

use App\Models\Categorie;
use App\Models\Charge;
use App\Models\Cloture;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Dette;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Prevision;
use App\Models\Projet;
use App\Models\Taux;
use App\Models\Tiers;
use App\Support\Caisse;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Trésorerie : comptes, opérations, transferts, taux, clôtures de caisse, échéancier, prévisionnel et rapports. */
class TresorerieController extends Controller
{
    /** Listes des formulaires : comptes, catégories, projets en cours. */
    private function listes(): array
    {
        return [
            'comptes' => Compte::orderBy('type')->orderBy('nom')->get(), 'categories' => Categorie::orderBy('sens')->orderBy('nom')->get(),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(),
        ];
    }

    /**
     * Trésorerie : soldes par compte, flux de la période, factures à recouvrer, dernières opérations.
     * GET /tresorerie
     */
    public function index()
    {
        $listes = $this->listes();
        $total = round($listes['comptes']->sum(fn ($c) => Erp::versUsd($c->solde(), $c->devise)), 2);
        $flux = fn ($debut, $fin, $sens) => round((float) Operation::reelles()->where('sens', $sens)->whereDate('date', '>=', $debut)->whereDate('date', '<=', $fin)->sum('montant_usd'), 2);

        // Six derniers mois : entrées, sorties et solde de fin de mois (reconstitué à rebours depuis le solde actuel)
        $mois = [];
        $apres = 0.0;
        $noms = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
        for ($i = 0; $i < 6; $i++) {
            $debut = today()->startOfMonth()->subMonthsNoOverflow($i);
            $fin = $debut->copy()->endOfMonth();
            $e = $flux($debut, $fin, 'entree');
            $so = $flux($debut, $fin, 'sortie');
            $mois[] = ['libelle' => $noms[$debut->month - 1], 'annee' => $debut->year, 'entrees' => $e, 'sorties' => $so, 'solde' => round($total - $apres, 2)];
            $apres += $e - $so;
        }
        $mois = array_reverse($mois);
        $courant = $mois[5];
        $precedent = $mois[4];
        $impayees = Facture::aEncaisser()->get();

        return view('tresorerie.index', $listes + [
            'total' => $total, 'mois' => $mois, 'courant' => $courant, 'precedent' => $precedent,
            'aRecouvrer' => round($impayees->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2),
            'enRetard' => round($impayees->filter->enRetard()->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2),
            'taux' => Erp::taux(), 'tauxSaisi' => Taux::orderByDesc('date')->first(),
            'recentes' => Operation::with(['compte', 'categorie', 'projet'])->orderByDesc('id')->limit(15)->get(),
        ]);
    }

    /** Requête de base de la liste des opérations avec les filtres de l'écran. */
    private function filtre(Request $r)
    {
        return Operation::with(['compte', 'categorie', 'projet', 'tiers', 'user'])
            ->when($r->filled('compte'), fn ($q) => $q->where('compte_id', $r->compte))
            ->when($r->filled('categorie'), fn ($q) => $q->where('categorie_id', $r->categorie))
            ->when($r->filled('projet'), fn ($q) => $q->where('projet_id', $r->projet))
            ->when($r->filled('sens'), fn ($q) => $q->where('sens', $r->sens))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date', '>=', $r->du))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date', '<=', $r->au))
            ->orderByDesc('date')->orderByDesc('id');
    }

    /**
     * Journal des opérations (filtres, pagination) ou export CSV.
     * GET /tresorerie/operations
     */
    public function operations(Request $r)
    {
        if ($r->query('format') === 'csv') {
            $ops = $this->filtre($r)->get();

            return response()->streamDownload(function () use ($ops) {
                $f = fopen('php://output', 'w');
                fwrite($f, "\u{FEFF}");
                fputcsv($f, ['N°', 'Date', 'Compte', 'Devise', 'Sens', 'Montant', 'Équivalent USD', 'Catégorie', 'Tiers', 'Projet', 'Mode', 'Libellé', 'Annulée', 'Saisi par'], ';');
                foreach ($ops as $o) {
                    fputcsv($f, [$o->id, $o->date->format('d/m/Y'), $o->compte->nom, $o->compte->devise, $o->sens === 'entree' ? 'Entrée' : 'Sortie',
                        number_format($o->montant, 2, ',', ''), number_format($o->montant_usd, 2, ',', ''), $o->categorie?->nom, $o->tiers?->nom, $o->projet?->nom,
                        $o->mode, $o->libelle, $o->annulee ? 'Oui' : '', $o->user?->name], ';');
                }
                fclose($f);
            }, 'journal-de-caisse.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        return view('tresorerie.operations', $this->listes() + ['ops' => $this->filtre($r)->paginate(40)->withQueryString()]);
    }

    /**
     * Enregistre une entrée ou une sortie ; justificatif obligatoire pour une sortie directe si le paramètre est actif.
     * POST /tresorerie/operations
     */
    public function storeOperation(Request $r)
    {
        $d = $r->validate([
            'date' => 'required|date|before_or_equal:today', 'compte_id' => 'required|exists:comptes,id', 'sens' => 'required|in:entree,sortie',
            'montant' => 'required', 'categorie_id' => 'required|exists:categories,id', 'tiers_id' => 'nullable|exists:tiers,id',
            'mode' => 'nullable|in:'.implode(',', Operation::MODES), 'projet_id' => 'nullable|exists:projets,id',
            'poste' => 'nullable|in:'.implode(',', Projet::POSTES), 'libelle' => 'required|string|max:250',
            'justificatif' => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,webp',
        ]);
        $d['montant'] = Erp::nombre($d['montant']);
        $compte = Compte::find($d['compte_id']);
        if ($d['sens'] === 'sortie' && ! $r->user()->peut('valider') && Caisse::depasseSeuil($d['montant'], $compte->devise)) {
            return back()->withInput()->withErrors(['montant' => 'Cette dépense dépasse le seuil de '.Erp::fmt(Erp::param('seuil_validation_usd'), 'USD').' : elle doit passer par une demande de dépense approuvée par la direction.']);
        }
        if ($d['sens'] === 'sortie' && Erp::param('justificatif_sorties_directes') === '1' && ! $r->hasFile('justificatif')) {
            return back()->withInput()->withErrors(['justificatif' => 'Joignez la pièce justificative (facture, reçu ou photo) : elle est obligatoire pour tout décaissement.']);
        }
        unset($d['justificatif']);
        if ($r->hasFile('justificatif')) {
            $d['justificatif'] = $r->file('justificatif')->store('justificatifs');
        }
        Caisse::enregistrer($d);

        return back()->with('ok', 'Opération enregistrée.');
    }

    /**
     * Annule une opération par une écriture inverse (rien n'est jamais effacé).
     * POST /tresorerie/operations/{operation}/annuler
     */
    public function annuler(Request $r, Operation $operation)
    {
        $d = $r->validate(['motif' => 'required|string|max:200']);
        Caisse::annuler($operation, $d['motif']);

        return back()->with('ok', "Écriture n° {$operation->id} annulée par une écriture inverse.");
    }

    /**
     * Change le projet (et le poste budgétaire) d'une opération déjà enregistrée.
     * Le montant, le compte et la date ne changent jamais : pour eux, on annule et on ressaisit.
     * POST /tresorerie/operations/{operation}/projet
     */
    public function imputer(Request $r, Operation $operation)
    {
        abort_if($operation->annulee || $operation->annule_de || $operation->transfert_id || $operation->facture_id, 422, 'Cette opération ne peut pas être réimputée.');
        $d = $r->validate(['projet_id' => 'nullable|exists:projets,id', 'poste' => 'nullable|in:'.implode(',', Projet::POSTES)]);
        $d['poste'] = empty($d['projet_id']) ? null : ($d['poste'] ?? null);
        $avant = $operation->projet?->nom ?? 'aucun projet';
        $operation->update($d);
        Erp::journal('Changement de projet', 'operation', $operation->id, "{$operation->libelle} : {$avant} → ".($operation->fresh()->projet?->nom ?? 'aucun projet'));

        return back()->with('ok', "Projet de l'opération n° {$operation->id} mis à jour.");
    }

    /**
     * Transfert entre deux comptes, avec conversion si les devises diffèrent.
     * POST /tresorerie/transferts
     */
    public function transfert(Request $r)
    {
        $d = $r->validate(['de_id' => 'required|exists:comptes,id', 'vers_id' => 'required|exists:comptes,id', 'montant' => 'required',
            'montant_recu' => 'nullable', 'date' => 'required|date|before_or_equal:today', 'libelle' => 'nullable|string|max:250']);
        Caisse::transferer(Compte::find($d['de_id']), Compte::find($d['vers_id']), Erp::nombre($d['montant']),
            ($d['montant_recu'] ?? '') !== '' ? Erp::nombre($d['montant_recu'], 'montant_recu') : null, $d['date'], $d['libelle'] ?? null);

        return back()->with('ok', 'Transfert enregistré.');
    }

    /**
     * Enregistre le taux de change du jour (1 USD en CDF).
     * POST /tresorerie/taux
     */
    public function taux(Request $r)
    {
        $d = $r->validate(['date' => 'required|date', 'usd_cdf' => 'required', 'motif' => 'nullable|string|max:250']);
        $v = Erp::nombre($d['usd_cdf'], 'usd_cdf');
        if ($v <= 0) {
            throw ValidationException::withMessages(['usd_cdf' => 'Le taux doit être supérieur à zéro.']);
        }
        // Un taux passé a servi aux conversions et aux rapports déjà produits : seul l'administrateur le corrige, avec un motif
        $passe = Carbon::parse($d['date'])->lt(today());
        if ($passe && ! $r->user()->estAdmin()) {
            throw ValidationException::withMessages(['date' => "Seul l'administrateur peut saisir ou corriger le taux d'une date passée."]);
        }
        if ($passe && blank($d['motif'] ?? null)) {
            throw ValidationException::withMessages(['motif' => 'Indiquez le motif de la correction d\'un taux passé.']);
        }
        $ancien = Taux::whereDate('date', $d['date'])->value('usd_cdf');
        Taux::updateOrCreate(['date' => $d['date']], ['usd_cdf' => $v]);
        Erp::oublier();
        Erp::journal($passe ? 'Correction d\'un taux de change passé' : 'Saisie du taux de change', 'taux', null,
            "{$d['date']} : 1 USD = {$v} CDF".($ancien !== null ? ' (avant : '.(float) $ancien.')' : '').($passe ? ' — '.$d['motif'] : ''));

        return back()->with('ok', $passe ? 'Taux corrigé. Les écritures déjà enregistrées gardent leur contre-valeur.' : 'Taux du jour enregistré.');
    }

    /**
     * Crée un compte de trésorerie (caisse, banque, mobile money) avec son solde d'ouverture.
     * POST /tresorerie/comptes
     */
    public function compte(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:120', 'type' => 'required|in:caisse,banque,mobile_money', 'devise' => 'required|in:USD,CDF',
            'solde_initial' => 'nullable', 'seuil' => 'nullable']);
        $c = Compte::create(['nom' => $d['nom'], 'type' => $d['type'], 'devise' => $d['devise'], 'solde_initial' => Erp::nombre($d['solde_initial'] ?? 0, 'solde_initial'),
            'seuil' => ($d['seuil'] ?? '') !== '' ? Erp::nombre($d['seuil'], 'seuil') : null]);
        Erp::journal('Création de compte de trésorerie', 'compte', $c->id, $c->nom);

        return back()->with('ok', 'Compte créé.');
    }

    /**
     * Clôtures de caisse : historique et formulaire de comptage.
     * GET /tresorerie/clotures
     */
    public function clotures()
    {
        return view('tresorerie.clotures', [
            'comptes' => Compte::where('type', 'caisse')->orderBy('nom')->get(),
            'clotures' => Cloture::with(['compte', 'user'])->orderByDesc('date')->orderByDesc('id')->limit(60)->get(),
        ]);
    }

    /**
     * Clôture une caisse : solde compté, écart et justification.
     * POST /tresorerie/clotures
     */
    public function cloturer(Request $r)
    {
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id', 'date' => 'required|date|before_or_equal:today', 'compte_reel' => 'required', 'justification' => 'nullable|string|max:250']);
        $compte = Compte::find($d['compte_id']);
        if (($close = $compte->clotureLe()) && $d['date'] <= $close) {
            return back()->withInput()->withErrors(['date' => "Le compte {$compte->nom} est déjà clôturé jusqu'au ".Carbon::parse($close)->format('d/m/Y').' : choisissez une date postérieure.']);
        }
        $theorique = $compte->solde($d['date']);
        $reel = Erp::nombre($d['compte_reel'], 'compte_reel');
        $ecart = round($reel - $theorique, 2);
        if (abs($ecart) > 0.005 && empty($d['justification'])) {
            return back()->withInput()->withErrors(['justification' => 'Un écart de '.Erp::fmt($ecart).' est constaté : la justification est obligatoire.']);
        }
        $c = Cloture::create(['compte_id' => $d['compte_id'], 'date' => $d['date'], 'theorique' => $theorique, 'compte_reel' => $reel, 'ecart' => $ecart,
            'justification' => $d['justification'] ?? null, 'user_id' => $r->user()->id]);
        Erp::journal('Clôture de caisse', 'cloture', $c->id, 'Écart : '.Erp::fmt($ecart));

        return back()->with('ok', 'Clôture enregistrée.');
    }

    /**
     * Échéancier : créances clients par ancienneté et dettes fournisseurs.
     * GET /tresorerie/echeancier
     */
    public function echeancier()
    {
        $factures = Facture::with('tiers')->aEncaisser()->orderBy('echeance')->get();
        $tranche = function ($f) {
            $j = $f->echeance->diffInDays(today(), false);

            return $j <= 0 ? 'Non échu' : ($j <= 30 ? '1 à 30 jours' : ($j <= 60 ? '31 à 60 jours' : 'Plus de 60 jours'));
        };

        return view('tresorerie.echeancier', $this->listes() + [
            'factures' => $factures,
            'anciennete' => collect(['Non échu', '1 à 30 jours', '31 à 60 jours', 'Plus de 60 jours'])->mapWithKeys(fn ($t) => [$t => round($factures->filter(fn ($f) => $tranche($f) === $t)->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2)]),
            'dettes' => Dette::with('tiers')->where('payee', false)->orderBy('echeance')->get(),
            'fournisseurs' => Tiers::where('type', 'fournisseur')->orderBy('nom')->get(),
        ]);
    }

    /**
     * Enregistre une dette fournisseur à payer.
     * POST /tresorerie/dettes
     */
    public function dette(Request $r)
    {
        $d = $r->validate(['tiers_id' => 'nullable|exists:tiers,id', 'libelle' => 'required|string|max:190', 'montant' => 'required', 'devise' => 'required|in:USD,CDF',
            'echeance' => 'required|date', 'projet_id' => 'nullable|exists:projets,id']);
        $d['montant'] = Erp::nombre($d['montant']);
        $dette = Dette::create($d);
        Erp::journal('Enregistrement de dette fournisseur', 'dette', $dette->id, $dette->libelle);

        return back()->with('ok', 'Dette fournisseur enregistrée.');
    }

    /**
     * Paie une dette depuis un compte (crée la sortie de trésorerie).
     * POST /tresorerie/dettes/{dette}/payer
     */
    public function payerDette(Request $r, Dette $dette)
    {
        abort_if($dette->payee, 422, 'Dette déjà payée.');
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id']);
        $compte = Compte::find($d['compte_id']);
        if (! $r->user()->peut('valider') && Caisse::depasseSeuil($dette->montant, $dette->devise)) {
            return back()->withErrors(['compte_id' => 'Ce paiement dépasse le seuil de validation : il doit être effectué par la direction ou passer par une demande de dépense.']);
        }
        DB::transaction(function () use ($dette, $compte) {
            Caisse::enregistrer(['compte_id' => $compte->id, 'sens' => 'sortie', 'montant' => Erp::convertir($dette->montant, $dette->devise, $compte->devise),
                'tiers_id' => $dette->tiers_id, 'projet_id' => $dette->projet_id, 'dette_id' => $dette->id, 'libelle' => 'Paiement fournisseur : '.$dette->libelle,
                'categorie_id' => Categorie::where('sens', 'depense')->where('nom', 'like', 'Achats%')->value('id')]);
            $dette->update(['payee' => true]);
        });

        return back()->with('ok', 'Dette payée.');
    }

    /** Plan de trésorerie prévisionnel sur 3 mois glissants, consolidé en USD. */
    public static function previsionnelDonnees(): array
    {
        $solde = round(Compte::all()->sum(fn ($c) => Erp::versUsd($c->solde(), $c->devise)), 2);
        $factures = Facture::aEncaisser()->get();
        $dettes = Dette::where('payee', false)->get();
        $demandes = round(Demande::where('statut', 'Approuvée')->get()->sum(fn ($d) => Erp::versUsd($d->montant, $d->devise)), 2);
        $charges = round(Charge::where('actif', true)->get()->sum(fn ($c) => Erp::versUsd($c->montant, $c->devise)), 2);
        $opps = Opportunite::whereNotIn('etape', ['Gagné', 'Perdu'])->whereNotNull('date_prevue')->get();
        $mois = [];
        for ($i = 0; $i < 3; $i++) {
            $debut = today()->startOfMonth()->addMonthsNoOverflow($i);
            $fin = $debut->copy()->endOfMonth();
            // Les échéances déjà dépassées sont attendues dès le premier mois
            $dans = fn ($date) => $date && ($i === 0 ? $date->lte($fin) : $date->between($debut, $fin));
            $encaissements = round($factures->filter(fn ($f) => $dans($f->echeance))->sum(fn ($f) => Erp::versUsd($f->reste(), $f->devise)), 2);
            $fournisseurs = round($dettes->filter(fn ($d) => $dans($d->echeance))->sum(fn ($d) => Erp::versUsd($d->montant, $d->devise)), 2);
            $sorties = round($fournisseurs + $charges + ($i === 0 ? $demandes : 0), 2);
            $m = ['libelle' => ucfirst($debut->translatedFormat('F Y')), 'ouverture' => $solde, 'encaissements' => $encaissements, 'fournisseurs' => $fournisseurs,
                'charges' => $charges, 'demandes' => $i === 0 ? $demandes : 0, 'sorties' => $sorties,
                'pipeline' => round($opps->filter(fn ($o) => $dans($o->date_prevue))->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise) * $o->probabilite / 100), 2)];
            $solde = $m['cloture'] = round($solde + $encaissements - $sorties, 2);
            $mois[] = $m;
        }

        return $mois;
    }

    /**
     * Prévisionnel de trésorerie sur les prochains mois.
     * GET /tresorerie/previsionnel
     */
    public function previsionnel()
    {
        return view('tresorerie.previsionnel', ['mois' => self::previsionnelDonnees(), 'charges' => Charge::where('actif', true)->orderBy('libelle')->get()]);
    }

    /**
     * Ajoute une charge récurrente (loyer, salaires…) au prévisionnel.
     * POST /tresorerie/charges
     */
    public function charge(Request $r)
    {
        $d = $r->validate(['libelle' => 'required|string|max:190', 'montant' => 'required', 'devise' => 'required|in:USD,CDF']);
        Charge::create(['libelle' => $d['libelle'], 'montant' => Erp::nombre($d['montant']), 'devise' => $d['devise']]);

        return back()->with('ok', 'Charge récurrente ajoutée.');
    }

    /**
     * Retire une charge récurrente du prévisionnel.
     * POST /tresorerie/charges/{charge}/retirer
     */
    public function retirerCharge(Charge $charge)
    {
        $charge->update(['actif' => false]);

        return back()->with('ok', 'Charge récurrente retirée.');
    }

    /** Comparaison prévu / réalisé par catégorie pour un mois (montants en USD). */
    public function prevuRealise(Request $r)
    {
        $mois = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('mois')) ? $r->query('mois') : today()->format('Y-m');
        $debut = Carbon::parse($mois.'-01');
        $reel = Operation::reelles()->whereDate('date', '>=', $debut->toDateString())->whereDate('date', '<=', $debut->copy()->endOfMonth()->toDateString())
            ->selectRaw('categorie_id, SUM(montant_usd) m')->groupBy('categorie_id')->pluck('m', 'categorie_id');
        $prevu = Prevision::where('mois', $mois)->pluck('montant_usd', 'categorie_id');
        $lignes = Categorie::orderBy('sens')->orderBy('nom')->get()->map(fn ($c) => ['categorie' => $c, 'prevu' => (float) ($prevu[$c->id] ?? 0), 'reel' => round((float) ($reel[$c->id] ?? 0), 2)]);

        return view('tresorerie.prevu-realise', ['mois' => $mois, 'debut' => $debut, 'recettes' => $lignes->where('categorie.sens', 'recette'), 'depenses' => $lignes->where('categorie.sens', 'depense')]);
    }

    /**
     * Enregistre les montants prévus par catégorie pour un mois (prévu / réalisé).
     * POST /tresorerie/prevu-realise
     */
    public function enregistrerPrevisions(Request $r)
    {
        $d = $r->validate(['mois' => ['required', 'regex:/^\d{4}-\d{2}$/'], 'prevu' => 'array']);
        foreach ($r->input('prevu', []) as $categorie => $montant) {
            if (! Categorie::whereKey($categorie)->exists()) {
                continue;
            }
            $m = max(Erp::nombre($montant, 'prevu'), 0);
            if ($m > 0) {
                Prevision::updateOrCreate(['mois' => $d['mois'], 'categorie_id' => $categorie], ['montant_usd' => $m]);
            } else {
                Prevision::where(['mois' => $d['mois'], 'categorie_id' => $categorie])->delete();
            }
        }
        if ($r->boolean('reconduire')) {
            $suivant = Carbon::parse($d['mois'].'-01')->addMonthNoOverflow()->format('Y-m');
            foreach (Prevision::where('mois', $d['mois'])->get() as $p) {
                Prevision::firstOrCreate(['mois' => $suivant, 'categorie_id' => $p->categorie_id], ['montant_usd' => $p->montant_usd]);
            }
        }

        return redirect('/tresorerie/prevu-realise?mois='.$d['mois'])->with('ok', 'Prévisions enregistrées.');
    }

    /**
     * Rapports financiers d'une période : par catégorie, par projet, par compte.
     * GET /tresorerie/rapports
     */
    public function rapports(Request $r)
    {
        $du = $r->input('du', today()->startOfMonth()->toDateString());
        $au = $r->input('au', today()->toDateString());
        $ops = Operation::reelles()->with(['categorie', 'projet'])->whereDate('date', '>=', $du)->whereDate('date', '<=', $au)->get();
        $par = fn ($sens, $cle) => $ops->where('sens', $sens)->groupBy($cle)->map(fn ($c) => round($c->sum('montant_usd'), 2))->sortDesc();

        return view('tresorerie.rapports', [
            'du' => $du, 'au' => $au,
            'recettes' => $par('entree', fn ($o) => $o->categorie?->nom ?? 'Sans catégorie'), 'depenses' => $par('sortie', fn ($o) => $o->categorie?->nom ?? 'Sans catégorie'),
            'parProjet' => $ops->whereNotNull('projet_id')->groupBy(fn ($o) => $o->projet->nom)->map(fn ($c) => [
                'entrees' => round($c->where('sens', 'entree')->sum('montant_usd'), 2), 'sorties' => round($c->where('sens', 'sortie')->sum('montant_usd'), 2)]),
            'parMois' => Operation::reelles()->where('date', '>=', today()->subMonthsNoOverflow(5)->startOfMonth())->get()->groupBy(fn ($o) => $o->date->format('Y-m'))->sortKeys()->map(fn ($c) => [
                'entrees' => round($c->where('sens', 'entree')->sum('montant_usd'), 2), 'sorties' => round($c->where('sens', 'sortie')->sum('montant_usd'), 2)]),
        ]);
    }
}
