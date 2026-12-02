// Keep the audio element mounted while moving between listener pages.
const libraryPlayer = document.getElementById('player');
const libraryPages = ['index.php', 'browse.php', 'favorites.php', 'playlists.php', 'playlist.php'];
const libraryRoot = new URL('.', location.href);
let loading;
function libraryURL(url) {
    return url.origin === location.origin && libraryPages.some(page => new URL(page, libraryRoot).pathname === url.pathname);
}
async function openLibrary(url, push) {
    loading?.abort();
    const request = new AbortController();
    loading = request;
    try {
        const response = await fetch(url, {signal: request.signal});
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        if (request.signal.aborted) return;
        if (!response.ok || page.querySelector('#player')?.dataset.owner !== libraryPlayer.dataset.owner) {
            location.assign(response.url);
            return;
        }
        if (push) history.pushState(null, '', url);
        document.querySelector('main').replaceWith(page.querySelector('main'));
        document.querySelector('#mainNav ul').replaceWith(page.querySelector('#mainNav ul'));
        document.title = page.title;
        enableSongSearch();
        document.dispatchEvent(new Event('librarychange'));
        window.scrollTo(0, 0);
    } catch (error) {
        if (!request.signal.aborted) location.assign(url);
    }
}
document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || link.target || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const url = new URL(link.href);
    if (libraryURL(url)) {
        event.preventDefault();
        openLibrary(url, true);
    }
});
document.addEventListener('submit', event => {
    const form = event.target;
    if (form.method !== 'get') return;
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    if (!libraryURL(url)) return;
    event.preventDefault();
    url.search = new URLSearchParams(new FormData(form));
    openLibrary(url, true);
});
window.addEventListener('popstate', () => openLibrary(new URL(location.href), false));
