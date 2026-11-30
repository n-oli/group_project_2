<form method="get" action="<?= escape(app_url($searchPage)) ?>" class="mb-3" role="search">
    <?php if (isset($playlistId)): ?>
        <input type="hidden" name="id" value="<?= (int) $playlistId ?>">
    <?php endif; ?>
    <div class="input-group">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" name="q" value="<?= escape($q) ?>"
               placeholder="Search songs, artists, albums or genres" maxlength="100" aria-label="Search music">
        <button type="submit" class="btn btn-success">Search</button>
        <?php if ($q !== ''): ?>
            <a href="<?= escape(app_url($searchPage) . (isset($playlistId) ? '?' . http_build_query(['id' => $playlistId]) : '')) ?>" class="btn btn-outline-secondary">Clear</a>
        <?php endif; ?>
    </div>
</form>
