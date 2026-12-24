<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0B192C">
    <title>Farmacia AZUR-E S.A. — Portal Interno</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=2">
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png?v=2">
    <link rel="shortcut icon" href="/favicon.ico?v=2">
    <link rel="apple-touch-icon" href="/favicon.png?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --surface-bg: rgba(11, 25, 44, 0.58);
            --surface-card: rgba(15, 31, 54, 0.52);
            --border-subtle: rgba(255, 255, 255, 0.14);
            --border-specular: rgba(255, 255, 255, 0.28);
            --text-primary: #F8FAFC;
            --text-secondary: #CBD5E1;
            --text-muted: #94A3B8;
            --brand-blue: #386DC3;
            --brand-sky: #349AC8;
            --brand-cyan: #03C5CC;
        }

        html, body {
            min-height: 100%;
        }

        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background-color: #091322;
            background-image:
                radial-gradient(ellipse 68% 58% at 18% 12%, rgba(56, 109, 195, 0.30) 0%, transparent 62%),
                radial-gradient(ellipse 56% 52% at 86% 84%, rgba(3, 197, 204, 0.15) 0%, transparent 60%),
                linear-gradient(155deg, #091322 0%, #0D1D34 52%, #112844 100%);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem 1.25rem;
            line-height: 1.55;
            position: relative;
            overflow-x: hidden;
        }

        /* Textura arquitectónica minimalista (sin orbes de neón) */
        body::before {
            content: '';
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 0;
            background-image:
                linear-gradient(to right, rgba(255, 255, 255, 0.03) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(255, 255, 255, 0.03) 1px, transparent 1px);
            background-size: 64px 64px;
            mask-image: radial-gradient(ellipse 80% 72% at 50% 48%, #000 35%, transparent 100%);
            -webkit-mask-image: radial-gradient(ellipse 80% 72% at 50% 48%, #000 35%, transparent 100%);
        }

        /* Superficie con Glassmorphism + reflejo de espejo que sigue el cursor */
        .mirror-surface {
            position: relative;
            overflow: hidden;
            isolation: isolate;
        }

        .mirror-surface > * {
            position: relative;
            z-index: 2;
        }

        .mirror-surface::before {
            content: '';
            position: absolute;
            inset: 0;
            z-index: 1;
            pointer-events: none;
            opacity: 0;
            transition: opacity 0.28s ease;
            background: radial-gradient(
                280px circle at var(--mx, 50%) var(--my, 50%),
                rgba(255, 255, 255, 0.16) 0%,
                rgba(196, 224, 255, 0.07) 36%,
                transparent 68%
            );
        }

        .mirror-surface::after {
            content: '';
            position: absolute;
            top: -50%;
            left: -75%;
            width: 56%;
            height: 200%;
            z-index: 1;
            pointer-events: none;
            background: linear-gradient(
                115deg,
                transparent 0%,
                rgba(255, 255, 255, 0.05) 36%,
                rgba(255, 255, 255, 0.20) 50%,
                rgba(255, 255, 255, 0.04) 64%,
                transparent 100%
            );
            transform: translate3d(-40%, 0, 0) rotate(8deg);
            transition: transform 0.72s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.3s ease;
            opacity: 0;
        }

        .mirror-surface:hover::before {
            opacity: 1;
        }

        .mirror-surface:hover::after {
            opacity: 1;
            transform: translate3d(330%, 0, 0) rotate(8deg);
        }

        .portal-frame {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 960px;
            border-radius: 1.5rem;
            background: var(--surface-bg);
            border: 1px solid var(--border-subtle);
            backdrop-filter: blur(20px) saturate(145%);
            -webkit-backdrop-filter: blur(20px) saturate(145%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.22),
                inset 1px 0 0 rgba(255, 255, 255, 0.06),
                0 32px 64px -18px rgba(2, 6, 23, 0.68),
                0 0 0 1px rgba(9, 19, 34, 0.4);
            padding: 1.5rem;
        }

        @media (min-width: 640px) {
            .portal-frame {
                padding: 2rem 2.25rem 2.25rem;
            }
        }

        @media (min-width: 820px) {
            .portal-frame {
                padding: 2.25rem 2.75rem 2.5rem;
            }
        }

        /* Cabecera limpia y corporativa */
        .portal-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            padding-bottom: 1.35rem;
            margin-bottom: 1.75rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.10);
        }

        .brand-logo {
            height: 44px;
            width: auto;
            display: block;
        }

        .header-meta {
            font-size: 0.82rem;
            font-weight: 500;
            letter-spacing: 0.015em;
            color: var(--text-muted);
        }

        /* Distribución asimétrica en 2 columnas */
        .portal-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
            align-items: start;
        }

        @media (min-width: 820px) {
            .portal-grid {
                grid-template-columns: 1.15fr 0.85fr;
                gap: 2.75rem;
                align-items: center;
            }
        }

        .eyebrow {
            font-size: 0.75rem;
            font-weight: 600;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #7DD3E8;
            margin-bottom: 0.7rem;
        }

        h1, .section-heading, .branch-name {
            font-family: 'Outfit', 'Plus Jakarta Sans', sans-serif;
        }

        h1 {
            font-size: clamp(1.85rem, 3.2vw, 2.55rem);
            font-weight: 600;
            line-height: 1.12;
            letter-spacing: -0.025em;
            color: var(--text-primary);
            margin-bottom: 0.9rem;
        }

        .lead {
            font-size: 0.97rem;
            color: var(--text-secondary);
            max-width: 44ch;
            margin-bottom: 1.85rem;
        }

        .cta-row {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.85rem;
        }

        .btn-portal {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.6rem;
            white-space: nowrap;
            text-decoration: none;
            font-size: 0.94rem;
            font-weight: 600;
            letter-spacing: -0.005em;
            color: #FFFFFF;
            padding: 0.82rem 1.45rem;
            min-height: 46px;
            border-radius: 0.8rem;
            background: linear-gradient(135deg, rgba(56, 109, 195, 0.96) 0%, rgba(42, 134, 196, 0.94) 100%);
            border: 1px solid rgba(255, 255, 255, 0.26);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.34),
                0 12px 26px -10px rgba(3, 197, 204, 0.32),
                0 6px 14px -6px rgba(2, 6, 23, 0.55);
            transition: transform 0.18s ease, border-color 0.2s ease, box-shadow 0.22s ease, background 0.2s ease;
        }

        .btn-portal:hover {
            transform: translateY(-1px);
            border-color: rgba(255, 255, 255, 0.42);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.46),
                0 16px 32px -10px rgba(56, 109, 195, 0.45),
                0 8px 18px -6px rgba(2, 6, 23, 0.60);
        }

        .btn-portal:active {
            transform: translateY(0.5px);
        }

        .btn-portal svg {
            width: 17px;
            height: 17px;
            transition: transform 0.2s ease;
        }

        .btn-portal:hover svg {
            transform: translateX(3px);
        }

        .btn-portal.mirror-surface::before {
            background: radial-gradient(
                140px circle at var(--mx, 50%) var(--my, 50%),
                rgba(255, 255, 255, 0.28) 0%,
                rgba(255, 255, 255, 0.08) 45%,
                transparent 72%
            );
        }

        .security-note {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        /* Columna derecha: sucursales */
        .branches-panel {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
        }

        .section-heading {
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--text-muted);
            padding-left: 0.15rem;
        }

        .branch-card {
            border-radius: 1rem;
            padding: 1.05rem 1.15rem;
            background: var(--surface-card);
            border: 1px solid rgba(255, 255, 255, 0.11);
            backdrop-filter: blur(14px) saturate(140%);
            -webkit-backdrop-filter: blur(14px) saturate(140%);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.14),
                0 12px 28px -16px rgba(2, 6, 23, 0.58);
            transition: transform 0.2s ease, border-color 0.22s ease, box-shadow 0.22s ease;
        }

        .branch-card:hover {
            transform: translateY(-2px);
            border-color: var(--border-specular);
            box-shadow:
                inset 0 1px 0 rgba(255, 255, 255, 0.24),
                0 18px 34px -16px rgba(2, 6, 23, 0.68);
        }

        .branch-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.45rem;
        }

        .branch-name {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-primary);
            letter-spacing: -0.01em;
        }

        .branch-code {
            font-size: 0.7rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            color: #93C5FD;
            background: rgba(56, 109, 195, 0.18);
            border: 1px solid rgba(147, 197, 253, 0.24);
            padding: 0.16rem 0.5rem;
            border-radius: 0.4rem;
            white-space: nowrap;
        }

        .branch-meta {
            display: flex;
            flex-direction: column;
            gap: 0.3rem;
            font-size: 0.82rem;
            color: var(--text-secondary);
        }

        .meta-row {
            display: flex;
            align-items: flex-start;
            gap: 0.45rem;
        }

        .meta-row svg {
            width: 14px;
            height: 14px;
            flex-shrink: 0;
            margin-top: 0.2rem;
            color: var(--brand-sky);
            opacity: 0.9;
        }

        @media (prefers-reduced-motion: reduce) {
            .mirror-surface::before,
            .mirror-surface::after {
                display: none !important;
            }
            .btn-portal,
            .btn-portal svg,
            .branch-card {
                transition: none !important;
            }
            .btn-portal:hover,
            .branch-card:hover {
                transform: none !important;
            }
        }
    </style>
</head>
<body>
    <main class="portal-frame mirror-surface">
        <header class="portal-header">
            <img src="/images/logo-dark.svg" alt="Farmacia AZUR-E S.A." class="brand-logo">
            <span class="header-meta">Guatemala · Portal Interno</span>
        </header>

        <div class="portal-grid">
            <section>
                <p class="eyebrow">Farmacia AZUR-E S.A.</p>
                <h1>Portal de Operaciones e Inventario</h1>
                <p class="lead">
                    Control de caja, existencias por sede y administración general para nuestras sucursales.
                </p>

                <div class="cta-row">
                    <a href="{{ url('/admin') }}" class="btn-portal mirror-surface">
                        <span>Ingresar al Panel</span>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 12h14"/>
                            <path d="m12 5 7 7-7 7"/>
                        </svg>
                    </a>
                    <p class="security-note">Acceso exclusivo para personal autorizado.</p>
                </div>
            </section>

            <aside class="branches-panel" aria-label="Sucursales activas">
                <h2 class="section-heading">Sucursales</h2>
                @foreach ($branches as $branch)
                    <article class="branch-card mirror-surface">
                        <div class="branch-top">
                            <h3 class="branch-name">{{ $branch['name'] ?? '' }}</h3>
                            <span class="branch-code">{{ $branch['code'] ?? '' }}</span>
                        </div>
                        <div class="branch-meta">
                            @if (! empty($branch['address']))
                                <div class="meta-row">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/>
                                        <circle cx="12" cy="10" r="3"/>
                                    </svg>
                                    <span>{{ $branch['address'] }}</span>
                                </div>
                            @endif
                            @if (! empty($branch['phone']))
                                <div class="meta-row">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                    </svg>
                                    <span>Tel: {{ $branch['phone'] }}</span>
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </aside>
        </div>
    </main>

    <script>
        (() => {
            if (!window.matchMedia('(pointer: fine)').matches ||
                window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            const surfaces = document.querySelectorAll('.mirror-surface');
            let rafId = null;
            let lastEvent = null;

            const update = () => {
                rafId = null;
                if (!lastEvent) return;
                const { clientX, clientY } = lastEvent;
                surfaces.forEach((el) => {
                    const rect = el.getBoundingClientRect();
                    if (clientX < rect.left - 80 || clientX > rect.right + 80 ||
                        clientY < rect.top - 80 || clientY > rect.bottom + 80) {
                        return;
                    }
                    el.style.setProperty('--mx', `${(clientX - rect.left).toFixed(1)}px`);
                    el.style.setProperty('--my', `${(clientY - rect.top).toFixed(1)}px`);
                });
            };

            document.addEventListener('pointermove', (e) => {
                lastEvent = e;
                if (rafId === null) {
                    rafId = window.requestAnimationFrame(update);
                }
            }, { passive: true });
        })();
    </script>
</body>
</html>
