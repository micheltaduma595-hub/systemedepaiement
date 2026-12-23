<?php
$localConfig = __DIR__ . '/local.php';
if (is_file($localConfig)) {
    require_once $localConfig;
}

$schoolSettingsPath = __DIR__ . '/school_settings.json';
$schoolSettings = [];
if (is_file($schoolSettingsPath)) {
    $schoolSettingsContent = file_get_contents($schoolSettingsPath);
    if ($schoolSettingsContent === false) {
        throw new RuntimeException('Impossible de lire la configuration de l’établissement.');
    }

    $schoolSettings = json_decode($schoolSettingsContent, true);
    if (!is_array($schoolSettings) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Le fichier de configuration de l’établissement est invalide.');
    }
}

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'ecole_paiement_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : (defined('LOCAL_DB_PASS') ? LOCAL_DB_PASS : ''));

define('SCHOOL_NAME', getenv('SCHOOL_NAME') ?: ($schoolSettings['school_name'] ?? 'INSTITUT TECHNIQUE SAINT COMBONI'));

define('SCHOOL_EMAIL', getenv('SCHOOL_EMAIL') ?: ($schoolSettings['school_email'] ?? 'micheltaduma595@gmail.com'));
define('SCHOOL_PHONE', getenv('SCHOOL_PHONE') ?: ($schoolSettings['school_phone'] ?? '+243830885323'));
define('SCHOOL_ADDRESS', getenv('SCHOOL_ADDRESS') ?: ($schoolSettings['school_address'] ?? 'Butembo, ville'));
define('SITE_URL', 'http://localhost/systemedepaiement');
$schoolPhoto = $schoolSettings['school_photo'] ?? '';
if (!is_string($schoolPhoto) || !preg_match('~^uploads/school/background-[a-f0-9]{32}\.(jpg|png|webp)$~', $schoolPhoto)) {
    $schoolPhoto = '';
}
define('SCHOOL_PHOTO', $schoolPhoto);
$schoolLogo = $schoolSettings['school_logo'] ?? '';
if (!is_string($schoolLogo) || !preg_match('~^uploads/school/logo-[a-f0-9]{32}\.(jpg|png|webp)$~', $schoolLogo)) {
    $schoolLogo = '';
}
define('SCHOOL_LOGO_PATH', $schoolLogo);
define('SCHOOL_LOGO', $schoolLogo === '' ? '' : SITE_URL . '/' . $schoolLogo);
define('PRIMARY_COLOR', '#031833');

date_default_timezone_set('Africa/Lubumbashi');
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);