<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#386DC3">
    <title>Farmacia AZUR-E S.A. — Sistema de Gestión, Inventario y POS</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: linear-gradient(135deg, #6457C3 0%, #386DC3 48%, #07C7CC 100%);
            color: #F8FAFC;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 1.25rem;
            line-height: 1.5;
        }
        .container {
            width: 100%;
            max-width: 780px;
            background: rgba(15, 23, 42, 0.84);
            border: 1px solid rgba(3, 197, 204, 0.35);
            border-radius: 1.25rem;
            padding: 1.75rem 1.25rem;
            box-shadow: 0 25px 50px -12px rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(14px);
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
            background: rgba(30, 41, 59, 0.78);
            border: 1px solid rgba(52, 154, 200, 0.28);
            border-radius: 0.85rem;
            padding: 1rem;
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
            background: linear-gradient(135deg, #386DC3, #03C5CC);
            color: #FFFFFF;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.95rem;
            padding: 0.85rem 1.35rem;
            border-radius: 0.75rem;
            min-height: 48px;
            box-shadow: 0 10px 24px -6px rgba(56, 109, 195, 0.45);
            transition: transform 0.15s ease, opacity 0.15s ease;
        }
        .btn-primary:hover {
            opacity: 0.94;
            transform: translateY(-1px);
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
            <img src="{{ asset('images/logo-dark.svg') }}" alt="Farmacia AZUR-E S.A." class="brand-logo">
            <div class="badge">
                <span class="dot"></span>
                Sistema Interno Multi-Sucursal y POS + FEL
            </div>
        </div>

        <p class="slogan">Tu salud, nuestra prioridad</p>
        <h1>Gestión Farmacéutica Multi-Sucursal</h1>
        <p class="lead">
            Plataforma administrativa para el control de inventario por lotes (FEFO), traslados entre sucursales, punto de venta en mostrador y facturación electrónica FEL.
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
