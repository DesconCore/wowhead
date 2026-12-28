<?php

/**
 * Bootstrap for the Wowhead clone, updated for AzerothCore + current PHP.
 *
 * Changes from the 2011 loader:
 * - A missing configuration file now shows what to copy and edit,
 *   instead of a generic class-loading error.
 * - The log is initialized before the database is touched, so connection
 *   problems are written to _debug/tmp.dbg.
 * - The old self-test stopped the whole site when the wowhead_* tables
 *   were not imported yet. It is now a non-fatal setup check: the home
 *   page opens, and the warning is logged for the next install step.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
error_reporting(E_ALL);

define('WOW_DIRECTORY', dirname(dirname(__FILE__)));
define('DS', DIRECTORY_SEPARATOR);
define('INCLUDES_DIR',  WOW_DIRECTORY . DS . 'includes' . DS);
define('CLASSES_DIR',   INCLUDES_DIR . 'classes' . DS);
define('CONFIGS_DIR',   INCLUDES_DIR . 'configs' . DS);
define('LOCALES_DIR',   INCLUDES_DIR . 'locales' . DS);
define('TEMPLATES_DIR', INCLUDES_DIR . 'templates' . DS);

// Configuration files must exist before anything else can run.
$missingConfigs = array();
foreach (array('DatabaseConfig.php', 'WoWConfig.php') as $configFile) {
    if (!file_exists(CONFIGS_DIR . $configFile)) {
        $missingConfigs[] = $configFile;
    }
}
if ($missingConfigs) {
    $list = '';
    foreach ($missingConfigs as $configFile) {
        $list .= '<li>Copy <code>includes/configs/' . htmlspecialchars($configFile, ENT_QUOTES, 'UTF-8')
            . '.default</code> to <code>includes/configs/' . htmlspecialchars($configFile, ENT_QUOTES, 'UTF-8')
            . '</code> and edit the values inside.</li>';
    }
    die('<strong>Wowhead is not configured yet.</strong><ul>' . $list
        . '</ul>See INSTALL-AZEROTHCORE.md for the full steps, then refresh this page.');
}

$coreFiles = array(
    array('title' => 'Revision Holder File',        'path' => INCLUDES_DIR . 'revision_nr.php'),
    array('title' => 'Core Defines File',           'path' => INCLUDES_DIR . 'SharedDefines.php'),
    array('title' => 'Database Configuration File', 'path' => CONFIGS_DIR . 'DatabaseConfig.php'),
    array('title' => 'Core Configuration File',     'path' => CONFIGS_DIR . 'WoWConfig.php'),
    array('title' => 'Debug Log Class File',        'path' => CLASSES_DIR . 'libs' . DS . 'log.php'),
    array('title' => 'MySQL Database Class File',   'path' => CLASSES_DIR . 'libs' . DS . 'mysqldatabase.php'),
    array('title' => 'Database Class File',         'path' => CLASSES_DIR . 'class.db.php',
          'postLoadEventClass' => 'DB', 'postLoadEventMethod' => 'LoadConfigs'),
    array('title' => 'Core Class File',             'path' => CLASSES_DIR . 'class.wow.php'),
    array('title' => 'Locale Manager Class File',   'path' => CLASSES_DIR . 'class.locale.php'),
    array('title' => 'Template Manager Class File', 'path' => CLASSES_DIR . 'class.template.php'),
);

$dataFiles = array(
    array('title' => 'Character Classes File', 'path' => INCLUDES_DIR . 'data' . DS . 'data.classes.php'),
    array('title' => 'Character Races File',   'path' => INCLUDES_DIR . 'data' . DS . 'data.races.php'),
);

if (!@include(INCLUDES_DIR . 'ClassesLoader.php')) {
    die('<strong>Fatal Error:</strong> ClassesLoader.php file was not found, unable to run!');
}

LoadClasses($coreFiles);
LoadClasses($dataFiles);

spl_autoload_register('WoW_Autoload');

function WoW_Autoload($className)
{
    $name = strtolower(str_replace('WoW_', '', $className));
    $file = CLASSES_DIR . 'class.' . $name . '.php';
    if (file_exists($file)) {
        include($file);
    }
    // Unknown classes are left to PHP, which reports the real class name
    // instead of the old generic autoload message.
}

WoW_Log::Initialize(WoWConfig::$UseLog, WoWConfig::$LogLevel);

// Locale from the query string, then the cookie, then the config default.
if (isset($_GET['locale'])) {
    $localeId = WoW_Locale::GetLocaleIDForLocale($_GET['locale']);
    if ($localeId !== false && WoW_Locale::IsLocale($_GET['locale'], $localeId)) {
        WoW_Locale::SetLocale($_GET['locale'], $localeId);
        if (isset($_SERVER['HTTP_REFERER'])) {
            header('Location: ' . $_SERVER['HTTP_REFERER']);
            exit;
        }
        header('Location: ' . WoWConfig::$WoW_Path . '/');
        exit;
    }
}

if (isset($_COOKIE['wow_locale'], $_COOKIE['wow_locale_id'])
    && WoW_Locale::IsLocale($_COOKIE['wow_locale'], $_COOKIE['wow_locale_id'])) {
    WoW_Locale::SetLocale($_COOKIE['wow_locale'], $_COOKIE['wow_locale_id']);
} else {
    WoW_Locale::SetLocale(WoWConfig::$DefaultLocale, WoWConfig::$DefaultLocaleID);
}

// Non-fatal setup check. The wowhead_* tables are imported in a later
// step; until then the site still opens and the warning goes to the log.
$GLOBALS['WOWHEAD_SETUP_WARNINGS'] = array();
$worldDb = DB::World();
if (!$worldDb || !$worldDb->TestLink()) {
    $GLOBALS['WOWHEAD_SETUP_WARNINGS'][] = 'Cannot connect to the world database. Check includes/configs/DatabaseConfig.php.';
} else {
    $dbRevision = $worldDb->selectCell('SELECT `revision` FROM `DBPREFIX_db_version` LIMIT 1');
    if ($dbRevision === false || $dbRevision === null) {
        $GLOBALS['WOWHEAD_SETUP_WARNINGS'][] = 'The wowhead_* tables are not imported into the world database yet.';
    } elseif ((int) $dbRevision !== DB_VERSION) {
        $GLOBALS['WOWHEAD_SETUP_WARNINGS'][] = 'The wowhead_* tables are at revision ' . $dbRevision
            . ', this code expects revision ' . DB_VERSION . '.';
    }
}
foreach ($GLOBALS['WOWHEAD_SETUP_WARNINGS'] as $warning) {
    WoW_Log::WriteError('Setup check: %s', $warning);
}

if (isset($_GET['_DISPLAYVERSION_'])) {
    die((string) WOW_REVISION);
}
