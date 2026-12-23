<?php if (defined('SCHOOL_LOGO') && SCHOOL_LOGO !== ''): ?>
    <img src="<?php echo htmlspecialchars(SCHOOL_LOGO, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo de l’établissement" class="school-logo-image">
<?php else: ?>
    <i class="fas fa-school"></i>
<?php endif; ?>
