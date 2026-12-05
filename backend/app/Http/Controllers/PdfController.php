<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Avoir;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Projet;
use App\Support\Erp;
use App\Support\Notifier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Génération des PDF (devis, facture, reçu, rapport de projet) et envoi au client par e-mail. */
class PdfController extends Controller
{
    /** Génère le PDF d'un devis (aussi utilisé pour l'envoi par e-mail). */
    public static function devisPdf(Devis $d): string
    {
        return Pdf::loadView('pdf.devis', ['d' => $d->load(['lignes', 'tiers', 'opportunite'])])->setPaper('a4')->output();
    }

    /** Génère le PDF d'une facture (aussi utilisé pour l'envoi par e-mail). */
    public static function facturePdf(Facture $f): string
    {
        return Pdf::loadView('pdf.facture', ['f' => $f->load(['lignes', 'tiers', 'projet'])])->setPaper('a4')->output();
    }

    /** PDF d'un avoir (note de crédit), à remettre au client. */
    public static function avoirPdf(Avoir $a): string
    {
        return Pdf::loadView('pdf.avoir', ['a' => $a->load(['facture.tiers'])])->setPaper('a4')->output();
    }

    /**
     * PDF d'un avoir.
     * GET /avoirs/{avoir}/pdf
     */
    public function avoir(Avoir $avoir)
    {
        return self::telecharger(self::avoirPdf($avoir), "Avoir-{$avoir->numero}.pdf");
    }

    /** Réponse HTTP qui affiche un PDF dans le navigateur. */
    private static function telecharger(string $pdf, string $nom)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$nom.'"']);
    }

    /**
     * PDF d'un devis.
     * GET /devis/{devis}/pdf
     */
    public function devis(Request $r, Devis $devis)
    {
        abort_unless($devis->tiers->visiblePar($r->user()), 403);

        return self::telecharger(self::devisPdf($devis), "Devis-{$devis->numero}.pdf");
    }

    /**
     * PDF d'une facture.
     * GET /factures/{facture}/pdf
     */
    public function facture(Facture $facture)
    {
        return self::telecharger(self::facturePdf($facture), "Facture-{$facture->numero}.pdf");
    }

    /**
     * PDF du reçu d'un paiement (format A5).
     * GET /recus/{operation}/pdf
     */
    public function recu(Operation $operation)
    {
        abort_unless($operation->facture_id, 404);
        $operation->load(['facture.tiers', 'compte', 'user']);
        $pdf = Pdf::loadView('pdf.recu', ['op' => $operation, 'f' => $operation->facture])->setPaper('a5')->output();

        return self::telecharger($pdf, "Recu-{$operation->id}.pdf");
    }

    /**
     * Rapport d'avancement d'un projet en PDF ; les coûts internes seulement pour qui y a droit.
     * GET /projets/{projet}/rapport/pdf
     */
    public function rapport(Request $r, Projet $projet)
    {
        $projet->load(['tiers', 'chef', 'taches.phase', 'jalons', 'budgets', 'factures']);
        abort_unless($projet->visiblePar($r->user()), 403);
        $pdf = Pdf::loadView('pdf.rapport', ['p' => $projet, 'fin' => ProjetController::finances($projet), 'interne' => $r->user()->peut('finances_projets')])->setPaper('a4')->output();

        return self::telecharger($pdf, 'Rapport-'.Str::slug($projet->nom).'.pdf');
    }

    /** Envoie un PDF par e-mail au client avec un message, et trace l'envoi. */
    private function envoyer(Request $r, string $sujet, string $intro, string $pdf, string $nom, string $entite, int $id)
    {
        $d = $r->validate(['email' => 'required|email', 'message' => 'nullable|string|max:2000']);
        $texte = trim((string) ($d['message'] ?? '')) ?: $intro;
        $ok = Notifier::envoyer($d['email'], new MessageErp($sujet, $texte, [], null, null, $pdf, $nom));
        if (! $ok) {
            return back()->withErrors(['email' => "L'envoi a échoué. Vérifiez les réglages e-mail (Administration → Envoyer un e-mail de test)."]);
        }
        Erp::journal("Envoi par e-mail : {$sujet}", $entite, $id, $d['email']);

        return back()->with('ok', "Envoyé à {$d['email']} avec le PDF en pièce jointe.");
    }

    /**
     * Envoie le devis par e-mail.
     * POST /devis/{devis}/envoyer
     */
    public function envoyerDevis(Request $r, Devis $devis)
    {
        abort_unless($devis->tiers->modifiablePar($r->user()), 403);
        $retour = $this->envoyer($r, "Devis {$devis->numero}", "Bonjour, veuillez trouver ci-joint notre devis {$devis->numero} d'un montant de ".Erp::fmt($devis->total, $devis->devise).'. Nous restons à votre disposition pour toute question.',
            self::devisPdf($devis), "Devis-{$devis->numero}.pdf", 'devis', $devis->id);
        // Un devis envoyé fait avancer l'opportunité
        if (! session()->has('errors') && $devis->statut === 'Brouillon') {
            $devis->update(['statut' => 'Envoyé']);
            $o = $devis->opportunite;
            if ($o && in_array($o->etape, ['Nouveau', 'Contacté', 'Besoin qualifié'])) {
                $o->update(['etape' => 'Devis envoyé']);
            }
        }

        return $retour;
    }

    /**
     * Envoie la facture par e-mail.
     * POST /factures/{facture}/envoyer
     */
    public function envoyerFacture(Request $r, Facture $facture)
    {
        abort_if($facture->annulee, 422, 'Facture annulée.');

        return $this->envoyer($r, "Facture {$facture->numero}", "Bonjour, veuillez trouver ci-joint notre facture {$facture->numero} d'un montant de ".Erp::fmt($facture->total, $facture->devise).', payable avant le '.$facture->echeance->format('d/m/Y').'. Merci de votre confiance.',
            self::facturePdf($facture), "Facture-{$facture->numero}.pdf", 'facture', $facture->id);
    }
}
