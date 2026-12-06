<?php
declare(strict_types=1);

/*
 * SocialMediaLoader — Bootstrap: Autoloader, Config, Fehlerbehandlung.
 * Config-Datei: config.php im Repo-Root, Pfad überschreibbar per Env SMF_CONFIG
 * (wird von tests/smoke.php genutzt).
 */

error_reporting(E_ALL);
ini_set('display_errors', '0'); // im Log lassen, nie ausgeben (Feed-Inhalte sind fremde Daten)
ini_set('log_errors', '1');

spl_autoload_register(static function (string $class): void {
    $prefix = 'SMF\\';
    if (str_starts_with($class, $prefix)) {
        $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) {
            require $path;
        }
    }
});

function smf_config(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $file = getenv('SMF_CONFIG') ?: dirname(__DIR__) . '/config.php';
        if (!is_file($file)) {
            http_response_code(500);
            exit('config.php fehlt — bitte config.sample.php nach config.php kopieren und anpassen.');
        }
        $cfg = require $file;
        if (!is_array($cfg)) {
            http_response_code(500);
            exit('config.php muss ein Array zurückgeben.');
        }
    }
    return $cfg;
}
