<?php
/**
 * Point d'entree commun : a inclure en tout premier dans chaque script PHP accessible.
 * Charge la configuration, le cache et active la couche de securite.
 */
if (defined('APP_ROOT')) {
    return;
}

define('APP_ROOT', dirname(__DIR__));

require_once APP_ROOT . '/app/Core/Config.php';
require_once APP_ROOT . '/app/Core/Cache.php';
require_once APP_ROOT . '/app/Core/Security.php';

mb_internal_encoding('UTF-8');
date_default_timezone_set('Africa/Kinshasa');

Security::boot();

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Security::csrfField();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Security::csrfToken();
    }
}

/** Interdit l'execution d'un script de maintenance via le navigateur. */
if (!function_exists('cli_only')) {
    function cli_only(): void
    {
        if (PHP_SAPI !== 'cli') {
            Security::log('cli-script-web-access');
            Security::abort(404);
        }
    }
}
