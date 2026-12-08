<?php
/* =============================================================================
   CMS — API front controller
   -----------------------------------------------------------------------------
   Every request to /api/... arrives here (see .htaccess in this folder).
   This file only connects the layers:
     browser (Presentation) ──► Router ──► Controller (BLL) ──► Service (BLL)
                                                              └─► DAO (DAL) ──► MySQL
   and turns any error into a JSON answer, so the pages always get JSON back.
   ============================================================================= */

require dirname(__DIR__, 2) . '/app/bootstrap.php';

/* The path after /api/, e.g. "orders/1004/status".
   Works with the .htaccess rewrite (/api/orders) and without it
   (/api/index.php/orders). */
$uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri    = rawurldecode($uri);
$base   = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
$path   = (strpos($uri, $base) === 0) ? substr($uri, strlen($base)) : $uri;
$path   = preg_replace('#^/index\.php#', '', $path);

try {
    Router::dispatch(Request::method(), $path);
} catch (ApiException $e) {
    Response::error($e->getMessage(), $e->status(), $e->fields());
} catch (PDOException $e) {
    /* Database rule broken (e.g. duplicate e-mail, foreign key) or SQL error */
    $message = config('app.debug') ? 'Database error: ' . $e->getMessage() : 'Database error';
    Response::error($message, 500);
} catch (Throwable $e) {
    $message = config('app.debug')
        ? 'Server error: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'Server error';
    Response::error($message, 500);
}
