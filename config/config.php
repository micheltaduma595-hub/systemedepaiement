<?php
$localConfig = __DIR__ . '/local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'ecole_paiement_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : (defined('LOCAL_DB_PASS') ? LOCAL_DB_PASS : ''));

// Modification ici : Le nom de l'école est désormais en majuscules
define('SCHOOL_NAME', 'INSTITUT TECHNIQUE SAINT COMBONI');

define('SCHOOL_EMAIL', 'micheltaduma595@gmail.com');
define('SCHOOL_PHONE', '+243830885323');
define('SCHOOL_ADDRESS', 'butembo ville');
define('SCHOOL_LOGO', 'logo.jpg');
define('PRIMARY_COLOR', '#031833');
define('SITE_URL', 'http://localhost/systemedepaiement');

date_default_timezone_set('Africa/Lubumbashi');
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);