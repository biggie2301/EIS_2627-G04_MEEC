<?php
/* =============================================================================
   RoutingService — road distances and routes from OSRM.
   -----------------------------------------------------------------------------
   OSRM (Open Source Routing Machine) calculates the route by road between
   GPS points:  GET {osrm}/route/v1/driving/lng,lat;lng,lat;...
   Note: OSRM wants LONGITUDE first, then latitude.
   The answer gives the distance (metres), the duration (seconds) and, with
   geometries=geojson, the line of the route to draw on the Leaflet map.
   If OSRM cannot be reached (no internet, server busy), the service falls back
   to an ESTIMATE: straight-line (haversine) distance × 1.3, marked with
   source = "estimate", so the app keeps working during a demo.
   ============================================================================= */
class RoutingService
{
    private const ROAD_FACTOR = 1.3;
    private static array $cache = [];

    /** Straight-line distance in km between two GPS points (haversine formula). */
    public static function haversine(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    /**
     * Route through $points ([[lat, lng], ...], at least 2), in that order.
     * Returns distance_km, duration_min, geometry ([[lng, lat], ...] or null)
     * and source ("osrm" or "estimate").
     */
    public function route(array $points, bool $withGeometry = true): array
    {
        if (count($points) < 2) {
            throw new ApiException('A route needs at least two points', 422);
        }
        $coords = implode(';', array_map(function ($p) {
            return sprintf('%.6F,%.6F', $p[1], $p[0]);          // lng,lat
        }, $points));
        $key = $coords . ($withGeometry ? '|g' : '');
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }

        $url = rtrim(config('osrm.base_url'), '/') . '/route/v1/driving/' . $coords
             . ($withGeometry ? '?overview=full&geometries=geojson' : '?overview=false');
        try {
            $data = HttpClient::getJson($url);
            if (($data['code'] ?? '') !== 'Ok' || empty($data['routes'])) {
                throw new ApiException('OSRM found no road route between these points', 502);
            }
            $r = $data['routes'][0];
            $result = [
                'distance_km'  => round($r['distance'] / 1000, 2),
                'duration_min' => (int) round($r['duration'] / 60),
                'geometry'     => $withGeometry ? $r['geometry']['coordinates'] : null,
                'source'       => 'osrm',
            ];
        } catch (ApiException $e) {
            $km = 0;
            for ($i = 1; $i < count($points); $i++) {
                $km += self::haversine($points[$i - 1][0], $points[$i - 1][1], $points[$i][0], $points[$i][1]);
            }
            $km = round($km * self::ROAD_FACTOR, 2);
            $result = [
                'distance_km'  => $km,
                'duration_min' => (int) round($km / 30 * 60),          // ~30 km/h in town
                'geometry'     => $withGeometry ? array_map(function ($p) { return [$p[1], $p[0]]; }, $points) : null,
                'source'       => 'estimate',
                'warning'      => 'OSRM unavailable (' . $e->getMessage() . '): straight-line distance × 1.3 used',
            ];
        }
        return self::$cache[$key] = $result;
    }

    /** Road distance in km between two points. */
    public function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): array
    {
        return $this->route([[$lat1, $lng1], [$lat2, $lng2]], false);
    }
}
