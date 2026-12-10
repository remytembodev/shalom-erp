<?php

namespace App\Http\Controllers;

use App\Models\Compte;
use App\Models\Operation;
use App\Models\ReleveLigne;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Rapprochement bancaire : import du relevé, association automatique puis pointage manuel. */
class RapprochementController extends Controller
{
    /** Montant signé d'une opération : positif pour une entrée, négatif pour une sortie. */
    private function signe(Operation $o): float
    {
        return $o->sens === 'entree' ? $o->montant : -$o->montant;
    }

    /**
     * Rapprochement d'un compte bancaire ou mobile money : écritures non pointées (200 au plus) face aux lignes du relevé importé.
     * GET /tresorerie/rapprochement
     */
    public function index(Request $r)
    {
        $comptes = Compte::whereIn('type', ['banque', 'mobile_money'])->orderBy('nom')->get();
        $compte = $comptes->firstWhere('id', (int) $r->query('compte')) ?? $comptes->first();
        if (! $compte) {
            return view('tresorerie.rapprochement', ['comptes' => $comptes, 'compte' => null]);
        }
        $base = Operation::where('compte_id', $compte->id)->whereNull('rapproche_le');
        $nbOps = (clone $base)->count();
        $ops = $base->orderBy('date')->orderBy('id')->limit(200)->get();
        $lignes = ReleveLigne::where('compte_id', $compte->id)->whereNull('operation_id')->orderBy('date')->get();
        $pointe = round($compte->solde_initial + Operation::where('compte_id', $compte->id)->whereNotNull('rapproche_le')->get()->sum(fn ($o) => $this->signe($o)), 2);

        return view('tresorerie.rapprochement', ['comptes' => $comptes, 'compte' => $compte, 'ops' => $ops, 'nbOps' => $nbOps, 'lignes' => $lignes, 'solde' => $compte->solde(), 'pointe' => $pointe,
            'recents' => Operation::where('compte_id', $compte->id)->whereNotNull('rapproche_le')->orderByDesc('rapproche_le')->orderByDesc('id')->limit(15)->get()]);
    }

    /** CSV du relevé : date ; libellé ; montant (négatif pour un débit) — ou date ; libellé ; débit ; crédit. */
    public function importer(Request $r)
    {
        $d = $r->validate(['compte_id' => 'required|exists:comptes,id', 'fichier' => 'required|file|max:2048']);
        $txt = preg_replace('/^\x{FEFF}/u', '', file_get_contents($r->file('fichier')->getRealPath()));
        if (! mb_check_encoding($txt, 'UTF-8')) {
            $txt = mb_convert_encoding($txt, 'UTF-8', 'Windows-1252');
        }
        $lignes = preg_split('/\r\n|\r|\n/', trim($txt));
        $sep = substr_count($lignes[0] ?? '', ';') >= substr_count($lignes[0] ?? '', ',') ? ';' : ',';
        $ajoutees = $ignorees = 0;
        foreach ($lignes as $l) {
            $c = array_map('trim', str_getcsv($l, $sep));
            $date = $this->date($c[0] ?? '');
            if (! $date) {
                $ignorees += trim($l) === '' ? 0 : 1; // en-tête ou ligne illisible

                continue;
            }
            // Relevé bancaire : point décimal fréquent (« 1.500 » = 1,5) ; une ligne illisible est ignorée, pas tout le fichier
            try {
                $montant = count($c) >= 4 && (($c[2] ?? '') !== '' || ($c[3] ?? '') !== '')
                    ? Erp::nombre($c[3] ?? 0, 'fichier', false) - abs(Erp::nombre($c[2] ?? 0, 'fichier', false)) : Erp::nombre($c[2] ?? 0, 'fichier', false);
            } catch (ValidationException) {
                $ignorees++;

                continue;
            }
            if (abs($montant) < 0.005) {
                $ignorees++;

                continue;
            }
            $deja = ReleveLigne::where('compte_id', $d['compte_id'])->whereDate('date', $date)->where('libelle', mb_substr($c[1] ?? '', 0, 250))->where('montant', round($montant, 2))->exists();
            if ($deja) {
                $ignorees++;

                continue;
            }
            ReleveLigne::create(['compte_id' => $d['compte_id'], 'date' => $date, 'libelle' => mb_substr($c[1] ?? '', 0, 250), 'montant' => round($montant, 2)]);
            $ajoutees++;
        }
        $associees = $this->associerAuto((int) $d['compte_id']);
        Erp::journal('Import de relevé bancaire', 'compte', (int) $d['compte_id'], "{$ajoutees} lignes, {$associees} rapprochées automatiquement");

        return redirect('/tresorerie/rapprochement?compte='.$d['compte_id'])->with('ok', pluriel($ajoutees, 'ligne(s) importée(s)').', '.pluriel($ignorees, 'ignorée(s)').', '.pluriel($associees, 'rapprochée(s) automatiquement.'));
    }

    /** Lit une date de relevé dans les formats courants (jj/mm/aaaa, aaaa-mm-jj…). */
    private function date(string $s): ?string
    {
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y', 'd.m.Y', 'd/m/y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $s);
                if ($d && $d->format($format) === $s) {
                    return $d->toDateString();
                }
            } catch (\Throwable) {
                // Ce format ne correspond pas : on essaie le suivant
            }
        }

        return null;
    }

    /** Associe chaque ligne du relevé à l'écriture non pointée de même montant la plus proche en date (± 5 jours), si elle est unique. */
    private function associerAuto(int $compteId): int
    {
        $n = 0;
        $ops = Operation::where('compte_id', $compteId)->whereNull('rapproche_le')->get();
        foreach (ReleveLigne::where('compte_id', $compteId)->whereNull('operation_id')->orderBy('date')->get() as $ligne) {
            $candidats = $ops->filter(fn ($o) => abs($this->signe($o) - $ligne->montant) < 0.005 && abs($o->date->diffInDays($ligne->date)) <= 5)
                ->sortBy(fn ($o) => abs($o->date->diffInDays($ligne->date)));
            $o = $candidats->first();
            if (! $o) {
                continue;
            }
            $ecart = abs($o->date->diffInDays($ligne->date));
            if ($candidats->filter(fn ($x) => abs($x->date->diffInDays($ligne->date)) === $ecart)->count() > 1) {
                continue; // ambigu : laissé au pointage manuel
            }
            $o->update(['rapproche_le' => $ligne->date]);
            $ligne->update(['operation_id' => $o->id]);
            $ops = $ops->reject(fn ($x) => $x->id === $o->id);
            $n++;
        }

        return $n;
    }

    /**
     * Pointe une opération, avec ou sans ligne de relevé correspondante.
     * POST /tresorerie/rapprochement/pointer
     */
    public function pointer(Request $r)
    {
        $d = $r->validate(['operation_id' => 'required|exists:operations,id', 'ligne_id' => 'nullable|exists:releve_lignes,id']);
        $o = Operation::find($d['operation_id']);
        $ligne = ! empty($d['ligne_id']) ? ReleveLigne::find($d['ligne_id']) : null;
        if ($ligne) {
            if ($ligne->compte_id !== $o->compte_id || abs($this->signe($o) - $ligne->montant) > 0.005) {
                return back()->withErrors(['ligne_id' => 'Le montant de la ligne du relevé ne correspond pas à celui de l\'écriture.']);
            }
            $ligne->update(['operation_id' => $o->id]);
        }
        $o->update(['rapproche_le' => $ligne?->date ?? today()]);

        return back()->with('ok', 'Écriture pointée.');
    }

    /**
     * Annule le pointage d'une opération.
     * POST /tresorerie/rapprochement/depointer/{operation}
     */
    public function depointer(Operation $operation)
    {
        ReleveLigne::where('operation_id', $operation->id)->update(['operation_id' => null]);
        $operation->update(['rapproche_le' => null]);

        return back()->with('ok', 'Pointage retiré.');
    }

    /**
     * Retire une ligne de relevé importée par erreur (si elle n'est pas encore rapprochée).
     * POST /tresorerie/rapprochement/lignes/{ligne}/retirer
     */
    public function supprimerLigne(ReleveLigne $ligne)
    {
        abort_if($ligne->operation_id, 422, 'Cette ligne est déjà rapprochée.');
        $ligne->delete();

        return back()->with('ok', 'Ligne du relevé retirée.');
    }
}
