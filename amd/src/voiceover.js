// AI Voiceover (Chirp HD) - SCORM voiceover injector
// AMD module: Injects floating toolbar + per-paragraph speaker icons into
// Articulate Rise 360 SCORM pages. Calls ajax.php proxy which routes to
// Google Chirp 3 HD TTS via lms-labs.com.
//
// @package    local_chirpvoice
// @copyright  2026 AI Grader
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

define([], function() {
    'use strict';

    /**
     * Get a language string loaded by the hook (strings_for_js).
     *
     * @param {string} key String identifier in local_chirpvoice.
     * @param {*} [a] Optional placeholder value.
     * @returns {string}
     */
    function str(key, a) {
        return M.util.get_string(key, 'local_chirpvoice', a);
    }

    /**
     * Escape text for use in an HTML attribute or element.
     *
     * @param {string} text
     * @returns {string}
     */
    function esc(text) {
        var d = document.createElement('div');
        d.textContent = text;
        return d.innerHTML.replace(/"/g, '&quot;');
    }

    // ── State ──────────────────────────────────────────────────────────────────
    var MCfg = {};
    var toolbar = null;
    var iframeDoc = null;
    var iframeObs = null;
    var segments = []; // [{el, text}] current page segments

    // FEAT-CV-COVERAGEVERIFY: unlike `segments` (reset every time rebuildIcons() runs, i.e.
    // every screen change), scanManifest accumulates for the WHOLE activity for as long as
    // this player page stays open — every screen the toolbar has rendered segments for, and
    // every cacheKey the central service has returned for a segment on that screen. This is
    // what "Mark scan complete" submits; it is never reset mid-session, only on page load.
    var scanManifest = {}; // { screenId: { cacheKeys: { key: true, ... } } }
    var currentScreenId = null;
    var isPlaying = false;
    var isPaused = false;
    var curIdx = 0;

    // FIX-CV-EARLY-PLAY (v1.1.41): Play pressed before the SCORM lesson has
    // finished loading used to return silently (segments still empty).
    // Now the click is remembered and playback starts as soon as content is ready.
    var pendingPlay = false;
    var detectState = 'waiting'; // 'waiting' | 'ready' | 'failed'

    // AudioContext playback (avoids autoplay policy blocking async play())
    var chirpCtx = null; // AudioContext — unlocked on first user gesture
    var activeSource = null; // AudioBufferSourceNode currently playing
    var activeBuffer = null; // AudioBuffer for the current segment (enables resume)
    var activeOnDone = null; // OnDone callback for when current segment ends
    var segStartTime = 0; // Ctx.currentTime when current segment started
    var pauseOffset = 0; // Playback position (seconds) when paused

    // Speed control
    var SPEED_STEPS = [0.9, 1.0, 1.1]; // UI-CV-SPEED-SIMPLE (v1.1.19): three steps only
    var chirpSpeed = 1.0; // Current playback rate multiplier

    // Prefetch: stores the next segment's decoded AudioBuffer to eliminate gaps
    var prefetchCache = {}; // { segmentIdx: AudioBuffer | 'pending' }

    // UI-CV-NO-STUDENT-VOICE (v1.1.12): Voice and language are admin/teacher
    // settings only — resolved once at toolbar build time from MCfg defaults
    // (validated against the admin-allowed list).  Students no longer see dropdowns.
    var resolvedVoice = 'Aoede';
    var resolvedLang = 'en-AU';

    // ── Elements that can NEVER contain readable narration ─────────────────────
    // NOTE: header/footer/figure are intentionally NOT here — Rise 360 uses
    // <header> for section titles and <figure> for content blocks. Only exclude
    // truly non-text elements.
    // FIX-CV-AUDIT-NAV (v1.0.6): Added 'nav' — Rise 360 navigation rails
    // (prev/next, course menu, breadcrumb) live inside <nav> elements. Short
    // labels like "Continue", "1 of 8" pass the length filter but must never
    // be read aloud. hasForbiddenAncestor() already walks the full ancestor
    // chain, so adding 'nav' here blocks any descendant of a <nav>.
    var SKIP_TAGS = {
        'script': 1, 'style': 1, 'svg': 1, 'img': 1, 'canvas': 1, 'video': 1, 'audio': 1,
        'noscript': 1, 'button': 1, 'input': 1, 'select': 1, 'textarea': 1,
        'iframe': 1, 'template': 1, 'meta': 1, 'link': 1,
        'nav': 1
    };

    // Rise 360 CSS class substrings that indicate UI chrome (not narration).
    // Keep this list SHORT and unambiguous — substring matching is greedy and
    // will block content if patterns like "label" or "tag" are included.
    var SKIP_CLASS_PATTERNS = [
        'sr-only', 'visually-hidden', 'skip-link', 'screen-reader',
        'breadcrumb', 'pagination',
        'tooltip', 'modal-backdrop', 'overlay--',
        'course-nav', 'sidebar--', 'top-nav', 'bottom-nav'
    ];

    // FIX-CV-IMG-LABELS (v1.1.8): Class substrings checked on ANCESTOR elements.
    // Prevents text nodes INSIDE image components from being narrated — the `p`
    // inside a .labeled-graphic__label won't have that class itself, so
    // SKIP_CLASS_PATTERNS (which checks the element) can't catch it. Ancestor
    // class checking mirrors the existing hasForbiddenAncestor tag check.
    var SKIP_ANCESTOR_CLASS_PATTERNS = [
        'labeled-graphic', // Rise 360: image with clickable hotspot labels
        'labeled-graphic__', // Sub-elements (labels, points, popups)
        'hotspot', // Generic hotspot containers on images
        'image-label', // Image label overlays
        'figure__description', // Figure/image description overlays
        'image__description', // Image description blocks
        'media-caption', // Caption overlays on media elements
        'image-caption', // Image caption wrappers
        'caption', // FIX-CV-IMG-CAPTIONS: catches all caption variants —
                             // gallery-item__caption, block-gallery__caption,
                             // image__caption, gallery__caption, etc.
        'block-gallery', // Rise 360 image gallery block (3-up photo rows)
        'image-gallery', // Rise 360 image gallery component
        'gallery-item' // Individual gallery item (image + caption pair)
    ];

    // ── Public API ─────────────────────────────────────────────────────────────
    /**
     *
     * @param {Object} config
     */
    function init(config) {
        MCfg = config || {};
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', setup);
        } else {
            setup();
        }
    }

    // ── Bootstrap ──────────────────────────────────────────────────────────────
    /**
     * BUGFIX (24 Dec 2026): format_aicourse's own player frame can load this same
     * activity page a second time (its in-page player iframe, alongside a direct
     * view of mod/scorm/view.php), and each load runs this module's footer JS
     * independently. buildToolbar() had no guard, so a second init() call created
     * a second #chirp-toolbar in that document — visible as two stacked play bars,
     * one correctly repositioned by the host page and one left at its default
     * fixed position underneath. init() must be idempotent regardless of why it
     * fires twice; never create a second toolbar if one already exists.
     */
    function setup() {
        if (document.getElementById('chirp-toolbar')) {
            return;
        }
        buildToolbar();
        watchForIframe();
    }

    // ── Toolbar (lives in the Moodle player page, NOT inside iframe) ───────────
    // UI-CV-NO-STUDENT-VOICE (v1.1.12): Voice and language dropdowns removed —
    // these are admin/teacher settings configured in the plugin options, not
    // student choices.  resolvedVoice / resolvedLang are set here once from
    // MCfg, validated against the admin-allowed list, and used for every fetch.
    // FEAT-CV-COURSE-ACCENT (v1.1.28): MCfg.courseLanguage (single code set by
    // teacher via course_settings.php) takes priority over defaultLanguage.
    /**
     *
     */
    function buildToolbar() {
        // Resolve effective voice — use admin default, fall back to first allowed.
        var allowedVoiceList = MCfg.allowedVoices
            ? MCfg.allowedVoices.split(',').map(function(s) {
                return s.trim();
            }).filter(Boolean)
            : [];
        var allowedLangList = MCfg.allowedLanguages
            ? MCfg.allowedLanguages.split(',').map(function(s) {
                return s.trim();
            }).filter(Boolean)
            : [];

        // Course voice takes priority over site default; fall back to site default.
        // FEAT-CV-COURSE-VOICE (v1.1.29): MCfg.courseVoice set by teacher per-course.
        if (MCfg.courseVoice && MCfg.courseVoice.length > 0) {
            resolvedVoice = MCfg.courseVoice;
        } else {
            resolvedVoice = MCfg.defaultVoice || 'Aoede';
        }

        // Course accent takes priority: teacher sets one accent via gear icon.
        // Falls back to site default language if not set.
        if (MCfg.courseLanguage && MCfg.courseLanguage.length > 0) {
            resolvedLang = MCfg.courseLanguage;
        } else {
            resolvedLang = MCfg.defaultLanguage || 'en-AU';
        }

        // Validate against admin-allowed lists; fall back to first if not found.
        if (allowedVoiceList.length > 0 && allowedVoiceList.indexOf(resolvedVoice) === -1) {
            resolvedVoice = allowedVoiceList[0];
        }
        if (allowedLangList.length > 0 && allowedLangList.indexOf(resolvedLang) === -1) {
            resolvedLang = allowedLangList[0];
        }

        // FEAT-CV-TEACHER-LANG (v1.0.8): Gear icon visible only to teachers
        // (users with moodle/course:manageactivities) — links to course_settings.php
        // where the teacher can set the default language for their course.
        var gearLink = '';
        if (MCfg.canManageCourse && MCfg.courseSettingsUrl) {
            gearLink = '<a id="chirp-gear" class="chirp-gear" href="' +
                       MCfg.courseSettingsUrl +
                       '" target="_blank" title="' + esc(str('geartitle')) + '">&#9881;</a>';
        }

        // FEAT-CV-COVERAGEVERIFY: same gating as the gear icon above — only someone who can
        // manage the course (i.e. the person doing the walkthrough, not a student) can assert
        // a scan is complete.
        var scanButton = '';
        if (MCfg.canManageCourse && MCfg.verifyUrl) {
            scanButton = '<button id="chirp-scan-complete" class="chirp-btn chirp-scan-btn" ' +
                'title="' + esc(str('msgscanhint')) + '">' + esc(str('msgscanmarkcomplete')) + '</button>';
        }

        toolbar = document.createElement('div');
        toolbar.id = 'chirp-toolbar';
        toolbar.innerHTML =
            '<span class="chirp-logo">&#128266; ' + esc(str('toolbarlabel')) + '</span>' +
            '<button id="chirp-slower" class="chirp-btn chirp-speed-btn" title="' + esc(str('slower')) + '">&#8722;</button>' +
            '<span id="chirp-speed-lbl" class="chirp-speed-lbl">1&#215;</span>' +
            '<button id="chirp-faster" class="chirp-btn chirp-speed-btn" title="' + esc(str('faster')) + '">&#43;</button>' +
            gearLink +
            '<button id="chirp-play" class="chirp-btn chirp-play" title="' + esc(str('playtitle')) + '">' +
            playLabel() + '</button>' +
            '<button id="chirp-pause" class="chirp-btn chirp-pause" disabled title="' +
            esc(str('pausetitle')) + '">' + pauseLabel() + '</button>' +
            '<button id="chirp-stop" class="chirp-btn chirp-stop" disabled title="' +
            esc(str('stoptitle')) + '">&#9632; ' + esc(str('stop')) + '</button>' +
            scanButton +
            '<span id="chirp-status" class="chirp-status" role="status" aria-live="polite"></span>';

        document.body.appendChild(toolbar);

        document.getElementById('chirp-play').addEventListener('click', onPlayAll);
        document.getElementById('chirp-pause').addEventListener('click', onPauseResume);
        document.getElementById('chirp-stop').addEventListener('click', onStop);

        var scanBtnEl = document.getElementById('chirp-scan-complete');
        if (scanBtnEl) {
            scanBtnEl.addEventListener('click', onMarkScanComplete);
        }

        document.getElementById('chirp-slower').addEventListener('click', function() {
            var idx = SPEED_STEPS.indexOf(chirpSpeed);
            if (idx > 0) {
                setSpeed(SPEED_STEPS[idx - 1]);
            }
        });
        document.getElementById('chirp-faster').addEventListener('click', function() {
            var idx = SPEED_STEPS.indexOf(chirpSpeed);
            if (idx < SPEED_STEPS.length - 1) {
                setSpeed(SPEED_STEPS[idx + 1]);
            }
        });
    }

    /**
     *
     * @param {*} rate
     */
    function setSpeed(rate) {
        chirpSpeed = rate;
        var lbl = document.getElementById('chirp-speed-lbl');
        if (lbl) {
            lbl.textContent = rate.toFixed(2).replace(/\.?0+$/, '') + '\u00d7';
        }
        // FEAT-CV-SPEAKINGRATE (v1.1.18): Speed is now passed as speakingRate to the
        // Google TTS API so the audio is generated at the correct pace natively.
        // Changing AudioBufferSourceNode.playbackRate after the fact raised pitch
        // (chipmunk effect). Instead:
        //   1. Discard the prefetch cache — it holds audio baked at the old speed.
        //   2. Stop the current segment and restart it from the beginning so the
        //      new speed takes effect immediately, not just on the next paragraph.
        prefetchCache = {};
        if (isPlaying && !isPaused) {
            if (activeSource) {
                try {
                    activeSource.onended = null;
                    activeSource.stop();
                } catch (e) { /* Ignored. */ }
                activeSource = null;
            }
            activeBuffer = null;
            activeOnDone = null;
            pauseOffset = 0;
            playSegAt(curIdx);
        }
    }

    /**
     * Progress status hook (intentionally silent for students).
     */
    function setStatus() {
        // Progress messages are not shown to students.
    }

    // FIX-CV-SHOW-ERRORS (v1.1.41): user-facing notices (errors, out of credits,
    // nothing to read). Progress chatter still goes to the silent setStatus().
    /**
     *
     * @param {string} msg
     * @param {boolean} isError
     */
    function notify(msg, isError) {
        var el = document.getElementById('chirp-status');
        if (!el) {
            return;
        }
        el.textContent = msg || '';
        el.title = msg || '';
        el.className = 'chirp-status' + (isError ? ' is-error' : '');
    }

    /**
     *
     * @param {string} msg
     */
    function friendlyError(msg) {
        if (/credit/i.test(msg || '')) {
            return str('msgnocredits');
        }
        if (/not configured/i.test(msg || '')) {
            return str('msgnotconfigured');
        }
        return str('msgerror', String(msg || '').substring(0, 120));
    }

    /**
     * Play button label.
     *
     * @returns {string}
     */
    function playLabel() {
        return '&#9654; ' + esc(str('play'));
    }

    /**
     * Pause button label.
     *
     * @returns {string}
     */
    function pauseLabel() {
        return '&#9646;&#9646; ' + esc(str('pause'));
    }

    /**
     *
     * @param {*} on
     */
    function setLoading(on) {
        var play = document.getElementById('chirp-play');
        if (!play) {
            return;
        }
        if (on) {
            play.disabled = true;
            play.innerHTML = '&#8987; ' + esc(str('loading'));
        } else {
            play.innerHTML = playLabel();
        }
    }

    /**
     *
     * @param {string} msg
     */
    function detectionFailed(msg) {
        detectState = 'failed';
        setStatus(msg);
        if (pendingPlay) {
            pendingPlay = false;
            setLoading(false);
            setBtns(false);
            notify(str('msgnotext'), true);
        }
    }

    /**
     *
     * @param {*} playing
     */
    function setBtns(playing) {
        var play = document.getElementById('chirp-play');
        var pause = document.getElementById('chirp-pause');
        var stop = document.getElementById('chirp-stop');
        if (!play) {
            return;
        }
        play.disabled = playing;
        if (!playing) {
            play.innerHTML = playLabel();
        }
        pause.disabled = !playing;
        stop.disabled = !playing;
        if (!playing) {
            pause.innerHTML = pauseLabel();
        }
    }


    // ── SCORM iframe detection ─────────────────────────────────────────────────
    /**
     *
     */
    function watchForIframe() {
        var attempts = 0;
        var t = setInterval(function() {
            attempts++;
            var frame = findFrame();
            if (frame) {
                clearInterval(t);
                setStatus('SCORM found, loading&#8230;');
                onFrameFound(frame);
            }
            if (attempts > 120) { // 60 s timeout
                clearInterval(t);
                detectionFailed('SCORM iframe not detected');
            }
        }, 500);
    }

    /**
     *
     */
    function findFrame() {
        return (
            document.getElementById('scorm_object') ||
            document.querySelector('iframe[name="scorm_object"]') ||
            document.querySelector('iframe[id*="scorm"]') ||
            document.querySelector('iframe[name*="scorm"]') ||
            document.querySelector('#scorm_wrapper iframe') ||
            document.querySelector('iframe[src*="scormcontent"]') ||
            document.querySelector('iframe[src*="index.html"]')
        );
    }

    // FIX-CV-RISE-DETECT (v1.1.0): Recursive Rise 360 document finder.
    //
    // Confirmed root cause (from live diagnostic console output):
    //   Wrapper page text:        0 chars
    //   Nested iframe count:      4
    //   Nested iframe #0 text:    14520 chars
    //   Nested iframe #0 .fr-view: 36 elements
    //
    // The outer SCORM wrapper frame has 0 chars of body text and 4 nested iframes.
    // The actual Rise 360 content lives in iframe #0, identifiable by .fr-view.
    // Text-length heuristics are unreliable when intermediate shell frames also
    // have > 100–300 chars (script blocks, status text, accessibility labels).
    //
    // Fix: use class-based fingerprinting to identify the Rise 360 document.
    // Articulate Rise ALWAYS renders .fr-view (Froala editor container) and
    // .block-text__container inside its lesson documents. Recursively drill into
    // child iframes until these classes are found. If not found (non-Rise SCORM),
    // fall back to text-length heuristic via findAnyContentDoc().
    /**
     *
     * @param {*} doc
     */
    function findRiseDocument(doc) {
        try {
            if (!doc || !doc.body) {
                return null;
            }
            // Rise 360 fingerprint — present in every Rise lesson document.
            if (doc.querySelector('.fr-view') ||
                doc.querySelector('.block-text__container')) {
                return doc;
            }
            // Recursively check child iframes.
            var frames = doc.querySelectorAll('iframe');
            for (var i = 0; i < frames.length; i++) {
                try {
                    var childDoc = frames[i].contentDocument;
                    if (!childDoc && frames[i].contentWindow) {
                        childDoc = frames[i].contentWindow.document;
                    }
                    var found = childDoc ? findRiseDocument(childDoc) : null;
                    if (found) {
                        return found;
                    }
                } catch (e) { /* Cross-origin — skip */ }
            }
        } catch (e) { /* Ignore */ }
        return null;
    }

    // Fallback for non-Rise SCORM: finds the child iframe with the most text,
    // or returns the outer doc itself when no nested frames have enough content.
    /**
     *
     * @param {*} outerDoc
     */
    function findAnyContentDoc(outerDoc) {
        try {
            var frames = outerDoc.querySelectorAll('iframe');
            for (var i = 0; i < frames.length; i++) {
                try {
                    var childDoc = frames[i].contentDocument;
                    if (!childDoc && frames[i].contentWindow) {
                        childDoc = frames[i].contentWindow.document;
                    }
                    var childText = (childDoc && childDoc.body) ? (childDoc.body.textContent || '').trim() : '';
                    if (childText.length > 100) {
                        return childDoc;
                    }
                } catch (e) { /* Cross-origin — skip */ }
            }
        } catch (e) { /* Ignore */ }
        return outerDoc;
    }

    /**
     *
     * @param {*} frame
     */
    function onFrameFound(frame) {
        /**
         *
         */
        function tryAccess() {
            try {
                var outerDoc = frame.contentDocument || frame.contentWindow.document;
                if (outerDoc && outerDoc.body) {
                    // Pass the outer frame directly — waitForContent() will call
                    // resolveContentDoc() on every poll tick so it can switch to a
                    // child iframe (e.g. scormdriver_content) once it has loaded.
                    waitForContent(frame, outerDoc);
                } else {
                    setTimeout(tryAccess, 1500);
                }
            } catch (e) {
                // Cross-origin — cannot inject
                detectionFailed('Cross-origin SCORM not supported');
            }
        }

        // Immediate check if already loaded
        try {
            var existing = frame.contentDocument;
            if (existing && existing.readyState === 'complete' && existing.body) {
                setTimeout(tryAccess, 800);
                return;
            }
        } catch (e) { /* Cross-origin check */ }

        frame.addEventListener('load', function() {
            setTimeout(tryAccess, 800);
        });
    }

    // ── Wait for Rise 360 content to render ───────────────────────────────────
    // Rise 360 is a React SPA — the iframe 'load' event fires before its JS
    // finishes rendering DOM. Poll until the body has substantial text (up to 40 s).
    //
    // FIX-CV-TABBLOCK (v1.0.4): Switched readiness check to body.textContent length
    // (>150 chars) — reliable for ALL Rise 360 block types including tabs/accordions.
    //
    // FIX-CV-RESOLVE-ALWAYS (v1.0.9): resolveContentDoc() is now called on EVERY tick
    // BEFORE the body-text threshold check. Previously the resolve only ran when
    // bodyText <= 150 — meaning if the outer SCORM shell had 151-500 chars (scripts,
    // status messages, a11y labels) the poller would proceed with the shell doc and
    // extractSegments would find zero lesson elements ("No text sections found").
    // The correct order is: resolve first (switch to child iframe if one has content),
    // then check whether the resolved doc has enough text to proceed.
    // FIX-CV-IMG-LABELS (v1.1.8): Removed figcaption (image captions), dt and dd
    // (definition list terms — used by Rise 360 for tab labels/accordion UI chrome).
    // Headings, paragraphs, and list items cover all real narration content.
    var CONTENT_SELECTOR = 'h1,h2,h3,h4,h5,h6,p,li,blockquote';

    // Rise 360 non-semantic text containers used in tab, accordion, and statement
    // blocks. Used as fallback when CONTENT_SELECTOR finds nothing.
    // FIX-CV-IMG-LABELS (v1.1.8): Removed label-text (image hotspot labels),
    // marker__content (image map markers), and labeled-graphic (image-with-labels
    // component) — all select image annotation text that must not be narrated.
    var RISE_FALLBACK_SELECTOR = [
        '[class*="text-block"]',
        '[class*="block__body"]',
        '[class*="block__content"]',
        '[class*="paragraph-text"]',
        '[class*="accordion__panel"]',
        '[class*="tab__panel"]',
        '[class*="statement__text"]',
        '[class*="timeline__text"]',
        '[class*="flashcard__"]',
        '[class*="sorting-layout__text"]'
    ].join(',');

    /**
     *
     * @param {HTMLElement} frame
     */
    function waitForContent(frame) {
        var attempts = 0;

        var t = setInterval(function() {
            attempts++;
            try {
                var outerDoc = frame.contentDocument || frame.contentWindow.document;

                // FIX-CV-RISE-DETECT (v1.1.0): Try Rise 360 class fingerprinting first.
                // findRiseDocument() recursively drills into nested iframes looking for
                // .fr-view / .block-text__container — the CSS classes Articulate Rise
                // renders in every lesson document. This is reliable regardless of how
                // many SCORM wrapper frames exist or how much text they contain.
                var riseDoc = findRiseDocument(outerDoc);
                if (riseDoc) {
                    clearInterval(t);
                    iframeDoc = riseDoc;
                    onContentReady(riseDoc);
                    return;
                }

                // Fallback for non-Rise SCORM: use text-length heuristic.
                // Drills into child iframes looking for one with > 100 chars.
                var contentDoc = findAnyContentDoc(outerDoc);
                var bodyText = contentDoc.body ? (contentDoc.body.textContent || '').trim() : '';
                if (bodyText.length > 150) {
                    clearInterval(t);
                    iframeDoc = contentDoc;
                    onContentReady(contentDoc);
                } else if (attempts > 80) { // 40 s timeout
                    clearInterval(t);
                    detectionFailed('No readable text found \u2014 ensure SCORM is on a lesson page');
                } else {
                    setStatus('Loading content&#8230; (' + attempts + ')');
                }
            } catch (e) {
                clearInterval(t);
                detectionFailed('Cannot access content: ' + e.message);
            }
        }, 500);
    }

    // ── Content ready — inject everything ─────────────────────────────────────
    // FIX-CV-CONTENT-DELAY (v1.0.2): Rise 360 React SPA continues rendering for
    // up to ~1 s after the first text elements appear. Calling rebuildIcons()
    // immediately at that point finds far fewer segments than the final DOM.
    // Extra 1.2 s delay catches the full render before we scan for paragraphs.
    //
    // FIX-CV-RISE-DETECT (v1.1.0): Signature changed from (frame, doc) to just (doc).
    // We use the already-resolved iframeDoc directly in the setTimeout — previously
    // it re-accessed frame.contentDocument which would return the outer SCORM shell
    // document when frame was the outer wrapper (not the nested Rise 360 iframe).
    /**
     *
     * @param {*} doc
     */
    function onContentReady(doc) {
        injectIframeStyles(doc);
        watchContentMutations(doc);
        setTimeout(function() {
            try {
                rebuildIcons(iframeDoc);
            } catch (e) { /* Cross-origin race */ }
        }, 1200);
    }

    // ── Extract text segments and inject speaker icons ─────────────────────────
    /**
     *
     * @param {*} doc
     */
    function rebuildIcons(doc) {
        // Remove any previously injected icons (from older plugin versions).
        var old = doc.querySelectorAll('.chirp-icon');
        for (var i = 0; i < old.length; i++) {
            if (old[i].parentNode) {
                old[i].parentNode.removeChild(old[i]);
            }
        }

        segments = extractSegments(doc);

        // FEAT-CV-COVERAGEVERIFY: register this screen in the running scan manifest (or
        // re-select it, if the teacher has navigated back to a screen already seen this
        // session — never wipe cacheKeys already recorded for it).
        currentScreenId = computeScreenId(doc, segments);
        if (segments.length > 0 && !scanManifest[currentScreenId]) {
            scanManifest[currentScreenId] = {cacheKeys: {}};
        }
        updateScanButton();

        // Per-paragraph icons removed (v1.1.6) — use the toolbar Play button.
        var count = segments.length;
        if (count === 0) {
            setStatus('No text sections found \u2014 navigate to a lesson then click Play');
        } else {
            detectState = 'ready';
        }

        // FIX-CV-EARLY-PLAY (v1.1.41): start a Play that was pressed while loading.
        if (pendingPlay && count > 0) {
            pendingPlay = false;
            unlockAudioCtx(startPlayback);
        }
    }

    /**
     * A stable-enough id for "which screen is this", so the full-activity scan manifest can
     * tell screens apart across Rise 360's SPA navigation. Rise 360 typically hash-routes
     * (e.g. #/lessons/<id>/screens/<id>), so the iframe's own location is tried first; a
     * content fingerprint (first segment's text, which does not change if the same screen is
     * revisited) is the fallback for anything that does not hash-route.
     *
     * @param {*} doc
     * @param {Array} segs Segments just extracted for this screen.
     * @returns {string}
     */
    function computeScreenId(doc, segs) {
        try {
            var win = doc.defaultView || doc.parentWindow;
            if (win && win.location) {
                var routed = (win.location.hash || '') + (win.location.pathname || '');
                routed = routed.replace(/^#?\/?/, '').trim();
                if (routed.length > 0) {
                    return routed;
                }
            }
        } catch (e) { /* Cross-origin or detached frame — fall through to fingerprint. */ }

        if (segs && segs.length > 0 && segs[0].text) {
            return 'fp:' + segs[0].text.substring(0, 80);
        }
        return 'unknown';
    }

    /**
     * Adds one confirmed cacheKey to the running scan manifest for a screen.
     *
     * @param {string} screenId
     * @param {string} cacheKey
     */
    function recordCacheKey(screenId, cacheKey) {
        if (!screenId) {
            return;
        }
        if (!scanManifest[screenId]) {
            scanManifest[screenId] = {cacheKeys: {}};
        }
        scanManifest[screenId].cacheKeys[cacheKey] = true;
        updateScanButton();
    }

    /**
     *
     * @param {*} doc
     */
    function extractSegments(doc) {
        // FIX-CV-FALLBACK (v1.0.5): Previously the Rise 360 fallback selector
        // only ran when candidates.length === 0 (no DOM nodes found at all).
        // But Rise 360 pages often have stray <p> tags in nav/accessibility
        // elements — these satisfy candidates.length > 0, then ALL get filtered
        // out (too short, aria-hidden, etc.), and results stays empty while the
        // fallback never fires. Fix: check results.length === 0 AFTER filtering,
        // not candidates.length === 0 BEFORE filtering.
        var results = extractFromCandidates(doc, doc.querySelectorAll(CONTENT_SELECTOR));

        if (results.length === 0) {
            try {
                results = extractFromCandidates(doc, doc.querySelectorAll(RISE_FALLBACK_SELECTOR));
            } catch (e) { /* Ignore invalid selector in older browsers */ }
        }

        return results;
    }

    /**
     *
     * @param {*} doc
     * @param {*} candidates
     */
    function extractFromCandidates(doc, candidates) {
        var results = [];
        var seenEls = []; // Deduplicate DOM nodes
        var seenText = []; // FIX-CV-AUDIT-DUP (v1.0.6): deduplicate by text content.
                             // Rise 360 sometimes renders the same paragraph in both
                             // a visible element AND an aria-labelled screen-reader clone.
                             // Both pass isAriaHidden() (neither has aria-hidden="true")
                             // but are different DOM nodes — seenEls alone won't catch them.
                             // A second check on the extracted text string prevents the same
                             // sentence being read aloud twice.

        for (var i = 0; i < candidates.length; i++) {
            var el = candidates[i];

            if (seenEls.indexOf(el) !== -1) {
                continue;
            }
            if (hasForbiddenAncestor(el)) {
                continue;
            }
            if (hasForbiddenAncestorClass(el)) {
                continue;
            } // FIX-CV-IMG-LABELS (v1.1.8)
            if (isAriaHidden(el)) {
                continue;
            }
            if (hasSkipClass(el)) {
                continue;
            }

            // FIX-CV-LI-DUP (v1.1.7): Rise 360 renders <li><p>text</p></li>.
            // Both the <li> and the child <p> are in CONTENT_SELECTOR, causing
            // the same sentence to be read twice. Skip any <li> that contains
            // block-level children — those children will be selected individually.
            var tag = el.tagName ? el.tagName.toLowerCase() : '';
            if (tag === 'li' && el.querySelector('p,h1,h2,h3,h4,h5,h6,blockquote')) {
                continue;
            }

            var text = cleanText(el);
            if (!text || text.length < 6) {
                continue;
            }
            if (/^[\d\s\W]+$/.test(text)) {
                continue;
            }
            if (seenText.indexOf(text) !== -1) {
                continue;
            }

            seenEls.push(el);
            seenText.push(text);
            results.push({el: el, text: text});
        }

        return results;
    }

    /**
     *
     * @param {HTMLElement} el
     */
    function hasForbiddenAncestor(el) {
        var node = el.parentElement;
        while (node && node !== document.body) {
            var tag = node.tagName ? node.tagName.toLowerCase() : '';
            if (SKIP_TAGS[tag]) {
                return true;
            }
            node = node.parentElement;
        }
        return false;
    }

    // FIX-CV-IMG-LABELS (v1.1.8): Check ancestor CSS classes as well as tags.
    // A <p> inside .labeled-graphic__label won't have that class itself — only
    // ancestor class matching can block it. Mirrors hasForbiddenAncestor logic.
    /**
     *
     * @param {HTMLElement} el
     */
    function hasForbiddenAncestorClass(el) {
        var node = el.parentElement;
        while (node && node !== document.body) {
            var cls = (node.className || '').toLowerCase();
            for (var j = 0; j < SKIP_ANCESTOR_CLASS_PATTERNS.length; j++) {
                if (cls.indexOf(SKIP_ANCESTOR_CLASS_PATTERNS[j]) !== -1) {
                    return true;
                }
            }
            node = node.parentElement;
        }
        return false;
    }

    /**
     *
     * @param {HTMLElement} el
     */
    function isAriaHidden(el) {
        var node = el;
        while (node) {
            if (node.getAttribute && node.getAttribute('aria-hidden') === 'true') {
                return true;
            }
            node = node.parentElement;
        }
        return false;
    }

    /**
     *
     * @param {HTMLElement} el
     */
    function hasSkipClass(el) {
        var className = (el.className || '').toLowerCase();
        for (var i = 0; i < SKIP_CLASS_PATTERNS.length; i++) {
            if (className.indexOf(SKIP_CLASS_PATTERNS[i]) !== -1) {
                return true;
            }
        }
        return false;
    }

    /**
     *
     * @param {HTMLElement} el
     */
    function cleanText(el) {
        var clone = el.cloneNode(true);

        // Remove elements that must never contribute text.
        // FIX-CV-IMG-LABELS (v1.1.8): Added [role="img"] (elements acting as images
        // that may have text children serving as alt descriptions) and figcaption
        // (image captions embedded inside figure elements that may appear as children
        // of otherwise valid content blocks).
        var removables = clone.querySelectorAll(
            'img, svg, canvas, button, figcaption, [role="img"], ' +
            '[aria-hidden="true"], .sr-only, ' +
            '.visually-hidden, [aria-label]:not([role="text"]), noscript'
        );
        for (var i = 0; i < removables.length; i++) {
            if (removables[i].parentNode) {
                removables[i].parentNode.removeChild(removables[i]);
            }
        }

        return (clone.textContent || clone.innerText || '').replace(/\s+/g, ' ').trim();
    }

    // InjectIcon removed in v1.1.6 — per-paragraph icons replaced by toolbar-only UX.

    // ── Mutation observer: re-inject when Rise 360 navigates to next screen ────
    // FIX-CV-RISE-DETECT (v1.1.0): Signature changed from (frame, doc) to (doc).
    // Rise 360 uses React routing — navigating between lesson pages mutates the
    // existing document's DOM rather than loading a new iframe document. The
    // mutation callback now uses iframeDoc directly (already the resolved Rise 360
    // document) instead of re-accessing frame.contentDocument (which would return
    // the outer SCORM shell document if frame was the wrapper, not the Rise frame).
    /**
     *
     * @param {*} doc
     */
    function watchContentMutations(doc) {
        if (iframeObs) {
            iframeObs.disconnect();
        }

        var debounce = null;

        iframeObs = new MutationObserver(function(mutations) {
            // Only react to substantial DOM additions (Rise 360 routing)
            var hasNewElements = false;
            for (var i = 0; i < mutations.length; i++) {
                var added = mutations[i].addedNodes;
                for (var j = 0; j < added.length; j++) {
                    if (added[j].nodeType === 1) { // ELEMENT_NODE
                        hasNewElements = true;
                        break;
                    }
                }
                if (hasNewElements) {
                    break;
                }
            }
            if (!hasNewElements) {
                return;
            }

            if (debounce) {
                clearTimeout(debounce);
            }
            debounce = setTimeout(function() {
                try {
                    // IframeDoc is already the resolved Rise 360 content document.
                    stopAll();
                    rebuildIcons(iframeDoc);
                } catch (e) { /* Cross-origin race */ }
            }, 900);
        });

        iframeObs.observe(doc.body, {childList: true, subtree: true});
    }

    // ── Inject CSS into the Rise 360 iframe ───────────────────────────────────
    /**
     *
     * @param {*} doc
     */
    function injectIframeStyles(doc) {
        if (doc.getElementById('chirp-iframe-css')) {
            return;
        }
        var s = doc.createElement('style');
        s.id = 'chirp-iframe-css';
        s.textContent =
            /* Currently-reading element highlight (v1.1.10).
               box-shadow: inset keeps the border INSIDE the element box so it
               never overlaps adjacent list items (outline would bleed outside).
               position:relative + z-index ensure the shadow renders above siblings. */
            '.chirp-hl{' +
            '  background:rgba(37,99,235,0.09)!important;' +
            '  border-radius:3px;' +
            '  box-shadow:inset 0 0 0 2px rgba(37,99,235,0.28);' +
            '  padding:5px 10px!important;' +
            '  position:relative;' +
            '  z-index:1;' +
            '  transition:background 0.25s,box-shadow 0.25s;' +
            '}';
        if (doc.head) {
            doc.head.appendChild(s);
        }
    }

    // ── AudioContext helpers ───────────────────────────────────────────────────
    // FIX-CV-AUTOPLAY (v1.1.5): browsers block audio.play() called from async
    // XHR callbacks because the user-gesture token has expired by the time the
    // TTS response arrives. AudioContext sidesteps this: creating/resuming the
    // context during the click unlocks it permanently for the page session, and
    // BufferSource.start() from any async callback plays without restriction.
    //
    // FIX-CV-MAC-RESUME (v1.1.32): .resume() returns a Promise. On Mac Safari
    // the AudioContext stays in 'suspended' state for a brief moment after the
    // synchronous .resume() call. Calling BufferSource.start() before the
    // promise resolves silently fails on Safari — audio never plays.
    // Fix: accept an optional callback that fires only once the context is
    // confirmed 'running'. AudioContext creation + .resume() still happen
    // synchronously inside the user-gesture handler (required by all browsers).
    // The callback fires in the .then() microtask — still within the gesture
    // window for Chrome, and safely after resume for Safari.
    /**
     *
     * @param {Function} cb
     */
    function unlockAudioCtx(cb) {
        if (!chirpCtx) {
            chirpCtx = new (window.AudioContext || window.webkitAudioContext)();
        }
        if (chirpCtx.state === 'suspended') {
            chirpCtx.resume().then(function() {
                if (cb) {
                    window.setTimeout(cb, 0);
                }
                return null;
            }).catch(function() {
                if (cb) {
                    window.setTimeout(cb, 0);
                }
            });
        } else {
            if (cb) {
                cb();
            }
        }
    }

    // Start playing an AudioBuffer from a given offset (seconds).
    // Stores references so pause/resume can stop and restart from same position.
    /**
     *
     * @param {*} buffer
     * @param {*} offset
     * @param {Function} onDone
     */
    function _playBuffer(buffer, offset, onDone) {
        activeBuffer = buffer;
        activeOnDone = onDone;
        segStartTime = chirpCtx.currentTime - offset;

        activeSource = chirpCtx.createBufferSource();
        activeSource.buffer = buffer;
        activeSource.connect(chirpCtx.destination);
        // Speed is controlled entirely by speakingRate on the server (Google TTS).
        // DO NOT set playbackRate here — it shifts pitch (chipmunk effect).
        activeSource.onended = function() {
            activeSource = null;
            pauseOffset = 0;
            if (onDone && isPlaying) {
                onDone();
            }
        };
        activeSource.start(0, offset);
    }

    // ── Playback: Play All ─────────────────────────────────────────────────────
    /**
     *
     */
    function onPlayAll() {
        notify('');
        // FIX-CV-NO-CREDS (v1.1.32 / v1.1.41): now visible to the user.
        if (!MCfg.hasCredentials) {
            notify(str('msgnotconfigured'), true);
            return;
        }
        // FIX-CV-CONTENT-DELAY (v1.0.2): synchronous rescan if the async rebuild
        // has not fired yet.
        if (segments.length === 0 && iframeDoc) {
            try {
                rebuildIcons(iframeDoc);
            } catch (e) { /* Ignored. */ }
        }
        if (segments.length === 0) {
            if (detectState !== 'failed') {
                // FIX-CV-EARLY-PLAY (v1.1.41): lesson still loading. Unlock audio
                // now (inside the click gesture) and start once content is found.
                unlockAudioCtx();
                pendingPlay = true;
                setLoading(true);
                return;
            }
            notify(str('msgnotext'), true);
            return;
        }
        // FIX-CV-MAC-RESUME (v1.1.32): playback starts once the AudioContext is
        // confirmed running (required on Mac Safari).
        unlockAudioCtx(startPlayback);
    }

    /**
     *
     */
    function startPlayback() {
        setLoading(false);
        stopAll();
        isPlaying = true;
        isPaused = false;
        curIdx = 0;
        setBtns(true);
        playSegAt(0);
    }

    /**
     *
     * @param {number} idx
     */
    function playSegAt(idx) {
        if (!isPlaying || isPaused || idx >= segments.length) {
            if (idx >= segments.length && isPlaying) {
                finishAll();
            }
            return;
        }
        curIdx = idx;

        highlightSeg(idx);
        fetchAndPlay(segments[idx].text, function() {
            clearHl();
            if (isPlaying && !isPaused) {
                playSegAt(idx + 1);
            }
        });
    }

    // ── Playback: Pause / Resume ───────────────────────────────────────────────
    /**
     *
     */
    function onPauseResume() {
        var btn = document.getElementById('chirp-pause');
        if (!chirpCtx) {
            return;
        }
        if (!isPaused) {
            // Pause: stop the source and record where we are
            if (activeSource) {
                pauseOffset = Math.max(0, chirpCtx.currentTime - segStartTime);
                try {
                    activeSource.onended = null;
                    activeSource.stop();
                } catch (e) { /* Ignored. */ }
                activeSource = null;
            }
            isPaused = true;
            isPlaying = false;
            if (btn) {
                btn.innerHTML = '&#9654; ' + esc(str('resume'));
            }
        } else {
            // Resume: restart from saved offset
            if (activeBuffer) {
                isPaused = false;
                isPlaying = true;
                if (btn) {
                    btn.innerHTML = pauseLabel();
                }
                _playBuffer(activeBuffer, pauseOffset, activeOnDone);
            }
        }
    }

    // ── Playback: Stop ─────────────────────────────────────────────────────────
    /**
     *
     */
    function onStop() {
        stopAll();
        finishAll();
    }

    // ── FEAT-CV-COVERAGEVERIFY: full-activity scan submission ─────────────────
    // The toolbar never decides for itself that a scan is "complete" — only the person doing
    // the walkthrough does, by clicking this once they have genuinely played through every
    // screen. What gets submitted is exactly what scanManifest has accumulated this session;
    // nothing here invents coverage for a screen never actually visited.
    /**
     * Reflects how many screens have been seen this session on the scan-complete button,
     * so the person doing the walkthrough has a running sense of progress.
     */
    function updateScanButton() {
        var btn = document.getElementById('chirp-scan-complete');
        if (!btn) {
            return;
        }
        var screenCount = Object.keys(scanManifest).length;
        btn.textContent = str('msgscanmarkcomplete') + (screenCount > 0 ? ' (' + screenCount + ')' : '');
    }

    /**
     * Submits the accumulated scanManifest to verify.php with scanComplete:true.
     */
    function onMarkScanComplete() {
        var screenIds = Object.keys(scanManifest);
        if (screenIds.length === 0) {
            notify(str('msgscanhint'), false);
            return;
        }

        var screens = screenIds.map(function(id) {
            return {
                screenId: id,
                cacheKeys: Object.keys(scanManifest[id].cacheKeys)
            };
        });

        setStatus(str('msgscansubmitting'));

        var xhr = new XMLHttpRequest();
        xhr.open('POST', MCfg.verifyUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.timeout = 30000;

        xhr.onload = function() {
            var resp;
            try {
                resp = JSON.parse(xhr.responseText);
            } catch (e) {
                notify(str('msgbadresponse'), true);
                return;
            }
            if (!resp) {
                notify(str('msgbadresponse'), true);
            } else if (resp.status === 'verified') {
                notify(str('msgscanverified'), false);
            } else if (resp.status === 'incomplete') {
                var missing = (resp.missingKeys && resp.missingKeys.length) || 0;
                notify(str('msgscanincomplete', missing), false);
            } else {
                notify(str('msgscanerror', resp.error || ''), true);
            }
        };
        xhr.onerror = xhr.ontimeout = function() {
            notify(str('msgscanerror', str('msgnetwork')), true);
        };

        xhr.send(JSON.stringify({
            sesskey: MCfg.sesskey,
            courseid: MCfg.courseId || 0,
            cmid: MCfg.cmId || 0,
            voice: resolvedVoice,
            language: resolvedLang,
            speakingRate: chirpSpeed,
            scanComplete: true,
            screens: screens
        }));
    }

    /**
     *
     */
    function stopAll() {
        isPlaying = false;
        if (activeSource) {
            try {
                activeSource.onended = null;
                activeSource.stop();
            } catch (e) { /* Ignored. */ }
            activeSource = null;
        }
        activeBuffer = null;
        activeOnDone = null;
        pauseOffset = 0;
        prefetchCache = {}; // Discard any pre-fetched buffers on stop
        clearHl();
    }

    /**
     *
     */
    function finishAll() {
        isPlaying = false;
        isPaused = false;
        clearHl();
        setBtns(false);
    }

    // ── Highlight currently-reading element ────────────────────────────────────
    // FIX-CV-HL-TARGET (v1.1.10): After v1.1.7, the segment element for a Rise 360
    // <li><p>text</p></li> bullet is the inner <p>, not the <li>.  Highlighting the
    // <p> leaves the list-item marker area unstyled and looks wrong.  Walk up to the
    // parent <li> (if one exists within two hops) so the highlight covers the whole
    // visual bullet.  Stop at ul/ol/div/section — never climb past a list container.
    /**
     *
     * @param {HTMLElement} el
     */
    function getHighlightEl(el) {
        var tag = el.tagName ? el.tagName.toLowerCase() : '';
        if (tag === 'li') {
            return el;
        }
        var par = el.parentElement;
        while (par) {
            var ptag = par.tagName ? par.tagName.toLowerCase() : '';
            if (ptag === 'li') {
                return par;
            }
            if (ptag === 'ul' || ptag === 'ol' || ptag === 'div' ||
                ptag === 'section' || ptag === 'article' || ptag === 'body') {
                    break;
                }
            par = par.parentElement;
        }
        return el;
    }

    /**
     *
     * @param {number} idx
     */
    function highlightSeg(idx) {
        clearHl();
        var seg = segments[idx];
        if (!seg) {
            return;
        }
        var hlEl = getHighlightEl(seg.el);
        hlEl.classList.add('chirp-hl');
        try {
            hlEl.scrollIntoView({behavior: 'smooth', block: 'center'});
        } catch (e) { /* Ignored. */ }
    }

    /**
     *
     */
    function clearHl() {
        if (!iframeDoc) {
            return;
        }
        var hls = iframeDoc.querySelectorAll('.chirp-hl');
        for (var i = 0; i < hls.length; i++) {
            hls[i].classList.remove('chirp-hl');
        }
    }

    // ── TTS fetch via ajax.php ─────────────────────────────────────────────────
    /**
     *
     * @param {string} text
     * @param {Function} onDone
     */
    function fetchAndPlay(text, onDone) {
        // PERF-CV-PREFETCH (v1.1.7): Check if the next segment was pre-fetched
        // while the previous one was playing — use it directly to eliminate gaps.
        if (prefetchCache[curIdx] && prefetchCache[curIdx] !== 'pending') {
            var cached = prefetchCache[curIdx];
            delete prefetchCache[curIdx];
            // FIX-CV-HL-PERSIST (v1.1.11): Do NOT call stopAll() here.
            // stopAll() calls clearHl(), erasing the highlight that playSegAt()
            // just set — so the segment played with no visual highlight at all.
            // stopAll() also wipes prefetchCache entirely, defeating the prefetch.
            // Instead, just defensively stop any lingering audio source.
            if (activeSource) {
                try {
                    activeSource.onended = null;
                    activeSource.stop();
                } catch (e) { /* Ignored. */ }
                activeSource = null;
            }
            isPlaying = true;
            _playBuffer(cached, 0, onDone);
            prefetchNext(curIdx + 1);
            return;
        }

        var voice = resolvedVoice;
        var lang = resolvedLang;
        var screenIdAtSend = currentScreenId; // FEAT-CV-COVERAGEVERIFY

        var xhr = new XMLHttpRequest();
        xhr.open('POST', MCfg.proxyUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

        xhr.onload = function() {
            if (!isPlaying && !isPaused) {
                return;
            }
            var resp;
            try {
                resp = JSON.parse(xhr.responseText);
            } catch (e) {
                notify(str('msgbadresponse'), true);
                finishAll();
                return;
            }
            if (resp && resp.ok && resp.audioContent) {
                if (resp.cacheKey) {
                    recordCacheKey(screenIdAtSend, resp.cacheKey);
                }
                playBase64(resp.audioContent, onDone);
            } else {
                var msg = (resp && resp.error) ? resp.error : 'TTS request failed';
                notify(friendlyError(msg), true);
                finishAll();
            }
        };

        xhr.onerror = function() {
            notify(str('msgnetwork'), true);
            finishAll();
        };

        xhr.ontimeout = function() {
            notify(str('msgtimeout'), true);
            finishAll();
        };

        xhr.timeout = 30000;

        var body = {
            sesskey: MCfg.sesskey,
            action: 'synthesize',
            text: text.substring(0, 4500),
            voice: voice,
            language: lang,
            speakingRate: chirpSpeed, // FEAT-CV-SPEAKINGRATE (v1.1.18)
            courseid: MCfg.courseId || 0,
            cmid: MCfg.cmId || 0 // FEAT-CV-COVERAGE (v1.2.0): lets ajax.php log this segment's coverage.
        };

        // FIX-CV-HEADING-GAP (v1.1.23): kick off the NEXT segment's fetch in parallel
        // with this one. Without this, the next segment only starts fetching after
        // the current one finishes playing — causing a ~3 s gap for short headings.
        // prefetchNext guards against double-fetching (no-op if already pending/done).
        prefetchNext(curIdx + 1);

        xhr.send(JSON.stringify(body));
    }

    // ── Prefetch next segment while current one is playing ────────────────────
    // PERF-CV-PREFETCH (v1.1.7): Fires a background TTS request for segment idx
    // while the previous segment is still audible. By the time the current audio
    // ends (~3–10 s), the next segment's audio is already decoded and ready in
    // prefetchCache — fetchAndPlay picks it up immediately with no gap.
    //
    // FIX-CV-CASCADE-PREFETCH (v1.1.25): After decoding segment idx, immediately
    // also start prefetchNext(idx+1) — one cascade level only (isCascade guard).
    // Root cause of heading→paragraph gap: the heading (e.g. "Porosity") was
    // pre-fetched while the previous long paragraph played, but paragraph idx+1
    // only started fetching when the heading STARTED playing (~0.5 s clip).
    // 0.5 s audio < 3–5 s paragraph TTS synthesis → 2–4 s silence gap.
    // With cascade: when the heading is DECODED (while previous paragraph still
    // plays), the paragraph fetch fires immediately.  By the time the previous
    // paragraph ends and the heading plays, the paragraph is already cached →
    // zero gap.
    //
    // FIX-CV-DEEP-CASCADE (v1.1.30): Extend cascade from 1 level to 2 levels.
    // Root cause of gap resurfacing on cold TTS cache (e.g. after switching to a
    // new voice/accent): changing voice or language invalidates all server-side
    // audio. On a cold cache each synthesis takes 3–5 s. A 1-level cascade fires
    // prefetch(N+1) when N is decoded, but if the segment BEFORE the heading is
    // short (<3 s), the 2nd-level paragraph (N+2) only starts fetching when N+1
    // STARTS playing — again too late. With a 2-level cascade, prefetch(N+2)
    // fires as soon as N+1 is decoded (while para0 is still playing), giving 10+
    // seconds for two cold-cache syntheses to complete before either short segment
    // can expose the gap.
    // isCascade is now a numeric depth (0 = normal, 1 = first cascade,
    // 2 = second cascade). Cascade stops at depth ≥ 2.
    /**
     *
     * @param {number} idx
     * @param {number} cascadeDepth
     */
    function prefetchNext(idx, cascadeDepth) {
        cascadeDepth = cascadeDepth || 0;
        if (!isPlaying || !chirpCtx) {
            return;
        }
        if (idx >= segments.length) {
            return;
        }
        if (prefetchCache[idx]) {
            return;
        } // Already fetching or fetched

        prefetchCache[idx] = 'pending';

        var voice = resolvedVoice;
        var lang = resolvedLang;
        // FIX-CV-PREFETCH-SPEED (v1.1.24): capture speed at send time.
        // If the user changes speed before this XHR returns, the audio is stale
        // (baked at the old speakingRate). Discard it so the correct-speed audio
        // is fetched fresh when the segment actually plays.
        var speedWhenSent = chirpSpeed;
        var screenIdAtSend = currentScreenId; // FEAT-CV-COVERAGEVERIFY

        var xhr = new XMLHttpRequest();
        xhr.open('POST', MCfg.proxyUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.timeout = 30000;

        xhr.onload = function() {
            if (!isPlaying || chirpSpeed !== speedWhenSent) {
                delete prefetchCache[idx];
                return;
            }
            try {
                var resp = JSON.parse(xhr.responseText);
                if (resp && resp.ok && resp.audioContent) {
                    if (resp.cacheKey) {
                        recordCacheKey(screenIdAtSend, resp.cacheKey);
                    }
                    var raw = atob(resp.audioContent);
                    var buf = new Uint8Array(raw.length);
                    for (var i = 0; i < raw.length; i++) {
                        buf[i] = raw.charCodeAt(i);
                    }
                    chirpCtx.decodeAudioData(buf.buffer.slice(0), function(decoded) {
                        if (isPlaying) {
                            prefetchCache[idx] = decoded;
                            // FIX-CV-DEEP-CASCADE (v1.1.30): 2-level cascade.
                            // depth 0 → fires depth 1 (heading prefetch → para prefetch)
                            // depth 1 → fires depth 2 (para prefetch → next-para prefetch)
                            // depth 2 → stops. Eliminates gap on cold TTS cache.
                            if (cascadeDepth < 2) {
                                prefetchNext(idx + 1, cascadeDepth + 1);
                            }
                        } else {
                            delete prefetchCache[idx];
                        }
                    }, function() {
                        delete prefetchCache[idx];
                    });
                } else {
                    delete prefetchCache[idx];
                }
            } catch (e) {
                delete prefetchCache[idx];
            }
        };
        xhr.onerror = xhr.ontimeout = function() {
            delete prefetchCache[idx];
        };

        xhr.send(JSON.stringify({
            sesskey: MCfg.sesskey,
            action: 'synthesize',
            text: segments[idx].text.substring(0, 4500),
            voice: voice,
            language: lang,
            speakingRate: chirpSpeed, // FEAT-CV-SPEAKINGRATE (v1.1.18)
            courseid: MCfg.courseId || 0,
            cmid: MCfg.cmId || 0 // FEAT-CV-COVERAGE (v1.2.0): lets ajax.php log this segment's coverage.
        }));
    }

    // ── Base64 → AudioContext playback ────────────────────────────────────────
    // FIX-CV-AUTOPLAY (v1.1.5): AudioContext is unlocked during the user click
    // (via unlockAudioCtx in onPlayAll / playSingle), so BufferSource.start()
    // can be called from any async callback without autoplay policy interference.
    /**
     *
     * @param {string} b64
     * @param {Function} onDone
     */
    function playBase64(b64, onDone) {
        if (!chirpCtx) {
            notify(str('msgaudionotready'), true);
            finishAll();
            return;
        }

        var raw, pcmBuf;
        try {
            raw = atob(b64);
            pcmBuf = new Uint8Array(raw.length);
            for (var i = 0; i < raw.length; i++) {
                pcmBuf[i] = raw.charCodeAt(i);
            }
        } catch (e) {
            notify(str('msgaudiofailed'), true);
            finishAll();
            return;
        }

        // DecodeAudioData needs a copy of the ArrayBuffer (it transfers ownership)
        chirpCtx.decodeAudioData(pcmBuf.buffer.slice(0), function(decoded) {
            if (!isPlaying) {
                return;
            } // Stop was clicked while TTS was decoding
            // FIX-CV-HL-MISSING (v1.1.17): Do NOT call stopAll() here.
            // stopAll() calls clearHl(), erasing the highlight that playSegAt()
            // already set before the async XHR + decode completed — so every
            // cache-miss segment (first segment, prefetch not ready yet) played
            // audio correctly but with the highlight gone.
            // The cache-hit path (line ~874) already uses this safer pattern.
            // Mirror it: stop only the lingering BufferSource, leave highlight/cache.
            if (activeSource) {
                try {
                    activeSource.onended = null;
                    activeSource.stop();
                } catch (e) { /* Ignored. */ }
                activeSource = null;
            }
            isPlaying = true;
            _playBuffer(decoded, 0, onDone);
            prefetchNext(curIdx + 1); // Start fetching the next segment now
        }, function() {
            notify(str('msgaudiofailed'), true);
            finishAll();
        });
    }

    // ── Public export ──────────────────────────────────────────────────────────
    return {init: init};
            });
