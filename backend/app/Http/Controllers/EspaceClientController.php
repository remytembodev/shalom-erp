<?php

namespace App\Http\Controllers;

use App\Models\ActualitePhoto;
use App\Models\CompteClient;
use App\Models\Devis;
use App\Models\Document;
use App\Models\Facture;
use App\Models\Message;
use App\Models\Projet;
use App\Support\Erp;
use App\Support\EspaceClient;
use App\Support\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Pages web de l'espace client. Le client suit ses projets dans l'application mobile uniquement :
 * le web ne sert qu'à activer le compte, choisir un nouveau mot de passe et ouvrir les fichiers
 * demandés depuis l'application (liens signés).
 */
class EspaceClientController extends Controller
{
    /** GET /espace-client : invite à ouvrir (ou installer) l'application. */
    public function application()
    {
        return view('espace-client.application', ['lien' => Erp::param('lien_application')]);
    }

    /** GET /espace-client/invitation/{jeton} : choisir son mot de passe (invitation ou oubli). */
    public function invitation(string $jeton)
    {
        ['etat' => $etat, 'compte' => $c] = EspaceClient::etatJeton($jeton);

        return view('espace-client.mot-de-passe', ['c' => $etat === 'valide' ? $c : null, 'etat' => $etat, 'jeton' => $jeton,
            'ouvrir' => EspaceClient::lienApplication($jeton), 'lien' => Erp::param('lien_application')]);
    }

    /** POST /espace-client/invitation/{jeton}/renvoyer : lien expiré, un nouveau part à l'adresse du compte. */
    public function renvoyer(string $jeton)
    {
        EspaceClient::renouvelerLien($jeton);

        return redirect('/espace-client')->with('ok', 'Si ce lien correspond à un espace client, un nouveau lien vient de partir à l\'adresse e-mail du compte. Ouvrez-le sur votre téléphone.');
    }

    /** POST /espace-client/invitation/{jeton} */
    public function activer(Request $r, string $jeton)
    {
        $c = EspaceClient::parJeton($jeton);
        abort_unless($c, 410, 'Ce lien n\'est plus valable.');
        $r->validate(['password' => EspaceClient::regleMotDePasse(), 'accepte' => $c->active_le ? 'nullable' : 'accepted'],
            ['password.min' => 'Le mot de passe doit faire au moins 8 caractères.', 'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.', 'accepte.accepted' => 'Acceptez la politique de confidentialité pour activer votre compte.']);
        $premiere = ! $c->active_le;
        EspaceClient::definirMotDePasse($c, $r->input('password'));

        return redirect('/espace-client')->with('ok', $premiere ? 'Votre compte est activé.' : 'Votre mot de passe est changé.');
    }

    /**
     * Android : autorise l'application à ouvrir elle-même les liens /espace-client/invitation (liens d'application vérifiés).
     * GET /.well-known/assetlinks.json — vide tant que l'empreinte du certificat n'est pas configurée.
     */
    public function assetlinks()
    {
        $c = config('services.application_mobile');
        abort_if(empty($c['android_sha256']), 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => ['namespace' => 'android_app', 'package_name' => $c['paquet'], 'sha256_cert_fingerprints' => $c['android_sha256']],
        ]]);
    }

    /** iOS : même rôle (liens universels). GET /.well-known/apple-app-site-association */
    public function associationApple()
    {
        $c = config('services.application_mobile');
        abort_if(empty($c['apple_team_id']), 404);

        return response()->json(['applinks' => ['details' => [[
            'appIDs' => [$c['apple_team_id'].'.'.$c['ios_bundle']],
            'components' => [['/' => '/espace-client/invitation/*']],
        ]]]]);
    }

    /** GET/POST /espace-client/mot-de-passe-oublie : même réponse, que l'adresse existe ou non. */
    public function oublie(Request $r)
    {
        if ($r->isMethod('post')) {
            $r->validate(['email' => 'required|email|max:190']);
            EspaceClient::motDePasseOublie($r->input('email'));

            return back()->with('ok', 'Si cette adresse correspond à un espace client, un lien pour choisir un nouveau mot de passe vient d\'y être envoyé.');
        }

        return view('espace-client.oublie');
    }

    // --- Fichiers ouverts depuis l'application (toujours après contrôle du projet) ---

    /**
     * Fichier ouvert depuis l'application : lien signé, limité dans le temps et lié au compte, revérifié à l'ouverture.
     * GET /espace-client/s/{type}/{id}/{compte}
     */
    public function fichierSigne(Request $r, string $type, int $id, CompteClient $compte)
    {
        abort_unless($compte->actif, 404);

        return match ($type) {
            'document' => self::documentVisible($compte, $d = Document::findOrFail($id)) ? self::servir($d->fichier, $d->nom, false) : abort(404),
            'facture' => self::factureVisible($compte, $f = Facture::findOrFail($id)) ? self::pdf(PdfController::facturePdf($f), "Facture-{$f->numero}.pdf") : abort(404),
            'devis' => self::devisVisible($compte, $dv = Devis::findOrFail($id)) ? self::pdf(PdfController::devisPdf($dv), "Devis-{$dv->numero}.pdf") : abort(404),
            'photo' => ($ph = ActualitePhoto::findOrFail($id)) && $compte->voitProjet($ph->actualite->projet) ? self::servir($ph->fichier, $ph->nom, false) : abort(404),
            'message' => self::messageVisible($compte, $m = Message::findOrFail($id)) ? Messagerie::servirFichier($m) : abort(404),
            default => abort(404),
        };
    }

    /** Document que l'équipe a partagé avec le client, sur un projet qu'il voit. */
    public static function documentVisible(CompteClient $c, Document $d): bool
    {
        return $d->visible_client && $d->projet_id && ($p = Projet::find($d->projet_id)) && $c->voitProjet($p);
    }

    /** Facture d'un projet que le client voit. */
    public static function factureVisible(CompteClient $c, Facture $f): bool
    {
        return ! $f->annulee && $f->projet_id && ($p = Projet::find($f->projet_id)) && $c->voitProjet($p);
    }

    /** Devis adressé à l'entreprise du client. */
    public static function devisVisible(CompteClient $c, Devis $d): bool
    {
        return in_array($d->statut, ['Envoyé', 'Accepté'], true) && $c->projets()->where('devis_id', $d->id)->exists();
    }

    /** Message du fil client d'un projet que le client voit (les messages supprimés exceptés). */
    public static function messageVisible(CompteClient $c, Message $m): bool
    {
        $conv = $m->conversation;

        return $conv?->estClient() && ! $m->supprime_le && ($p = Projet::find($conv->projet_id)) && $c->voitProjet($p);
    }

    private static function servir(string $chemin, ?string $nom, bool $telecharger)
    {
        abort_unless(Storage::exists($chemin), 404);

        return $telecharger ? Storage::download($chemin, $nom) : Storage::response($chemin, $nom, ['X-Content-Type-Options' => 'nosniff']);
    }

    private static function pdf(string $pdf, string $nom)
    {
        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$nom.'"']);
    }
}
