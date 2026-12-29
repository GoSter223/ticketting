<?php

namespace Config\Traits;

/**
 * Mengisolasi pembacaan environment config agar aplikasi ini tidak terpengaruh
 * oleh `putenv()` / `getenv()` global proses Apache (XAMPP/Laragon Windows)
 * yang berasal dari website CodeIgniter 4 lain di server yang sama.
 */
trait IsolatedEnvTrait
{
    /**
     * Hanya membaca dari $_ENV dan $_SERVER per-request (yang sudah dibersihkan
     * dan diisi dari .env milik aplikasi ini di public/index.php), tanpa fallback
     * ke getenv() global proses Apache.
     *
     * @return string|null
     */
    protected function getEnvValue(string $property, string $prefix, string $shortPrefix)
    {
        $shortPrefix        = ltrim($shortPrefix, '\\');
        $underscoreProperty = str_replace('.', '_', $property);

        $candidates = [
            "{$shortPrefix}.{$property}",
            "{$shortPrefix}_{$underscoreProperty}",
            "{$prefix}.{$property}",
            "{$prefix}_{$underscoreProperty}",
        ];

        foreach ($candidates as $key) {
            if (array_key_exists($key, $_ENV)) {
                return $_ENV[$key];
            }

            if (array_key_exists($key, $_SERVER)) {
                return $_SERVER[$key];
            }
        }

        return null;
    }
}
