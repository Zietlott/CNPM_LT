<header class="fz-card fz-page-header fz-page-header--panel">
    <div>
        <h2 class="fz-page-header__title"><?= e($pageTitle) ?></h2>
        <?php if (!empty($pageDescription)): ?>
            <p class="fz-page-header__subtitle"><?= e($pageDescription) ?></p>
        <?php endif; ?>
    </div>
</header>
