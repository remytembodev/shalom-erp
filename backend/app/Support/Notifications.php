<?php

namespace App\Support;

use App\Models\Demande;
use App\Models\Facture;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\User;

/**
 * Ce qui demande l'attention de l'utilisateur, affiché sous la cloche de la barre du haut.
 * Rien n'est stocké : la liste est recalculée à chaque page, à partir des données vivantes.
 */
class Notifications
{
    /** @return array<int, array{groupe:string, titre:string, sous:string, url:string, ton:string, icone:string}> */
    public static function pour(User $u): array
    {
        $liste = [];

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
            $retard = Facture::with('tiers')->where('annulee', false)->whereDate('echeance', '<', today())->orderBy('echeance')->limit(20)->get()
                ->filter->enRetard()->take(4);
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

        if ($u->peut('projets')) {
            $taches = Tache::with('projet')->where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')
                ->whereNotNull('echeance')->whereDate('echeance', '<', today())->orderBy('echeance')->limit(4)->get();
            foreach ($taches as $t) {
                $liste[] = [
                    'groupe' => 'Retards', 'ton' => 'danger', 'icone' => 'mallette', 'url' => '/taches/'.$t->id,
                    'titre' => 'Tâche « '.$t->titre.' » en retard',
                    'sous' => ($t->projet?->nom ? $t->projet->nom.' · ' : '').'prévue le '.jour($t->echeance),
                ];
            }
        }

        return $liste;
    }
}
