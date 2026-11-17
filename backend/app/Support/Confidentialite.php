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
    public const VERSION = '2026-11';

    /** Date affichée de la version en vigueur. */
    public const DATE = '17 novembre 2026';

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

    /** Sections du texte : [titre, [paragraphes]]. Les mêmes pour la page web et l'écran mobile. */
    public static function sections(): array
    {
        $e = Erp::params();
        $entreprise = $e['entreprise'] ?: 'Shalom Ekenge Services';
        $contact = trim(implode(' · ', array_filter([$e['email'] ?? '', $e['telephone'] ?? '', $e['adresse'] ?? ''])));

        return [
            ['Qui est responsable de vos données', [
                "$entreprise est responsable des données traitées dans ".Erp::APPLICATION.", l'application de gestion interne de l'entreprise (web et mobile).",
                $contact ? "Contact : $contact." : "Contact : la direction de l'entreprise.",
            ]],
            ['Quelles données sont traitées', [
                "Vos données d'employé : nom, adresse e-mail professionnelle, profil et service, numéro WhatsApp si vous choisissez de le donner, mot de passe (enregistré sous une forme illisible) et réglages de double authentification.",
                "Votre activité dans l'application : saisies (demandes de dépense, courriers, tâches, temps passé, commentaires, photos d'intervention, mouvements de stock), et un journal des actions sensibles (qui a fait quoi, et quand).",
                "Les données techniques de connexion : date, adresse IP et navigateur de votre session, appareil utilisé pour l'application mobile.",
                "Les données des clients, prospects et fournisseurs de l'entreprise (noms, contacts, échanges, devis, factures), saisies dans le cadre de votre travail.",
            ]],
            ['Pourquoi', [
                "Gérer l'activité de l'entreprise : relation client, projets et chantiers, trésorerie, courrier, stock.",
                "Sécuriser l'application et l'argent de l'entreprise : contrôle des accès selon votre profil, double authentification, séparation des tâches sur les dépenses, journal des actions.",
                "Vous prévenir : rappels et notifications par e-mail, et par WhatsApp si vous l'avez activé.",
            ]],
            ['Qui y a accès', [
                "Chaque personne ne voit que ce que son profil autorise (principe du moindre privilège). Les droits sont fixés par la direction et l'administrateur.",
                "Les données ne sont ni vendues ni cédées. Elles sont hébergées par le prestataire d'hébergement de l'entreprise ; les e-mails passent par sa messagerie et, si l'entreprise l'a activé, les messages WhatsApp par le service WhatsApp Business de Meta.",
            ]],
            ['Combien de temps', [
                "Les données de gestion sont conservées tant qu'elles sont utiles à l'entreprise et à ses obligations comptables et légales.",
                'Les journaux techniques du serveur sont effacés après 14 jours, les sauvegardes après 14 jours (quotidiennes) ou 4 semaines (hebdomadaires), et les connexions mobiles expirent après 30 jours.',
                "À votre départ, votre compte est désactivé ; vos saisies restent rattachées à votre nom dans l'historique de l'entreprise.",
            ]],
            ['Sécurité', [
                'Connexion chiffrée (HTTPS), mots de passe protégés, double authentification, saisies hors ligne chiffrées sur le téléphone, sauvegardes régulières, et accès limités selon les profils.',
                "Ne partagez jamais votre mot de passe ni vos codes de double authentification. Signalez sans attendre la perte d'un téléphone à l'administrateur, qui pourra couper l'accès.",
            ]],
            ['Vos droits', [
                "Vous pouvez demander à consulter, corriger ou faire supprimer vos données personnelles, dans les limites des obligations de l'entreprise, conformément à la législation congolaise sur la protection des données personnelles.",
                $contact ? "Pour toute demande : $contact." : "Pour toute demande, adressez-vous à la direction ou à l'administrateur de l'application.",
            ]],
        ];
    }
}
