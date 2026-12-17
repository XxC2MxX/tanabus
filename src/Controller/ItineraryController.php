<?php
declare(strict_types=1);

namespace TanaBus\Controller;

use TanaBus\Auth;
use TanaBus\Database;
use TanaBus\Planner\ItineraryService;
use TanaBus\Repository\HistoryRepository;
use TanaBus\Request;

final class ItineraryController
{
    /**
     * GET /itinerary?from=<station>&to=<station>
     * ou  from_lat/from_lon et/ou to_lat/to_lon pour une position GPS.
     */
    public function search(): array
    {
        $from = $this->endpoint('from');
        $to = $this->endpoint('to');
        $maxRides = Request::queryInt('max_rides', 3, 1, 4);

        $result = ItineraryService::fromDatabase(Database::pdo())->find($from, $to, $maxRides);

        // historique : seulement pour un utilisateur connecté et un trajet station -> station
        $uid = Auth::userId();
        if ($uid !== null && $from['type'] === 'station' && $to['type'] === 'station' && $result['itineraries']) {
            (new HistoryRepository())->recordRecent($uid, $from['id'], $to['id']);
        }
        if (!$result['itineraries']) {
            $result['message'] = 'Aucun itinéraire trouvé avec ' . $maxRides . ' bus maximum.';
        }
        return $result;
    }

    private function endpoint(string $key): array
    {
        $id = Request::query($key);
        $hasPoint = Request::query($key . '_lat') !== null || Request::query($key . '_lon') !== null;
        if ($id !== null && !$hasPoint) {
            if (filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
                throw new ValidationException([$key => 'Identifiant de station invalide.']);
            }
            return ['type' => 'station', 'id' => (int) $id];
        }
        if ($hasPoint && $id === null) {
            [$lat, $lon] = Coordinates::parse($key . '_lat', $key . '_lon');
            return ['type' => 'point', 'lat' => $lat, 'lon' => $lon];
        }
        throw new ValidationException([$key => "Indiquez '$key' (station) ou '{$key}_lat' et '{$key}_lon' (position)."]);
    }
}
