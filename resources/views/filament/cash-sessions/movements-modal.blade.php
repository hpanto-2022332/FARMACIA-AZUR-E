<div style="display: flex; flex-direction: column; gap: 0.9rem; font-variant-numeric: tabular-nums;">
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.6rem; padding: 0.7rem; border-radius: 0.6rem; border: 1px solid rgba(56, 109, 195, 0.25); background: rgba(56, 109, 195, 0.06); font-size: 0.82rem;">
        <div><strong>Turno:</strong> #{{ $session->id }}</div>
        <div><strong>Sucursal:</strong> {{ $session->branch?->name ?? '-' }}</div>
        <div><strong>Cajero del turno:</strong> {{ $session->user?->name ?? '-' }}</div>
        <div><strong>Total ingresos (+):</strong> <span style="color: #10B981; font-weight: 700;">Q{{ number_format($ingresosTotal, 2) }}</span></div>
        <div><strong>Total retiros (-):</strong> <span style="color: #F59E0B; font-weight: 700;">Q{{ number_format($retirosTotal, 2) }}</span></div>
    </div>

    @if ($movements->isEmpty())
        <div style="font-size: 0.85rem; opacity: 0.75; padding: 1rem 0;">
            No se han registrado retiros ni ingresos menores en este turno.
        </div>
    @else
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.4); text-align: left;">
                        <th style="padding: 0.45rem;">Fecha y hora</th>
                        <th style="padding: 0.45rem;">Tipo</th>
                        <th style="padding: 0.45rem;">Realizado por</th>
                        <th style="padding: 0.45rem;">Motivo / Observación</th>
                        <th style="padding: 0.45rem; text-align: right;">Monto (Q)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($movements as $mov)
                        @php
                            $author = $mov->user;
                            $roleName = $author?->roles->first()?->name;
                            $roleLabel = match ($roleName) {
                                'super_admin' => 'Super Admin',
                                'supervisora' => 'Supervisora',
                                'encargado_sucursal' => 'Encargado',
                                'empleada' => 'Empleada',
                                'cajero' => 'Cajero',
                                'farmaceutico' => 'Farmacéutico',
                                'bodeguero' => 'Bodeguero',
                                default => $roleName ? ucfirst(str_replace('_', ' ', $roleName)) : 'Usuario',
                            };
                        @endphp
                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.22);">
                            <td style="padding: 0.45rem; white-space: nowrap;">
                                {{ $mov->created_at?->format('d/m/Y H:i') ?? '-' }}
                            </td>
                            <td style="padding: 0.45rem; white-space: nowrap; font-weight: 700; color: {{ $mov->type === 'ingreso' ? '#10B981' : '#F59E0B' }};">
                                {{ $mov->type === 'ingreso' ? 'Ingreso (+)' : 'Retiro (-)' }}
                            </td>
                            <td style="padding: 0.45rem;">
                                <div style="font-weight: 700;">{{ $author?->name ?? 'Sistema' }}</div>
                                @if ($author)
                                    <div style="font-size: 0.72rem; opacity: 0.78;">
                                        <span>{{ '@' . ($author->username ?: '-') }}</span>
                                        <span> · {{ $roleLabel }}</span>
                                        @if ($author->email)
                                            <span> · {{ $author->email }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 0.45rem;">{{ $mov->reason }}</td>
                            <td style="padding: 0.45rem; text-align: right; font-weight: 700; white-space: nowrap;">
                                {{ $mov->type === 'ingreso' ? '+' : '-' }}Q{{ number_format((float) $mov->amount, 2) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
