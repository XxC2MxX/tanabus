<?php
declare(strict_types=1);

namespace TanaBus\Controller;

use TanaBus\HttpException;
use TanaBus\Repository\LineRepository;
use TanaBus\Repository\StationRepository;
use TanaBus\Request;
use TanaBus\Response;

/** Lecture publique des lignes et des stations. */
final class CatalogController
{
    public function lines(): Response
    {
        $q = Request::query('q');
        return Response::cached((new LineRepository())->all($q !== null ? mb_substr(trim($q), 0, 50) : null));
    }

    public function stats(): Response
    {
        $db = \TanaBus\Database::pdo();
        return Response::cached([
            'stations' => (int) $db->query('SELECT COUNT(*) FROM stations')->fetchColumn(),
            'stops' => (int) $db->query('SELECT COUNT(*) FROM bus_stops')->fetchColumn(),
            'lines' => (int) $db->query('SELECT COUNT(DISTINCT line_number) FROM bus_lines')->fetchColumn(),
            'line_variants' => (int) $db->query('SELECT COUNT(*) FROM bus_lines')->fetchColumn(),
        ], 60);
    }

    public function line(array $p): Response
    {
        $line = (new LineRepository())->find((int) $p['id']);
        if ($line === null) {
            throw new HttpException(404, 'line_not_found', 'Ligne introuvable.');
        }
        return Response::cached($line);
    }

    public function stations(): Response
    {
        $q = mb_substr(trim(Request::query('q', '')), 0, 60);
        return Response::cached((new StationRepository())->search($q, Request::queryInt('limit', 10, 1, 50)), 60);
    }

    public function nearby(): array
    {
        [$lat, $lon] = Coordinates::parse('lat', 'lon');
        $radius = Request::queryInt('radius', 500, 50, 2000);
        return (new StationRepository())->nearby($lat, $lon, $radius, Request::queryInt('limit', 10, 1, 30));
    }

    public function station(array $p): Response
    {
        $repo = new StationRepository();
        $station = $repo->find((int) $p['id']);
        if ($station === null) {
            throw new HttpException(404, 'station_not_found', 'Station introuvable.');
        }
        $station['line_variants'] = $repo->linesOf($station['id']);
        return Response::cached($station);
    }
}
