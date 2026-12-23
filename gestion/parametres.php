<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/permissions.php';
require_once __DIR__ . '/../auth/check_access.php';

if (empty($_SESSION['settings_csrf_token'])) {
    $_SESSION['settings_csrf_token'] = bin2hex(random_bytes(32));
}

$settings = [
    'school_name' => SCHOOL_NAME,
    'school_email' => SCHOOL_EMAIL,
    'school_phone' => SCHOOL_PHONE,
    'school_address' => SCHOOL_ADDRESS,
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!userCan('parametres', 'edit')) {
        http_response_code(403);
        exit('Accès refusé.');
    }

    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['settings_csrf_token'], $submittedToken)) {
        http_response_code(400);
        exit('La session du formulaire a expiré. Rechargez la page et réessayez.');
    }

    $submittedSettings = [
        'school_name' => $_POST['school_name'] ?? '',
        'school_email' => $_POST['school_email'] ?? '',
        'school_phone' => $_POST['school_phone'] ?? '',
        'school_address' => $_POST['school_address'] ?? '',
    ];

    foreach ($submittedSettings as $value) {
        if (!is_string($value)) {
            $error = 'Les paramètres reçus ne sont pas valides.';
            break;
        }
    }

    if ($error === '') {
        foreach ($submittedSettings as $key => $value) {
            $settings[$key] = trim($value);
        }
    }

    if ($error === '' && ($settings['school_name'] === '' || strlen($settings['school_name']) > 150)) {
        $error = 'Le nom de l’établissement est requis et ne doit pas dépasser 150 caractères.';
    } elseif ($error === '' && (!filter_var($settings['school_email'], FILTER_VALIDATE_EMAIL) || strlen($settings['school_email']) > 254)) {
        $error = 'Veuillez saisir une adresse e-mail valide.';
    } elseif ($error === '' && (strlen($settings['school_phone']) > 40 || strlen($settings['school_address']) > 255)) {
        $error = 'Le téléphone ou l’adresse dépasse la longueur autorisée.';
    }

    if ($error === '') {
        $settingsPath = __DIR__ . '/../config/school_settings.json';
        $settingsJson = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($settingsJson === false) {
            $error = 'Les paramètres n’ont pas pu être encodés.';
        } elseif (file_put_contents($settingsPath, $settingsJson . PHP_EOL, LOCK_EX) === false) {
            $error = 'Impossible d’enregistrer les paramètres. Vérifiez les droits d’écriture du dossier config.';
        } else {
            $_SESSION['settings_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['success'] = 'Les paramètres de l’établissement ont été enregistrés.';
            header('Location: ' . SITE_URL . '/gestion/parametres.php');
            exit;
        }
    }
}

$pageTitle = 'Paramètres de l’établissement';
ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-cog"></i> Paramètres de l’établissement</h2>
</div>

<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success" role="status">
        <?php echo htmlspecialchars($_SESSION['success'], ENT_QUOTES, 'UTF-8'); unset($_SESSION['success']); ?>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-school me-2"></i>Informations de l’établissement</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="<?php echo htmlspecialchars(SITE_URL . '/gestion/parametres.php', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['settings_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">

                    <div class="mb-3">
                        <label for="school_name" class="form-label">Nom de l’établissement</label>
                        <input type="text" class="form-control" id="school_name" name="school_name" maxlength="150" required
                               value="<?php echo htmlspecialchars($settings['school_name'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="school_email" class="form-label">Adresse e-mail</label>
                        <input type="email" class="form-control" id="school_email" name="school_email" maxlength="254" required
                               value="<?php echo htmlspecialchars($settings['school_email'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="school_phone" class="form-label">Téléphone</label>
                        <input type="tel" class="form-control" id="school_phone" name="school_phone" maxlength="40"
                               value="<?php echo htmlspecialchars($settings['school_phone'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="mb-4">
                        <label for="school_address" class="form-label">Adresse</label>
                        <input type="text" class="form-control" id="school_address" name="school_address" maxlength="255"
                               value="<?php echo htmlspecialchars($settings['school_address'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Enregistrer les paramètres
                    </button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-4 mt-4 mt-lg-0">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>À savoir</h5>
            </div>
            <div class="card-body">
                <p class="mb-2">Ces informations sont utilisées sur les reçus, les communications et les pages de l’établissement.</p>
                <p class="text-muted small mb-0">Les paramètres sont enregistrés dans un fichier local non publié sur GitHub.</p>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../views/template.php';
