<?php
/**
 * MODELE de configuration.
 *
 * 1. Copiez ce fichier en  config/config.local.php  sur le serveur.
 * 2. Remplissez les vraies valeurs.
 * 3. Ne commitez JAMAIS config.local.php (il est dans .gitignore).
 *
 * Les variables d'environnement (DB_HOST, DB_NAME, DB_USER, DB_PASS, APP_ENV...)
 * sont aussi lues si elles existent, et ont priorite sur ce fichier.
 */
return [
    // 'production' : erreurs masquees, HTTPS force, HSTS actif.
    // 'development' : erreurs affichees (a utiliser uniquement en local).
    'app_env' => 'production',

    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'name' => 'NOM_DE_LA_BASE',
        'user' => 'UTILISATEUR',
        'pass' => 'MOT_DE_PASSE',
    ],

    'security' => [
        // Redirige automatiquement HTTP -> HTTPS (laisser true si le SSL est actif).
        'force_https' => true,

        // 'enforce' | 'report-only' | 'off'
        'csp_mode' => 'enforce',

        // Mettre true UNIQUEMENT si le site est derriere Cloudflare / un proxy de confiance.
        'trust_proxy' => false,

        // Limite globale : requetes PHP max par IP et par minute.
        'rate_limit_per_minute' => 300,

        // Connexion admin : tentatives max avant blocage, et duree du blocage (secondes).
        'login_max_attempts' => 5,
        'login_lockout_seconds' => 900,

        // Session admin : deconnexion apres inactivite (secondes) et duree max absolue.
        'session_idle_timeout' => 1800,
        'session_absolute_timeout' => 28800,

        // Optionnel : liste d'IP autorisees a ouvrir /admin (vide = toutes).
        'admin_ip_allowlist' => [],
    ],

    // Duree du cache des contenus publics (secondes). 0 = desactive.
    'cache_ttl' => 300,
];
