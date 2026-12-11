<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Avis;
use App\Models\Conversation;
use App\Models\Courrier;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Relance;
use App\Models\Reunion;
use App\Models\Tache;
use App\Models\User;

/**
 * Ce qui demande l'attention de l'utilisateur, affiché sous la cloche de la barre du haut.
 * Rien n'est stocké : la liste est recalculée à chaque page, à partir des données vivantes.
 */
class Notifications
{
    /**
     * Empreinte d'une notification, pour savoir si elle a déjà été vue. Elle change avec son contenu :
     * un nouveau message dans une conversation (« 3 messages non lus ») redevient une nouveauté.
     */
    public static function cle(array $n): string
    {
        return isset($n['avis']) ? 'a'.$n['avis'] : substr(md5($n['groupe'].'|'.$n['url'].'|'.$n['titre']), 0, 12);
    }

    /** Notifications pas encore vues (celles apparues depuis la dernière ouverture de la liste). */
    public static function nouvelles(User $u, ?array $liste = null): array
    {
        $vues = array_flip((array) ($u->notifications_vues ?? []));

        return array_values(array_filter($liste ?? self::pour($u), fn ($n) => ! isset($vues[self::cle($n)])));
    }

    /** La liste a été ouverte : tout ce qu'elle contient est vu, le compteur revient à 0. */
    public static function marquerVues(User $u): void
    {
        $u->forceFill(['notifications_vues' => array_map([self::class, 'cle'], self::pour($u))])->saveQuietly();
    }

    /** @return array<int, array{groupe:string, titre:string, sous:string, url:string, ton:string, icone:string}> */
    public static function pour(User $u): array
    {
        $liste = [];

        // Pour vous : ce qui vous a été confié ou vous concerne, jusqu'à ce que vous l'ouvriez
        foreach (Avis::where('user_id', $u->id)->whereNull('lu_le')->where('created_at', '>=', now()->subDays(Avis::CONSERVATION_JOURS))
            ->latest('id')->limit(8)->get() as $a) {
            $liste[] = [
                'groupe' => 'Pour vous', 'ton' => 'info', 'icone' => 'cloche', 'url' => '/avis/'.$a->id, 'lien' => $a->lien, 'avis' => $a->id,
                'titre' => $a->titre,
                'sous' => trim(($a->texte ? mb_strimwidth($a->texte, 0, 90, '…').' · ' : '').jour($a->created_at).' '.$a->created_at->format('H:i')),
            ];
        }

        // Messagerie : conversations avec des messages non lus
        $nonLus = Messagerie::nonLusParConversation($u);
        if ($nonLus) {
            foreach (Conversation::with('membres:id,name')->whereIn('id', array_keys($nonLus))->limit(4)->get() as $c) {
                $liste[] = [
                    'groupe' => 'Messages', 'ton' => 'info', 'icone' => 'message', 'url' => '/messagerie/'.$c->id,
                    'titre' => ($c->estAnnonces() ? 'Annonces' : $c->titrePour($u)).' : '.pluriel($nonLus[$c->id], 'message(s) non lu(s)'),
                    'sous' => $c->dernier_message_le ? jour($c->dernier_message_le).' '.$c->dernier_message_le->format('H:i') : '',
                ];
            }
        }

        // Réunions du jour et réunions ouvertes : un lien direct vers la salle
        $reunions = Reunion::pour($u)->whereNull('annulee_le')->whereNull('terminee_le')
            ->whereBetween('debut', [now()->subHours(Reunion::GRACE + 4), now()->endOfDay()])->orderBy('debut')->limit(6)->get()
            ->filter(fn (Reunion $r) => in_array($r->statut(), ['Ouverte', 'À venir'], true))->take(3);
        foreach ($reunions as $r) {
            $ouverte = $r->ouverte();
            $liste[] = [
                'groupe' => 'Réunions', 'ton' => $ouverte ? 'danger' : 'info', 'icone' => 'micro', 'url' => '/reunions/'.$r->id,
                'titre' => ($ouverte ? 'Réunion ouverte : ' : 'Réunion à '.$r->debut->format('H:i').' : ').$r->titre,
                'sous' => $ouverte ? 'La salle est ouverte · touchez pour rejoindre' : 'Aujourd\'hui · '.$r->debut->format('H:i').' – '.$r->fin()->format('H:i'),
            ];
        }

        if ($u->peut('valider')) {
            foreach (Demande::with('demandeur')->where('statut', 'En attente')->orderByDesc('id')->limit(5)->get() as $d) {
                $liste[] = [
                    'groupe' => 'À valider', 'ton' => 'alerte', 'icone' => 'billet', 'url' => '/demandes',
                    'titre' => ($d->demandeur?->name ?? 'Un collaborateur').' demande '.fmt($d->montant, $d->devise).' : '.$d->motif,
                    'sous' => $d->date ? jour($d->date) : '',
                ];
            }
        }

        if ($u->peut('tresorerie')) {
            $retard = Facture::with('tiers')->auStatut('En retard')->orderBy('echeance')->limit(4)->get();
            foreach ($retard as $f) {
                $liste[] = [
                    'groupe' => 'Retards', 'ton' => 'danger', 'icone' => 'facture', 'url' => '/factures/'.$f->id,
                    'titre' => 'Facture '.$f->numero.' en retard : '.fmt($f->reste(), $f->devise),
                    'sous' => ($f->tiers?->nom ? $f->tiers->nom.' · ' : '').'échue le '.jour($f->echeance),
                ];
            }
        }

        if ($u->peut('prospects')) {
            $relances = Relance::with('tiers')->where('fait', false)->whereDate('echeance', '<=', today())
                ->when(! $u->peut('valider'), fn ($q) => $q->where('user_id', $u->id))->orderBy('echeance')->limit(4)->get();
            foreach ($relances as $r) {
                $liste[] = [
                    'groupe' => 'Relances', 'ton' => $r->enRetard() ? 'danger' : 'alerte', 'icone' => 'horloge', 'url' => '/prospects/'.$r->tiers_id,
                    'titre' => $r->libelle.' · '.($r->tiers?->nom ?? ''),
                    'sous' => $r->enRetard() ? 'Prévue le '.jour($r->echeance) : "Aujourd'hui",
                ];
            }
        }

        // Son programme de prospection : actions prévues aujourd'hui et actions en retard
        if ($u->peut('prospects', 'w')) {
            $actions = Prospection::enRetard($u->id)->merge(Prospection::duJour($u->id, today()))->take(5);
            foreach ($actions as $a) {
                $liste[] = [
                    'groupe' => 'Prospection', 'ton' => $a->enRetard() ? 'danger' : 'alerte', 'icone' => 'calendrier', 'url' => '/prospection',
                    'titre' => $a->resume(),
                    'sous' => $a->enRetard() ? 'Prévue le '.jour($a->date).' · à reporter ou marquer faite' : "Aujourd'hui".($a->objectif ? ' · '.$a->objectif : ''),
                ];
            }
        }

        // Ses tâches en retard, qu'on ait ou non accès aux projets
        $taches = Tache::with('projet')->where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')
            ->whereNotNull('echeance')->whereDate('echeance', '<', today())->orderBy('echeance')->limit(4)->get();
        foreach ($taches as $t) {
            $liste[] = [
                'groupe' => 'Retards', 'ton' => 'danger', 'icone' => 'mallette', 'url' => '/taches/'.$t->id,
                'titre' => 'Tâche « '.$t->titre.' » en retard',
                'sous' => ($t->projet?->nom ? $t->projet->nom.' · ' : '').'prévue le '.jour($t->echeance),
            ];
        }

        if ($u->peut('courrier')) {
            $courriers = Courrier::with('tiers')->where('affecte_a', $u->id)->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours'])
                ->orderByRaw("case when priorite = 'Urgente' then 0 else 1 end")->orderByRaw('echeance is null')->orderBy('echeance')->limit(4)->get();
            foreach ($courriers as $c) {
                $liste[] = [
                    'groupe' => 'Courrier', 'ton' => $c->enRetard() || $c->priorite === 'Urgente' ? 'danger' : 'alerte', 'icone' => 'courriel', 'url' => '/courriers/'.$c->id,
                    'titre' => $c->numero.' · '.($c->confidentiel ? 'Courrier confidentiel' : $c->objet),
                    'sous' => $c->nomCorrespondant().($c->echeance ? ' · réponse avant le '.jour($c->echeance) : '').($c->priorite === 'Urgente' ? ' · urgent' : ''),
                ];
            }
        }

        // Accusés de réception non revenus 15 jours après l'envoi : relancer le destinataire
        if ($u->peut('courrier')) {
            foreach (Courrier::accusesARelancer($u)->with('tiers')->limit(4)->get() as $c) {
                $liste[] = [
                    'groupe' => 'Courrier', 'ton' => 'alerte', 'icone' => 'courriel', 'url' => '/courriers/'.$c->id,
                    'titre' => 'Accusé de réception non revenu : '.$c->numero,
                    'sous' => $c->nomCorrespondant().' · parti le '.jour($c->envoye_le ?? $c->date).' (il y a '.pluriel($c->joursDepuisEnvoi(), 'jour(s)').')',
                ];
            }
        }

        if ($u->peut('stock', 'w')) {
            $articles = Article::where('actif', true)->where('seuil', '>', 0)->whereColumn('quantite', '<=', 'seuil')->orderBy('quantite')->limit(4)->get();
            foreach ($articles as $a) {
                $liste[] = [
                    'groupe' => 'Stock', 'ton' => $a->enRupture() ? 'danger' : 'alerte', 'icone' => 'boite', 'url' => '/stock/'.$a->id,
                    'titre' => ($a->enRupture() ? 'Rupture : ' : 'Stock bas : ').$a->nom,
                    'sous' => 'Reste '.Stock::qte($a->quantite).' '.$a->unite.' · seuil '.Stock::qte($a->seuil),
                ];
            }
        }

        return $liste;
    }
}
