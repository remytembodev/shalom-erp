<?php

namespace App\Http\Controllers;

use App\Models\ActualitePhoto;
use App\Models\CompteClient;
use App\Models\Devis;
use App\Models\Document;
use App\Models\Facture;
use App\Models\Message;
use App\Models\Projet;
use App\Support\Connexion;
use App\Support\Erp;
use App\Support\EspaceClient;
use App\Support\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Espace client (web) : connexion, invitation, projets du client avec leurs étapes, actualités, documents,
 * factures et échanges avec l'équipe. Session distincte de celle du personnel (garde « client »).
 */
class EspaceClientController extends Controller
{
    // --- Connexion ---

    /** GET /espace-client/connexion */
    public function formulaire()
    {
        if (Auth::guard('client')->check()) {
            return redirect('/espace-client');
        }

        return view('espace-client.connexion');
    }

    /** POST /espace-client/connexion */
    public function connecter(Request $r)
    {
        [$c, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'), clients: true);
        if (! $c instanceof CompteClient) {
            // Un compte du personnel n'ouvre pas l'espace client : il se connecte sur la page du personnel (double authentification)
            return back()->withErrors(['email' => $c ? 'Ce compte est un compte du personnel : connectez-vous sur la page de connexion de l\'équipe.' : $erreur])->onlyInput('email');
        }
        Auth::guard('client')->login($c, $r->boolean('souvenir'));
        $r->session()->regenerate();
        Erp::journal('Connexion (espace client)', 'compte_client', $c->id);

        return redirect()->intended('/espace-client');
    }

    /** POST /espace-client/deconnexion */
    public function deconnecter(Request $r)
    {
        Auth::guard('client')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/espace-client/connexion');
    }

    /** GET /espace-client/invitation/{jeton} : choisir son mot de passe (invitation ou oubli). */
    public function invitation(string $jeton)
    {
        $c = EspaceClient::parJeton($jeton);

        return view('espace-client.mot-de-passe', ['c' => $c, 'jeton' => $jeton]);
    }

    /** POST /espace-client/invitation/{jeton} */
    public function activer(Request $r, string $jeton)
    {
        $c = EspaceClient::parJeton($jeton);
        abort_unless($c, 410, 'Ce lien n\'est plus valable.');
        $r->validate(['password' => EspaceClient::regleMotDePasse(), 'accepte' => $c->active_le ? 'nullable' : 'accepted'],
            ['password.min' => 'Le mot de passe doit faire au moins 8 caractères.', 'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.', 'accepte.accepted' => 'Acceptez la politique de confidentialité pour activer votre compte.']);
        EspaceClient::definirMotDePasse($c, $r->input('password'));
        Auth::guard('client')->login($c);
        $r->session()->regenerate();

        return redirect('/espace-client')->with('ok', 'Votre espace client est prêt.');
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

    // --- Projets ---

    /** GET /espace-client : les projets du client (directement le projet s'il n'y en a qu'un). */
    public function accueil(Request $r)
    {
        $c = $r->user();
        $projets = $c->projets()->with(['phases', 'taches'])->orderByRaw("CASE WHEN statut = 'Terminé' THEN 1 ELSE 0 END")->orderByDesc('id')->get();
        if ($projets->count() === 1 && ! $r->has('tous')) {
            return redirect('/espace-client/projets/'.$projets->first()->id);
        }

        return view('espace-client.accueil', ['c' => $c, 'projets' => $projets->map(fn ($p) => EspaceClient::resume($p)), 'nonLus' => EspaceClient::nonLus($c)]);
    }

    /** GET /espace-client/projets/{projet}/{onglet?} : avancement, actualités, documents ou échanges. */
    public function projet(Request $r, Projet $projet, string $onglet = 'avancement')
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        abort_unless(in_array($onglet, ['avancement', 'actualites', 'documents', 'echanges'], true), 404);
        $projet->load(['phases', 'taches', 'jalons', 'chef:id,name']);
        $etapes = EspaceClient::etapes($projet);
        $donnees = ['c' => $c, 'p' => $projet, 'onglet' => $onglet, 'etapes' => $etapes, 'actuelle' => EspaceClient::etapeActuelle($etapes),
            'nonLus' => EspaceClient::nonLus($c)[$projet->id] ?? 0, 'autres' => $c->projets()->count() > 1];
        if ($onglet === 'avancement') {
            $donnees['actualites'] = $projet->actualites()->with('photos')->limit(2)->get();
        } elseif ($onglet === 'actualites') {
            $donnees['actualites'] = $projet->actualites()->with(['photos', 'user:id,name'])->paginate(15);
        } elseif ($onglet === 'documents') {
            $donnees['documents'] = Document::where('projet_id', $projet->id)->where('visible_client', true)->latest('id')->get();
            $donnees['finances'] = EspaceClient::finances($projet);
        } else {
            $conv = EspaceClient::conversation($projet);
            $donnees['messages'] = EspaceClient::messages($conv);
            EspaceClient::marquerLu($c, $conv);
            $donnees['nonLus'] = 0;
        }

        return view('espace-client.projet', $donnees);
    }

    /** POST /espace-client/projets/{projet}/echanges : message à l'équipe (texte, photo ou document). */
    public function ecrire(Request $r, Projet $projet)
    {
        $c = $r->user();
        abort_unless($c->voitProjet($projet), 404);
        $r->validate(['texte' => 'nullable|string|max:5000', 'fichier' => 'nullable|file|'.Messagerie::FICHIERS], Messagerie::messagesErreur());
        EspaceClient::ecrire($c, $projet, (string) $r->input('texte'), $r->file('fichier'));

        return redirect("/espace-client/projets/{$projet->id}/echanges#bas")->with('ok', 'Message envoyé à l\'équipe.');
    }

    // --- Fichiers (toujours après contrôle du projet) ---

    /** GET /espace-client/photos/{photo} */
    public function photo(Request $r, ActualitePhoto $photo)
    {
        abort_unless($r->user()->voitProjet($photo->actualite->projet), 404);

        return self::servir($photo->fichier, $photo->nom, false);
    }

    /** GET /espace-client/documents/{document} */
    public function document(Request $r, Document $document)
    {
        abort_unless(self::documentVisible($r->user(), $document), 404);

        return self::servir($document->fichier, $document->nom, ! $r->boolean('voir'));
    }

    /** GET /espace-client/factures/{facture}/pdf */
    public function facture(Request $r, Facture $facture)
    {
        abort_unless(self::factureVisible($r->user(), $facture), 404);

        return self::pdf(PdfController::facturePdf($facture), "Facture-{$facture->numero}.pdf");
    }

    /** GET /espace-client/devis/{devis}/pdf */
    public function devis(Request $r, Devis $devis)
    {
        abort_unless(self::devisVisible($r->user(), $devis), 404);

        return self::pdf(PdfController::devisPdf($devis), "Devis-{$devis->numero}.pdf");
    }

    /** GET /espace-client/messages/{message}/fichier */
    public function fichierMessage(Request $r, Message $message)
    {
        abort_unless(self::messageVisible($r->user(), $message), 404);

        return Messagerie::servirFichier($message, ! $r->boolean('voir'));
    }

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

    public static function documentVisible(CompteClient $c, Document $d): bool
    {
        return $d->visible_client && $d->projet_id && ($p = Projet::find($d->projet_id)) && $c->voitProjet($p);
    }

    public static function factureVisible(CompteClient $c, Facture $f): bool
    {
        return ! $f->annulee && $f->projet_id && ($p = Projet::find($f->projet_id)) && $c->voitProjet($p);
    }

    public static function devisVisible(CompteClient $c, Devis $d): bool
    {
        return in_array($d->statut, ['Envoyé', 'Accepté'], true) && $c->projets()->where('devis_id', $d->id)->exists();
    }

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

    // --- Mon compte ---

    /** GET /espace-client/compte */
    public function compte(Request $r)
    {
        return view('espace-client.compte', ['c' => $r->user()->load('tiers')]);
    }

    /** POST /espace-client/compte/mot-de-passe */
    public function motDePasse(Request $r)
    {
        $c = $r->user();
        $r->validate(['actuel' => 'required|string', 'password' => EspaceClient::regleMotDePasse()],
            ['password.min' => 'Le mot de passe doit faire au moins 8 caractères.', 'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.']);
        if (! Hash::check($r->input('actuel'), $c->password)) {
            return back()->withErrors(['actuel' => 'Mot de passe actuel incorrect.']);
        }
        EspaceClient::definirMotDePasse($c, $r->input('password'));

        return back()->with('ok', 'Mot de passe changé. Reconnectez-vous sur vos téléphones.');
    }

    /** POST /espace-client/compte/notifications */
    public function notifications(Request $r)
    {
        $r->user()->forceFill(['notifications_email' => $r->boolean('notifications_email'), 'notifications_push' => $r->boolean('notifications_push')])->save();

        return back()->with('ok', 'Préférences enregistrées.');
    }
}
