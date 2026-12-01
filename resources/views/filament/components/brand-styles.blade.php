<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&display=swap" rel="stylesheet">

<style>
    /* Tipografía institucional del Brand Book: Outfit para títulos */
    .fi-header-heading,
    .fi-section-header-heading,
    .fi-modal-heading,
    .fi-simple-header-heading,
    h1, h2, h3 {
        font-family: 'Outfit', 'Plus Jakarta Sans', sans-serif;
    }

    /* Superficie general en modo claro (#F4F7FB) sin alterar dark mode */
    html:not(.dark) body.fi-body {
        background-color: #F4F7FB;
        color: #0F172A;
    }

    /* Números tabulares alineados en estadísticas, tablas y badges monetarios */
    .fi-wi-stats-overview-stat-value,
    .fi-ta-text-item-label,
    .fi-badge {
        font-variant-numeric: tabular-nums;
    }

    /* Degradado corporativo reservado exclusivamente para la pantalla de acceso/auth */
    .fi-simple-layout {
        background: linear-gradient(135deg, #6457C3 0%, #386DC3 48%, #07C7CC 100%) !important;
    }

    .fi-simple-main-ctn {
        padding-top: 2rem;
        padding-bottom: 2rem;
    }

    html:not(.dark) .fi-simple-main {
        background-color: rgba(255, 255, 255, 0.97);
        border: 1px solid #CBD5E1;
        box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.28);
    }

    .fi-simple-header-subheading {
        color: #475569;
    }
</style>
