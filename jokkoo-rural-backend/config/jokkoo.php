<?php

// Paramètres métier de Jokkoo Rural, tous pilotés par .env
return [
    // demo | prod : en prod, demo:reset et les comptes de démo sont désactivés
    'mode' => env('JOKKOO_MODE', 'demo'),
    'demo_password' => env('DEMO_PASSWORD', 'jokkoo-demo-2026'),

    'webhook_secret' => env('WEBHOOK_SECRET'),
    'sms_lang' => env('SMS_LANG', 'wo'),

    // Jours calendaires (à confirmer avec la mairie)
    'rappel_jours' => (int) env('RAPPEL_JOURS', 2),
    'escalade_jours' => (int) env('ESCALADE_JOURS', 5),
    'escalade_active' => filter_var(env('ESCALADE_ACTIVE', true), FILTER_VALIDATE_BOOLEAN),

    // Doublons de pannes rattachés automatiquement (même village, même équipement, dossier ouvert récent)
    'doublon_auto' => filter_var(env('DOUBLON_AUTO', true), FILTER_VALIDATE_BOOLEAN),
    'doublon_heures' => (int) env('DOUBLON_HEURES', 48),

    // Nombre de minutes que dure "1 jour" en démo ; null = temps réel
    'demo_time_scale' => env('DEMO_TIME_SCALE') ? (float) env('DEMO_TIME_SCALE') : null,

    'ai' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
        'confidence_min' => (float) env('AI_CONFIDENCE_MIN', 0.6),
        'timeout' => (int) env('AI_TIMEOUT', 10),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta'),
        // Budget de réflexion (gemini-2.5-flash : 0 = plus rapide et moins cher). Vide = paramètre non envoyé.
        'thinking_budget' => env('GEMINI_THINKING_BUDGET') === null || env('GEMINI_THINKING_BUDGET') === ''
            ? null : (int) env('GEMINI_THINKING_BUDGET'),
    ],

    // Village cité dans un SMS : similarité pg_trgm minimale (0 à 1) pour dire "c'est ce village"
    'village_similarite_min' => (float) env('VILLAGE_SIMILARITE_MIN', 0.45),

    // Fichier CSV des signalements de démo (fourni, non modifié)
    'demo_csv' => base_path('data/Jokkoo_Rural_donnees/3_demo/signalements_demo.csv'),
];
