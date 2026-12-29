<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// =========================================================================
// PORTAL WEBSITE USER PERUSAHAAN (IT PROBLEM & REQUEST PROGRAM)
// =========================================================================
$routes->get('/', 'PortalController::index');
$routes->post('ticket/submit', 'PortalController::submit');
$routes->get('request-program', 'ProgramRequestController::index');
$routes->get('request-program/list', 'ProgramRequestController::list');
$routes->post('request-program/submit', 'ProgramRequestController::submit');

// =========================================================================
// REST API UNTUK KOMUNIKASI WEBSITE <-> APLIKASI DESKTOP IT WINDOWS 11
// =========================================================================
$routes->group('api', static function (RouteCollection $routes) {
    // Endpoint publik untuk cek koneksi, tampilan papan antrian live & deteksi perangkat
    $routes->get('health', 'Api\TicketApiController::health');
    $routes->get('queue/live', 'PortalController::liveQueue');
    $routes->get('program-requests/live', 'ProgramRequestController::liveQueue');
    $routes->get('device/detect', 'PortalController::detectDevice');

    // Preflight CORS
    $routes->options('(:any)', static function () {
        return service('response')->setStatusCode(204);
    });

    // Endpoint terproteksi API Key untuk Aplikasi Desktop IT Support
    $routes->group('', ['filter' => 'apikey'], static function (RouteCollection $routes) {
        $routes->get('tickets/summary', 'Api\TicketApiController::summary');
        $routes->get('tickets/export', 'Api\TicketApiController::exportCsv');
        $routes->post('tickets/bulk-delete', 'Api\TicketApiController::bulkDelete');
        $routes->get('tickets', 'Api\TicketApiController::index');
        $routes->post('tickets', 'Api\TicketApiController::create');
        $routes->get('tickets/(:num)', 'Api\TicketApiController::show/$1');
        $routes->delete('tickets/(:num)', 'Api\TicketApiController::delete/$1');
        $routes->post('tickets/(:num)/delete', 'Api\TicketApiController::delete/$1');
        $routes->post('tickets/(:num)/start', 'Api\TicketApiController::start/$1');
        $routes->post('tickets/(:num)/status', 'Api\TicketApiController::updateStatus/$1');
        $routes->post('tickets/(:num)/complete', 'Api\TicketApiController::complete/$1');
        $routes->post('tickets/(:num)/reopen', 'Api\TicketApiController::reopen/$1');
        $routes->get('knowledge-base', 'Api\TicketApiController::knowledgeBase');

        // Request Program (Form App Request)
        $routes->get('program-requests/summary', 'Api\ProgramRequestApiController::summary');
        $routes->get('program-requests/export', 'Api\ProgramRequestApiController::export');
        $routes->get('program-requests', 'Api\ProgramRequestApiController::index');
        $routes->get('program-requests/(:num)', 'Api\ProgramRequestApiController::show/$1');
        $routes->post('program-requests/(:num)/status', 'Api\ProgramRequestApiController::updateStatus/$1');
        $routes->post('program-requests/(:num)/complete', 'Api\ProgramRequestApiController::complete/$1');
        $routes->delete('program-requests/(:num)', 'Api\ProgramRequestApiController::delete/$1');
        $routes->post('program-requests/(:num)/delete', 'Api\ProgramRequestApiController::delete/$1');
    });
});
