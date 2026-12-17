<?php
declare(strict_types=1);

use TanaBus\Controller\AuthController;
use TanaBus\Controller\CatalogController;
use TanaBus\Controller\HistoryController;
use TanaBus\Controller\ItineraryController;
use TanaBus\Database;
use TanaBus\Router;

return static function (Router $r): void {
    $r->add('GET', '/health', function () {
        Database::pdo()->query('SELECT 1');
        return ['status' => 'ok'];
    });

    $r->add('GET', '/stats', fn() => (new CatalogController())->stats());

    // Lignes et stations (public)
    $r->add('GET', '/lines', fn() => (new CatalogController())->lines());
    $r->add('GET', '/lines/{id}', fn($p) => (new CatalogController())->line($p));
    $r->add('GET', '/stations', fn() => (new CatalogController())->stations());
    $r->add('GET', '/stations/nearby', fn() => (new CatalogController())->nearby());
    $r->add('GET', '/stations/{id}', fn($p) => (new CatalogController())->station($p));

    // Itinéraires (public ; enregistre l'historique si connecté)
    $r->add('GET', '/itinerary', fn() => (new ItineraryController())->search());

    // Compte
    $r->add('GET', '/auth/csrf', fn() => (new AuthController())->csrf());
    $r->add('GET', '/auth/me', fn() => (new AuthController())->me());
    $r->add('POST', '/auth/register', fn() => (new AuthController())->register());
    $r->add('POST', '/auth/login', fn() => (new AuthController())->login());
    $r->add('PATCH', '/auth/profile', fn() => (new AuthController())->updateProfile());
    $r->add('POST', '/auth/password', fn() => (new AuthController())->changePassword());
    $r->add('DELETE', '/auth/account', fn() => (new AuthController())->deleteAccount());
    $r->add('POST', '/auth/logout', fn() => (new AuthController())->logout());

    // Favoris et récents (connexion requise)
    $r->add('GET', '/favorites', fn() => (new HistoryController())->favorites());
    $r->add('POST', '/favorites', fn() => (new HistoryController())->addFavorite());
    $r->add('DELETE', '/favorites/{id}', fn($p) => (new HistoryController())->deleteFavorite($p));
    $r->add('GET', '/recent', fn() => (new HistoryController())->recents());
    $r->add('DELETE', '/recent', fn() => (new HistoryController())->clearRecents());
    $r->add('DELETE', '/recent/{id}', fn($p) => (new HistoryController())->deleteRecent($p));
};
