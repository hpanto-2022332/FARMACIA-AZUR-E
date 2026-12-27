<link rel="icon" type="image/svg+xml" href="/favicon.svg?v=2">
<link rel="icon" type="image/png" sizes="64x64" href="/favicon.png?v=2">
<link rel="shortcut icon" href="/favicon.ico?v=2">
<link rel="apple-touch-icon" href="/favicon.png?v=2">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="/css/azur-brand.css?v=3">

<script>
    (() => {
        if (window.__azurMirrorInit) return;
        window.__azurMirrorInit = true;

        if (!window.matchMedia('(pointer: fine)').matches ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const selector = '.fi-wi-stats-overview-stat, .azur-dashboard-mirror';
        let rafId = null;
        let pendingTarget = null;
        let pendingX = 0;
        let pendingY = 0;

        document.addEventListener('pointermove', (event) => {
            const target = event.target instanceof Element ? event.target.closest(selector) : null;
            if (!target) return;

            pendingTarget = target;
            pendingX = event.clientX;
            pendingY = event.clientY;

            if (rafId === null) {
                rafId = window.requestAnimationFrame(() => {
                    rafId = null;
                    if (!pendingTarget) return;
                    const rect = pendingTarget.getBoundingClientRect();
                    pendingTarget.style.setProperty('--mx', `${(pendingX - rect.left).toFixed(1)}px`);
                    pendingTarget.style.setProperty('--my', `${(pendingY - rect.top).toFixed(1)}px`);
                });
            }
        }, { passive: true });
    })();
</script>

