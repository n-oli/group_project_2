<?php if ($totalPages > 1): ?>
    <nav class="d-flex justify-content-between align-items-center mb-3" aria-label="Song pages">
        <?php if ($page > 1): ?>
            <a href="<?= escape(app_url($searchPage) . '?' . http_build_query(['q' => $q, 'page' => $page - 1])) ?>">&larr; Previous</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <span>Page <?= $page ?> of <?= $totalPages ?></span>
        <?php if ($page < $totalPages): ?>
            <a href="<?= escape(app_url($searchPage) . '?' . http_build_query(['q' => $q, 'page' => $page + 1])) ?>">Next &rarr;</a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
    </nav>
<?php endif; ?>
