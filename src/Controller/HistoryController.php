<?php
declare(strict_types=1);

namespace TanaBus\Controller;

use TanaBus\Auth;
use TanaBus\HttpException;
use TanaBus\Repository\HistoryRepository;
use TanaBus\Repository\StationRepository;
use TanaBus\Request;
use TanaBus\Response;

/** Favoris et trajets récents (connexion requise). */
final class HistoryController
{
    private HistoryRepository $repo;

    public function __construct()
    {
        $this->repo = new HistoryRepository();
    }

    public function favorites(): array
    {
        return $this->repo->favorites(Auth::requireUserId());
    }

    public function addFavorite(): Response
    {
        $uid = Auth::requireUserId();
        $in = Request::json();
        $from = $this->stationId($in['departure_station_id'] ?? null, 'departure_station_id');
        $to = $this->stationId($in['destination_station_id'] ?? null, 'destination_station_id');
        if ($from === $to) {
            throw new ValidationException(['destination_station_id' => 'Le départ et l\'arrivée doivent être différents.']);
        }
        $stations = new StationRepository();
        if (!$stations->exists($from) || !$stations->exists($to)) {
            throw new HttpException(404, 'station_not_found', 'Station introuvable.');
        }
        if ($this->repo->countFavorites($uid) >= $this->repo->maxFavorites()) {
            throw new HttpException(409, 'favorites_limit', 'Limite de ' . $this->repo->maxFavorites() . ' favoris atteinte.');
        }
        $created = $this->repo->addFavorite($uid, $from, $to);
        $all = $this->repo->favorites($uid);
        foreach ($all as $f) {
            if ($f['departure']['id'] === $from && $f['destination']['id'] === $to) {
                return new Response($f, $created ? 201 : 200);
            }
        }
        throw new \LogicException('Favori introuvable après insertion.');
    }

    public function deleteFavorite(array $p): array
    {
        if (!$this->repo->deleteFavorite(Auth::requireUserId(), (int) $p['id'])) {
            throw new HttpException(404, 'favorite_not_found', 'Favori introuvable.');
        }
        return ['deleted' => true];
    }

    public function recents(): array
    {
        return $this->repo->recents(Auth::requireUserId());
    }

    public function deleteRecent(array $p): array
    {
        if (!$this->repo->deleteRecent(Auth::requireUserId(), (int) $p['id'])) {
            throw new HttpException(404, 'recent_not_found', 'Trajet récent introuvable.');
        }
        return ['deleted' => true];
    }

    public function clearRecents(): array
    {
        $this->repo->clearRecents(Auth::requireUserId());
        return ['deleted' => true];
    }

    private function stationId(mixed $v, string $field): int
    {
        if (!is_int($v) && !(is_string($v) && ctype_digit($v))) {
            throw new ValidationException([$field => 'Identifiant de station invalide.']);
        }
        return (int) $v;
    }
}
