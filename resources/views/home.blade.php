<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#386DC3">
    <title>Farmacia AZUR-E S.A. — Sistema de Gestión, Inventario y POS</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg?v=2">
    <link rel="icon" type="image/png" sizes="64x64" href="/favicon.png?v=2">
    <link rel="shortcut icon" href="/favicon.ico?v=2">
    <link rel="apple-touch-icon" href="/favicon.png?v=2">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: #386DC3;
            background-image:
                radial-gradient(at 12% 16%, rgba(100, 87, 195, 0.92) 0px, transparent 52%),
                radial-gradient(at 88% 18%, rgba(7, 199, 204, 0.86) 0px, transparent 48%),
                radial-gradient(at 78% 88%, rgba(52, 154, 200, 0.82) 0px, transparent 52%),
                linear-gradient(135deg, #6457C3 0%, #386DC3 48%, #07C7CC 100%);
            background-attachment: fixed;
            color: #F8FAFC;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 1.25rem;
            line-height: 1.5;
            position: relative;
            overflow-x: hidden;
        }
        body::before,
        body::after {
            content: '';
            position: fixed;
            border-radius: 9999px;
            filter: blur(72px);
            pointer-events: none;
            z-index: 0;
        }
        body::before {
            width: 380px;
            height: 380px;
            top: -110px;
            left: -90px;
            background: rgba(100, 87, 195, 0.52);
        }
        body::after {
            width: 360px;
            height: 360px;
            bottom: -100px;
            right: -80px;
            background: rgba(3, 197, 204, 0.48);
        }
        .container {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 780px;
            background: rgba(15, 23, 42, 0.68);
            border: 1px solid rgba(3, 197, 204, 0.36);
            border-radius: 1.35rem;
            padding: 1.75rem 1.25rem;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.22), 0 28px 56px -14px rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(20px) saturate(160%);
            -webkit-backdrop-filter: blur(20px) saturate(160%);
        }
        @media (min-width: 640px) {
            .container { padding: 2.5rem; }
        }
        .brand-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 1.35rem;
        }
        .brand-logo {
            height: 54px;
            width: auto;
            display: block;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            background: rgba(3, 197, 204, 0.14);
            color: #03C5CC;
            border: 1px solid rgba(3, 197, 204, 0.38);
            padding: 0.35rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }
        .dot {
            width: 8px;
            height: 8px;
            border-radius: 9999px;
            background: #03C5CC;
            display: inline-block;
        }
        h1, .branch-name {
            font-family: 'Outfit', 'Plus Jakarta Sans', sans-serif;
        }
        h1 {
            font-size: 1.8rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            margin-bottom: 0.4rem;
            color: #FFFFFF;
        }
        @media (min-width: 640px) {
            h1 { font-size: 2.2rem; }
        }
        .slogan {
            color: #03C5CC;
            font-size: 0.92rem;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            margin-bottom: 0.65rem;
        }
        .lead {
            color: #CBD5E1;
            font-size: 0.96rem;
            margin-bottom: 1.65rem;
        }
        .branches-title {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #94A3B8;
            font-weight: 700;
            margin-bottom: 0.75rem;
        }
        .branches-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.9rem;
            margin-bottom: 1.75rem;
        }
        @media (min-width: 640px) {
            .branches-grid { grid-template-columns: repeat(2, 1fr); }
        }
        .branch-card {
            background: rgba(30, 41, 59, 0.54);
            border: 1px solid rgba(52, 154, 200, 0.32);
            border-radius: 0.9rem;
            padding: 1rem;
            backdrop-filter: blur(12px) saturate(145%);
            -webkit-backdrop-filter: blur(12px) saturate(145%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.14), 0 10px 24px -12px rgba(0, 0, 0, 0.42);
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .branch-card:hover {
            transform: translateY(-2px);
            border-color: rgba(3, 197, 204, 0.55);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.22), 0 14px 28px -12px rgba(3, 197, 204, 0.28);
        }
        .branch-code {
            display: inline-block;
            font-size: 0.7rem;
            font-weight: 700;
            color: #03C5CC;
            background: rgba(56, 109, 195, 0.25);
            border: 1px solid rgba(52, 154, 200, 0.35);
            padding: 0.15rem 0.5rem;
            border-radius: 0.35rem;
            margin-bottom: 0.4rem;
        }
        .branch-name {
            font-size: 1rem;
            font-weight: 700;
            color: #f1f5f9;
            margin-bottom: 0.35rem;
        }
        .branch-meta {
            font-size: 0.82rem;
            color: #94a3b8;
            line-height: 1.45;
        }
        .actions {
            display: flex;
            flex-direction: column;
            gap: 0.85rem;
            border-top: 1px solid rgba(148, 163, 184, 0.2);
            padding-top: 1.5rem;
        }
        @media (min-width: 640px) {
            .actions {
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
            }
        }
        .btn-primary {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            background: linear-gradient(135deg, #6258C4 0%, #386DC3 52%, #03C5CC 100%);
            color: #FFFFFF;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.95rem;
            padding: 0.85rem 1.35rem;
            border-radius: 0.82rem;
            border: 1px solid rgba(255, 255, 255, 0.22);
            min-height: 48px;
            box-shadow:
                -3px -3px 10px rgba(100, 87, 195, 0.28),
                6px 8px 18px rgba(2, 6, 23, 0.55),
                inset 1px 1px 2px rgba(255, 255, 255, 0.34),
                inset -1px -2px 3px rgba(15, 23, 42, 0.25);
            transition: transform 0.16s ease, box-shadow 0.18s ease, filter 0.16s ease;
        }
        .btn-primary:hover {
            filter: brightness(1.05);
            transform: translateY(-1px);
            box-shadow:
                -4px -4px 12px rgba(3, 197, 204, 0.32),
                8px 11px 22px rgba(2, 6, 23, 0.62),
                inset 1px 1px 2px rgba(255, 255, 255, 0.38),
                inset -1px -2px 3px rgba(15, 23, 42, 0.22);
        }
        .btn-primary:active {
            transform: translateY(0.5px);
            box-shadow:
                inset 3px 3px 8px rgba(2, 6, 23, 0.45),
                inset -2px -2px 6px rgba(7, 199, 204, 0.28);
        }
        .security-note {
            font-size: 0.78rem;
            color: #94A3B8;
            max-width: 360px;
        }
    </style>
</head>
<body>
    <main class="container">
        <div class="brand-header">
            <img src="/images/logo-dark.svg" alt="Farmacia AZUR-E S.A." class="brand-logo">
            <div class="badge">
                <span class="dot"></span>
                Sistema Interno Multi-Sucursal, Inventario y POS
            </div>
        </div>

        <p class="slogan">Tu salud, nuestra prioridad</p>
        <h1>Gestión Farmacéutica Multi-Sucursal</h1>
        <p class="lead">
            Plataforma administrativa para el control de inventario por lotes (FEFO), sincronización por sucursal, punto de venta en mostrador y cierres contables.
        </p>

        <div class="branches-title">Nuestras Sucursales en Guatemala</div>
        <div class="branches-grid">
            @foreach ($branches as $branch)
                <article class="branch-card">
                    <span class="branch-code">{{ $branch->code }}</span>
                    <h2 class="branch-name">{{ $branch->name }}</h2>
                    <div class="branch-meta">
                        @if ($branch->address)
                            <div>{{ $branch->address }}</div>
                        @endif
                        @if ($branch->phone)
                            <div style="margin-top: 0.25rem; color: #CBD5E1;">Tel: {{ $branch->phone }}</div>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <div class="actions">
            <a href="{{ url('/admin') }}" class="btn-primary">
                Acceso Personal / Panel Administrativo
            </a>
            <p class="security-note">
                El acceso al panel administrativo y punto de venta (POS) es exclusivo para personal autorizado de Farmacia AZUR-E S.A.
            </p>
        </div>
    </main>
</body>
</html>
