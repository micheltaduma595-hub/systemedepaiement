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
    'school_photo' => SCHOOL_PHOTO,
    'school_logo' => SCHOOL_LOGO_PATH,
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

    $uploadedSchoolImages = [];
    $imageInputs = [
        'school_photo' => [
            'prefix' => 'background',
            'max_size' => 10 * 1024 * 1024,
            'label' => 'photo de fond',
            'size_error' => 'La photo de fond ne doit pas dépasser 10 Mo.',
        ],
        'school_logo' => [
            'prefix' => 'logo',
            'max_size' => 1024 * 1024,
            'label' => 'logo',
            'size_error' => 'Le logo ne doit pas dépasser 1 Mo.',
        ],
    ];

    foreach ($imageInputs as $field => $imageConfig) {
        if ($error !== '' || !isset($_FILES[$field])) {
            continue;
        }

        $image = $_FILES[$field];
        if (
            !is_array($image)
            || !isset($image['error'], $image['size'], $image['tmp_name'])
            || !is_int($image['error'])
            || !is_int($image['size'])
            || !is_string($image['tmp_name'])
        ) {
            $error = 'Le fichier image envoyé n’est pas valide.';
            break;
        }
        if ($image['error'] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($image['error'] === UPLOAD_ERR_INI_SIZE || $image['error'] === UPLOAD_ERR_FORM_SIZE) {
            $error = $imageConfig['size_error'];
            break;
        }
        if ($image['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($image['tmp_name'])) {
            $error = 'Le ' . $imageConfig['label'] . ' n’a pas pu être téléversé.';
            break;
        }
        if ($image['size'] > $imageConfig['max_size']) {
            $error = $imageConfig['size_error'];
            break;
        }

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($image['tmp_name']);
        $imageInfo = getimagesize($image['tmp_name']);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if ($imageInfo === false || !isset($allowedTypes[$mimeType]) || $imageInfo['mime'] !== $mimeType) {
            $error = 'Choisissez une image JPG, PNG ou WEBP valide pour le ' . $imageConfig['label'] . '.';
            break;
        }

        $uploadDirectory = __DIR__ . '/../uploads/school';
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            $error = 'Impossible de créer le dossier des images de l’établissement.';
            break;
        }

        $fileName = $imageConfig['prefix'] . '-' . bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
        $absolutePath = $uploadDirectory . '/' . $fileName;
        $relativePath = 'uploads/school/' . $fileName;
        if (!move_uploaded_file($image['tmp_name'], $absolutePath)) {
            $error = 'Impossible d’enregistrer le ' . $imageConfig['label'] . '.';
            break;
        }

        $settings[$field] = $relativePath;
        $uploadedSchoolImages[$field] = [
            'path' => $relativePath,
            'absolute_path' => $absolutePath,
        ];
    }

    if ($error === '') {
        $settingsPath = __DIR__ . '/../config/school_settings.json';
        $settingsJson = json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($settingsJson === false) {
            $error = 'Les paramètres n’ont pas pu être encodés.';
        } elseif (file_put_contents($settingsPath, $settingsJson . PHP_EOL, LOCK_EX) === false) {
            $error = 'Impossible d’enregistrer les paramètres. Vérifiez les droits d’écriture du dossier config.';
        } else {
            foreach ($uploadedSchoolImages as $field => $uploadedImage) {
                $oldPath = $field === 'school_photo' ? SCHOOL_PHOTO : SCHOOL_LOGO_PATH;
                $prefix = $imageInputs[$field]['prefix'];
                if (is_string($oldPath) && preg_match('~^uploads/school/' . $prefix . '-[a-f0-9]{32}\.(jpg|png|webp)$~', $oldPath)) {
                    $oldAbsolutePath = __DIR__ . '/../' . $oldPath;
                    if (is_file($oldAbsolutePath) && !unlink($oldAbsolutePath)) {
                        error_log('Could not remove previous school image: ' . $field);
                    }
                }
            }
            $_SESSION['settings_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['success'] = 'Les paramètres de l’établissement ont été enregistrés.';
            header('Location: ' . SITE_URL . '/gestion/parametres.php');
            exit;
        }
    }

    if ($error !== '') {
        foreach ($uploadedSchoolImages as $field => $uploadedImage) {
            if (is_file($uploadedImage['absolute_path']) && !unlink($uploadedImage['absolute_path'])) {
                error_log('Could not remove incomplete school image upload: ' . $field);
            }
        }
        $settings['school_photo'] = SCHOOL_PHOTO;
        $settings['school_logo'] = SCHOOL_LOGO_PATH;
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
                <form method="POST" enctype="multipart/form-data" action="<?php echo htmlspecialchars(SITE_URL . '/gestion/parametres.php', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['settings_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="MAX_FILE_SIZE" value="10485760">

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
                    <div class="mb-4">
                        <label for="school_photo" class="form-label">Photo de fond de la page d’accueil</label>
                        <?php if ($settings['school_photo'] !== ''): ?>
                            <div class="mb-2">
                                <img src="<?php echo htmlspecialchars(SITE_URL . '/' . $settings['school_photo'], ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="Photo actuelle de l’établissement" class="img-fluid rounded" style="max-height:180px">
                            </div>
                        <?php endif; ?>
                        <input type="file" class="form-control" id="school_photo" name="school_photo"
                               accept="image/jpeg,image/png,image/webp">
                    </div>
                    <div class="mb-4">
                        <label for="school_logo" class="form-label">Logo de l’établissement</label>
                        <?php if ($settings['school_logo'] !== ''): ?>
                            <div class="mb-2">
                                <img src="<?php echo htmlspecialchars(SITE_URL . '/' . $settings['school_logo'], ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="Logo actuel de l’établissement" style="max-width:180px;max-height:100px;object-fit:contain">
                            </div>
                        <?php endif; ?>
                        <input type="file" class="form-control" id="school_logo" name="school_logo"
                               accept="image/jpeg,image/png,image/webp">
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
