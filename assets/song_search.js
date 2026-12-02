function enableSongSearch() {
    const filter = document.getElementById('find-track');
    if (filter) {
        const select = document.getElementById('song_id');
        const [prompt, ...songs] = select.options;
        filter.hidden = false;
        filter.addEventListener('input', () => {
            const query = filter.value.trim().toLocaleLowerCase();
            const found = songs.filter(song =>
                (song.textContent + ' ' + song.dataset.details).toLocaleLowerCase().includes(query));
            prompt.textContent = found.length ? 'Choose a song' : 'No matching songs';
            select.replaceChildren(prompt, ...found);
            select.value = '';
            select.size = query ? Math.min(6, found.length + 1) : 1;
        });
    }
    const searchForm = document.querySelector('form[data-suggestions]');
    if (!searchForm) return;
    const searchInput = searchForm.elements.q;
    const matches = document.getElementById('song-matches');
    let timer;
    let request;

    function closeMatches() {
        clearTimeout(timer);
        request?.abort();
        matches.hidden = true;
    }

    searchInput.addEventListener('input', () => {
        closeMatches();
        const query = searchInput.value.trim();
        if (!query) return;
        timer = setTimeout(async () => {
            request = new AbortController();
            const url = new URL(searchForm.dataset.suggestions, location.href);
            url.searchParams.set('q', query);
            url.searchParams.set('scope', searchForm.dataset.scope);
            const playlist = searchForm.elements.namedItem('id');
            if (playlist) url.searchParams.set('id', playlist.value);
            try {
                const response = await fetch(url, {signal: request.signal});
                if (!response.ok) return;
                const songs = await response.json();
                if (searchInput.value.trim() !== query || document.activeElement !== searchInput) return;
                matches.replaceChildren();
                for (const song of songs) {
                    const link = document.createElement('a');
                    const result = new URL(searchForm.action);
                    result.searchParams.set('q', song.song_title);
                    result.searchParams.set('track', song.song_id);
                    if (playlist) result.searchParams.set('id', playlist.value);
                    link.href = result;
                    link.className = 'list-group-item list-group-item-action';
                    link.textContent = song.song_title + ' — ' + song.artist_name;
                    matches.append(link);
                }
                if (!songs.length) {
                    const empty = document.createElement('div');
                    empty.className = 'list-group-item text-body-secondary';
                    empty.textContent = 'No matching songs';
                    matches.append(empty);
                }
                matches.hidden = false;
            } catch {
                // The regular search form still works when suggestions are unavailable.
            }
        }, 180);
    });
    searchForm.addEventListener('focusout', event => {
        if (!searchForm.contains(event.relatedTarget)) closeMatches();
    });
    searchForm.addEventListener('keydown', event => {
        if (matches.hidden) return;
        if (event.key === 'Escape') {
            closeMatches();
            searchInput.focus();
        } else if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
            const links = Array.from(matches.querySelectorAll('a'));
            const index = links.indexOf(document.activeElement);
            event.preventDefault();
            const next = event.key === 'ArrowDown' ? Math.min(index + 1, links.length - 1) : index - 1;
            (links[next] || searchInput).focus();
        }
    });
}
enableSongSearch();
