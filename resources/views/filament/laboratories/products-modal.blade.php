<div style="display: flex; flex-direction: column; gap: 0.85rem; font-variant-numeric: tabular-nums;">
    <div style="font-size: 0.84rem; opacity: 0.85;">
        Mostrando {{ $products->count() }} de {{ $totalCount }} medicamento(s) registrados bajo
        <strong>{{ $laboratory->name }}</strong>.
    </div>

    @if ($products->isEmpty())
        <div style="font-size: 0.85rem; opacity: 0.75; padding: 1rem 0;">
            Esta casa farmacéutica aún no tiene medicamentos asociados.
        </div>
    @else
        <div style="overflow-x: auto; max-height: 460px; overflow-y: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 0.8rem;">
                <thead>
                    <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.4); text-align: left;">
                        <th style="padding: 0.45rem;">SKU</th>
                        <th style="padding: 0.45rem;">Medicamento</th>
                        <th style="padding: 0.45rem;">Ubicación</th>
                        @foreach ($branches as $branch)
                            <th style="padding: 0.45rem;">Stock {{ str_replace('Sucursal ', '', $branch->name) }}</th>
                        @endforeach
                        <th style="padding: 0.45rem;">Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.22);">
                            <td style="padding: 0.42rem; white-space: nowrap; font-weight: 600;">{{ $product->sku }}</td>
                            <td style="padding: 0.42rem;">
                                <div style="font-weight: 600;">{{ $product->name }}</div>
                                @if ($product->active_ingredient)
                                    <div style="font-size: 0.72rem; opacity: 0.72;">{{ $product->active_ingredient }}</div>
                                @endif
                            </td>
                            <td style="padding: 0.42rem;">{{ $product->shelfLocationForBranch($scopedBranchId) ?: '-' }}</td>
                            @foreach ($branches as $branch)
                                @php
                                    $alias = 'stock_branch_' . $branch->id;
                                    $qty = (int) ($product->{$alias} ?? 0);
                                @endphp
                                <td style="padding: 0.42rem; white-space: nowrap;">
                                    {{ $product->formatBaseUnits($qty) }}
                                </td>
                            @endforeach
                            <td style="padding: 0.42rem;">{{ $product->is_active ? 'Activo' : 'Inactivo' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($totalCount > $products->count())
            <div style="font-size: 0.76rem; opacity: 0.75;">
                Por rendimiento se muestran los primeros {{ $products->count() }} medicamentos. Filtra por esta casa farmacéutica en <em>Medicamentos y Productos</em> para ver todos.
            </div>
        @endif
    @endif
</div>
