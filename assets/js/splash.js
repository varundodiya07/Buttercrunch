/**
 * ButterCrunch — Startup Splash + Intro Video Controller
 * Sequence: Logo/Name splash (Runs on EVERY page refresh) -> Intro video (Runs ONLY ONCE per session).
 */
(function () {
    var root = document.getElementById('bcSplashRoot');
    if (!root) return; // Splash not enabled on this page.

    var body = document.body;
    var splashScreen = document.getElementById('bcSplashScreen');
    var videoScreen = document.getElementById('bcIntroVideoScreen');
    var video = document.getElementById('bcIntroVideo');
    var skipBtn = document.getElementById('bcSkipIntroBtn');
    var muteBtn = document.getElementById('bcMuteIntroBtn');
    var progressBar = document.getElementById('bcIntroProgressBar');

    var LOGO_DISPLAY_MS = 2400; // Logo splash duration on every reload (2.4 seconds)
    var videoStarted = false;
    var finished = false;

    function revealMainSite() {
        if (finished) return;
        finished = true;

        if (videoScreen) {
            videoScreen.classList.add('bc-fade-out');
        }
        if (splashScreen) {
            splashScreen.classList.add('bc-fade-out');
        }
        body.classList.remove('bc-site-hidden');
        body.classList.remove('bc-intro-active');

        if (video) {
            video.pause();
        }

        setTimeout(function () {
            if (root && root.parentNode) {
                root.parentNode.removeChild(root);
            }
        }, 700);
    }

    // Site ko shuruwat me hidden rakhein taaki splash screen dikhe
    body.classList.add('bc-intro-active', 'bc-site-hidden');

    var reducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var delay = reducedMotion ? 400 : LOGO_DISPLAY_MS;

    // Check karein ki kya video is session me pehle chal chuki hai
    var hasVideoPlayed = false;
    if (window.sessionStorage) {
        try {
            hasVideoPlayed = (sessionStorage.getItem('bcVideoPlayed') === '1');
        } catch (e) {}
    }

    if (hasVideoPlayed || !video || !video.getAttribute('data-src')) {
        // === REFRESH / SUBSEQUENT VIEW: Sirf Logo Splash dikhega, video skip ho jayegi ===
        if (videoScreen) {
            videoScreen.parentNode.removeChild(videoScreen);
        }

        // Yeh timer har refresh par logo ko display karega aur fir site khol dega
        setTimeout(revealMainSite, delay);

    } else {
        // === FIRST TIME IN SESSION: Logo ke baad Video chalegi ===
        function startIntroVideo() {
            if (splashScreen) {
                splashScreen.classList.add('bc-fade-out');
            }

            var videoSrc = video.getAttribute('data-src');
            if (!videoSrc) {
                revealMainSite();
                return;
            }

            setTimeout(function () {
                if (videoScreen) {
                    videoScreen.classList.add('bc-visible');
                }

                var sourceEl = document.createElement('source');
                sourceEl.src = videoSrc;
                sourceEl.type = 'video/mp4';
                video.appendChild(sourceEl);
                video.load();

                var playPromise = video.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(function () {
                        revealMainSite();
                    });
                }
                videoStarted = true;

                // Session me mark kar dein ki video ab chal chuki hai
                if (window.sessionStorage) {
                    try {
                        sessionStorage.setItem('bcVideoPlayed', '1');
                    } catch (e) {}
                }
            }, 650);
        }

        setTimeout(startIntroVideo, delay);

        // Progress bar aur video events
        if (video) {
            video.addEventListener('timeupdate', function () {
                if (video.duration && progressBar) {
                    progressBar.style.width = ((video.currentTime / video.duration) * 100) + '%';
                }
            });

            video.addEventListener('ended', revealMainSite);

            video.addEventListener('error', function () {
                if (videoStarted) revealMainSite();
            });
        }
    }

    if (skipBtn) {
        skipBtn.addEventListener('click', revealMainSite);
    }

    if (muteBtn && video) {
        muteBtn.addEventListener('click', function () {
            video.muted = !video.muted;
            muteBtn.innerHTML = video.muted
                ? '<i class="fas fa-volume-mute"></i>'
                : '<i class="fas fa-volume-up"></i>';
        });
    }

    // Escape key dabane par skip karne ke liye
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') revealMainSite();
    });

    // Safety net timeout
    setTimeout(revealMainSite, delay + 15000);
})();