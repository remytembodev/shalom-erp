<?php

namespace App\Support;

use App\Models\User;

/**
 * Politique de confidentialité : texte unique servi au web et au mobile, et suivi de son acceptation.
 *
 * Pour publier une nouvelle version : modifier le texte ci-dessous ET changer VERSION. Chaque utilisateur
 * devra alors accepter la nouvelle version à sa prochaine action (web ou mobile).
 */
class Confidentialite
{
    public const VERSION = '2026-11-2';

    /** Date affichée de la version en vigueur. */
    public const DATE = '18 novembre 2026';

    /** Vrai si l'utilisateur a accepté la version en vigueur. */
    public static function acceptee(User $u): bool
    {
        return $u->confidentialite_version === self::VERSION && $u->confidentialite_acceptee_le !== null;
    }

    /** Enregistre l'acceptation de la version en vigueur et la trace dans le journal. */
    public static function accepter(User $u, string $canal): void
    {
        $u->forceFill(['confidentialite_version' => self::VERSION, 'confidentialite_acceptee_le' => now()])->save();
        Erp::journal('Acceptation de la politique de confidentialité', 'utilisateur', $u->id, 'Version '.self::VERSION.' · '.$canal);
    }

    /** Phrase d'engagement cochée par l'utilisateur (web et mobile). */
    public const ENGAGEMENT = "J'ai lu la présente politique, je l'accepte et je m'engage à respecter l'obligation de confidentialité qu'elle prévoit.";

    /** Sections du texte : [titre, [paragraphes]]. Les mêmes pour la page web et l'écran mobile. */
    public static function sections(): array
    {
        $e = Erp::params();
        $entreprise = $e['entreprise'] ?: 'Shalom Ekenge Services';
        $contact = trim(implode(' · ', array_filter([$e['email'] ?? '', $e['telephone'] ?? '', $e['adresse'] ?? ''])));
        $joindre = $contact ? "à l'adresse suivante : $contact" : "auprès de la direction de l'entreprise ou de l'administrateur de l'Application";
        $app = Erp::APPLICATION;

        return [
            ['1. Objet et champ d\'application', [
                "La présente politique définit les conditions dans lesquelles $entreprise (ci-après « l'Entreprise ») traite les informations et les données à caractère personnel enregistrées dans $app (ci-après « l'Application »), dans sa version web comme dans sa version mobile.",
                "Elle s'applique à toute personne disposant d'un accès à l'Application (ci-après « l'Utilisateur ») : salariés, dirigeants, stagiaires, prestataires et tout autre collaborateur autorisé. L'accès à l'Application est subordonné à son acceptation préalable.",
            ]],
            ['2. Responsable du traitement', [
                "Le responsable du traitement est $entreprise, qui détermine les finalités et les moyens des traitements réalisés au moyen de l'Application.",
                "Toute question relative à la présente politique peut être adressée $joindre.",
            ]],
            ['3. Caractère strictement professionnel', [
                "L'Application est un outil de travail mis à la disposition de l'Utilisateur exclusivement pour l'exercice de ses fonctions. Son usage à des fins personnelles est interdit.",
                "L'ensemble des informations qui y sont enregistrées ou consultées — données relatives aux clients, prospects et fournisseurs, données financières et comptables, projets, chantiers, courriers, stocks, documents et photographies — présente un caractère professionnel et confidentiel et demeure la propriété exclusive de l'Entreprise.",
                "Les informations saisies par l'Utilisateur dans le cadre de son activité sont réputées professionnelles et peuvent être consultées par les personnes habilitées de l'Entreprise.",
            ]],
            ['4. Données traitées', [
                "Données relatives à l'Utilisateur : identité (nom et prénom), adresse électronique professionnelle, fonction, profil d'accès et service, numéro WhatsApp lorsque l'Utilisateur choisit de le communiquer, mot de passe (conservé uniquement sous forme chiffrée et irréversible) et paramètres de double authentification.",
                "Données d'activité : opérations réalisées dans l'Application (saisies, validations, décaissements, mouvements de stock, temps passés, commentaires, photographies d'intervention) et journal des actions sensibles indiquant l'auteur, la nature et la date de chaque action.",
                'Données techniques de connexion : date et heure, adresse IP, type de navigateur et appareil utilisé.',
                "Données relatives aux tiers : informations concernant les clients, prospects et fournisseurs de l'Entreprise et leurs représentants, saisies par les Utilisateurs dans le cadre de leurs fonctions.",
            ]],
            ['5. Finalités et fondements des traitements', [
                "Les données sont traitées pour : (a) la gestion de l'activité de l'Entreprise (relation commerciale, projets, trésorerie, courrier, stock) ; (b) la sécurité de l'Application et la protection du patrimoine de l'Entreprise (contrôle des accès selon le profil, double authentification, séparation des tâches, traçabilité des opérations, prévention et détection des fraudes) ; (c) l'information des Utilisateurs (rappels et notifications) ; (d) le respect des obligations légales, comptables et fiscales de l'Entreprise.",
                "Ces traitements reposent, selon le cas, sur l'exécution du contrat qui lie l'Utilisateur à l'Entreprise, sur le respect des obligations légales qui s'imposent à l'Entreprise et sur l'intérêt légitime de l'Entreprise à organiser, sécuriser et contrôler son activité. L'envoi de notifications par WhatsApp repose sur le choix de l'Utilisateur, qui peut y renoncer à tout moment.",
            ]],
            ['6. Destinataires et transferts', [
                "Les données ne sont accessibles qu'aux personnes habilitées, dans la stricte limite de leurs attributions : chaque Utilisateur n'accède qu'aux informations nécessaires à ses fonctions, selon les droits définis par la direction (principe du moindre privilège).",
                "Les données ne sont ni vendues, ni louées, ni cédées. Elles peuvent être traitées, pour le seul compte de l'Entreprise, par ses prestataires techniques : l'hébergeur de l'Application, le service de messagerie électronique et, lorsque l'Entreprise l'a activé, le service WhatsApp Business. Ces prestataires peuvent être établis hors de la République Démocratique du Congo ; l'Entreprise veille à ce qu'ils présentent des garanties suffisantes de sécurité et de confidentialité.",
                "Les données peuvent être communiquées aux autorités administratives ou judiciaires lorsque la loi l'exige.",
            ]],
            ['7. Durées de conservation', [
                "Les données sont conservées pendant la durée nécessaire aux finalités poursuivies et aux obligations légales de l'Entreprise, notamment en matière comptable et fiscale.",
                "À titre indicatif : les journaux techniques du serveur sont conservés 14 jours ; les sauvegardes, 14 jours (quotidiennes) et 4 semaines (hebdomadaires) ; les sessions de l'application mobile expirent au bout de 30 jours.",
                "Au départ de l'Utilisateur, son compte est désactivé et ses accès supprimés ; les opérations qu'il a réalisées demeurent rattachées à son nom dans l'historique de l'Entreprise, aux fins de traçabilité.",
            ]],
            ['8. Sécurité', [
                "L'Entreprise met en œuvre des mesures techniques et organisationnelles appropriées pour protéger les données : chiffrement des échanges, protection des mots de passe, double authentification, chiffrement des saisies conservées hors connexion sur les téléphones, contrôle des accès par profil, journalisation des actions sensibles et sauvegardes régulières.",
            ]],
            ['9. Obligation de confidentialité de l\'Utilisateur', [
                "L'Utilisateur est tenu à une stricte obligation de confidentialité et de discrétion concernant l'ensemble des informations auxquelles il a accès par l'Application. Il s'interdit de les divulguer, communiquer, reproduire, copier, extraire, photographier ou capturer à l'écran, transmettre ou exploiter, en tout ou partie, au profit de toute personne non autorisée, interne ou externe à l'Entreprise, sauf autorisation préalable de la direction ou obligation légale.",
                "Il s'engage à n'utiliser ces informations que pour les besoins de ses fonctions, à n'accéder qu'aux données nécessaires à sa mission, et à ne tenter en aucun cas de contourner les mesures de sécurité ou d'obtenir des droits qui ne lui ont pas été attribués.",
                "Ses identifiants, mots de passe et codes de double authentification sont strictement personnels et ne doivent jamais être communiqués. Toute perte ou vol d'un appareil donnant accès à l'Application, ou toute suspicion d'accès non autorisé, doit être signalé sans délai à l'administrateur.",
                "Cette obligation s'applique pendant toute la durée de la relation avec l'Entreprise et se poursuit après sa cessation, quelle qu'en soit la cause. Tout manquement est susceptible d'entraîner des sanctions disciplinaires, sans préjudice des actions civiles et pénales que l'Entreprise pourrait engager conformément à la législation en vigueur.",
            ]],
            ['10. Droits des personnes', [
                "Conformément à la législation applicable en matière de protection des données à caractère personnel, toute personne concernée dispose d'un droit d'accès, de rectification et, dans les limites des obligations légales de l'Entreprise, d'effacement et d'opposition à l'égard des données la concernant.",
                "Ces droits s'exercent $joindre. Une réponse est apportée dans un délai raisonnable ; l'Entreprise peut demander un justificatif d'identité.",
            ]],
            ['11. Modification de la politique', [
                "L'Entreprise peut modifier la présente politique, notamment pour tenir compte de l'évolution de l'Application ou de la réglementation. Toute nouvelle version est portée à la connaissance des Utilisateurs dans l'Application et doit être acceptée avant de poursuivre son utilisation.",
            ]],
            ['12. Droit applicable', [
                "La présente politique est régie par le droit de la République Démocratique du Congo, notamment l'ordonnance-loi n° 23/010 du 13 mars 2023 portant Code du numérique et la loi n° 015/2002 du 16 octobre 2002 portant Code du travail, telle que modifiée.",
                "Elle complète, sans s'y substituer, les obligations résultant du contrat de travail ou du contrat de prestation de l'Utilisateur et du règlement intérieur de l'Entreprise.",
            ]],
        ];
    }
}
