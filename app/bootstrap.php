<?php
/* =============================================================================
   CMS — bootstrap
   -----------------------------------------------------------------------------
   Loaded first by every request (public_html/api/index.php). It:
     1. loads the configuration (config.php, or config.example.php if missing);
     2. registers the class autoloader, so a class like OrderDao is loaded
        from app/dal/OrderDao.php the first time it is used;
     3. sets the PHP timezone and starts the session (login state).
   ============================================================================= */

define('APP_ROOT', __DIR__);

/* 1. Configuration ------------------------------------------------------- */
$configFile = APP_ROOT . '/config/config.php';
if (!is_file($configFile)) {
    $configFile = APP_ROOT . '/config/config.example.php';
}
$GLOBALS['CMS_CONFIG'] = require $configFile;

/** Read a configuration value with "dot" keys, e.g. config('db.name'). */
function config(string $key, $default = null)
{
    $value = $GLOBALS['CMS_CONFIG'];
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/* 2. Autoloader: one class per file, file name = class name ------------- */
spl_autoload_register(function (string $class): void {
    $folders = ['core', 'dal', 'bll/services', 'bll/controllers'];
    foreach ($folders as $folder) {
        $file = APP_ROOT . '/' . $folder . '/' . $class . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

/* 3. Timezone and session ------------------------------------------------ */
date_default_timezone_set(config('app.timezone', 'Europe/Lisbon'));
Auth::startSession();
