<?php

namespace App\Support;

use App\Mail\MessageErp;
use App\Models\ContratMaintenance;
use App\Models\Equipement;
use App\Models\Intervention;
use App\Models\Tiers;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Règles du module Maintenance et SAV, partagées par le web, l'API mobile et la tâche planifiée :
 * couverture (contrat ou garantie), création et clôture des interventions, visites préventives,
 * signature du client et bon d'intervention PDF.
 */
class Maintenance
{
    /** Contrat en vigueur qui couvre l'équipement, ou à défaut le client. */
    public static function contratApplicable(Tiers $client, ?Equipement $equipement = null): ?ContratMaintenance
    {
        if ($equipement?->contrat && $equipement->contrat->enVigueur()) {
            return $equipement->contrat;
        }

        return ContratMaintenance::where('tiers_id', $client->id)->where('statut', 'Actif')->get()->first(fn ($c) => $c->enVigueur());
    }

    /**
     * Crée une intervention et prévient le technicien. Couverte (donc non facturée) si un contrat en vigueur
     * s'applique ou si l'équipement est sous garantie.
     */
    public static function creer(array $d, ?User $auteur): Intervention
    {
        $client = Tiers::findOrFail($d['tiers_id']);
        $equipement = ! empty($d['equipement_id']) ? Equipement::findOrFail($d['equipement_id']) : null;
        if ($equipement && $equipement->tiers_id !== $client->id) {
            throw ValidationException::withMessages(['equipement_id' => "Cet équipement n'est pas installé chez ce client."]);
        }
        $contrat = ! empty($d['contrat_id']) ? ContratMaintenance::findOrFail($d['contrat_id']) : self::contratApplicable($client, $equipement);
        $type = $d['type'] ?? 'depannage';
        $i = DB::transaction(fn () => Intervention::create([
            'numero' => Erp::numero('INT'), 'type' => $type, 'tiers_id' => $client->id, 'contrat_id' => $contrat?->id,
            'equipement_id' => $equipement?->id, 'titre' => $d['titre'], 'description' => $d['description'] ?? null,
            'priorite' => $d['priorite'] ?? 'Normale', 'technicien_id' => $d['technicien_id'] ?? null,
            'date_prevue' => $d['date_prevue'] ?? null,
            'statut' => ! empty($d['technicien_id']) && ! empty($d['date_prevue']) ? 'Planifiée' : 'Nouvelle',
            'couverte' => (bool) ($contrat?->enVigueur() || $equipement?->sousGarantie()), 'user_id' => $auteur?->id,
        ]));
        if ($equipement && $type === 'depannage') {
            $equipement->update(['statut' => 'En panne']);
        }
        Erp::journal('Nouvelle intervention', 'intervention', $i->id, "{$i->numero} · {$client->nom} · {$i->titre}");
        self::prevenirTechnicien($i, $auteur);

        return $i;
    }

    /** Prévient le technicien qu'une intervention lui est confiée (e-mail, WhatsApp, notification push). */
    public static function prevenirTechnicien(Intervention $i, ?User $auteur = null): void
    {
        if (! $i->technicien_id || $i->technicien_id === $auteur?->id) {
            return;
        }
        $i->loadMissing(['technicien', 'tiers', 'equipement']);
        $lignes = array_filter([
            'Client : '.$i->tiers->nom, $i->equipement ? 'Équipement : '.$i->equipement->libelle() : null,
            $i->date_prevue ? 'Prévue le '.$i->date_prevue->format('d/m/Y à H:i') : null, 'Priorité : '.$i->priorite,
        ]);
        Notifier::utilisateur($i->technicien, new MessageErp(
            "Nouvelle intervention : {$i->titre}", "Une intervention ({$i->libelleType()}) vous est confiée : {$i->numero}.",
            ['Intervention' => array_values($lignes)], Notifier::url("/interventions/{$i->id}"), "Voir l'intervention"));
    }

    /** Démarre l'intervention (arrivée sur site). */
    public static function demarrer(Intervention $i): void
    {
        $i->update(['statut' => 'En cours', 'debut_le' => $i->debut_le ?? now()]);
    }

    /**
     * Termine l'intervention : rapport obligatoire ; met à jour l'état de l'équipement et, pour une visite
     * préventive, la date de la prochaine visite du contrat.
     */
    public static function terminer(Intervention $i, string $rapport, ?string $etatEquipement = null): void
    {
        if (trim($rapport) === '') {
            throw ValidationException::withMessages(['rapport' => 'Décrivez le travail réalisé avant de terminer.']);
        }
        DB::transaction(function () use ($i, $rapport, $etatEquipement) {
            $i->update(['statut' => 'Terminée', 'rapport' => trim($rapport), 'debut_le' => $i->debut_le ?? now(), 'terminee_le' => now()]);
            if ($i->equipement) {
                $i->equipement->update(['statut' => in_array($etatEquipement, Equipement::STATUTS, true) ? $etatEquipement : 'En service']);
            }
            if ($i->type === 'preventive' && $i->contrat) {
                self::avancerProchaineVisite($i->contrat);
            }
        });
        Erp::journal('Intervention terminée', 'intervention', $i->id, $i->numero);
    }

    /** Reporte la prochaine visite du contrat d'une périodicité (à partir d'aujourd'hui si elle est déjà passée). */
    private static function avancerProchaineVisite(ContratMaintenance $c): void
    {
        $base = $c->prochaine_visite && $c->prochaine_visite->gt(today()) ? $c->prochaine_visite : today();
        $c->update(['prochaine_visite' => $base->copy()->addMonthsNoOverflow($c->periodicite_mois)]);
    }

    /**
     * Annule une intervention encore ouverte. Une visite préventive annulée reporte la prochaine visite du contrat
     * (sinon la planification du matin la recréerait aussitôt) ; un dépannage annulé remet en service l'équipement
     * qu'il avait déclaré en panne, s'il n'a pas d'autre dépannage ouvert.
     */
    public static function annuler(Intervention $i): void
    {
        DB::transaction(function () use ($i) {
            $i->update(['statut' => 'Annulée']);
            $contrat = $i->contrat;
            // Seulement si c'est bien la visite attendue (la date du contrat n'a pas déjà été repoussée au-delà)
            if ($i->type === 'preventive' && $contrat && (! $contrat->prochaine_visite || ! $i->date_prevue || $contrat->prochaine_visite->lte($i->date_prevue->copy()->endOfDay()))) {
                self::avancerProchaineVisite($contrat);
            }
            $e = $i->equipement;
            if ($i->type === 'depannage' && $e && $e->statut === 'En panne'
                && ! $e->interventions()->where('type', 'depannage')->whereIn('statut', Intervention::OUVERTES)->exists()) {
                $e->update(['statut' => 'En service']);
            }
        });
        Erp::journal('Intervention annulée', 'intervention', $i->id, $i->numero);
    }

    /**
     * Renouvelle un contrat pour une durée égale à celle d'origine : la date de fin est repoussée, le contrat
     * redevient actif et la prochaine visite est fixée si elle manquait.
     */
    public static function renouveler(ContratMaintenance $c): void
    {
        abort_unless($c->date_fin, 422, "Ce contrat n'a pas de date de fin : il n'y a rien à renouveler.");
        $duree = $c->dureeMois();
        $base = $c->date_fin->lt(today()) ? today()->subDay() : $c->date_fin;
        $c->update(['date_fin' => $base->copy()->addMonthsNoOverflow($duree), 'statut' => 'Actif',
            'prochaine_visite' => $c->prochaine_visite ?? today()]);
        Erp::journal('Renouvellement de contrat de maintenance', 'contrat_maintenance', $c->id, "{$c->reference} jusqu'au {$c->date_fin->format('d/m/Y')} ({$duree} mois)");
    }

    /**
     * Ce qui demande l'attention en maintenance pour $u : ses interventions du jour, à venir sans date ou en retard ;
     * et pour qui a le module, les retards, les délais promis dépassés, les contrats à échéance et, pour qui
     * facture, les périodes de contrat à facturer. Sert au tableau de bord et au récapitulatif quotidien.
     *
     * @return array{mes_interventions: Collection, ouvertes: int, retards: Collection, delais: Collection, contrats_fin: Collection, a_facturer: Collection}
     */
    public static function aSurveiller(User $u): array
    {
        $r = ['ouvertes' => 0, 'retards' => collect(), 'delais' => collect(), 'contrats_fin' => collect(), 'a_facturer' => collect()];
        $r['mes_interventions'] = Intervention::with('tiers')->where('technicien_id', $u->id)->whereIn('statut', Intervention::OUVERTES)
            ->where(fn ($q) => $q->whereNull('date_prevue')->orWhere('date_prevue', '<', today()->addDay()))
            ->orderByRaw('date_prevue is null')->orderBy('date_prevue')->limit(20)->get();
        if (! $u->peut('maintenance')) {
            return $r;
        }
        $ouvertes = Intervention::visibles($u)->with(['tiers', 'contrat', 'technicien'])->whereIn('statut', Intervention::OUVERTES)->get();
        $r['ouvertes'] = $ouvertes->count();
        $r['retards'] = $ouvertes->filter->enRetard()->values();
        $r['delais'] = $ouvertes->filter->delaiDepasse()->values();
        $contrats = ContratMaintenance::visibles($u)->with('tiers')->where('statut', 'Actif')->get();
        $r['contrats_fin'] = $contrats->filter(fn ($c) => $c->echu() || $c->finProche())->sortBy('date_fin')->values();
        if ($u->peut('tresorerie', 'w')) {
            $r['a_facturer'] = $contrats->filter(fn ($c) => $c->periodesAFacturer() > 0)->values();
        }

        return $r;
    }

    /**
     * Crée les visites préventives des contrats dont la prochaine visite tombe dans les $jours à venir
     * (une seule visite ouverte par contrat). Renvoie le nombre de visites créées.
     */
    public static function genererVisites(int $jours = 7): int
    {
        $n = 0;
        $contrats = ContratMaintenance::with('tiers')->where('statut', 'Actif')->whereNotNull('prochaine_visite')
            ->whereDate('prochaine_visite', '<=', today()->addDays($jours))->get();
        foreach ($contrats as $c) {
            $dejaOuverte = $c->interventions()->where('type', 'preventive')->whereIn('statut', Intervention::OUVERTES)->exists();
            if (! $c->enVigueur() || $dejaOuverte) {
                continue;
            }
            self::creer(['tiers_id' => $c->tiers_id, 'contrat_id' => $c->id, 'type' => 'preventive',
                'titre' => "Visite préventive · {$c->objet}", 'technicien_id' => $c->technicien_id,
                'date_prevue' => $c->prochaine_visite->copy()->setTime(9, 0)], null);
            $n++;
        }

        return $n;
    }

    /**
     * Enregistre la signature du client, dessinée au doigt ou à la souris : $traits = liste de traits,
     * chaque trait = liste de points [x, y] entre 0 et 1. Le serveur redessine l'image (PNG), sans jamais
     * accepter d'image fournie par l'appareil.
     */
    public static function signer(Intervention $i, string $signataire, array $traits): void
    {
        $points = 0;
        $longueur = 0.0;
        $propres = [];
        foreach (array_slice($traits, 0, 60) as $trait) {
            if (! is_array($trait)) {
                continue;
            }
            $propre = [];
            foreach (array_slice($trait, 0, 1500) as $p) {
                if (is_array($p) && count($p) === 2 && is_numeric($p[0]) && is_numeric($p[1])) {
                    $propre[] = [max(0.0, min(1.0, (float) $p[0])), max(0.0, min(1.0, (float) $p[1]))];
                }
            }
            for ($k = 1; $k < count($propre); $k++) {
                $longueur += hypot($propre[$k][0] - $propre[$k - 1][0], $propre[$k][1] - $propre[$k - 1][1]);
            }
            $points += count($propre);
            if ($propre) {
                $propres[] = $propre;
            }
        }
        if ($points < 2 || $longueur < 0.15 || trim($signataire) === '') {
            throw ValidationException::withMessages(['signature' => 'Faites signer le client et indiquez son nom.']);
        }
        [$l, $h] = [900, 300];
        $img = imagecreatetruecolor($l, $h);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        $encre = imagecolorallocate($img, 11, 31, 58);
        imagesetthickness($img, 4);
        foreach ($propres as $trait) {
            foreach ($trait as $k => [$x, $y]) {
                [$px, $py] = [(int) round($x * ($l - 1)), (int) round($y * ($h - 1))];
                imagefilledellipse($img, $px, $py, 4, 4, $encre);
                if ($k > 0) {
                    imageline($img, (int) round($trait[$k - 1][0] * ($l - 1)), (int) round($trait[$k - 1][1] * ($h - 1)), $px, $py, $encre);
                }
            }
        }
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);
        $chemin = 'signatures/'.$i->numero.'-'.Str::random(8).'.png';
        Storage::put($chemin, $png);
        $i->update(['signataire' => mb_substr(trim($signataire), 0, 120), 'signature' => $chemin, 'signee_le' => now()]);
        Erp::journal('Bon d\'intervention signé', 'intervention', $i->id, "{$i->numero} · signé par {$i->signataire}");
    }

    /** Bon d'intervention PDF (travaux réalisés, photos, signature du client). */
    public static function bonPdf(Intervention $i): string
    {
        $i->load(['tiers', 'equipement', 'contrat', 'technicien', 'photos']);

        return Pdf::loadView('pdf.intervention', ['i' => $i])->setPaper('a4')->output();
    }

    /** Envoie le bon d'intervention au client par e-mail ; false si le client n'a pas d'adresse ou en cas d'échec. */
    public static function envoyerBon(Intervention $i): bool
    {
        $i->loadMissing('tiers');
        if (! $i->tiers->email) {
            return false;
        }
        $ok = Notifier::envoyer($i->tiers->email, new MessageErp(
            "Bon d'intervention {$i->numero}", "Veuillez trouver ci-joint le bon de l'intervention réalisée le ".($i->terminee_le ?? now())->format('d/m/Y').'.',
            [], null, null, self::bonPdf($i), "bon-intervention-{$i->numero}.pdf"));
        if ($ok) {
            Erp::journal('Bon d\'intervention envoyé', 'intervention', $i->id, "{$i->numero} → {$i->tiers->email}");
        }

        return $ok;
    }
}
