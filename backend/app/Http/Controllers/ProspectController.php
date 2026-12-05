<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Interaction;
use App\Models\Opportunite;
use App\Models\Relance;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use Illuminate\Http\Request;

/** Prospects, clients et fournisseurs : fiches, échanges, relances, documents, rapports commerciaux. */
class ProspectController extends Controller
{
    /** Requête de base de la liste : fiches visibles par l'utilisateur, avec les filtres de l'écran. */
    private function filtre(Request $r)
    {
        return Tiers::visibles($r->user())->with(['commercial', 'relances' => fn ($q) => $q->where('fait', false)->orderBy('echeance')])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', '%'.$r->q.'%')->orWhere('contact', 'like', '%'.$r->q.'%')
                ->orWhere('telephone', 'like', '%'.$r->q.'%')->orWhere('email', 'like', '%'.$r->q.'%')))
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->when($r->boolean('a_relancer'), fn ($q) => $q->whereHas('relances', fn ($w) => $w->where('fait', false)->whereDate('echeance', '<=', today())))
            ->when($r->filled('commercial'), fn ($q) => $q->where('commercial_id', $r->commercial))
            ->when($r->filled('secteur'), fn ($q) => $q->where('secteur', $r->secteur))
            ->when($r->filled('origine'), fn ($q) => $q->where('origine', $r->origine))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('created_at', '>=', $r->du))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('created_at', '<=', $r->au))
            ->orderByDesc('id');
    }

    /**
     * Liste des prospects, clients et fournisseurs (30 par page) avec compteurs.
     * GET /prospects
     */
    public function index(Request $r)
    {
        return view('prospects.index', [
            'tiers' => $this->filtre($r)->paginate(30)->withQueryString(),
            'commerciaux' => User::whereIn('role', ['commercial', 'direction', 'admin'])->when($r->user()->perimetre('prospects') !== null, fn ($q) => $q->whereIn('id', $r->user()->perimetre('prospects')))->orderBy('name')->get(),
            'secteurs' => Tiers::visibles($r->user())->whereNotNull('secteur')->where('secteur', '!=', '')->distinct()->orderBy('secteur')->pluck('secteur'),
            'compteurs' => Tiers::visibles($r->user())->selectRaw('type, count(*) as n')->groupBy('type')->pluck('n', 'type')->all() + [
                'a_relancer' => Tiers::visibles($r->user())->whereHas('relances', fn ($w) => $w->where('fait', false)->whereDate('echeance', '<=', today()))->count(),
            ],
        ]);
    }

    /**
     * Export CSV de la liste filtrée.
     * GET /prospects/export
     */
    public function export(Request $r)
    {
        $lignes = $this->filtre($r)->get();

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, ['Type', 'Nom', 'Contact', 'Téléphone', 'E-mail', 'Adresse', 'Secteur', 'Origine', 'Commercial', 'Créé le'], ';');
            foreach ($lignes as $t) {
                fputcsv($f, [$t->type, $t->nom, $t->contact, $t->telephone, $t->email, $t->adresse, $t->secteur, $t->origine, $t->commercial?->name, $t->created_at->format('d/m/Y')], ';');
            }
            fclose($f);
        }, 'tiers.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Import CSV : colonnes nom;contact;telephone;email;adresse;secteur;origine. Les doublons sont ignorés. */
    public function import(Request $r)
    {
        $r->validate(['fichier' => 'required|file|max:2048']);
        $txt = preg_replace('/^\x{FEFF}/u', '', file_get_contents($r->file('fichier')->getRealPath()));
        if (! mb_check_encoding($txt, 'UTF-8')) {
            $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
        }
        $lignes = preg_split('/\r\n|\r|\n/', trim($txt));
        $sep = substr_count($lignes[0] ?? '', ';') >= substr_count($lignes[0] ?? '', ',') ? ';' : ',';
        $ajoutes = $ignores = 0;
        foreach ($lignes as $i => $l) {
            $c = array_map('trim', str_getcsv($l, $sep));
            if ($i === 0 && mb_strtolower($c[0] ?? '') === 'nom') {
                continue;
            }
            if (($c[0] ?? '') === '') {
                continue;
            }
            $d = ['nom' => $c[0], 'contact' => $c[1] ?? null, 'telephone' => self::tel($c[2] ?? null), 'email' => mb_strtolower($c[3] ?? '') ?: null,
                'adresse' => $c[4] ?? null, 'secteur' => $c[5] ?? null, 'origine' => $c[6] ?? null];
            if ($this->doublons($d)->isNotEmpty()) {
                $ignores++;

                continue;
            }
            // Hors portée « tout », la fiche importée est attribuée à son auteur, sinon il ne la verrait plus
            Tiers::create($d + ['type' => 'prospect', 'commercial_id' => $r->user()->perimetre('prospects') !== null ? $r->user()->id : null]);
            $ajoutes++;
        }
        Erp::journal('Import de prospects', 'tiers', null, "{$ajoutes} ajoutés, {$ignores} doublons ignorés");

        return back()->with('ok', "{$ajoutes} prospect(s) importé(s), {$ignores} doublon(s) ignoré(s).");
    }

    /** Normalise un numéro de téléphone (chiffres et + seulement) pour comparer les doublons. */
    private static function tel(?string $t): ?string
    {
        return $t ? preg_replace('/[^\d+]/', '', $t) : null;
    }

    /** Cherche les fiches existantes de même nom ou même téléphone. */
    private function doublons(array $d, ?int $sauf = null)
    {
        return Tiers::where(function ($q) use ($d) {
            $q->whereRaw('LOWER(nom) = ?', [mb_strtolower($d['nom'])]);
            if (! empty($d['telephone'])) {
                $q->orWhere('telephone', $d['telephone']);
            }
            if (! empty($d['email'])) {
                $q->orWhere('email', $d['email']);
            }
        })->when($sauf, fn ($q) => $q->where('id', '!=', $sauf))->limit(5)->get();
    }

    /** Valide les champs d'une fiche (partagé avec l'API mobile). */
    public static function donnees(Request $r): array
    {
        $d = $r->validate([
            'type' => 'required|in:prospect,client,fournisseur', 'nom' => 'required|string|max:190', 'contact' => 'nullable|string|max:190',
            'telephone' => 'nullable|string|max:40', 'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:250',
            'secteur' => 'nullable|string|max:120', 'origine' => 'nullable|string|max:120', 'commercial_id' => 'nullable|exists:users,id',
            // Conditions de paiement du client (vides = celles de l'entreprise)
            'acompte_pct' => 'nullable|numeric|min:0|max:100', 'delai_paiement_jours' => 'nullable|integer|min:0|max:365',
        ]);
        $d['telephone'] = self::tel($d['telephone'] ?? null);
        $d['email'] = isset($d['email']) ? mb_strtolower($d['email']) : null;
        // Seules la direction et l'administration attribuent un prospect à un autre commercial
        if (! $r->user()->peut('valider')) {
            unset($d['commercial_id']);
        }

        return $d;
    }

    /**
     * Formulaire de nouvelle fiche.
     * GET /prospects/nouveau
     */
    public function create()
    {
        return view('prospects.form', ['t' => new Tiers(['type' => 'prospect']), 'doublons' => collect(), 'commerciaux' => User::where('actif', true)->orderBy('name')->get()]);
    }

    /**
     * Crée une fiche ; affiche d'abord les doublons possibles, sauf si l'utilisateur confirme.
     * POST /prospects
     */
    public function store(Request $r)
    {
        $d = self::donnees($r);
        $doublons = $this->doublons($d);
        if ($doublons->isNotEmpty() && ! $r->boolean('forcer')) {
            return response()->view('prospects.form', ['t' => new Tiers($d), 'doublons' => $doublons, 'commerciaux' => User::where('actif', true)->orderBy('name')->get()], 422);
        }
        if ($r->user()->perimetre('prospects') !== null && empty($d['commercial_id'])) {
            $d['commercial_id'] = $r->user()->id;
        }
        $t = Tiers::create($d);
        Erp::journal('Création de tiers', 'tiers', $t->id, $t->nom);

        return redirect("/prospects/{$t->id}")->with('ok', 'Fiche créée.');
    }

    /**
     * Fiche client ou prospect : échanges, relances, opportunités, documents.
     * GET /prospects/{tiers}
     */
    public function show(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->visiblePar($r->user()), 403);
        $tiers->load(['opportunites.commercial', 'interactions.user', 'relances.user', 'documents', 'commercial']);

        return view('prospects.show', ['t' => $tiers, 'modifiable' => $tiers->modifiablePar($r->user()), 'commerciaux' => User::where('actif', true)->orderBy('name')->get()]);
    }

    /**
     * Modifie une fiche.
     * POST /prospects/{tiers}
     */
    public function update(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $tiers->update(self::donnees($r));
        Erp::journal('Modification de tiers', 'tiers', $tiers->id, $tiers->nom);

        return back()->with('ok', 'Fiche mise à jour.');
    }

    /**
     * Ajoute un échange (appel, visite, e-mail…) à l'historique.
     * POST /prospects/{tiers}/interactions
     */
    public function interaction(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['type' => 'required|in:'.implode(',', Interaction::TYPES), 'date' => 'required|date', 'compte_rendu' => 'required|string|max:5000']);
        $tiers->interactions()->create($d + ['user_id' => $r->user()->id]);

        return back()->with('ok', 'Échange enregistré.');
    }

    /**
     * Planifie une prochaine action.
     * POST /prospects/{tiers}/relances
     */
    public function relance(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['libelle' => 'required|string|max:190', 'echeance' => 'required|date']);
        $tiers->relances()->create($d + ['user_id' => $tiers->commercial_id ?: $r->user()->id]);

        return back()->with('ok', 'Relance planifiée.');
    }

    /**
     * Marque une relance comme faite.
     * POST /relances/{relance}/fait
     */
    public function relanceFaite(Request $r, Relance $relance)
    {
        abort_unless($relance->tiers->modifiablePar($r->user()), 403);
        $relance->update(['fait' => true]);

        return back()->with('ok', 'Relance marquée comme faite.');
    }

    /**
     * Joint un document à la fiche.
     * POST /prospects/{tiers}/documents
     */
    public function document(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $r->validate(['fichier' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,csv,txt']);
        $f = $r->file('fichier');
        Document::create(['tiers_id' => $tiers->id, 'nom' => $f->getClientOriginalName(), 'fichier' => $f->store('documents'), 'user_id' => $r->user()->id]);

        return back()->with('ok', 'Document ajouté.');
    }

    /**
     * Rapports commerciaux : conversion, chiffre gagné, activité par commercial (limités à son périmètre).
     * GET /prospects/rapports
     */
    public function rapports(Request $r)
    {
        $du = $r->input('du', today()->startOfYear()->toDateString());
        $au = $r->input('au', today()->toDateString());
        $perimetre = $r->user()->perimetre('rapports_commerciaux');
        $opps = Opportunite::with(['commercial', 'tiers'])->when($perimetre !== null, fn ($q) => $q->whereIn('commercial_id', $perimetre))->whereDate('created_at', '>=', $du)->whereDate('created_at', '<=', $au)->get();
        $usd = fn ($c) => round($c->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise)), 2);
        $stat = fn ($groupes) => $groupes->map(function ($c, $cle) use ($usd) {
            $g = $c->where('etape', 'Gagné')->count();
            $p = $c->where('etape', 'Perdu')->count();

            return ['cle' => $cle ?: 'Non renseigné', 'nombre' => $c->count(), 'gagnees' => $g, 'perdues' => $p,
                'taux' => $g + $p ? round(100 * $g / ($g + $p)) : null, 'ca' => $usd($c->where('etape', 'Gagné'))];
        })->sortByDesc('ca')->values();

        return view('prospects.rapports', [
            'du' => $du, 'au' => $au, 'total' => $stat(collect(['Ensemble' => $opps]))->first(),
            'etapes' => collect(Opportunite::ETAPES)->map(fn ($e) => ['etape' => $e, 'nombre' => $opps->where('etape', $e)->count(), 'valeur' => $usd($opps->where('etape', $e))]),
            'previsionnel' => round($opps->filter->ouverte()->sum(fn ($o) => Erp::versUsd($o->montant, $o->devise) * $o->probabilite / 100), 2),
            'parCommercial' => $stat($opps->groupBy(fn ($o) => $o->commercial?->name)),
            'parOrigine' => $stat($opps->groupBy(fn ($o) => $o->tiers->origine)),
            'motifs' => $opps->where('etape', 'Perdu')->groupBy('motif_perte')->map->count()->sortDesc(),
        ]);
    }
}
