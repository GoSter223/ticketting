<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Services;

class ApiKeyFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return;
        }

        $expectedKey = env('IT_API_KEY', 'IT-SUPPORT-LOCAL-2026');
        if ($expectedKey === '' || $expectedKey === null) {
            return;
        }

        $providedKey = $request->getHeaderLine('X-API-KEY');
        if ($providedKey === '') {
            $providedKey = (string) ($request->getGet('api_key') ?? '');
        }

        if (! hash_equals((string) $expectedKey, (string) $providedKey)) {
            return Services::response()
                ->setStatusCode(401)
                ->setJSON([
                    'status'  => 'error',
                    'message' => 'Unauthorized: API Key tidak valid atau belum dikirim pada header X-API-KEY.',
                ]);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // Tidak perlu aksi setelah response
    }
}
