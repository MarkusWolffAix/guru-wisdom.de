// Reads a wisdom aloud. The page has the button and the bar twice (preview title and open text);
// both copies control the same recording, which is loaded on the first click only.
// The ear opens and closes the reading, the bar has play/pause and the position.
document.addEventListener('DOMContentLoaded', function () {
    const buttons = document.querySelectorAll('.speech-btn');
    const toggles = document.querySelectorAll('.speech-toggle');
    const bars = document.querySelectorAll('.speech-bar');
    if (buttons.length === 0) return;

    const tips = document.querySelectorAll('.speech-tip');
    const TIP_MS = 5000;
    let speech = null;
    let tipTimer = 0;

    function formatTime(seconds) {
        const total = Math.floor(seconds);
        return Math.floor(total / 60) + ':' + String(total % 60).padStart(2, '0');
    }

    // Names the AI voice at the start of the reading, also on touch screens without hover
    function showTip(visible) {
        clearTimeout(tipTimer);
        tips.forEach(function (tip) { tip.classList.toggle('is-visible', visible); });
        if (visible) tipTimer = setTimeout(function () { showTip(false); }, TIP_MS);
    }

    function showState() {
        const playing = !speech.paused && !speech.ended;
        toggles.forEach(function (toggle) {
            toggle.classList.toggle('is-playing', playing);
            toggle.title = playing ? toggle.dataset.labelPause : toggle.dataset.labelPlay;
            toggle.setAttribute('aria-label', toggle.title);
        });
    }

    function showTime() {
        const known = Number.isFinite(speech.duration);
        bars.forEach(function (bar) {
            const seek = bar.querySelector('.speech-seek');
            const time = formatTime(speech.currentTime);
            bar.querySelector('.speech-time').textContent = time;
            bar.querySelector('.speech-duration').textContent = known ? formatTime(speech.duration) : '';
            seek.max = known ? Math.floor(speech.duration) : 0;
            seek.value = Math.floor(speech.currentTime);
            seek.setAttribute('aria-valuetext', time);
        });
    }

    function showBars(visible) {
        bars.forEach(function (bar) {
            bar.hidden = !visible;
            bar.classList.remove('has-error');
            bar.querySelector('.speech-error').textContent = '';
        });
        buttons.forEach(function (button) {
            button.setAttribute('aria-label', visible ? button.dataset.labelClose : button.dataset.labelPlay);
        });
    }

    function showError() {
        showBars(true);
        bars.forEach(function (bar) {
            bar.classList.add('has-error');
            bar.querySelector('.speech-error').textContent = bar.dataset.error;
        });
        showState();
    }

    function play() {
        if (speech === null) createSpeech();
        if (speech.error !== null) speech.load(); // try again after an error
        showBars(true);
        speech.play().catch(function (error) {
            // AbortError: paused again before the recording was loaded
            if (error.name !== 'AbortError') showError();
        });
    }

    function createSpeech() {
        speech = new Audio(buttons[0].dataset.src);
        speech.addEventListener('play', function () {
            // The song and videos stop while the text is read
            document.querySelectorAll('audio, video').forEach(function (media) { media.pause(); });
            showState();
        });
        speech.addEventListener('pause', showState);
        speech.addEventListener('timeupdate', showTime);
        speech.addEventListener('durationchange', showTime);
        speech.addEventListener('error', showError);
        speech.addEventListener('ended', function () {
            speech.currentTime = 0;
            showBars(false);
            showState();
        });
    }

    buttons.forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.stopPropagation(); // a click on the preview opens the text
            if (bars[0].hidden) {
                showTip(true);
                play();
            } else {
                showTip(false);
                speech.pause();
                showBars(false);
            }
        });
    });

    toggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            if (speech.paused) {
                play();
            } else {
                speech.pause();
            }
        });
    });

    bars.forEach(function (bar) {
        bar.addEventListener('click', function (event) { event.stopPropagation(); });
        bar.querySelector('.speech-seek').addEventListener('input', function (event) {
            speech.currentTime = Number(event.target.value);
        });
    });

    // The reading stops when the song or a video starts ("play" does not bubble, so capture it)
    document.addEventListener('play', function () {
        if (speech !== null) speech.pause();
    }, true);
});
