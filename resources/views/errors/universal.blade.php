@php
    $errorCode = (int) ($errorCode ?? 500);
    $errorContent = match ($errorCode) {
        400 => ['title' => 'Bad Request', 'headline' => 'We could not process that request', 'message' => 'The request was incomplete or invalid. Please check what you entered and try again.'],
        401 => ['title' => 'Sign In Required', 'headline' => 'Please sign in to continue', 'message' => 'Your session may have ended. Sign in to your account, then try opening this page again.'],
        403 => ['title' => 'Access Forbidden', 'headline' => 'You do not have access to this page', 'message' => 'Your account does not have permission to open this page. If you think this is a mistake, contact the clinic administrator.'],
        404 => ['title' => 'Page Not Found', 'headline' => 'Oops! Page Not Found', 'message' => 'We could not find the page you are trying to access. It may have been moved or no longer exists.'],
        405 => ['title' => 'Method Not Allowed', 'headline' => 'This action is not available here', 'message' => 'The page does not support the way this request was sent. Return to the previous page and try again.'],
        408 => ['title' => 'Request Timeout', 'headline' => 'That took too long', 'message' => 'The request timed out before it could finish. Please try again.'],
        409 => ['title' => 'Request Conflict', 'headline' => 'This request conflicts with current information', 'message' => 'The information may have changed since you opened this page. Refresh it and try again.'],
        410 => ['title' => 'Page No Longer Available', 'headline' => 'This page is no longer available', 'message' => 'The requested page has been permanently removed. Go back or return to the clinic portal.'],
        413 => ['title' => 'Request Too Large', 'headline' => 'That file or request is too large', 'message' => 'Reduce the size of the information you are sending, then try again.'],
        419 => ['title' => 'Page Expired', 'headline' => 'Your session has expired', 'message' => 'For your security, this page is no longer active. Refresh the page and submit your information again.'],
        422 => ['title' => 'Unable to Process', 'headline' => 'Please check the information', 'message' => 'Some of the information could not be accepted. Go back, review the fields, and try again.'],
        429 => ['title' => 'Too Many Requests', 'headline' => 'Please wait a moment', 'message' => 'There have been too many requests in a short time. Wait briefly, then try again.'],
        500 => ['title' => 'Internal Server Error', 'headline' => 'Something went wrong', 'message' => 'The clinic portal encountered an unexpected problem. Please try again in a moment.'],
        502 => ['title' => 'Bad Gateway', 'headline' => 'The service is temporarily interrupted', 'message' => 'The clinic portal received an invalid response from a service it needs. Please try again shortly.'],
        503 => ['title' => 'Service Unavailable', 'headline' => 'The clinic portal is temporarily unavailable', 'message' => 'The service is temporarily unavailable. Please wait a moment and try again.'],
        504 => ['title' => 'Gateway Timeout', 'headline' => 'The service took too long to respond', 'message' => 'A service needed by the clinic portal did not respond in time. Please try again shortly.'],
        default => ['title' => 'Request Error', 'headline' => 'We could not complete that request', 'message' => 'The clinic portal could not complete your request. Please go back or return to the clinic portal and try again.'],
    };

    $viewer = \Illuminate\Support\Facades\Auth::guard('student')->user() ?? auth()->user();
    $isStudent = $viewer
        && \App\Models\User::normalizeRole((string) $viewer->user_role) === \App\Models\User::ROLE_STUDENT;
    $isAssistant = !$isStudent && optional($viewer)->isStudentAssistant();
    $homeUrl = $isStudent
        ? url('/student/home')
        : ($isAssistant ? url('/assistant/dashboard') : ($viewer ? url('/admin/dashboard') : url('/')));
@endphp
<!doctype html>
<html lang="en" data-error-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fffafb">
    <title>{{ $errorCode }} {{ $errorContent['title'] }} | PUP Taguig Medical Clinic</title>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (() => {
            const clinicTimeZone = @json(config('app.timezone', 'Asia/Manila'));
            const updateErrorPageTheme = () => {
                let hour = new Date().getHours();
                try {
                    const hourPart = new Intl.DateTimeFormat('en-US', {
                        timeZone: clinicTimeZone,
                        hour: '2-digit',
                        hourCycle: 'h23'
                    }).formatToParts(new Date()).find((part) => part.type === 'hour');
                    if (hourPart) hour = Number(hourPart.value);
                } catch (error) {
                    // Use the device clock if the configured timezone is unavailable.
                }

                const isNight = hour >= 18 || hour < 6;
                document.documentElement.dataset.errorTheme = isNight ? 'dark' : 'light';
                document.querySelector('meta[name="theme-color"]')?.setAttribute('content', isNight ? '#11131e' : '#fffafb');
            };

            updateErrorPageTheme();
            window.setInterval(updateErrorPageTheme, 60_000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) updateErrorPageTheme();
            });
        })();
    </script>
    <style nonce="{{ request()->attributes->get('csp_nonce') }}">
        :root {
            color-scheme: light;
            --error-maroon: #920d2e;
            --error-dark: #760b25;
            --error-pink: #f7dfe5;
            --error-pink-soft: #fff3f5;
            --error-gold: #ffd43b;
            --error-ink: #292733;
            --error-muted: #545263;
            --error-line: #f0cbd4;
        }
        html[data-error-theme="dark"] {
            color-scheme: dark;
            --error-maroon: #ff819b;
            --error-dark: #e65070;
            --error-pink: #4b2030;
            --error-pink-soft: #282330;
            --error-ink: #f6eef1;
            --error-muted: #c9c0c9;
            --error-line: rgba(255,129,155,.28);
        }

        * { box-sizing: border-box; }
        html { min-width: 320px; min-height: 100%; background: #fffafb; }
        body {
            min-height: 100vh;
            min-height: 100svh;
            margin: 0;
            overflow: hidden;
            color: var(--error-ink);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background:
                radial-gradient(ellipse at 51% 50%, rgba(255,255,255,.97) 0 40%, rgba(255,250,251,.9) 66%, transparent 67%),
                radial-gradient(ellipse at 7% 1%, rgba(248,221,228,.56), transparent 24%),
                radial-gradient(ellipse at 100% 0%, rgba(245,205,215,.55), transparent 22%),
                #fffafb;
        }
        html[data-error-theme="dark"] { background: #11131e; }
        html[data-error-theme="dark"] body {
            background:
                radial-gradient(ellipse at 51% 50%, rgba(37,38,53,.98) 0 40%, rgba(24,25,38,.94) 66%, transparent 67%),
                radial-gradient(ellipse at 7% 1%, rgba(139,31,59,.25), transparent 24%),
                radial-gradient(ellipse at 100% 0%, rgba(125,35,59,.23), transparent 22%),
                #11131e;
        }

        .error-shell { position: relative; isolation: isolate; display: flex; min-height: 100vh; min-height: 100svh; flex-direction: column; overflow: hidden; padding: 0 clamp(22px, 5.1vw, 72px); }
        .error-shell::before,
        .error-shell::after { position: absolute; z-index: -1; pointer-events: none; content: ""; }
        .error-shell::before {
            top: -92px;
            right: -76px;
            width: 290px;
            height: 170px;
            border-radius: 0 0 0 100%;
            background: linear-gradient(135deg, rgba(247,220,227,.35), rgba(236,157,176,.45));
            transform: rotate(7deg);
        }
        .error-shell::after {
            right: -7vw;
            bottom: -79px;
            width: min(45vw, 610px);
            height: 230px;
            border-radius: 100% 0 0 0;
            background: linear-gradient(155deg, rgba(255,243,246,.2) 0 34%, #f7dce3 35% 58%, #f6bfcc 59% 62%, #b32245 63% 78%, #8e0d2d 79%);
            transform: rotate(-5deg);
        }
        html[data-error-theme="dark"] .error-shell::before { background: linear-gradient(135deg, rgba(105,31,51,.16), rgba(168,49,77,.25)); }
        html[data-error-theme="dark"] .error-shell::after { background: linear-gradient(155deg, rgba(36,30,44,.2) 0 34%, #482031 35% 58%, #713049 59% 62%, #a3264a 63% 78%, #77102b 79%); }
        html[data-error-theme="dark"] .error-code,
        html[data-error-theme="dark"] .error-headline { color: var(--error-gold); }
        html[data-error-theme="dark"] .error-message { color: #fff; }

        .error-header { width: min(100%, 1280px); min-height: 58px; display: flex; align-items: center; gap: 14px; margin: 0 auto; border-bottom: 1px solid var(--error-line); }
        .error-brand-mark { width: 34px; height: 34px; flex: none; color: var(--error-maroon); }
        .error-brand-divider { width: 1px; height: 24px; background: var(--error-maroon); }
        .error-brand-name { margin: 0; color: var(--error-maroon); font-size: 12px; font-weight: 750; letter-spacing: .015em; }
        .error-main { position: relative; display: grid; flex: 1; place-items: center; padding: 18px 0 22px; text-align: center; }
        .error-content { width: min(100%, 700px); margin: auto; }
        .error-illustration { display: block; width: clamp(164px, 22vw, 232px); height: auto; margin: 0 auto 0; overflow: visible; animation: error-float 3.2s ease-in-out infinite; }
        .error-warning { transform-box: fill-box; transform-origin: center; animation: warning-pulse 2.6s ease-in-out infinite; }
        .error-spark-line--top { animation: spark-flicker 1.5s steps(1, end) infinite; }
        .error-spark-line--bottom { animation: spark-flicker 1.5s steps(1, end) -.75s infinite; }
        html[data-error-theme="dark"] .error-spark-line--top,
        html[data-error-theme="dark"] .error-spark-line--bottom { stroke: var(--error-gold); }
        @keyframes spark-flicker { 0%, 100% { opacity: 1; } 50% { opacity: .12; } }
        @keyframes error-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-5px); } }
        @keyframes warning-pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.08); } }
        .error-code { margin: 0; color: var(--error-maroon); font-size: clamp(64px, 8vw, 84px); font-weight: 850; letter-spacing: .045em; line-height: .98; }
        .error-headline { margin: 0; color: var(--error-maroon); font-size: clamp(22px, 3vw, 27px); font-weight: 780; letter-spacing: -.025em; line-height: 1.2; }
        .error-message { max-width: 525px; margin: 5px auto 0; color: var(--error-muted); font-size: 14px; line-height: 1.55; }
        .error-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 19px; }
        .error-action {
            min-width: 123px;
            min-height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 0 17px;
            border: 1px solid var(--error-maroon);
            border-radius: 11px;
            font: inherit;
            font-size: 12px;
            font-weight: 750;
            text-decoration: none;
            cursor: pointer;
            transition: transform .16s ease, background .16s ease, box-shadow .16s ease;
        }
        .error-action:hover { transform: translateY(-1px); }
        .error-action:focus-visible { outline: 3px solid #e58ca1; outline-offset: 3px; }
        .error-action-primary { background: var(--error-maroon); color: #fff; box-shadow: 0 6px 14px rgba(146,13,46,.13); }
        .error-action-primary:hover { background: var(--error-dark); box-shadow: 0 8px 18px rgba(146,13,46,.2); }
        .error-action-secondary { background: rgba(255,255,255,.74); color: var(--error-maroon); }
        .error-action-secondary:hover { background: var(--error-pink-soft); }
        html[data-error-theme="dark"] .error-action-primary {
            border-color: #920d2e;
            background: #920d2e;
            color: var(--error-gold);
            box-shadow: 0 6px 14px rgba(0,0,0,.24);
        }
        html[data-error-theme="dark"] .error-action-primary:hover {
            border-color: #760b25;
            background: #760b25;
            box-shadow: 0 8px 18px rgba(0,0,0,.3);
        }
        html[data-error-theme="dark"] .error-action-secondary {
            border-color: rgba(255,212,59,.58);
            background: transparent;
            color: var(--error-gold);
        }
        html[data-error-theme="dark"] .error-action-secondary:hover { background: rgba(255,212,59,.08); }
        .error-action svg { width: 17px; height: 17px; flex: none; }
        .error-footer { min-height: 42px; display: flex; align-items: center; justify-content: center; gap: 12px; color: var(--error-maroon); font-size: 11px; font-style: italic; }
        .error-footer::before,
        .error-footer::after { width: min(18vw, 182px); height: 1px; background: var(--error-line); content: ""; }

        @media (max-width: 560px) {
            body { overflow: auto; }
            .error-shell { min-height: 100vh; min-height: 100svh; padding: 0 20px; }
            .error-header { min-height: 54px; }
            .error-brand-mark { width: 30px; height: 30px; }
            .error-brand-name { font-size: 11px; }
            .error-main { padding: 22px 0 30px; }
            .error-illustration { width: 180px; }
            .error-code { font-size: 66px; }
            .error-headline { font-size: 22px; }
            .error-message { max-width: 390px; font-size: 13px; }
            .error-actions { gap: 9px; }
            .error-action { min-width: 120px; }
            .error-shell::after { right: -24vw; width: 80vw; }
            .error-footer { font-size: 10px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
            .error-illustration, .error-warning, .error-spark-line--top, .error-spark-line--bottom { animation: none !important; }
        }
    </style>
</head>
<body>
    <div class="error-shell">
        <header class="error-header">
            <svg class="error-brand-mark" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                <path d="M20 35.2 5.8 21.6C-2.5 13.7 3.1 2 12.4 2c4.1 0 6.5 2.5 7.6 5.1C21.2 4.5 23.6 2 27.6 2c9.3 0 14.9 11.7 6.6 19.6L20 35.2Z" fill="currentColor"/>
                <path d="M4.5 19.5h8l3-5.3 4.2 11.4 4.2-8.2 2.1 2.1h9" stroke="#fffafb" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span class="error-brand-divider" aria-hidden="true"></span>
            <p class="error-brand-name">PUP Taguig Medical Clinic</p>
        </header>

        <main class="error-main">
            <section class="error-content" aria-labelledby="error-headline">
                <svg class="error-illustration" viewBox="0 0 240 166" role="img" aria-label="Document with a warning symbol">
                    <g fill="#f8e1e6">
                        <path d="M50 117c-22-3-25-22-11-35 7-7 16-9 26-8 7-24 29-36 53-31 14 3 23 12 28 25 17-3 32 8 34 24 2 15-9 25-28 25H50Z"/>
                        <path d="M29 84h9v9h-9zM25 88h17v3H25zM188 65h10v10h-10zM184 69h18v3h-18zM52 52h6v6h-6zM49 55h12v2H49z"/>
                    </g>
                    <ellipse cx="119" cy="128" rx="76" ry="9" fill="#f2d0d8"/>
                    <path d="M88 20a8 8 0 0 1 8-8h48l28 29v78a8 8 0 0 1-8 8H96a8 8 0 0 1-8-8V20Z" fill="#fffafb" stroke="#a20f34" stroke-width="2"/>
                    <path d="M144 12v22a7 7 0 0 0 7 7h21" fill="#f9e8ec" stroke="#a20f34" stroke-width="2" stroke-linejoin="round"/>
                    <path d="M101 51h18M101 62h33M101 73h22" stroke="#f1cbd4" stroke-width="4" stroke-linecap="round"/>
                    <g class="error-warning">
                        <path d="m118 91 12-21a6 6 0 0 1 10 0l13 21a6 6 0 0 1-5 9h-25a6 6 0 0 1-5-9Z" fill="#920d2e"/>
                        <path d="M135 78v9M135 93v.5" stroke="#fffafb" stroke-width="3.5" stroke-linecap="round"/>
                    </g>
                    <path class="error-spark-line--top" d="m69 39-6-8" stroke="#a20f34" stroke-width="4" stroke-linecap="round"/>
                    <path class="error-spark-line--bottom" d="M60 45l-9-3" stroke="#a20f34" stroke-width="4" stroke-linecap="round"/>
                    <path d="M197 97h10v10h-10zM193 101h18v2h-18z" fill="#f4d3db"/>
                </svg>

                <p class="error-code" aria-label="Error {{ $errorCode }}">{{ $errorCode }}</p>
                <h1 class="error-headline" id="error-headline">{{ $errorContent['headline'] }}</h1>
                <p class="error-message">{{ $errorContent['message'] }}</p>

                <nav class="error-actions" aria-label="Error page actions">
                    <a class="error-action error-action-primary" id="error-refresh" href="{{ request()->fullUrl() }}">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M16.2 8A6.5 6.5 0 0 0 4.8 5.7L3.5 7M3.5 7V3.8M3.5 7h3.2M3.8 12a6.5 6.5 0 0 0 11.4 2.3l1.3-1.3m0 0v3.2m0-3.2h-3.2" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Refresh
                    </a>
                    <a class="error-action error-action-secondary" id="error-back" href="{{ $homeUrl }}">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M15.8 10H4.2m0 0 5.1-5.1M4.2 10l5.1 5.1" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Go Back
                    </a>
                </nav>
            </section>
        </main>

        <footer class="error-footer"><span>Mula sa'yo, para sa Bayan!</span></footer>
    </div>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        document.getElementById('error-refresh')?.addEventListener('click', function (event) {
            event.preventDefault();
            window.location.reload();
        });
        document.getElementById('error-back')?.addEventListener('click', function (event) {
            if (document.referrer && window.history.length > 1) {
                try {
                    if (new URL(document.referrer).origin === window.location.origin) {
                        event.preventDefault();
                        window.history.back();
                    }
                } catch (error) {
                    // Keep the normal clinic-home fallback when the referrer cannot be read.
                }
            }
        });
    </script>
</body>
</html>
