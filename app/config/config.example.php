<?php
/* =============================================================================
   CMS — configuration
   -----------------------------------------------------------------------------
   Copy this file to  config.php  (same folder) and change it if you need to.
   config.php is NOT on GitHub (.gitignore), because it holds the MockGateway
   key. If config.php does not exist, the app uses this file, which works
   with a default XAMPP installation (MySQL user root, no password).
   ============================================================================= */
return [

    /* Database (XAMPP default: localhost, user root, empty password) */
    'db' => [
        'host'    => 'localhost',
        'port'    => 3306,
        'name'    => 'cms_g04',
        'user'    => 'root',
        'pass'    => '',
        'charset' => 'utf8mb4',
    ],

    'app' => [
        /* true while developing: API errors include the technical message.
           Set to false for the final delivery. */
        'debug'    => true,
        'timezone' => 'Europe/Lisbon',
        /* WP3: location of a courier who has not delivered anything yet (FEUP) */
        'base_location' => ['lat' => 41.177800, 'lng' => -8.597900],
        /* WP3: seconds a courier has to accept or decline an offer */
        'offer_seconds' => 60,
    ],

    /* OSRM — road distances and routes (no account needed) */
    'osrm' => [
        'base_url' => 'https://router.project-osrm.org',
    ],

    /* MockGateway — WP1 / WP4 payments. Ask the team for the slug and the
       sk_test_ key and paste them in YOUR config.php (never in this file). */
    'mockgateway' => [
        'base_url' => 'https://mockgateway.com',
        'slug'     => '',
        'api_key'  => '',
        'currency' => 'EUR',
        /* With no api_key, payments are simulated (confirmed at once) so the
           app still works; set to false to require the real MockGateway. */
        'simulate_without_key' => true,
    ],

    /* Uploaded files (e-POD signatures/photos, vehicle documents, WP5 codes) */
    'storage_path' => dirname(__DIR__, 2) . '/storage',
];
