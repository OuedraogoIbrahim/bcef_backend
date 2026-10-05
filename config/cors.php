<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    |
    | Les routes métier de BCEF sont montées sous le préfixe `v1/*`
    | (voir bootstrap/app.php) et non sous `api/*`. Le chemin `v1/*` doit donc
    | être déclaré ici, sinon le navigateur bloque toutes les requêtes du
    | frontend Vite (http://localhost:5173) faute d'en-têtes CORS.
    |
    */

    'paths' => ['api/*', 'v1/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    // Origines du frontend autorisées (dev local + production).
    'allowed_origins' => [
        'http://localhost:5173',
        'http://127.0.0.1:5173',
        'http://localhost',
        'https://ctel.bcef.bf',
        'https://ctelexpertise.com',
        // 'https://www.ctelexpertise.com',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    // L'authentification se fait par token Bearer (Sanctum), pas par cookie.
    'supports_credentials' => false,

];
