const audio = document.getElementById('audio');
const player = document.getElementById('player');
const play = document.getElementById('btn-play');
const prev = document.getElementById('btn-prev');
const next = document.getElementById('btn-next');
const seek = document.getElementById('seek');
const volume = document.getElementById('volume');
let queue = [];
let current = -1;
let dragging = false;
let download;
let localAudio;

function rows() { return Array.from(document.querySelectorAll('.play-btn')); }
function timeLabel(seconds) {
    const s = Number.isFinite(seconds) ? Math.floor(seconds) : 0;
    return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
}
function syncPlayer() {
    const track = queue[current];
    const playing = !audio.paused;
    const icon = active => '<i class="bi bi-' + (active ? 'pause' : 'play') + '-fill"></i>';
    play.disabled = !track && !rows().length;
    prev.disabled = current < 0 || (current === 0 && audio.currentTime <= 3);
    next.disabled = current < 0 || current + 1 >= queue.length;
    seek.disabled = !Number.isFinite(audio.duration) || audio.duration <= 0;
    play.innerHTML = icon(playing);
    play.setAttribute('aria-label', playing ? 'Pause' : 'Play');
    for (const row of rows()) {
        const selected = row.dataset.src === track?.src && row.dataset.title === track.title;
        row.closest('tr').classList.toggle('table-active', selected);
        row.innerHTML = icon(selected && playing);
        row.setAttribute('aria-label', (selected && playing ? 'Pause ' : 'Play ') + row.dataset.title);
    }
}
function playAudio() {
    audio.play().catch(error => {
        if (error.name !== 'AbortError') document.getElementById('player-artist').textContent = 'Could not play this file.';
    });
}
async function playSong(index) {
    if (!queue[index]) return;
    download?.abort();
    const request = new AbortController();
    download = request;
    audio.pause();
    audio.removeAttribute('src');
    audio.load();
    dragging = false;
    seek.value = 0;
    seek.disabled = true;
    document.getElementById('time-total').textContent = '0:00';
    if (localAudio) URL.revokeObjectURL(localAudio);
    localAudio = null;
    current = index;
    const track = queue[index];
    document.getElementById('player-title').textContent = track.title;
    document.getElementById('player-artist').textContent = track.artist;
    try {
        let src = track.src;
        // PHP's preview server can serve a whole file without supporting byte-range seeks.
        if (player.dataset.preview === '1') {
            const response = await fetch(src, {signal: request.signal});
            if (!response.ok) throw new Error();
            const file = await response.blob();
            if (request.signal.aborted) return;
            localAudio = URL.createObjectURL(file);
            src = localAudio;
        }
        audio.src = src;
        playAudio();
    } catch {
        if (!request.signal.aborted) document.getElementById('player-artist').textContent = 'Could not load this file.';
    }
    syncPlayer();
}
function useRow(button) {
    const visible = rows();
    const same = queue[current]?.src === button.dataset.src && queue[current]?.title === button.dataset.title;
    queue = visible.map(row => ({...row.dataset}));
    current = visible.indexOf(button);
    if (same && !audio.paused) audio.pause();
    else if (same && audio.currentSrc && !audio.error) playAudio();
    else playSong(current);
    syncPlayer();
}
document.addEventListener('click', event => {
    const row = event.target.closest('.play-btn');
    if (row) useRow(row);
});
play.onclick = () => {
    if (current < 0) { if (rows().length) useRow(rows()[0]); }
    else if (audio.error || !audio.currentSrc) playSong(current);
    else if (audio.paused) playAudio();
    else audio.pause();
};
prev.onclick = () => { if (audio.currentTime > 3) audio.currentTime = 0; else playSong(current - 1); };
next.onclick = () => playSong(current + 1);
seek.oninput = () => { dragging = true; document.getElementById('time-current').textContent = timeLabel(+seek.value); };
seek.onchange = () => { dragging = false; if (!seek.disabled) audio.currentTime = +seek.value; };
seek.onpointercancel = () => { dragging = false; };
try {
    const saved = localStorage.getItem('decibel-volume');
    if (saved !== null && Number.isFinite(+saved) && +saved >= 0 && +saved <= 1) audio.volume = +saved;
} catch {}
volume.value = audio.volume;
volume.oninput = () => {
    audio.volume = +volume.value;
    try { localStorage.setItem('decibel-volume', volume.value); } catch {}
};
audio.onloadedmetadata = () => {
    seek.max = Number.isFinite(audio.duration) ? audio.duration : 0;
    document.getElementById('time-total').textContent = timeLabel(audio.duration);
    syncPlayer();
};
audio.ontimeupdate = () => {
    prev.disabled = current < 0 || (current === 0 && audio.currentTime <= 3);
    if (!dragging) {
        seek.value = audio.currentTime;
        document.getElementById('time-current').textContent = timeLabel(audio.currentTime);
    }
};
audio.onplay = audio.onpause = syncPlayer;
audio.onended = () => playSong(current + 1);
audio.onerror = () => { document.getElementById('player-artist').textContent = 'Could not play this file.'; syncPlayer(); };
document.addEventListener('librarychange', syncPlayer);
syncPlayer();
