<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Courrier;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Registre du courrier entrant et sortant. */
class CourrierController extends Controller
{
    private function filtre(Request $r)
    {
        $u = $r->user();

        return Courrier::visibles($u)->with(['tiers', 'responsable'])
            ->when($r->query('vue') === 'entrants', fn ($q) => $q->where('sens', 'entrant'))
            ->when($r->query('vue') === 'sortants', fn ($q) => $q->where('sens', 'sortant'))
            ->when($r->query('vue') === 'a_traiter', fn ($q) => $q->where(fn ($w) => $w->where(fn ($e) => $e->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours']))
                ->orWhere(fn ($s) => $s->where('sens', 'sortant')->where('statut', 'À envoyer'))))
            ->when($r->query('vue') === 'mes', fn ($q) => $q->where('affecte_a', $u->id))
            ->when($r->filled('q'), function ($q) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('objet', 'like', $c)->orWhere('numero', 'like', $c)->orWhere('reference_externe', 'like', $c)
                    ->orWhere('correspondant', 'like', $c)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $c)));
            })
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->when($r->filled('responsable'), fn ($q) => $q->where('affecte_a', $r->responsable))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date', '>=', $r->du))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date', '<=', $r->au))
            ->orderByDesc('date')->orderByDesc('id');
    }

    private function listes(): array
    {
        return [
            'utilisateurs' => User::where('actif', true)->orderBy('name')->get(['id', 'name', 'role']),
            'tiersListe' => Tiers::orderBy('nom')->get(['id', 'nom', 'type']),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom']),
        ];
    }

    public function index(Request $r)
    {
        if ($r->query('format') === 'csv') {
            return $this->export($r);
        }
        $u = $r->user();
        $base = Courrier::visibles($u);

        return view('courriers.index', $this->listes() + [
            'courriers' => $this->filtre($r)->paginate(30)->withQueryString(),
            'compteurs' => [
                'tous' => (clone $base)->count(),
                'entrants' => (clone $base)->where('sens', 'entrant')->count(),
                'sortants' => (clone $base)->where('sens', 'sortant')->count(),
                'a_traiter' => (clone $base)->where(fn ($w) => $w->where(fn ($e) => $e->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours']))
                    ->orWhere(fn ($s) => $s->where('sens', 'sortant')->where('statut', 'À envoyer')))->count(),
                'mes' => (clone $base)->where('affecte_a', $u->id)->whereIn('statut', ['À traiter', 'En cours', 'À envoyer'])->count(),
            ],
        ]);
    }

    private function regles(Request $r): array
    {
        $sens = $r->input('sens');

        return [
            'sens' => 'required|in:entrant,sortant',
            'date' => 'required|date|before_or_equal:'.today()->addDay()->toDateString(),
            'date_document' => 'nullable|date',
            'reference_externe' => 'nullable|string|max:120',
            'tiers_id' => 'nullable|exists:tiers,id',
            'correspondant' => 'nullable|required_without:tiers_id|string|max:190',
            'objet' => 'required|string|max:255',
            'type' => ['required', Rule::in(Courrier::TYPES)],
            'mode' => ['nullable', Rule::in(Courrier::MODES)],
            'priorite' => ['nullable', Rule::in(Courrier::PRIORITES)],
            'confidentiel' => 'nullable|boolean',
            'statut' => ['nullable', Rule::in(Courrier::STATUTS[$sens] ?? [])],
            'affecte_a' => 'nullable|exists:users,id',
            'instruction' => 'nullable|string|max:2000',
            'echeance' => 'nullable|date',
            'projet_id' => 'nullable|exists:projets,id',
            'reponse_a' => 'nullable|exists:courriers,id',
            'notes' => 'nullable|string|max:3000',
            'fichier' => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx',
        ];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->regles($r), [
            'correspondant.required_without' => "Indiquez l'expéditeur ou le destinataire : une fiche existante ou un nom.",
        ], ['correspondant' => 'correspondant']);
        $u = $r->user();
        $origine = isset($d['reponse_a']) ? Courrier::find($d['reponse_a']) : null;
        abort_if($origine && ! $origine->visiblePar($u), 403);

        $fichier = $r->file('fichier');
        unset($d['fichier']);
        $d['confidentiel'] = $r->boolean('confidentiel');
        $d['priorite'] ??= 'Normale';
        $d['statut'] ??= $d['sens'] === 'entrant' ? 'À traiter' : 'Envoyé';
        $d['user_id'] = $u->id;
        if ($fichier) {
            $d['fichier'] = $fichier->store('courriers');
            $d['fichier_nom'] = $fichier->getClientOriginalName();
        }

        $c = DB::transaction(function () use ($d, $origine) {
            $c = Courrier::create($d + ['numero' => Courrier::prochainNumero($d['sens'], (int) substr($d['date'], 0, 4))]);
            // Une réponse envoyée clôt le traitement du courrier reçu
            if ($origine && $c->sens === 'sortant' && in_array($origine->statut, ['À traiter', 'En cours'], true)) {
                $origine->update(['statut' => 'Traité', 'traite_le' => today()]);
            }

            return $c;
        });
        Erp::journal('Enregistrement de courrier', 'courrier', $c->id, $c->numero.' · '.$c->objet);
        $this->prevenir($c, $u);

        return redirect("/courriers/{$c->id}")->with('ok', "Courrier {$c->numero} enregistré.");
    }

    public function show(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->visiblePar($r->user()), 403);
        $courrier->load(['tiers', 'responsable', 'auteur', 'projet', 'origine', 'reponses']);

        return view('courriers.show', $this->listes() + ['c' => $courrier]);
    }

    public function update(Request $r, Courrier $courrier)
    {
        $u = $r->user();
        abort_unless($courrier->traitablePar($u), 403);
        $ecrire = $u->peut('courrier', 'w');
        $d = $r->validate([
            'statut' => ['required', Rule::in(Courrier::STATUTS[$courrier->sens])],
            'notes' => 'nullable|string|max:3000',
        ] + ($ecrire ? [
            'affecte_a' => 'nullable|exists:users,id', 'instruction' => 'nullable|string|max:2000', 'echeance' => 'nullable|date',
            'priorite' => ['required', Rule::in(Courrier::PRIORITES)], 'confidentiel' => 'nullable|boolean',
        ] : []));
        if ($ecrire) {
            $d['confidentiel'] = $r->boolean('confidentiel');
        }
        if (in_array($d['statut'], ['Traité', 'Envoyé', 'Classé'], true) && ! $courrier->traite_le) {
            $d['traite_le'] = today();
        }
        $ancien = $courrier->affecte_a;
        $courrier->update($d);
        Erp::journal('Suivi de courrier', 'courrier', $courrier->id, $courrier->numero.' · '.$courrier->statut);
        if ($courrier->affecte_a && $courrier->affecte_a !== $ancien) {
            $this->prevenir($courrier, $u);
        }

        return back()->with('ok', 'Courrier mis à jour.');
    }

    public function fichier(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->fichier && $courrier->visiblePar($r->user()), 404);

        return Storage::response($courrier->fichier, $courrier->fichier_nom ?? basename($courrier->fichier));
    }

    public function joindre(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->traitablePar($r->user()), 403);
        $r->validate(['fichier' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx']);
        $f = $r->file('fichier');
        $courrier->update(['fichier' => $f->store('courriers'), 'fichier_nom' => $f->getClientOriginalName()]);
        Erp::journal('Pièce jointe de courrier', 'courrier', $courrier->id, $courrier->numero);

        return back()->with('ok', 'Copie du courrier jointe.');
    }

    private function export(Request $r)
    {
        $lignes = $this->filtre($r)->get();

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, ['Numéro', 'Sens', 'Date', 'Correspondant', 'Objet', 'Type', 'Référence', 'Priorité', 'Statut', 'Responsable', 'Échéance', 'Traité le'], ';');
            foreach ($lignes as $c) {
                fputcsv($f, [$c->numero, $c->sens === 'entrant' ? 'Entrant' : 'Sortant', $c->date->format('d/m/Y'), $c->nomCorrespondant(), $c->objet, $c->type,
                    $c->reference_externe, $c->priorite, $c->statut, $c->responsable?->name, $c->echeance?->format('d/m/Y'), $c->traite_le?->format('d/m/Y')], ';');
            }
            fclose($f);
        }, 'registre-courrier.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Prévient la personne chargée du courrier (e-mail ou WhatsApp, selon ses préférences). */
    private function prevenir(Courrier $c, User $auteur): void
    {
        if (! $c->affecte_a || $c->affecte_a === $auteur->id || $c->sens !== 'entrant') {
            return;
        }
        $resp = User::find($c->affecte_a);
        if (! $resp) {
            return;
        }
        $lignes = $c->confidentiel ? ['Courrier confidentiel : son contenu est visible uniquement dans l\'ERP.'] : array_filter([
            'De : '.$c->nomCorrespondant(), 'Objet : '.$c->objet, 'Priorité : '.$c->priorite,
            $c->echeance ? 'Réponse attendue avant le '.jour($c->echeance) : null,
            $c->instruction ? 'Consigne : '.$c->instruction : null,
        ]);
        Notifier::utilisateur($resp, new MessageErp(
            "Courrier à traiter : {$c->numero}", "{$auteur->name} vous a confié le courrier {$c->numero}.",
            ['Courrier' => array_values($lignes)], Notifier::url("/courriers/{$c->id}"), 'Ouvrir le courrier'));
    }
}
