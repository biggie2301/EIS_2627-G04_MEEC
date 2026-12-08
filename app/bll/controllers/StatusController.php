<?php
/* =============================================================================
   StatusController — setup check.
   -----------------------------------------------------------------------------
   GET /api/status            → PHP version, database connection, rows per table
   GET /api/status?external=1 → also checks that OSRM can be reached
   Open http://localhost/EIS_2627-G04_MEEC/public_html/api/status in the
   browser after importing database/cms.sql: "database": "connected" means
   Apache, PHP, MySQL and the database are all working.
   ============================================================================= */
class StatusController extends Controller
{
    public function routes(): array
    {
        return [
            ['GET', '', 'show'],
        ];
    }

    public function show(array $params): void
    {
        $result = [
            'app'      => 'CMS — Courier Management System (G04)',
            'php'      => PHP_VERSION,
            'config'   => is_file(APP_ROOT . '/config/config.php') ? 'config.php' : 'config.example.php (default)',
            'session'  => Auth::user() ? Auth::user()['email'] . ' (' . Auth::user()['role'] . ')' : 'not logged in',
            'database' => 'connected',
        ];
        $result += (new SystemDao())->info();

        if (Request::query('external')) {
            try {
                $feup = config('app.base_location');
                $url = sprintf(
                    '%s/route/v1/driving/%F,%F;%F,%F?overview=false',
                    rtrim(config('osrm.base_url'), '/'),
                    $feup['lng'], $feup['lat'], -8.611000, 41.148600
                );
                $osrm = HttpClient::getJson($url);
                $result['osrm'] = 'reachable (FEUP → Baixa: ' . round($osrm['routes'][0]['distance'] / 1000, 1) . ' km by road)';
            } catch (ApiException $e) {
                $result['osrm'] = 'NOT reachable: ' . $e->getMessage();
            }
            $result['mockgateway'] = config('mockgateway.api_key') ? 'key configured' : 'no key in config.php yet';
        }
        $this->ok($result);
    }
}
