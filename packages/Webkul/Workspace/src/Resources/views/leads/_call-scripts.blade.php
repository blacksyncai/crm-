{{-- Call cards (leads._call): player, playback speed, transcript search and notes that save in place. --}}
<script>
(() => {
    // Call cards: player, playback speed, transcript search, notes saved message.
    const fmt = s => !isFinite(s) ? '0:00' : Math.floor(s / 60) + ':' + String(Math.floor(s % 60)).padStart(2, '0');
    const icons = { play: @json(view('workspace::partials.icon', ['name' => 'play', 'size' => 16])->render()), pause: @json(view('workspace::partials.icon', ['name' => 'pause', 'size' => 16])->render()) };
    document.querySelectorAll('[data-ws-player]').forEach(player => {
        const audio = player.querySelector('audio'), play = player.querySelector('[data-ws-play]'), seek = player.querySelector('[data-ws-seek]'), fill = player.querySelector('[data-ws-fill]'), time = player.querySelector('[data-ws-time]'), speed = player.querySelector('[data-ws-speed]');
        const paint = () => { const p = audio.duration ? audio.currentTime / audio.duration : 0; seek.value = Math.round(p * 1000); fill.style.width = (p * 100) + '%'; time.textContent = fmt(audio.currentTime) + (audio.duration ? ' / ' + fmt(audio.duration) : ''); };
        play.addEventListener('click', () => {
            if (audio.paused) { document.querySelectorAll('[data-ws-player] audio').forEach(other => other !== audio && other.pause()); audio.play().catch(() => { player.classList.add('is-error'); time.textContent = 'Recording unavailable'; }); } else audio.pause();
        });
        audio.addEventListener('play', () => { play.innerHTML = icons.pause; player.classList.add('is-playing'); });
        audio.addEventListener('pause', () => { play.innerHTML = icons.play; player.classList.remove('is-playing'); });
        audio.addEventListener('timeupdate', paint); audio.addEventListener('loadedmetadata', paint);
        audio.addEventListener('error', () => { player.classList.add('is-error'); time.textContent = 'Recording unavailable'; });
        seek.addEventListener('input', () => { if (audio.duration) { audio.currentTime = seek.value / 1000 * audio.duration; paint(); } else { audio.preload = 'metadata'; audio.load(); } });
        speed.addEventListener('click', () => { const next = { 1: 1.5, 1.5: 2, 2: 1 }[audio.playbackRate] || 1; audio.playbackRate = next; speed.textContent = next + '×'; });
    });
    document.querySelectorAll('[data-ws-cc-find]').forEach(input => input.addEventListener('input', () => {
        const q = input.value.trim().toLowerCase();
        input.closest('.ws-cc-transcript').querySelectorAll('.ws-cc-turn').forEach(turn => {
            const hit = q && turn.textContent.toLowerCase().includes(q);
            turn.classList.toggle('is-hit', !!hit); turn.classList.toggle('is-dim', !!q && !hit);
        });
        input.closest('.ws-cc-transcript').querySelector('.is-hit')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }));

    // Notes save in place, so an open transcript or a playing recording isn't lost.
    document.querySelectorAll('.ws-cc-notes').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const label = form.querySelector('[data-ws-cc-saved]'), button = form.querySelector('[type=submit]');
        button.disabled = true; label.textContent = 'Saving…';
        try {
            const response = await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form), credentials: 'same-origin' });
            if (!response.ok) throw new Error();
            label.textContent = 'Saved ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
            form.closest('[data-ws-cc-notes]')?.querySelector('summary')?.classList.toggle('has-notes', form.notes.value.trim() !== '');
        } catch (e) { label.textContent = 'Not saved. Try again.'; }
        button.disabled = false;
    }));
})();
</script>
