<form method="get" action="<?= escape(app_url($searchPage)) ?>" class="mb-3 position-relative" data-suggestions="<?= escape(app_url('song_suggestions.php')) ?>" data-scope="<?= escape(basename($searchPage, '.php')) ?>" role="search">
    <?php if (isset($playlistId)): ?>
        <input type="hidden" name="id" value="<?= (int) $playlistId ?>">
    <?php endif; ?>
    <div class="input-group">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" autocomplete="off" aria-controls="song-matches" class="form-control" name="q" value="<?= escape($q) ?>"
               placeholder="Search songs, artists, albums or genres" maxlength="100" aria-label="Search music">
        <button type="submit" class="btn btn-success">Search</button>
        <?php if ($q !== ''): ?>
            <a href="<?= escape(app_url($searchPage) . (isset($playlistId) ? '?' . http_build_query(['id' => $playlistId]) : '')) ?>" class="btn btn-outline-secondary">Clear</a>
        <?php endif; ?>
    </div>
    <div id="song-matches" class="song-matches list-group shadow" aria-label="Matching songs" hidden></div>
</form>
<script defer src="<?= escape(app_url('assets/song_search.js')) ?>"></script>
