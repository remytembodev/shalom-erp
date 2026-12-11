<?php

namespace App\Support;

use App\Models\Courrier;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Interaction;
use App\Models\Journal;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Historique complet d'un prospect ou d'un client, du plus récent au plus ancien :
 * échanges notés (appels, visites…), courriers reçus et envoyés, devis, factures, et envois par e-mail depuis l'ERP.
 * Partagé par la fiche web et l'application mobile. Chacun ne voit que ce que ses droits lui ouvrent :
 * les courriers selon les règles du registre (le confidentiel reste réservé), les factures avec le droit Trésorerie.
 */
class Historique
{
    /** Familles d'événements, pour les filtres de la fiche : clé => libellé. */
    public const GENRES = ['echange' => 'Échanges', 'courrier' => 'Courriers', 'document' => 'Documents'];

    /**
     * Événements de la fiche, chacun sous la forme :
     * genre, date (Carbon), icone, titre, texte, detail, lien (ou null), badge (ou null), ton du badge, interaction (échange modifiable).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function pour(Tiers $t, User $u): Collection
    {
        $tiersVisible = $t->visiblePar($u);
        $evenements = collect();

        if ($tiersVisible) {
            foreach ($t->relationLoaded('interactions') ? $t->interactions : $t->interactions()->with('user')->get() as $i) {
                $evenements->push(self::echange($i));
            }
        }

        if ($u->peut('courrier')) {
            Courrier::visibles($u)->where('tiers_id', $t->id)->get()
                ->each(fn (Courrier $c) => $evenements->push(self::courrier($c)));
        }

        $devis = $tiersVisible ? Devis::where('tiers_id', $t->id)->get() : collect();
        $factures = $u->peut('tresorerie') ? Facture::where('tiers_id', $t->id)->get() : collect();
        foreach ($devis as $d) {
            $evenements->push(['genre' => 'document', 'date' => $d->date, 'icone' => 'facture', 'titre' => "Devis {$d->numero}",
                'texte' => Erp::fmt($d->total, $d->devise), 'detail' => null, 'lien' => "/devis/{$d->id}",
                'badge' => $d->statut, 'ton' => ['Accepté' => 'ok', 'Refusé' => 'danger', 'Envoyé' => 'marque'][$d->statut] ?? '', 'interaction' => null]);
        }
        foreach ($factures as $f) {
            $statut = $f->statut();
            $evenements->push(['genre' => 'document', 'date' => $f->date, 'icone' => 'facture', 'titre' => "Facture {$f->numero}",
                'texte' => Erp::fmt($f->total, $f->devise), 'detail' => 'échéance le '.jour($f->echeance), 'lien' => "/factures/{$f->id}",
                'badge' => $statut, 'ton' => ['Payée' => 'ok', 'Soldée par avoir' => 'ok', 'Annulée' => '', 'Partielle' => 'alerte'][$statut] ?? 'alerte', 'interaction' => null]);
        }

        // Devis et factures partis par e-mail depuis l'ERP (inscrits au journal au moment de l'envoi)
        $numeros = ['devis' => $devis->pluck('numero', 'id'), 'facture' => $factures->pluck('numero', 'id')];
        $envois = Journal::with('user')->where('action', 'like', 'Envoi par e-mail%')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('entite', 'devis')->whereIn('entite_id', $numeros['devis']->keys()))
                ->orWhere(fn ($w) => $w->where('entite', 'facture')->whereIn('entite_id', $numeros['facture']->keys())))
            ->get();
        foreach ($envois as $e) {
            $nom = ($e->entite === 'devis' ? 'Devis ' : 'Facture ').$numeros[$e->entite][$e->entite_id];
            $evenements->push(['genre' => 'document', 'date' => Carbon::parse($e->created_at), 'icone' => 'courriel', 'titre' => "{$nom} envoyé par e-mail",
                'texte' => $e->detail ? 'à '.$e->detail : null, 'detail' => $e->user?->name, 'lien' => '/'.($e->entite === 'devis' ? 'devis' : 'factures').'/'.$e->entite_id,
                'badge' => null, 'ton' => '', 'interaction' => null]);
        }

        return $evenements->sortByDesc(fn ($e) => $e['date']->format('Y-m-d H:i:s'))->values();
    }

    /** Un échange noté sur la fiche (appel, visite, e-mail, message, réunion). */
    private static function echange(Interaction $i): array
    {
        $icones = ['Appel' => 'telephone', 'Visite' => 'lieu', 'E-mail' => 'courriel', 'Message' => 'message', 'Réunion' => 'personnes'];

        return ['genre' => 'echange', 'date' => $i->date, 'icone' => $icones[$i->type] ?? 'message', 'titre' => $i->type,
            'texte' => $i->compte_rendu, 'detail' => $i->user?->name.($i->modifie() ? ' · modifié' : ''), 'lien' => null,
            'badge' => null, 'ton' => '', 'interaction' => $i];
    }

    /** Un courrier du registre lié à la fiche : envoyé (à sa date d'envoi) ou reçu, avec son statut et l'accusé de réception. */
    private static function courrier(Courrier $c): array
    {
        $envoye = $c->sens === 'sortant';
        $accuse = $c->etatAccuse();
        $badge = $envoye && $c->accuse_le ? 'Reçu le '.$c->accuse_le->format('d/m/Y') : ($c->accuseAttendu() ? 'Accusé attendu' : $c->statut);

        return ['genre' => 'courrier', 'date' => $envoye ? ($c->envoye_le ?? $c->date) : $c->date, 'icone' => $envoye ? 'televerser' : 'telecharger',
            'titre' => ($envoye ? ($c->estParti() ? 'Courrier envoyé' : 'Courrier à envoyer') : 'Courrier reçu').' · '.$c->type,
            'texte' => $c->objet, 'detail' => $c->numero.($c->mode ? ' · '.$c->mode : '').($accuse && ! $c->accuse_le && ! $c->accuseAttendu() ? ' · '.$accuse : ''),
            'lien' => "/courriers/{$c->id}", 'courrier_id' => $c->id, 'badge' => $badge,
            'ton' => $c->accuseAttendu() || $c->enAttente() ? 'alerte' : 'ok', 'interaction' => null];
    }
}
