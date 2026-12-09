<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Sondage;
use App\Models\User;
use App\Support\Messagerie;
use Illuminate\Http\Request;

/** Messagerie interne : annonces de la direction, conversations privées et groupes d'équipe. */
class MessagerieController extends Controller
{
    /** GET /messagerie : ouvre le canal Annonces. */
    public function index(Request $r)
    {
        return $this->afficher($r, Messagerie::annonces($r->user()));
    }

    /** GET /messagerie/{conversation} */
    public function show(Request $r, Conversation $conversation)
    {
        abort_unless(Messagerie::peutVoir($r->user(), $conversation), 403);

        return $this->afficher($r, $conversation);
    }

    private function afficher(Request $r, Conversation $c)
    {
        $u = $r->user();
        $c->load('membres:id,name,role,actif');
        // Le fil : les 200 derniers messages ; pour les annonces, chaque annonce avec ses réponses
        $messages = Message::with(Messagerie::AVEC)->where('conversation_id', $c->id)
            ->when($c->estAnnonces(), fn ($q) => $q->whereNull('parent_id')->with(array_map(fn ($r) => 'reponses.'.$r, Messagerie::AVEC)))
            ->orderByDesc('id')->limit(200)->get()->reverse()->values();
        $dernierLu = (int) ($c->membres->firstWhere('id', $u->id)?->pivot->dernier_lu_id ?? 0);
        Messagerie::marquerLu($u, $c);

        return view('messagerie.index', [
            'conversation' => $c, 'messages' => $messages, 'dernierLu' => $dernierLu,
            'conversations' => Messagerie::conversations($u),
            'collegues' => Messagerie::collegues($u),
            'direction' => Messagerie::estDirection($u),
            'dernierId' => (int) Message::where('conversation_id', $c->id)->max('id'),
            'version' => Messagerie::version($c),
            'lecteurs' => Messagerie::lecteurs($c),
            'reactionsPossibles' => Messagerie::REACTIONS,
        ]);
    }

    /** POST /messagerie/{conversation}/messages */
    public function envoyer(Request $r, Conversation $conversation)
    {
        $d = $r->validate(Messagerie::regles(), Messagerie::messagesErreur());
        $m = Messagerie::envoyer($r->user(), $conversation, $d, $r->file('fichier'), $r->file('vocal'));

        return redirect('/messagerie/'.$conversation->id.'#m-'.($m->parent_id ?? $m->id));
    }

    /** POST /messagerie/prive : ouvre (ou crée) la conversation privée avec un collègue. */
    public function prive(Request $r)
    {
        $d = $r->validate(['user_id' => 'required|integer|exists:users,id']);

        return redirect('/messagerie/'.Messagerie::prive($r->user(), User::findOrFail($d['user_id']))->id);
    }

    /** POST /messagerie/groupes (direction) */
    public function creerGroupe(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:120', 'membres' => 'required|array|min:1', 'membres.*' => 'integer'],
            ['membres.required' => 'Choisissez au moins une personne.']);
        $c = Messagerie::creerGroupe($r->user(), $d['nom'], $d['membres']);

        return redirect('/messagerie/'.$c->id)->with('ok', 'Groupe « '.$c->nom.' » créé.');
    }

    /** POST /messagerie/groupes/{conversation} (direction) */
    public function modifierGroupe(Request $r, Conversation $conversation)
    {
        $d = $r->validate(['nom' => 'required|string|max:120', 'membres' => 'required|array|min:1', 'membres.*' => 'integer']);
        Messagerie::modifierGroupe($r->user(), $conversation, $d['nom'], $d['membres']);

        return back()->with('ok', 'Groupe mis à jour.');
    }

    /** POST /messagerie/messages/{message}/supprimer */
    public function supprimer(Request $r, Message $message)
    {
        Messagerie::supprimer($r->user(), $message);

        return back()->with('ok', 'Message supprimé.');
    }

    /** GET /messagerie/messages/{message}/fichier (?voir=1 pour l'afficher) : seulement pour qui voit la conversation. */
    public function fichier(Request $r, Message $message)
    {
        abort_unless($message->fichier && Messagerie::peutVoir($r->user(), $message->conversation), 404);

        return Messagerie::servirFichier($message, ! $r->boolean('voir'));
    }

    /** POST /messagerie/sondages/{sondage}/voter (options[]) */
    public function voter(Request $r, Sondage $sondage)
    {
        $d = $r->validate(['options' => 'nullable|array', 'options.*' => 'integer']);
        Messagerie::voter($r->user(), $sondage, $d['options'] ?? []);

        return redirect('/messagerie/'.$sondage->message->conversation_id.'#m-'.($sondage->message->parent_id ?? $sondage->message_id));
    }

    /** POST /messagerie/sondages/{sondage}/clore (rouvrir=1 pour rouvrir) */
    public function clore(Request $r, Sondage $sondage)
    {
        Messagerie::clore($r->user(), $sondage, ! $r->boolean('rouvrir'));

        return redirect('/messagerie/'.$sondage->message->conversation_id.'#m-'.$sondage->message_id);
    }

    /** POST /messagerie/messages/{message}/reagir (emoji) */
    public function reagir(Request $r, Message $message)
    {
        Messagerie::reagir($r->user(), $message, (string) $r->input('emoji'));

        return redirect('/messagerie/'.$message->conversation_id.'#m-'.$message->id);
    }

    /** GET /messagerie/fiches?q= : fiches à joindre (JSON). */
    public function fiches(Request $r)
    {
        return response()->json(Messagerie::fiches($r->user(), trim((string) $r->query('q'))));
    }

    /** GET /messagerie/{conversation}/etat : dernier message, pour rafraîchir la page quand un collègue écrit. */
    public function etat(Request $r, Conversation $conversation)
    {
        abort_unless(Messagerie::peutVoir($r->user(), $conversation), 403);

        return response()->json([
            'dernier' => (int) Message::where('conversation_id', $conversation->id)->max('id'),
            'version' => Messagerie::version($conversation),
            'non_lus' => Messagerie::nonLus($r->user()),
        ]);
    }
}
