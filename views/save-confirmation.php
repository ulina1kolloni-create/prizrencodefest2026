<?php
declare(strict_types=1);
require __DIR__.'/layout-start.php';
?>
<section class="section save-confirm-section"><div class="container narrow-container"><div class="form-card save-confirm-card"><p class="eyebrow"><?= e(t('ui.save_confirmation_title')) ?></p><h1><?= e(t('ui.save_confirmation_question', ['name' => $lawyer['name']])) ?></h1><p><?= e(t('ui.save_confirmation_copy')) ?></p><form method="POST" action="<?= e(url('/lawyers/'.rawurlencode($lawyer['slug']).'/save')) ?>"><input type="hidden" name="_token" value="<?= e($_SESSION['csrf']) ?>"><button class="button button-dark" type="submit"><?= e(t('ui.save_lawyer')) ?> <span aria-hidden="true">♡</span></button> <a class="text-link" href="<?= e(url('/lawyers/'.rawurlencode($lawyer['slug']))) ?>"><?= e(t('ui.cancel')) ?></a></form></div></div></section>
<?php require __DIR__.'/layout-end.php'; ?>
