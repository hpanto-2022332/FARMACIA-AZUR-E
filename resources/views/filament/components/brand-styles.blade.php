<link rel="icon" type="image/svg+xml" href="/favicon.svg?v=2">
<link rel="icon" type="image/png" sizes="64x64" href="/favicon.png?v=2">
<link rel="shortcut icon" href="/favicon.ico?v=2">
<link rel="apple-touch-icon" href="/favicon.png?v=2">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&display=swap" rel="stylesheet">

<style>
    /* =====================================================================
       Farmacia AZUR-E S.A. — Sistema Visual Glassmorphism (Brand Book)
       Paleta oficial: #6258C4 / #6457C3, #386DC3, #349AC8, #03C5CC / #07C7CC
       ===================================================================== */
    :root {
        --azur-indigo: #6258C4;
        --azur-indigo-deep: #6457C3;
        --azur-primary: #386DC3;
        --azur-sky: #349AC8;
        --azur-cyan: #03C5CC;
        --azur-cyan-bright: #07C7CC;

        --azur-glass-bg: rgba(255, 255, 255, 0.72);
        --azur-glass-bg-elevated: rgba(255, 255, 255, 0.90);
        --azur-glass-bg-sidebar: rgba(255, 255, 255, 0.68);
        --azur-glass-bg-input: rgba(255, 255, 255, 0.76);
        --azur-glass-border: rgba(56, 109, 195, 0.16);
        --azur-glass-border-strong: rgba(52, 154, 200, 0.34);
        --azur-glass-highlight: inset 0 1px 0 rgba(255, 255, 255, 0.85);
        --azur-glass-shadow: 0 10px 28px -12px rgba(56, 109, 195, 0.18), 0 2px 8px -4px rgba(15, 23, 42, 0.08);
        --azur-glass-shadow-hover: 0 16px 34px -12px rgba(56, 109, 195, 0.26), 0 4px 12px -4px rgba(3, 197, 204, 0.16);
        --azur-glass-blur: blur(14px) saturate(145%);

        --azur-banner-bg: linear-gradient(135deg, rgba(56, 109, 195, 0.11) 0%, rgba(3, 197, 204, 0.10) 100%);
        --azur-banner-border: rgba(52, 154, 200, 0.42);
        --azur-banner-text: #0F172A;

        --azur-login-help-bg: rgba(248, 250, 252, 0.62);
        --azur-login-help-border: rgba(56, 109, 195, 0.28);
        --azur-login-help-text: #1E293B;

        /* Tokens de Neumorphism suave (relieve dual luz/sombra) */
        --azur-neu-surface: linear-gradient(145deg, rgba(255, 255, 255, 0.94) 0%, rgba(226, 236, 249, 0.88) 100%);
        --azur-neu-shadow:
            -4px -4px 10px rgba(255, 255, 255, 0.92),
            5px 6px 14px rgba(56, 109, 195, 0.16);
        --azur-neu-shadow-hover:
            -5px -5px 12px rgba(255, 255, 255, 0.98),
            7px 9px 18px rgba(56, 109, 195, 0.22);
        --azur-neu-shadow-active:
            inset 3px 3px 7px rgba(56, 109, 195, 0.18),
            inset -3px -3px 7px rgba(255, 255, 255, 0.88);
        --azur-neu-colored-shadow:
            -3px -3px 9px rgba(255, 255, 255, 0.70),
            5px 7px 16px rgba(56, 109, 195, 0.34),
            inset 1px 1px 2px rgba(255, 255, 255, 0.32),
            inset -1px -2px 3px rgba(15, 23, 42, 0.14);
        --azur-neu-colored-hover:
            -4px -4px 11px rgba(255, 255, 255, 0.82),
            7px 10px 22px rgba(3, 197, 204, 0.36),
            inset 1px 1px 2px rgba(255, 255, 255, 0.38),
            inset -1px -2px 3px rgba(15, 23, 42, 0.12);
        --azur-neu-colored-active:
            inset 3px 3px 8px rgba(15, 23, 42, 0.26),
            inset -2px -2px 6px rgba(255, 255, 255, 0.28);
    }

    html.dark {
        --azur-glass-bg: rgba(15, 23, 42, 0.64);
        --azur-glass-bg-elevated: rgba(15, 23, 42, 0.88);
        --azur-glass-bg-sidebar: rgba(12, 19, 36, 0.72);
        --azur-glass-bg-input: rgba(15, 23, 42, 0.58);
        --azur-glass-border: rgba(52, 154, 200, 0.22);
        --azur-glass-border-strong: rgba(3, 197, 204, 0.42);
        --azur-glass-highlight: inset 0 1px 0 rgba(255, 255, 255, 0.08);
        --azur-glass-shadow: 0 14px 34px -14px rgba(0, 0, 0, 0.55), 0 0 0 1px rgba(56, 109, 195, 0.08);
        --azur-glass-shadow-hover: 0 18px 40px -14px rgba(0, 0, 0, 0.65), 0 0 22px -6px rgba(3, 197, 204, 0.24);

        --azur-banner-bg: linear-gradient(135deg, rgba(98, 88, 196, 0.18) 0%, rgba(56, 109, 195, 0.16) 55%, rgba(3, 197, 204, 0.14) 100%);
        --azur-banner-border: rgba(3, 197, 204, 0.36);
        --azur-banner-text: #E2E8F0;

        --azur-login-help-bg: rgba(15, 23, 42, 0.52);
        --azur-login-help-border: rgba(3, 197, 204, 0.32);
        --azur-login-help-text: #E2E8F0;

        /* Tokens de Neumorphism suave en modo oscuro */
        --azur-neu-surface: linear-gradient(145deg, rgba(30, 41, 59, 0.90) 0%, rgba(15, 23, 42, 0.92) 100%);
        --azur-neu-shadow:
            -3px -3px 9px rgba(52, 154, 200, 0.12),
            5px 6px 14px rgba(2, 6, 23, 0.62);
        --azur-neu-shadow-hover:
            -4px -4px 11px rgba(3, 197, 204, 0.18),
            7px 9px 18px rgba(2, 6, 23, 0.72);
        --azur-neu-shadow-active:
            inset 3px 3px 8px rgba(2, 6, 23, 0.68),
            inset -2px -2px 6px rgba(52, 154, 200, 0.16);
        --azur-neu-colored-shadow:
            -3px -3px 10px rgba(100, 87, 195, 0.24),
            6px 8px 18px rgba(2, 6, 23, 0.62),
            inset 1px 1px 2px rgba(255, 255, 255, 0.24),
            inset -1px -2px 3px rgba(2, 6, 23, 0.32);
        --azur-neu-colored-hover:
            -4px -4px 12px rgba(3, 197, 204, 0.30),
            8px 11px 24px rgba(2, 6, 23, 0.70),
            inset 1px 1px 2px rgba(255, 255, 255, 0.30),
            inset -1px -2px 3px rgba(2, 6, 23, 0.28);
        --azur-neu-colored-active:
            inset 3px 3px 9px rgba(2, 6, 23, 0.50),
            inset -2px -2px 6px rgba(7, 199, 204, 0.24);
    }

    /* Tipografía institucional del Brand Book: Outfit para títulos */
    .fi-header-heading,
    .fi-section-header-heading,
    .fi-modal-heading,
    .fi-simple-header-heading,
    h1, h2, h3 {
        font-family: 'Outfit', 'Plus Jakarta Sans', sans-serif;
    }

    /* Lienzo ambiental sutil para que el efecto cristal (blur) refracte los colores AZUR-E */
    html:not(.dark) body.fi-body {
        background-color: #EEF4FB;
        background-image:
            radial-gradient(at 8% 12%, rgba(98, 88, 196, 0.15) 0px, transparent 48%),
            radial-gradient(at 92% 10%, rgba(3, 197, 204, 0.16) 0px, transparent 45%),
            radial-gradient(at 52% 88%, rgba(56, 109, 195, 0.14) 0px, transparent 52%),
            radial-gradient(at 85% 78%, rgba(52, 154, 200, 0.11) 0px, transparent 46%);
        background-attachment: fixed;
        color: #0F172A;
    }

    html.dark body.fi-body {
        background-color: #090F1E;
        background-image:
            radial-gradient(at 10% 14%, rgba(100, 87, 195, 0.24) 0px, transparent 48%),
            radial-gradient(at 90% 8%, rgba(7, 199, 204, 0.18) 0px, transparent 44%),
            radial-gradient(at 50% 90%, rgba(56, 109, 195, 0.20) 0px, transparent 52%),
            radial-gradient(at 86% 76%, rgba(52, 154, 200, 0.12) 0px, transparent 45%);
        background-attachment: fixed;
    }

    /* Números tabulares alineados en estadísticas, tablas y badges monetarios */
    .fi-wi-stats-overview-stat-value,
    .fi-ta-text-item-label,
    .fi-badge {
        font-variant-numeric: tabular-nums;
    }

    /* Barra superior y menú lateral en cristal esmerilado */
    .fi-topbar {
        background-color: var(--azur-glass-bg) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border-bottom: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), 0 6px 22px -12px rgba(56, 109, 195, 0.20);
    }

    .fi-sidebar {
        background-color: var(--azur-glass-bg-sidebar) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border-inline-end: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), 6px 0 26px -18px rgba(56, 109, 195, 0.22);
    }

    .fi-sidebar-header {
        background-color: transparent !important;
        border-bottom: 1px solid var(--azur-glass-border);
        box-shadow: none !important;
    }

    /* Enlaces activos y hover del menú lateral */
    .fi-sidebar-item > .fi-sidebar-item-btn {
        border: 1px solid transparent;
        transition: background 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease, transform 0.15s ease;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn:hover {
        background: linear-gradient(135deg, rgba(56, 109, 195, 0.11) 0%, rgba(3, 197, 204, 0.10) 100%) !important;
        border-color: var(--azur-glass-border);
    }

    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: linear-gradient(135deg, rgba(98, 88, 196, 0.15) 0%, rgba(56, 109, 195, 0.16) 52%, rgba(3, 197, 204, 0.16) 100%) !important;
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: inset 3px 0 0 var(--azur-cyan), var(--azur-glass-highlight), 0 6px 16px -10px rgba(56, 109, 195, 0.35);
    }

    html.dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: linear-gradient(135deg, rgba(98, 88, 196, 0.28) 0%, rgba(56, 109, 195, 0.26) 52%, rgba(3, 197, 204, 0.20) 100%) !important;
    }

    /* Secciones, tarjetas de KPI y contenedor externo de tablas */
    .fi-section,
    .fi-wi-stats-overview-stat,
    .fi-ta-ctn {
        background-color: var(--azur-glass-bg) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), var(--azur-glass-shadow) !important;
    }

    .fi-wi-stats-overview-stat {
        transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .fi-wi-stats-overview-stat:hover {
        transform: translateY(-2px);
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: var(--azur-glass-highlight), var(--azur-glass-shadow-hover) !important;
    }

    /* Modales y menús desplegables con mayor opacidad para máxima legibilidad */
    .fi-modal-window,
    .fi-dropdown-panel {
        background-color: var(--azur-glass-bg-elevated) !important;
        backdrop-filter: blur(18px) saturate(155%);
        -webkit-backdrop-filter: blur(18px) saturate(155%);
        border: 1px solid var(--azur-glass-border-strong) !important;
        box-shadow: var(--azur-glass-highlight), 0 22px 48px -14px rgba(15, 23, 42, 0.30) !important;
    }

    /* Campos de entrada translúcidos con enfoque corporativo */
    .fi-input-wrp {
        background-color: var(--azur-glass-bg-input) !important;
        border-color: var(--azur-glass-border) !important;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .fi-input-wrp:focus-within {
        border-color: var(--azur-sky) !important;
        box-shadow: 0 0 0 3px rgba(3, 197, 204, 0.18) !important;
    }

    /* Botones con Neumorphism suave (relieve dual + efecto hundido al presionar) */
    .fi-btn {
        border-radius: 0.72rem !important;
        transition: transform 0.16s ease, box-shadow 0.18s ease, filter 0.16s ease, border-color 0.16s ease;
        will-change: transform, box-shadow;
    }

    .fi-btn.fi-color-gray,
    .fi-btn.fi-outlined {
        background: var(--azur-neu-surface) !important;
        border: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-neu-shadow) !important;
    }

    .fi-btn.fi-color-gray:hover:not(:disabled),
    .fi-btn.fi-outlined:hover:not(:disabled) {
        transform: translateY(-1px);
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: var(--azur-neu-shadow-hover) !important;
    }

    .fi-btn.fi-color-gray:active:not(:disabled),
    .fi-btn.fi-outlined:active:not(:disabled) {
        transform: translateY(0.5px);
        box-shadow: var(--azur-neu-shadow-active) !important;
    }

    /* Botón primario con degradado oficial del Brand Book + Neumorphism suave */
    .fi-btn.fi-color-primary:not(.fi-outlined) {
        background: linear-gradient(135deg, var(--azur-indigo) 0%, var(--azur-primary) 55%, var(--azur-cyan) 100%) !important;
        color: #FFFFFF !important;
        border: 1px solid rgba(255, 255, 255, 0.24) !important;
        box-shadow: var(--azur-neu-colored-shadow) !important;
    }

    .fi-btn.fi-color-primary:not(.fi-outlined):hover:not(:disabled) {
        filter: brightness(1.04);
        transform: translateY(-1px);
        box-shadow: var(--azur-neu-colored-hover) !important;
    }

    .fi-btn.fi-color-primary:not(.fi-outlined):active:not(:disabled) {
        filter: brightness(0.98);
        transform: translateY(0.5px);
        box-shadow: var(--azur-neu-colored-active) !important;
    }

    /* Botones semánticos (info, success, warning, danger) con relieve neumórfico */
    .fi-btn.fi-color-info:not(.fi-outlined),
    .fi-btn.fi-color-success:not(.fi-outlined),
    .fi-btn.fi-color-warning:not(.fi-outlined),
    .fi-btn.fi-color-danger:not(.fi-outlined) {
        border: 1px solid rgba(255, 255, 255, 0.18) !important;
        box-shadow: var(--azur-neu-colored-shadow) !important;
    }

    .fi-btn.fi-color-info:not(.fi-outlined):hover:not(:disabled),
    .fi-btn.fi-color-success:not(.fi-outlined):hover:not(:disabled),
    .fi-btn.fi-color-warning:not(.fi-outlined):hover:not(:disabled),
    .fi-btn.fi-color-danger:not(.fi-outlined):hover:not(:disabled) {
        filter: brightness(1.04);
        transform: translateY(-1px);
        box-shadow: var(--azur-neu-colored-hover) !important;
    }

    .fi-btn.fi-color-info:not(.fi-outlined):active:not(:disabled),
    .fi-btn.fi-color-success:not(.fi-outlined):active:not(:disabled),
    .fi-btn.fi-color-warning:not(.fi-outlined):active:not(:disabled),
    .fi-btn.fi-color-danger:not(.fi-outlined):active:not(:disabled) {
        filter: brightness(0.97);
        transform: translateY(0.5px);
        box-shadow: var(--azur-neu-colored-active) !important;
    }

    .fi-btn:disabled {
        transform: none !important;
        box-shadow: none !important;
        opacity: 0.65;
    }

    /* Banner contextual de guía en cristal */
    .azur-glass-banner {
        border: 1px solid var(--azur-banner-border);
        background: var(--azur-banner-bg);
        color: var(--azur-banner-text);
        backdrop-filter: blur(12px) saturate(140%);
        -webkit-backdrop-filter: blur(12px) saturate(140%);
        border-radius: 0.75rem;
        padding: 0.85rem 1rem;
        box-shadow: var(--azur-glass-highlight), 0 8px 20px -12px rgba(56, 109, 195, 0.24);
    }

    /* Aviso de recuperación de contraseña en login (alto contraste claro y oscuro) */
    .azur-login-help {
        margin-top: 0.75rem;
        padding: 0.7rem 0.9rem;
        border-radius: 0.65rem;
        border: 1px solid var(--azur-login-help-border);
        background: var(--azur-login-help-bg);
        backdrop-filter: blur(10px) saturate(140%);
        -webkit-backdrop-filter: blur(10px) saturate(140%);
        font-size: 0.78rem;
        line-height: 1.45;
        color: var(--azur-login-help-text);
        text-align: center;
        box-shadow: var(--azur-glass-highlight);
    }

    /* Pantalla de acceso / Auth — Glassmorphism protagonista con degradado Brand Book */
    .fi-simple-layout {
        background-color: #386DC3 !important;
        background-image:
            radial-gradient(at 14% 16%, rgba(100, 87, 195, 0.92) 0px, transparent 52%),
            radial-gradient(at 88% 20%, rgba(7, 199, 204, 0.86) 0px, transparent 48%),
            radial-gradient(at 78% 88%, rgba(52, 154, 200, 0.82) 0px, transparent 52%),
            linear-gradient(135deg, #6457C3 0%, #386DC3 48%, #07C7CC 100%) !important;
        background-attachment: fixed;
    }

    .fi-simple-main-ctn {
        padding-top: 2rem;
        padding-bottom: 2rem;
    }

    html:not(.dark) .fi-simple-main {
        background-color: rgba(255, 255, 255, 0.78) !important;
        backdrop-filter: blur(20px) saturate(160%);
        -webkit-backdrop-filter: blur(20px) saturate(160%);
        border: 1px solid rgba(255, 255, 255, 0.72) !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.92), 0 28px 56px -14px rgba(15, 23, 42, 0.30) !important;
    }

    html.dark .fi-simple-main {
        background-color: rgba(15, 23, 42, 0.72) !important;
        backdrop-filter: blur(20px) saturate(160%);
        -webkit-backdrop-filter: blur(20px) saturate(160%);
        border: 1px solid rgba(3, 197, 204, 0.34) !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.12), 0 28px 56px -14px rgba(0, 0, 0, 0.55) !important;
    }

    .fi-simple-header-subheading {
        color: #475569;
    }

    html.dark .fi-simple-header-subheading {
        color: #CBD5E1;
    }

    @media (prefers-reduced-motion: reduce) {
        .fi-btn,
        .fi-wi-stats-overview-stat,
        .fi-sidebar-item > .fi-sidebar-item-btn {
            transition: none !important;
        }

        .fi-btn:hover,
        .fi-btn:active,
        .fi-wi-stats-overview-stat:hover {
            transform: none !important;
        }
    }

    /* Accesibilidad: reducir transparencia si el usuario lo solicita en su SO */
    @media (prefers-reduced-transparency: reduce) {
        .fi-topbar,
        .fi-sidebar,
        .fi-section,
        .fi-wi-stats-overview-stat,
        .fi-ta-ctn,
        .fi-modal-window,
        .fi-dropdown-panel,
        .azur-glass-banner,
        .azur-login-help,
        html:not(.dark) .fi-simple-main,
        html.dark .fi-simple-main {
            backdrop-filter: none !important;
            -webkit-backdrop-filter: none !important;
        }

        html:not(.dark) .fi-topbar,
        html:not(.dark) .fi-sidebar,
        html:not(.dark) .fi-section,
        html:not(.dark) .fi-wi-stats-overview-stat,
        html:not(.dark) .fi-ta-ctn,
        html:not(.dark) .fi-modal-window,
        html:not(.dark) .fi-dropdown-panel,
        html:not(.dark) .fi-simple-main {
            background-color: #FFFFFF !important;
        }

        html.dark .fi-topbar,
        html.dark .fi-sidebar,
        html.dark .fi-section,
        html.dark .fi-wi-stats-overview-stat,
        html.dark .fi-ta-ctn,
        html.dark .fi-modal-window,
        html.dark .fi-dropdown-panel,
        html.dark .fi-simple-main {
            background-color: #0F172A !important;
        }
    }
</style>
