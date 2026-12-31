<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . SITE_URL . '/auth/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
if ($userId < 1) {
    http_response_code(401);
    exit('Session utilisateur invalide.');
}

$db = Database::getInstance()->getConnection();
$statement = $db->prepare(
    'SELECT id, nom, email, telephone, photo_profil FROM utilisateurs WHERE id = ? AND actif = 1'
);
$statement->execute([$userId]);
$profile = $statement->fetch(PDO::FETCH_ASSOC);

if (!$profile) {
    http_response_code(404);
    exit('Ce compte utilisateur est introuvable ou désactivé.');
}

$_SESSION['user_photo'] = $profile['photo_profil'];

if (empty($_SESSION['profile_csrf_token'])) {
    $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
}

$error = '';
if (isset($_SESSION['profile_success'])) {
    $success = $_SESSION['profile_success'];
    unset($_SESSION['profile_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken) || !hash_equals($_SESSION['profile_csrf_token'], $submittedToken)) {
        http_response_code(400);
        exit('La session du formulaire a expiré. Rechargez la page et réessayez.');
    }

    $nom = $profile['nom'];
    $email = $profile['email'];
    $telephone = $profile['telephone'] ?? '';

    $submittedName = $_POST['nom'] ?? '';
    $submittedEmail = $_POST['email'] ?? '';
    $submittedPhone = $_POST['telephone'] ?? '';
    if (!is_string($submittedName) || !is_string($submittedEmail) || !is_string($submittedPhone)) {
        $error = 'Les informations reçues ne sont pas valides.';
    } else {
        $nom = trim($submittedName);
        $email = trim($submittedEmail);
        $telephone = trim($submittedPhone);

        if ($nom === '' || strlen($nom) > 100) {
            $error = 'Le nom est obligatoire et ne doit pas dépasser 100 caractères.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            $error = 'Veuillez saisir une adresse e-mail valide.';
        } elseif (strlen($telephone) > 20) {
            $error = 'Le numéro de téléphone ne doit pas dépasser 20 caractères.';
        }
    }

    if ($error === '') {
        $emailCheck = $db->prepare('SELECT id FROM utilisateurs WHERE email = ? AND id <> ? LIMIT 1');
        $emailCheck->execute([$email, $userId]);
        if ($emailCheck->fetchColumn()) {
            $error = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
        }
    }

    $newPhotoPath = null;
    $newPhotoAbsolutePath = null;
    if ($error === '' && isset($_FILES['photo_profil'])) {
        $photo = $_FILES['photo_profil'];
        if (!is_array($photo) || !isset($photo['error'], $photo['size'], $photo['tmp_name'])) {
            $error = 'Le fichier envoyé n’est pas valide.';
        } elseif ($photo['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($photo['error'] === UPLOAD_ERR_INI_SIZE || $photo['error'] === UPLOAD_ERR_FORM_SIZE) {
                $error = 'La photo ne doit pas dépasser 10 Mo.';
            } elseif ($photo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($photo['tmp_name'])) {
                $error = 'La photo n’a pas pu être téléversée.';
            } elseif ($photo['size'] > 10 * 1024 * 1024) {
                $error = 'La photo ne doit pas dépasser 10 Mo.';
            } else {
                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mimeType = $fileInfo->file($photo['tmp_name']);
                $imageInfo = getimagesize($photo['tmp_name']);
                $allowedTypes = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                ];

                if ($imageInfo === false || !isset($allowedTypes[$mimeType]) || $imageInfo['mime'] !== $mimeType) {
                    $error = 'Choisissez une image JPG, PNG ou WEBP valide.';
                } else {
                    $uploadDirectory = dirname(__DIR__) . '/uploads/profiles';
                    if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                        $error = 'Impossible de créer le dossier des photos de profil.';
                    } else {
                        $fileName = 'user-' . $userId . '-' . bin2hex(random_bytes(16)) . '.' . $allowedTypes[$mimeType];
                        $newPhotoAbsolutePath = $uploadDirectory . '/' . $fileName;
                        $newPhotoPath = 'uploads/profiles/' . $fileName;

                        if (!move_uploaded_file($photo['tmp_name'], $newPhotoAbsolutePath)) {
                            $error = 'Impossible d’enregistrer la photo de profil.';
                            $newPhotoAbsolutePath = null;
                            $newPhotoPath = null;
                        }
                    }
                }
            }
        }
    }

    if ($error === '') {
        $photoPath = $newPhotoPath ?? $profile['photo_profil'];
        try {
            $update = $db->prepare(
                'UPDATE utilisateurs SET nom = ?, email = ?, telephone = ?, photo_profil = ? WHERE id = ?'
            );
            $update->execute([$nom, $email, $telephone === '' ? null : $telephone, $photoPath, $userId]);
        } catch (PDOException $exception) {
            if ($newPhotoAbsolutePath !== null && is_file($newPhotoAbsolutePath)) {
                unlink($newPhotoAbsolutePath);
            }
            error_log('Profile update failed for user ' . $userId . ': ' . $exception->getMessage());
            $error = 'Le profil n’a pas pu être enregistré. Vérifiez vos informations et réessayez.';
        }

        if ($error === '') {
            $oldPhotoPath = $profile['photo_profil'];
            if (
                $newPhotoPath !== null
                && is_string($oldPhotoPath)
                && preg_match('~^uploads/profiles/user-' . $userId . '-[a-f0-9]{32}\.(jpg|png|webp)$~', $oldPhotoPath)
            ) {
                $oldPhotoAbsolutePath = dirname(__DIR__) . '/' . $oldPhotoPath;
                if (is_file($oldPhotoAbsolutePath) && !unlink($oldPhotoAbsolutePath)) {
                    error_log('Could not remove previous profile photo for user ' . $userId);
                }
            }

            $_SESSION['user_name'] = $nom;
            $_SESSION['user_email'] = $email;
            $_SESSION['user_photo'] = $photoPath;
            $_SESSION['profile_csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['profile_success'] = 'Votre profil a été mis à jour.';
            header('Location: ' . SITE_URL . '/auth/profile.php');
            exit;
        }
    }

    $profile['nom'] = $nom;
    $profile['email'] = $email;
    $profile['telephone'] = $telephone;
    if ($newPhotoPath !== null && $error === '') {
        $profile['photo_profil'] = $newPhotoPath;
    }
}

$pageTitle = 'Mon profil';
ob_start();
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="fas fa-user-circle"></i> Mon profil</h2>
</div>

<?php if (isset($success)): ?>
    <div class="alert alert-success" role="status"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" action="<?php echo htmlspecialchars(SITE_URL . '/auth/profile.php', ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['profile_csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="MAX_FILE_SIZE" value="10485760">

                    <div class="mb-4">
                        <label for="photo_profil" class="form-label">Photo de profil</label>
                        <div class="d-flex align-items-center gap-3">
                            <?php if (
                                is_string($profile['photo_profil'])
                                && preg_match('~^uploads/profiles/user-' . $userId . '-[a-f0-9]{32}\.(jpg|png|webp)$~', $profile['photo_profil'])
                            ): ?>
                                <img src="<?php echo htmlspecialchars(SITE_URL . '/' . $profile['photo_profil'], ENT_QUOTES, 'UTF-8'); ?>"
                                     alt="Photo de profil actuelle" width="72" height="72" class="rounded-circle" style="object-fit:cover">
                            <?php else: ?>
                                <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center"
                                     style="width:72px;height:72px;font-size:1.5rem;">
                                    <?php echo htmlspecialchars(strtoupper(substr($profile['nom'], 0, 1)), ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                            <?php endif; ?>
                            <input type="file" class="form-control" id="photo_profil" name="photo_profil"
                                   accept="image/jpeg,image/png,image/webp">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="nom" class="form-label">Nom affiché</label>
                        <input type="text" class="form-control" id="nom" name="nom" maxlength="100" required
                               value="<?php echo htmlspecialchars($profile['nom'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Adresse e-mail</label>
                        <input type="email" class="form-control" id="email" name="email" maxlength="100" required
                               value="<?php echo htmlspecialchars($profile['email'], ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <div class="mb-4">
                        <label for="telephone" class="form-label">Téléphone</label>
                        <input type="tel" class="form-control" id="telephone" name="telephone" maxlength="20"
                               value="<?php echo htmlspecialchars($profile['telephone'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-1"></i> Enregistrer mon profil
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$content = ob_get_clean();
require_once __DIR__ . '/../views/template.php';
