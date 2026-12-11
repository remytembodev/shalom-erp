<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Salle de réunion en ligne : serveur de conférence LiveKit (LiveKit Cloud ou installé sur un serveur à soi).
    // url = adresse wss://… donnée par LiveKit ; clé et secret = paire « API key / secret » du projet LiveKit.
    'livekit' => [
        'url' => env('LIVEKIT_URL'),
        'key' => env('LIVEKIT_API_KEY'),
        'secret' => env('LIVEKIT_API_SECRET'),
    ],

    'whatsapp' => [
        'mode' => env('WHATSAPP_MODE', 'log'), // log = rien n'est envoyé ; meta = API WhatsApp Cloud
        'token' => env('WHATSAPP_TOKEN'),
        'numero_id' => env('WHATSAPP_NUMERO_ID'),
        'modele' => env('WHATSAPP_MODELE', 'notification_erp'),
        'langue' => env('WHATSAPP_LANGUE', 'fr'),
        'version' => env('WHATSAPP_VERSION', 'v21.0'),
    ],

    // Notifications push : clés VAPID (facultatives, créées automatiquement sinon) et jeton d'accès Expo (facultatif)
    'webpush' => [
        'public' => env('WEBPUSH_PUBLIC_KEY'),
        'private' => env('WEBPUSH_PRIVATE_KEY'),
    ],
    'expo' => [
        'access_token' => env('EXPO_ACCESS_TOKEN'),
    ],

    // Liens qui ouvrent directement l'application mobile (invitation des clients). Facultatif : sans ces valeurs,
    // la page web du lien affiche un bouton « Ouvrir dans l'application ».
    // ANDROID_CERT_SHA256 : empreinte(s) SHA-256 du certificat de signature (Play Console > Intégrité de l'application),
    // séparées par des virgules. APPLE_TEAM_ID : identifiant d'équipe du compte Apple Developer.
    'application_mobile' => [
        'paquet' => env('ANDROID_PACKAGE', 'cd.shalomekenge.erp'),
        'android_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_CERT_SHA256', ''))))),
        'apple_team_id' => env('APPLE_TEAM_ID'),
        'ios_bundle' => env('IOS_BUNDLE_ID', 'cd.shalomekenge.erp'),
    ],

];
