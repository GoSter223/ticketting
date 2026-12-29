<?php

use CodeIgniter\Boot;
use Config\Paths;

/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.2'; // If you update this, don't forget to update `spark`.
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    $message = sprintf(
        'Your PHP version must be %s or higher to run CodeIgniter. Current version: %s',
        $minPhpVersion,
        PHP_VERSION,
    );

    header('HTTP/1.1 503 Service Unavailable.', true, 503);
    echo $message;

    exit(1);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

// Path to the front controller (this file)
define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);

// Ensure the current directory is pointing to the front controller's directory
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}

/*
 *---------------------------------------------------------------
 * ISOLATE ENVIRONMENT FROM OTHER APPS ON SHARED APACHE/XAMPP
 *---------------------------------------------------------------
 * Di Apache Windows (XAMPP/Laragon), semua website berjalan dalam
 * 1 proses httpd.exe yang sama sehingga putenv()/getenv() dari
 * aplikasi CI4 lain dapat mencemari $_ENV/$_SERVER. Bersihkan
 * key CI4 asing dari superglobal per-request ini (tanpa mengubah
 * putenv global) lalu muat .env milik aplikasi ini saja.
 */
(static function (): void {
    $leakedPattern = '/^(CI_ENVIRONMENT|IT_API_KEY|Config\\\\|[a-z]+(\.[A-Za-z0-9_]+)+|(app|database|session|cookie|security|cache|logger|encryption|email|honeypot|pager|toolbar|curlrequest|contentsecuritypolicy|migrations|kint|views)_)/i';

    foreach (array_keys($_ENV) as $key) {
        if (preg_match($leakedPattern, (string) $key)) {
            unset($_ENV[$key]);
        }
    }
    foreach (array_keys($_SERVER) as $key) {
        if (preg_match($leakedPattern, (string) $key)) {
            unset($_SERVER[$key]);
        }
    }

    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (! is_file($envFile) || ! is_readable($envFile)) {
        return;
    }

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (! is_array($lines)) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || ! str_contains($trimmed, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $trimmed, 2);
        $name           = trim(preg_replace('/^export[ \t]+/', '', trim($name)), '\'"');
        $value          = trim($value);
        if ($name === '') {
            continue;
        }
        if (
            strlen($value) >= 2
            && (
                ($value[0] === '\'' && $value[-1] === '\'')
                || ($value[0] === '"' && $value[-1] === '"')
            )
        ) {
            $value = substr($value, 1, -1);
        } elseif (str_contains($value, ' #')) {
            $value = trim(explode(' #', $value, 2)[0]);
        }

        $_ENV[$name]    = $value;
        $_SERVER[$name] = $value;
    }
})();

/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION
 *---------------------------------------------------------------
 * This process sets up the path constants, loads and registers
 * our autoloader, along with Composer's, loads our constants
 * and fires up an environment-specific bootstrapping.
 */

// LOAD OUR PATHS CONFIG FILE
// This is the line that might need to be changed, depending on your folder structure.
require FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder

$paths = new Paths();

// LOAD THE FRAMEWORK BOOTSTRAP FILE
require $paths->systemDirectory . '/Boot.php';

exit(Boot::bootWeb($paths));
