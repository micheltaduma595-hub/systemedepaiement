<?php
require_once 'config/config.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>À propos - <?php echo htmlspecialchars(SCHOOL_NAME, ENT_QUOTES, 'UTF-8'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/public.css">
    <?php require_once __DIR__ . '/views/public_background.php'; ?>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-custom">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <?php require __DIR__ . '/views/school_logo.php'; ?>
                <span class="brand-text">
                    <span class="school-name"><?php echo htmlspecialchars(SCHOOL_NAME, ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="school-sub">Enseignement Technique</span>
                </span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-lg-center">
                    <li class="nav-item"><a class="nav-link" href="index.php"><i class="fas fa-home"></i> Accueil</a></li>
                    <li class="nav-item"><a class="nav-link" href="services.php"><i class="fas fa-cogs"></i> Services</a></li>
                    <li class="nav-item"><a class="nav-link active" href="about.php"><i class="fas fa-info-circle"></i> À propos</a></li>
                    <li class="nav-item"><a class="nav-link" href="contact.php"><i class="fas fa-envelope"></i> Contact</a></li>
                    <li class="nav-item ms-lg-2"><a class="nav-link nav-btn-connect" href="auth/login.php"><i class="fas fa-sign-in-alt"></i> Se connecter</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <main class="public-page">
        <div class="container">
            <div class="public-card about-card">
                <?php if (SCHOOL_LOGO !== ''): ?>
                    <img src="<?php echo htmlspecialchars(SCHOOL_LOGO, ENT_QUOTES, 'UTF-8'); ?>"
                         alt="Logo de l’établissement" class="school-logo-image-large">
                <?php else: ?>
                    <i class="fas fa-school about-icon"></i>
                <?php endif; ?>
                <h1>À propos de l’institut</h1>
                <p>
                    <?php echo htmlspecialchars(SCHOOL_NAME, ENT_QUOTES, 'UTF-8'); ?> propose une formation pratique et sérieuse dans plusieurs domaines techniques.
                    Notre objectif est de préparer les élèves aux besoins actuels du travail tout en les accompagnant dans leur réussite scolaire.
                </p>
                <p class="mb-0">
                    Nous travaillons avec un encadrement qualifié et mettons l’accent sur les compétences professionnelles,
                    la discipline et l’excellence académique.
                </p>
            </div>
        </div>
    </main>

    <footer class="footer-custom">
        <div class="container text-center text-md-start">
            <p>&copy; <?php echo date('Y'); ?> <a href="index.php"><?php echo htmlspecialchars(SCHOOL_NAME, ENT_QUOTES, 'UTF-8'); ?></a> - Tous droits réservés</p>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
