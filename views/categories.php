<div class="category-grid">
    <?php $marks = ['§', '⌂', '◇', '▤', '↗', '◎', '✳', '↔', '⌘', '≋']; ?>
    <?php foreach ($categories as $index => $category): ?>
        <?php
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($category['name'])), '-');
        $labelKey = 'specialties.'.$slug;
        $descriptionKey = 'specialty_descriptions.'.$slug;
        $label = t($labelKey) === $labelKey ? $category['name'] : t($labelKey);
        $description = t($descriptionKey) === $descriptionKey ? ($category['description'] ?: 'Legal support and representation in this area.') : t($descriptionKey);
        $categoryHref = $user !== null
            ? '/lawyers?'.http_build_query(['specialization' => $category['name']])
            : $categoryDestination;
        $linkText = $user !== null ? t('ui.explore_lawyers') : $categoryLinkText;
        ?>
        <a class="category-card" href="<?= e(url($categoryHref)) ?>">
            <span class="category-number"><?= e(str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT)) ?></span>
            <span class="category-mark" aria-hidden="true"><?= e($marks[$index % 10]) ?></span>
            <h3><?= e($label) ?></h3><p><?= e($description) ?></p>
            <span class="category-link"><?= e($linkText) ?> <span aria-hidden="true">↗</span></span>
        </a>
    <?php endforeach; ?>
</div>
