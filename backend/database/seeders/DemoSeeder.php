<?php

namespace Database\Seeders;

use App\Models\Charge;
use App\Models\Compte;
use App\Models\Dette;
use App\Models\Opportunite;
use App\Models\Service;
use App\Models\Taux;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Vente;
use Illuminate\Database\Seeder;

/**
 * Données fictives pour découvrir l'application : php artisan db:seed --class=DemoSeeder
 * À ne jamais lancer sur la base de production.
 */
class DemoSeeder extends Seeder
{
    public const MOT_DE_PASSE = 'Demo-2026!';

    public function run(): void
    {
        abort_if(User::exists(), 1, 'La base contient déjà des utilisateurs : démonstration annulée.');
        ReferenceSeeder::semer();
        $u = [];
        foreach (['admin' => 'Administrateur Démo', 'direction' => 'Directrice Démo', 'commercial' => 'Commercial Démo', 'financier' => 'Caissier Démo', 'chef_projet' => 'Chef de projet Démo', 'technicien' => 'Technicien Démo', 'secretariat' => 'Secrétaire Démo'] as $role => $nom) {
            $u[$role] = User::create(['name' => $nom, 'email' => "$role@demo.local", 'password' => self::MOT_DE_PASSE, 'role' => $role]);
        }
        auth()->setUser($u['financier']);

        Taux::create(['date' => today()->subDays(40)->toDateString(), 'usd_cdf' => 2800]);
        $usd = Compte::create(['nom' => 'Caisse principale USD', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 3200, 'seuil' => 500]);
        $cdf = Compte::create(['nom' => 'Caisse CDF', 'type' => 'caisse', 'devise' => 'CDF', 'solde_initial' => 1400000]);
        $banque = Compte::create(['nom' => 'Compte bancaire USD', 'type' => 'banque', 'devise' => 'USD', 'solde_initial' => 12500]);
        Compte::create(['nom' => 'Mobile money', 'type' => 'mobile_money', 'devise' => 'CDF', 'solde_initial' => 380000, 'seuil' => 500000]);
        foreach ([['Installation réseau informatique', 1500], ['Maintenance mensuelle', 300], ['Formation du personnel', 450]] as [$nom, $prix]) {
            Service::create(['nom' => $nom, 'prix' => $prix, 'devise' => 'USD']);
        }
        foreach ([['Loyer du bureau', 600, 'USD'], ['Salaires', 2400, 'USD'], ['Internet et téléphone', 250000, 'CDF']] as [$l, $m, $d]) {
            Charge::create(['libelle' => $l, 'montant' => $m, 'devise' => $d]);
        }

        $c = $u['commercial']->id;
        $donnees = [
            ['Hôtel Bel Horizon', 'Mme Kabeya', '+243810000101', 'Hôtellerie', 'Recommandation', 'Réseau wifi des chambres', 6800, 'Gagné'],
            ['Clinique Sainte-Anne', 'Dr Mukendi', '+243810000102', 'Santé', 'Terrain', 'Câblage du nouveau bâtiment', 4200, 'Négociation'],
            ['École Les Lauréats', 'M. Ilunga', '+243810000103', 'Éducation', 'Réseaux sociaux', 'Salle informatique', 9500, 'Devis envoyé'],
            ['Transkin SARL', 'Mme Tshala', '+243810000104', 'Transport', 'Appel entrant', 'Maintenance annuelle', 3600, 'Besoin qualifié'],
            ['Pharmacie du Centre', 'M. Kalala', '+243810000105', 'Santé', 'Terrain', 'Caisse et réseau', 1200, 'Contacté'],
            ['Boulangerie La Mie', 'Mme Ngalula', '+243810000106', 'Commerce', 'Site web', 'Vidéosurveillance', 2100, 'Perdu'],
            ['ONG Avenir', 'M. Banza', '+243810000107', 'Associatif', 'Recommandation', 'Formation bureautique', 1800, 'Nouveau'],
        ];
        foreach ($donnees as $i => [$nom, $contact, $tel, $secteur, $origine, $titre, $montant, $etape]) {
            $t = Tiers::create(['nom' => $nom, 'contact' => $contact, 'telephone' => $tel, 'secteur' => $secteur, 'origine' => $origine, 'commercial_id' => $c]);
            $t->interactions()->create(['type' => 'Appel', 'date' => today()->subDays(12 - $i), 'compte_rendu' => 'Premier échange, besoin exprimé : '.mb_strtolower($titre).'.', 'user_id' => $c]);
            $o = Opportunite::create(['tiers_id' => $t->id, 'titre' => $titre, 'montant' => $montant, 'devise' => 'USD', 'probabilite' => [20, 30, 50, 60, 75, 100, 0][array_search($etape, Opportunite::ETAPES)],
                'etape' => $etape === 'Gagné' ? 'Négociation' : $etape, 'date_prevue' => today()->addDays(20 + 10 * $i), 'commercial_id' => $c,
                'motif_perte' => $etape === 'Perdu' ? 'Prix' : null, 'clos_le' => $etape === 'Perdu' ? today()->subDays(5) : null]);
            if (! in_array($etape, ['Gagné', 'Perdu'])) {
                $t->relances()->create(['libelle' => 'Relancer '.$contact, 'echeance' => today()->addDays($i - 3), 'user_id' => $c]);
            }
            if ($etape === 'Gagné') {
                $gagnee = $o;
            }
        }
        Tiers::create(['type' => 'fournisseur', 'nom' => 'Kin Matériel Informatique', 'telephone' => '+243810000201']);

        // Un projet complet : opportunité gagnée, tâches, budget, facture d'acompte encaissée, dépenses
        $projet = Vente::gagner($gagnee);
        $projet->update(['chef_id' => $u['chef_projet']->id, 'statut' => 'En cours', 'debut' => today()->subDays(10), 'fin' => today()->addDays(35)]);
        $etudes = $projet->phases()->create(['nom' => 'Études']);
        $realisation = $projet->phases()->create(['nom' => 'Réalisation']);
        $precedente = null;
        foreach ([[$etudes, 'Visite du site et relevés', 'Terminé', -10, -8], [$etudes, 'Plan de câblage', 'Terminé', -7, -4], [$realisation, 'Achat du matériel', 'En cours', -4, -1],
            [$realisation, 'Pose des bornes wifi', 'À faire', 2, 9], [$realisation, 'Tests et mise en service', 'À faire', 12, 20]] as [$ph, $titre, $statut, $d, $j]) {
            $tache = $projet->taches()->create(['phase_id' => $ph->id, 'titre' => $titre, 'statut' => $statut, 'debut' => today()->addDays($d), 'echeance' => today()->addDays($j),
                // La pose et les tests sont confiés au technicien
                'responsable_id' => $u[$j > 0 ? 'technicien' : 'chef_projet']->id, 'priorite' => $j === -1 ? 'Haute' : 'Normale', 'depend_de' => $precedente]);
            $precedente = $tache->id;
            if ($statut !== 'À faire') {
                $tache->temps()->create(['user_id' => $u['chef_projet']->id, 'date' => today()->addDays(min($j, 0)), 'heures' => 6]);
            }
        }
        $tache->commentaires()->create(['user_id' => $u['direction']->id, 'texte' => "Le client souhaite une démonstration le jour de la mise en service."]);
        foreach (['Loyer' => 600, 'Salaires' => 2400, 'Achats projet' => 2000, 'Prestations de services' => 6000] as $nom => $m) {
            \App\Models\Prevision::create(['mois' => today()->format('Y-m'), 'categorie_id' => \App\Models\Categorie::where('nom', $nom)->value('id'), 'montant_usd' => $m]);
        }
        foreach (['Matériel' => 2600, 'Main-d\'œuvre' => 900, 'Transport' => 200] as $poste => $m) {
            $projet->budgets()->create(['poste' => $poste, 'montant' => $m]);
        }
        $jalon = $projet->jalons()->first();
        $facture = Vente::facturer(['tiers_id' => $projet->tiers_id, 'projet_id' => $projet->id, 'jalon_id' => $jalon->id, 'devise' => 'USD', 'date' => today()->subDays(9)->toDateString(),
            'echeance' => today()->subDays(2)->toDateString()], [['designation' => $projet->nom.' — '.$jalon->nom, 'quantite' => 1, 'prix' => $jalon->montant]]);
        Caisse::payerFacture($facture, $banque, 1500, today()->subDays(6)->toDateString(), 'Virement');
        $achats = \App\Models\Categorie::where('nom', 'Achats projet')->value('id');
        Caisse::enregistrer(['compte_id' => $banque->id, 'sens' => 'sortie', 'montant' => 2150, 'date' => today()->subDays(3)->toDateString(), 'categorie_id' => $achats,
            'projet_id' => $projet->id, 'poste' => 'Matériel', 'libelle' => 'Bornes wifi et switchs', 'mode' => 'Virement']);
        Caisse::enregistrer(['compte_id' => $usd->id, 'sens' => 'sortie', 'montant' => 120, 'date' => today()->subDays(2)->toDateString(), 'categorie_id' => \App\Models\Categorie::where('nom', 'like', 'Carburant%')->value('id'),
            'projet_id' => $projet->id, 'poste' => 'Transport', 'libelle' => 'Transport du matériel', 'mode' => 'Espèces']);
        Caisse::enregistrer(['compte_id' => $cdf->id, 'sens' => 'sortie', 'montant' => 250000, 'date' => today()->subDays(1)->toDateString(),
            'categorie_id' => \App\Models\Categorie::where('nom', 'Communication')->value('id'), 'libelle' => 'Abonnement internet', 'mode' => 'Espèces']);
        Dette::create(['tiers_id' => Tiers::where('type', 'fournisseur')->value('id'), 'libelle' => 'Solde câbles réseau', 'montant' => 480, 'devise' => 'USD', 'echeance' => today()->addDays(12), 'projet_id' => $projet->id]);

        // Stock : quelques articles, une entrée fournisseur et des sorties vers le chantier
        $fournisseur = Tiers::where('type', 'fournisseur')->value('id');
        $articles = [
            ['Caméra dôme IP 4 MP', 'Caméras et enregistreurs', 'pièce', 4, 'Étagère A1', 12, 68],
            ['Enregistreur NVR 16 voies', 'Caméras et enregistreurs', 'pièce', 1, 'Étagère A2', 2, 240],
            ['Câble UTP Cat6 (rouleau 305 m)', 'Câblage', 'rouleau', 2, 'Réserve', 3, 95],
            ['Borne wifi intérieure', 'Réseau et wifi', 'pièce', 3, 'Étagère B1', 9, 85],
            ['Switch PoE 8 ports', 'Réseau et wifi', 'pièce', 2, 'Étagère B2', 1, 110],
            ['Connecteurs RJ45 (boîte de 100)', 'Consommables', 'boîte', 2, 'Tiroir C', 5, 18],
            ['Détecteur de mouvement filaire', 'Alarme et détection', 'pièce', 5, 'Étagère D1', 0, 22],
        ];
        $art = [];
        foreach ($articles as $i => [$nom, $cat, $unite, $seuil, $place, $qte, $prix]) {
            $art[$i] = \App\Models\Article::create(['reference' => 'ART-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'nom' => $nom, 'categorie' => $cat, 'unite' => $unite, 'seuil' => $seuil, 'emplacement' => 'Magasin Matadi · '.$place]);
            if ($qte > 0) {
                \App\Support\Stock::mouvement($art[$i], 'entree', ['quantite' => $qte, 'prix_unitaire' => $prix, 'date' => today()->subDays(20)->toDateString(), 'motif' => 'Stock initial']);
            }
        }
        \App\Support\Stock::mouvement($art[3], 'entree', ['quantite' => 6, 'prix_unitaire' => 80, 'date' => today()->subDays(8)->toDateString(), 'tiers_id' => $fournisseur, 'reference' => 'BL-1182']);
        auth()->setUser($u['chef_projet']);
        \App\Support\Stock::mouvement($art[3], 'sortie', ['quantite' => 10, 'date' => today()->subDays(5)->toDateString(), 'projet_id' => $projet->id, 'reference' => 'BS-001', 'motif' => 'Pose 1er étage']);
        \App\Support\Stock::mouvement($art[2], 'sortie', ['quantite' => 2, 'date' => today()->subDays(5)->toDateString(), 'projet_id' => $projet->id, 'reference' => 'BS-001']);
        \App\Support\Stock::mouvement($art[4], 'sortie', ['quantite' => 1, 'date' => today()->subDays(4)->toDateString(), 'projet_id' => $projet->id, 'reference' => 'BS-002']);

        // Organigramme : services et chefs de service
        $services = [];
        foreach (['Direction générale' => 'direction', 'Commercial' => 'commercial', 'Technique' => 'chef_projet', 'Finances' => 'financier', 'Secrétariat' => 'secretariat'] as $nomService => $chef) {
            $services[$nomService] = \App\Models\Departement::create(['nom' => $nomService, 'responsable_id' => $u[$chef]->id]);
            $u[$chef]->update(['departement_id' => $services[$nomService]->id]);
        }
        $u['admin']->update(['departement_id' => $services['Direction générale']->id]);
        $u['technicien']->update(['departement_id' => $services['Technique']->id]);

        // Courrier : reçus, dont un confié au commercial, et une réponse envoyée
        auth()->setUser($u['secretariat']);
        $hotel = Tiers::where('type', 'client')->first();
        $ao = \App\Models\Courrier::create(['sens' => 'entrant', 'numero' => 'CE-'.today()->year.'-0001', 'date' => today()->subDays(6), 'correspondant' => 'Port autonome de Matadi',
            'objet' => "Appel d'offres : vidéosurveillance des quais 3 et 4", 'type' => "Appel d'offres", 'mode' => 'Main propre', 'priorite' => 'Urgente', 'statut' => 'En cours',
            'affecte_a' => $u['commercial']->id, 'departement_id' => $services['Commercial']->id, 'echeance' => today()->addDays(4), 'instruction' => "Préparer l'offre technique et financière, me la soumettre avant envoi.", 'user_id' => $u['secretariat']->id]);
        \App\Models\Courrier::create(['sens' => 'entrant', 'numero' => 'CE-'.today()->year.'-0002', 'date' => today()->subDays(3), 'tiers_id' => $hotel?->id, 'correspondant' => $hotel ? null : 'Hôtel Bel Horizon',
            'objet' => 'Réclamation : caméra du parking hors service', 'type' => 'Réclamation', 'mode' => 'E-mail', 'priorite' => 'Normale', 'statut' => 'À traiter',
            'affecte_a' => $u['chef_projet']->id, 'departement_id' => $services['Technique']->id, 'echeance' => today()->subDay(), 'user_id' => $u['secretariat']->id]);
        \App\Models\Courrier::create(['sens' => 'entrant', 'numero' => 'CE-'.today()->year.'-0003', 'date' => today()->subDays(2), 'correspondant' => 'Direction générale des impôts',
            'objet' => 'Avis de contrôle fiscal', 'type' => 'Courrier officiel', 'mode' => 'Coursier', 'priorite' => 'Urgente', 'confidentiel' => true, 'statut' => 'À traiter',
            'affecte_a' => $u['direction']->id, 'user_id' => $u['secretariat']->id]);
        // Circuit : orienté vers la direction, annoté puis transmis au service concerné
        foreach ([[$ao, 'Commercial', 'Pour attribution · Urgent', "Préparer l'offre technique et financière, me la soumettre avant envoi."],
            [\App\Models\Courrier::where('numero', 'CE-'.today()->year.'-0002')->first(), 'Technique', 'Pour suite à donner · Me rendre compte', 'Envoyer un technicien et proposer un geste commercial.']] as [$cr, $nomService, $mentions, $texte]) {
            $cr->tracer('imputation', $u['secretariat'], ['affecte_a' => $u['direction']->id, 'statut' => 'À traiter']);
            $cr->tracer('transfert', $u['direction'], ['mentions' => $mentions, 'texte' => $texte, 'departement_id' => $services[$nomService]->id, 'affecte_a' => $cr->affecte_a, 'statut' => $cr->statut]);
            $cr->update(['instruction' => $mentions.' — '.$texte]);
        }
        $ao->tracer('statut', $u['commercial'], ['statut' => 'En cours']);

        $invitation = \App\Models\Courrier::create(['sens' => 'entrant', 'numero' => 'CE-'.today()->year.'-0004', 'date' => today()->subDays(9), 'correspondant' => 'Fédération des entreprises du Congo',
            'objet' => 'Invitation au salon de la sécurité', 'type' => 'Invitation', 'mode' => 'Poste / DHL', 'statut' => 'Traité', 'traite_le' => today()->subDays(7), 'user_id' => $u['secretariat']->id]);
        \App\Models\Courrier::create(['sens' => 'sortant', 'numero' => 'CS-'.today()->year.'-0001', 'date' => today()->subDays(7), 'correspondant' => 'Fédération des entreprises du Congo',
            'objet' => 'Réponse : Invitation au salon de la sécurité', 'type' => 'Lettre', 'mode' => 'E-mail', 'statut' => 'Envoyé', 'reponse_a' => $invitation->id, 'traite_le' => today()->subDays(7), 'user_id' => $u['secretariat']->id]);

        auth()->setUser($u['chef_projet']);
        \App\Http\Controllers\DemandeController::creer(['montant' => 650, 'devise' => 'USD', 'motif' => 'Location nacelle pour la pose', 'projet_id' => $projet->id, 'poste' => 'Matériel', 'categorie_id' => $achats], $u['chef_projet']);

        $this->command?->info('Démonstration prête. Mot de passe de tous les comptes : '.self::MOT_DE_PASSE);
        $this->command?->table(['E-mail', 'Rôle'], collect($u)->map(fn ($x) => [$x->email, $x->libelleRole()])->values()->all());
        if (app()->environment('local')) {
            $this->command?->line('Sur ce poste (APP_ENV=local), les comptes @demo.local se connectent sans double authentification.');
        }
    }
}
