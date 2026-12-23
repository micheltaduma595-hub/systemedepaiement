<?php if (defined('SCHOOL_PHOTO') && SCHOOL_PHOTO !== ''): ?>
<style>
    body::before {
        content: '';
        position: fixed;
        inset: 0;
        background:
            linear-gradient(135deg, rgba(10, 22, 40, 0.72), rgba(30, 75, 135, 0.52), rgba(10, 22, 40, 0.76)),
            url("<?php echo htmlspecialchars(SITE_URL . '/' . SCHOOL_PHOTO, ENT_QUOTES, 'UTF-8'); ?>") center center / cover no-repeat;
        filter: blur(4px);
        transform: scale(1.04);
        pointer-events: none;
        z-index: 0;
    }
</style>
<?php endif; ?>
