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

        --azur-glass-bg: rgba(255, 255, 255, 0.78);
        --azur-glass-bg-elevated: rgba(255, 255, 255, 0.92);
        --azur-glass-bg-surface: rgba(255, 255, 255, 0.90);
        --azur-glass-bg-sidebar: rgba(255, 255, 255, 0.74);
        --azur-glass-bg-input: rgba(255, 255, 255, 0.82);
        --azur-glass-border: rgba(56, 109, 195, 0.14);
        --azur-glass-border-strong: rgba(52, 154, 200, 0.34);
        --azur-glass-highlight: inset 0 1px 0 rgba(255, 255, 255, 0.88);
        --azur-glass-shadow: 0 10px 26px -14px rgba(15, 23, 42, 0.14), 0 2px 6px -4px rgba(15, 23, 42, 0.06);
        --azur-glass-shadow-hover: 0 16px 32px -14px rgba(56, 109, 195, 0.22), 0 4px 10px -4px rgba(15, 23, 42, 0.08);
        --azur-glass-blur: blur(12px) saturate(145%);
        --azur-mirror-spot: rgba(255, 255, 255, 0.52);
        --azur-mirror-streak: rgba(255, 255, 255, 0.48);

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
        --azur-glass-bg: rgba(15, 23, 42, 0.70);
        --azur-glass-bg-elevated: rgba(15, 23, 42, 0.90);
        --azur-glass-bg-surface: rgba(15, 23, 42, 0.84);
        --azur-glass-bg-sidebar: rgba(11, 20, 36, 0.76);
        --azur-glass-bg-input: rgba(15, 23, 42, 0.62);
        --azur-glass-border: rgba(148, 163, 184, 0.16);
        --azur-glass-border-strong: rgba(125, 211, 232, 0.34);
        --azur-glass-highlight: inset 0 1px 0 rgba(255, 255, 255, 0.10);
        --azur-glass-shadow: 0 14px 30px -14px rgba(0, 0, 0, 0.50), 0 0 0 1px rgba(148, 163, 184, 0.06);
        --azur-glass-shadow-hover: 0 18px 36px -14px rgba(0, 0, 0, 0.62), 0 0 18px -8px rgba(56, 109, 195, 0.28);
        --azur-mirror-spot: rgba(255, 255, 255, 0.16);
        --azur-mirror-streak: rgba(255, 255, 255, 0.22);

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

    /* Lienzo ambiental limpio sin background-attachment: fixed para scroll fluido */
    html:not(.dark) body.fi-body {
        background-color: #EFF4FA;
        background-image:
            radial-gradient(ellipse 60% 45% at 8% 0%, rgba(56, 109, 195, 0.10) 0%, transparent 56%),
            radial-gradient(ellipse 50% 42% at 96% 8%, rgba(52, 154, 200, 0.09) 0%, transparent 52%);
        color: #0F172A;
    }

    html.dark body.fi-body {
        background-color: #091322;
        background-image:
            radial-gradient(ellipse 60% 48% at 10% 0%, rgba(56, 109, 195, 0.20) 0%, transparent 58%),
            radial-gradient(ellipse 52% 44% at 94% 10%, rgba(3, 197, 204, 0.11) 0%, transparent 54%);
    }

    /* Números tabulares alineados en estadísticas, tablas y badges monetarios */
    .fi-wi-stats-overview-stat-value,
    .fi-ta-text-item-label,
    .fi-badge {
        font-variant-numeric: tabular-nums;
    }

    /* Barra superior y menú lateral en cristal esmerilado arquitectónico */
    .fi-topbar {
        background-color: var(--azur-glass-bg) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border-bottom: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), 0 6px 20px -14px rgba(15, 23, 42, 0.20);
    }

    .fi-sidebar {
        background-color: var(--azur-glass-bg-sidebar) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border-inline-end: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), inset -1px 0 0 rgba(255, 255, 255, 0.05), 8px 0 28px -20px rgba(15, 23, 42, 0.24);
    }

    .fi-sidebar-header {
        background-color: transparent !important;
        border-bottom: 1px solid var(--azur-glass-border);
        box-shadow: none !important;
    }

    /* Enlaces del menú lateral: cristal limpio + reflejo de espejo al pasar el cursor */
    .fi-sidebar-item > .fi-sidebar-item-btn {
        position: relative;
        overflow: hidden;
        border-radius: 0.65rem;
        border: 1px solid transparent;
        transition: background 0.18s ease, border-color 0.18s ease, box-shadow 0.2s ease, transform 0.15s ease;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn > * {
        position: relative;
        z-index: 2;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn::before {
        content: '';
        position: absolute;
        inset: 0;
        z-index: 1;
        pointer-events: none;
        opacity: 0;
        transition: opacity 0.24s ease;
        background: radial-gradient(
            130px circle at var(--mx, 50%) var(--my, 50%),
            var(--azur-mirror-spot) 0%,
            transparent 70%
        );
    }

    .fi-sidebar-item > .fi-sidebar-item-btn::after {
        content: '';
        position: absolute;
        top: -40%;
        left: -65%;
        width: 48%;
        height: 180%;
        z-index: 1;
        pointer-events: none;
        opacity: 0;
        background: linear-gradient(
            115deg,
            transparent 0%,
            var(--azur-mirror-streak) 50%,
            transparent 100%
        );
        transform: translate3d(-30%, 0, 0) rotate(8deg);
        transition: transform 0.62s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.24s ease;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn:hover {
        background: rgba(56, 109, 195, 0.08) !important;
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: var(--azur-glass-highlight), 0 6px 14px -10px rgba(15, 23, 42, 0.22);
    }

    html.dark .fi-sidebar-item > .fi-sidebar-item-btn:hover {
        background: rgba(255, 255, 255, 0.07) !important;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn:hover::before {
        opacity: 1;
    }

    .fi-sidebar-item > .fi-sidebar-item-btn:hover::after {
        opacity: 1;
        transform: translate3d(340%, 0, 0) rotate(8deg);
    }

    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: linear-gradient(135deg, rgba(56, 109, 195, 0.14) 0%, rgba(52, 154, 200, 0.12) 100%) !important;
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: inset 3px 0 0 var(--azur-primary), var(--azur-glass-highlight), 0 6px 16px -12px rgba(56, 109, 195, 0.34);
    }

    html.dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: linear-gradient(135deg, rgba(56, 109, 195, 0.24) 0%, rgba(52, 154, 200, 0.14) 100%) !important;
        box-shadow: inset 3px 0 0 var(--azur-cyan), var(--azur-glass-highlight), 0 6px 16px -12px rgba(2, 6, 23, 0.55);
    }

    /* Secciones y tablas sin backdrop-filter para scroll rápido y nítido */
    .fi-section,
    .fi-ta-ctn {
        background-color: var(--azur-glass-bg-surface) !important;
        border: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), var(--azur-glass-shadow) !important;
    }

    /* Tarjetas de KPI en cristal esmerilado con efecto espejo al pasar el cursor */
    .fi-wi-stats-overview-stat {
        position: relative;
        overflow: hidden;
        background-color: var(--azur-glass-bg) !important;
        backdrop-filter: var(--azur-glass-blur);
        -webkit-backdrop-filter: var(--azur-glass-blur);
        border: 1px solid var(--azur-glass-border) !important;
        box-shadow: var(--azur-glass-highlight), var(--azur-glass-shadow) !important;
        transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }

    .fi-wi-stats-overview-stat > * {
        position: relative;
        z-index: 2;
    }

    .fi-wi-stats-overview-stat::before {
        content: '';
        position: absolute;
        inset: 0;
        z-index: 1;
        pointer-events: none;
        opacity: 0;
        transition: opacity 0.26s ease;
        background: radial-gradient(
            200px circle at var(--mx, 50%) var(--my, 50%),
            var(--azur-mirror-spot) 0%,
            transparent 70%
        );
    }

    .fi-wi-stats-overview-stat::after {
        content: '';
        position: absolute;
        top: -45%;
        left: -68%;
        width: 46%;
        height: 190%;
        z-index: 1;
        pointer-events: none;
        opacity: 0;
        background: linear-gradient(
            115deg,
            transparent 0%,
            var(--azur-mirror-streak) 50%,
            transparent 100%
        );
        transform: translate3d(-35%, 0, 0) rotate(8deg);
        transition: transform 0.68s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.24s ease;
    }

    .fi-wi-stats-overview-stat:hover {
        transform: translateY(-2px);
        border-color: var(--azur-glass-border-strong) !important;
        box-shadow: var(--azur-glass-highlight), var(--azur-glass-shadow-hover) !important;
    }

    .fi-wi-stats-overview-stat:hover::before {
        opacity: 1;
    }

    .fi-wi-stats-overview-stat:hover::after {
        opacity: 1;
        transform: translate3d(340%, 0, 0) rotate(8deg);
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

    /* Botones con Neumorphism suave + brillo espejo sutil (sin will-change global) */
    .fi-btn {
        position: relative;
        overflow: hidden;
        border-radius: 0.72rem !important;
        transition: transform 0.16s ease, box-shadow 0.18s ease, filter 0.16s ease, border-color 0.16s ease;
    }

    .fi-btn.fi-color-primary:not(.fi-outlined)::after,
    .fi-btn.fi-color-info:not(.fi-outlined)::after,
    .fi-btn.fi-color-success:not(.fi-outlined)::after,
    .fi-btn.fi-color-warning:not(.fi-outlined)::after,
    .fi-btn.fi-color-danger:not(.fi-outlined)::after {
        content: '';
        position: absolute;
        top: -45%;
        left: -65%;
        width: 48%;
        height: 190%;
        pointer-events: none;
        opacity: 0;
        background: linear-gradient(
            115deg,
            transparent 0%,
            rgba(255, 255, 255, 0.30) 50%,
            transparent 100%
        );
        transform: translate3d(-30%, 0, 0) rotate(8deg);
        transition: transform 0.62s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.22s ease;
    }

    .fi-btn.fi-color-primary:not(.fi-outlined):hover:not(:disabled)::after,
    .fi-btn.fi-color-info:not(.fi-outlined):hover:not(:disabled)::after,
    .fi-btn.fi-color-success:not(.fi-outlined):hover:not(:disabled)::after,
    .fi-btn.fi-color-warning:not(.fi-outlined):hover:not(:disabled)::after,
    .fi-btn.fi-color-danger:not(.fi-outlined):hover:not(:disabled)::after {
        opacity: 1;
        transform: translate3d(340%, 0, 0) rotate(8deg);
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

    /* Pantalla de acceso / Auth — Paleta corporativa sobria alineada al portal principal */
    .fi-simple-layout {
        background-color: #091322 !important;
        background-image:
            radial-gradient(ellipse 68% 58% at 18% 12%, rgba(56, 109, 195, 0.30) 0%, transparent 62%),
            radial-gradient(ellipse 56% 52% at 86% 84%, rgba(3, 197, 204, 0.15) 0%, transparent 60%),
            linear-gradient(155deg, #091322 0%, #0D1D34 52%, #112844 100%) !important;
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

        .fi-btn::after,
        .fi-wi-stats-overview-stat::before,
        .fi-wi-stats-overview-stat::after,
        .fi-sidebar-item > .fi-sidebar-item-btn::before,
        .fi-sidebar-item > .fi-sidebar-item-btn::after {
            display: none !important;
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

<script>
    (() => {
        if (window.__azurMirrorInit) return;
        window.__azurMirrorInit = true;

        if (!window.matchMedia('(pointer: fine)').matches ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }

        const selector = '.fi-sidebar-item-btn, .fi-wi-stats-overview-stat, .fi-btn';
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
