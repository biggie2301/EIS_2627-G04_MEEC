<?php
/* =============================================================================
   RoutingController — road route for the Leaflet maps (through OSRM).
   GET /api/routing?points=41.1778,-8.5979;41.1486,-8.611[;...]
       → {distance_km, duration_min, geometry: [[lng,lat],...], source}
   The maps call our API instead of OSRM directly, so every external call goes
   through the server (and the fallback estimate works the same everywhere).
   ============================================================================= */
class RoutingController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'route'],
        ];
    }

    public function route(array $params): void
    {
        $this->user();
        $points = [];
        foreach (explode(';', (string) Request::query('points', '')) as $pair) {
            $parts = explode(',', $pair);
            if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])
                || abs((float) $parts[0]) > 90 || abs((float) $parts[1]) > 180) {
                throw new ApiException('points must be "lat,lng;lat,lng;..."', 422);
            }
            $points[] = [(float) $parts[0], (float) $parts[1]];
        }
        if (count($points) < 2 || count($points) > 25) {
            throw new ApiException('Send between 2 and 25 points', 422);
        }
        $this->ok((new RoutingService())->route($points));
    }
}
