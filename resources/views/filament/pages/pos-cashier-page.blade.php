<x-filament-panels::page>
    <div
        x-data="{
            showHelp: localStorage.getItem('pos_show_help') === '1',
            toggleHelp() {
                this.showHelp = ! this.showHelp;
                localStorage.setItem('pos_show_help', this.showHelp ? '1' : '0');
            }
        }"
        @keydown.window.f2.prevent="document.getElementById('pos-barcode-input')?.focus()"
        @keydown.window.f4.prevent="$wire.setExactCash()"
        @keydown.window.f9.prevent="if (Object.keys($wire.cart || {}).length > 0) $wire.checkout()"
        style="display: flex; flex-direction: column; gap: 1.25rem;"
    >
        @if ($this->cashierNotice !== '')
            <div class="azur-glass-banner" style="border-left: 4px solid #386DC3;">
                <div style="font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 0.15rem;">
                    Instrucción de Administración
                </div>
                <div style="font-size: 0.85rem; line-height: 1.4;">
                    {{ $this->cashierNotice }}
                </div>
            </div>
        @endif
        {{-- Barra superior organizada en bloques con botón de ojo para mostrar/ocultar explicaciones --}}
        <x-filament::section>
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem; flex-wrap: wrap;">
                <div>
                    <div style="font-size: 0.95rem; font-weight: 700;">Control de Sucursal y Gaveta de Caja</div>
                    <div style="font-size: 0.72rem; opacity: 0.72; margin-top: 0.1rem;">
                        Atajos rápidos: <strong>F2</strong> Escáner · <strong>F4</strong> Pago exacto · <strong>F9</strong> Cobrar
                    </div>
                    <div x-show="showHelp" x-transition x-cloak style="font-size: 0.75rem; opacity: 0.75; margin-top: 0.15rem;">
                        Administra la sucursal donde vendes, el fondo inicial del turno, los gastos/ingresos menores de efectivo y el cierre por arqueo ciego al finalizar el día.
                    </div>
                </div>

                <button
                    type="button"
                    @click="toggleHelp()"
                    :title="showHelp ? 'Ocultar explicaciones de los campos' : 'Mostrar explicaciones de los campos'"
                    style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.35rem 0.65rem; border-radius: 0.5rem; border: 1px solid rgba(156, 163, 175, 0.5); font-size: 0.78rem; font-weight: 600; cursor: pointer; background: rgba(156, 163, 175, 0.1);"
                >
                    {{-- Ojo abierto (cuando las descripciones están ocultas -> clic para ver) --}}
                    <svg x-show="! showHelp" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" style="width: 16px; height: 16px;">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    </svg>
                    {{-- Ojo tachado (cuando las descripciones están visibles -> clic para ocultar) --}}
                    <svg x-show="showHelp" x-cloak xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" style="width: 16px; height: 16px;">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                    </svg>
                    <span x-text="showHelp ? 'Ocultar guía' : 'Ver guía'"></span>
                </button>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 1rem;">
                {{-- Bloque 1: Sucursal y Apertura de Turno --}}
                <div style="border: 1px solid rgba(156, 163, 175, 0.35); border-radius: 0.6rem; padding: 0.75rem; display: flex; flex-direction: column; gap: 0.5rem;">
                    <div style="font-size: 0.8rem; font-weight: 700;">1. Sucursal y Turno Activo</div>
                    <div x-show="showHelp" x-transition x-cloak style="font-size: 0.72rem; opacity: 0.75; line-height: 1.3;">
                        Define la sucursal cuyo inventario se descuenta al cobrar. Abre un turno con el sencillo inicial para controlar el efectivo de la gaveta.
                    </div>

                    <div style="display: flex; flex-direction: column; gap: 0.4rem;">
                        @if ($this->hasGlobalBranchAccess)
                            <select
                                wire:model.live="branchId"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.4rem 0.6rem; font-size: 0.82rem; background: transparent;"
                            >
                                @foreach ($this->branches as $branch)
                                    <option value="{{ $branch->id }}" style="color: #111827;">{{ $branch->name }} ({{ $branch->code }})</option>
                                @endforeach
                            </select>
                        @else
                            <x-filament::badge color="info">
                                {{ auth()->user()?->branch?->name ?? 'Sin sucursal' }}
                            </x-filament::badge>
                        @endif

                        @if ($this->openSession)
                            @php $sessionStats = $this->currentSessionStats; @endphp
                            <x-filament::badge color="success">
                                Caja abierta (#{{ $this->openSession->id }} — Fondo Q{{ number_format((float) $this->openSession->opening_amount, 2) }})
                            </x-filament::badge>
                            <div style="margin-top: 0.25rem; padding: 0.55rem 0.7rem; border-radius: 0.55rem; border: 1px solid rgba(16, 185, 129, 0.4); background: rgba(16, 185, 129, 0.09); font-variant-numeric: tabular-nums; display: flex; flex-direction: column; gap: 0.25rem;">
                                <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 0.5rem; flex-wrap: wrap;">
                                    <span style="font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; opacity: 0.85;">
                                        Total vendido en tu turno
                                    </span>
                                    <span style="font-size: 1.05rem; font-weight: 800; color: #10B981;">
                                        Q{{ number_format($sessionStats['total_sales'], 2) }}
                                    </span>
                                </div>
                                <div style="display: flex; gap: 0.4rem; flex-wrap: wrap; font-size: 0.7rem; opacity: 0.88;">
                                    <span>{{ $sessionStats['orders_count'] }} venta(s)</span>
                                    @if ($sessionStats['retiros_total'] > 0)
                                        <span style="color: #F59E0B; font-weight: 700;">
                                            · Retiros: -Q{{ number_format($sessionStats['retiros_total'], 2) }} ({{ $sessionStats['retiros_count'] }})
                                        </span>
                                    @endif
                                    @if ($sessionStats['ingresos_total'] > 0)
                                        <span style="color: #38BDF8; font-weight: 700;">
                                            · Ingresos: +Q{{ number_format($sessionStats['ingresos_total'], 2) }} ({{ $sessionStats['ingresos_count'] }})
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @else
                            <div style="display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap;">
                                <input
                                    type="number"
                                    step="0.01"
                                    wire:model="openingCashAmount"
                                    placeholder="Fondo inicial Q"
                                    style="flex: 1; min-width: 110px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.4rem 0.6rem; font-size: 0.82rem; background: transparent;"
                                />
                                <x-filament::button wire:click="openRegister" color="success" size="sm">
                                    Abrir Caja
                                </x-filament::button>
                            </div>
                        @endif
                    </div>
                </div>

                @if ($this->openSession)
                    {{-- Bloque 2: Gastos o ingresos menores --}}
                    <div style="border: 1px solid rgba(156, 163, 175, 0.35); border-radius: 0.6rem; padding: 0.75rem; display: flex; flex-direction: column; gap: 0.5rem;">
                        <div style="font-size: 0.8rem; font-weight: 700;">2. Gastos o Ingresos Menores</div>
                        <div x-show="showHelp" x-transition x-cloak style="font-size: 0.72rem; opacity: 0.75; line-height: 1.3;">
                            Registra dinero que sacas de la gaveta (ej. agua, bolsas, mensajería) o sencillo extra que ingresas, para que no falte al cuadrar el turno.
                        </div>
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                            <select
                                wire:model="cashMovementType"
                                style="border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.4rem 0.5rem; font-size: 0.8rem; background: transparent;"
                            >
                                <option value="retiro" style="color: #111827;">Retiro (-)</option>
                                <option value="ingreso" style="color: #111827;">Ingreso (+)</option>
                            </select>
                            <input
                                type="number"
                                step="0.01"
                                wire:model="cashMovementAmount"
                                placeholder="Monto Q"
                                style="width: 90px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.4rem 0.5rem; font-size: 0.8rem; background: transparent;"
                            />
                            <input
                                type="text"
                                wire:model="cashMovementReason"
                                wire:keydown.enter="recordCashMovement"
                                placeholder="Motivo (ej. Bolsas)"
                                style="flex: 1; min-width: 120px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.4rem 0.5rem; font-size: 0.8rem; background: transparent;"
                            />
                            <x-filament::button wire:click="recordCashMovement" color="info" size="sm">
                                Registrar
                            </x-filament::button>
                        </div>

                        @php $sessionMovs = $this->currentSessionStats['movements']; @endphp
                        <div style="margin-top: 0.25rem; border-top: 1px dashed rgba(148, 163, 184, 0.35); padding-top: 0.45rem; font-size: 0.72rem; font-variant-numeric: tabular-nums;">
                            @if ($sessionMovs->isEmpty())
                                <span style="opacity: 0.7;">Sin retiros ni ingresos registrados en este turno.</span>
                            @else
                                <div style="font-weight: 700; margin-bottom: 0.25rem; opacity: 0.88;">
                                    Movimientos registrados en este turno ({{ $sessionMovs->count() }}):
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 0.22rem; max-height: 110px; overflow-y: auto;">
                                    @foreach ($sessionMovs as $mov)
                                        <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 0.5rem;">
                                            <span style="min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                <strong style="color: {{ $mov->type === 'ingreso' ? '#10B981' : '#F59E0B' }};">
                                                    {{ $mov->type === 'ingreso' ? '+' : '-' }}Q{{ number_format((float) $mov->amount, 2) }}
                                                </strong>
                                                · {{ $mov->reason }}
                                                <span style="opacity: 0.72;">({{ $mov->user?->name ?? 'Usuario' }} · {{ $mov->created_at?->format('H:i') }})</span>
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    {{-- Bloque 3: Cierre por Arqueo Ciego --}}
                    <div style="border: 1px solid rgba(52, 154, 200, 0.45); border-radius: 0.6rem; padding: 0.75rem; display: flex; flex-direction: column; gap: 0.5rem;">
                        <div style="font-size: 0.8rem; font-weight: 700;">3. Cierre de Turno (Arqueo Ciego)</div>
                        <div x-show="showHelp" x-transition x-cloak style="font-size: 0.72rem; opacity: 0.75; line-height: 1.3;">
                            Al terminar tu turno, cuenta los billetes y monedas de la gaveta e ingresa el total aquí sin ver el saldo esperado; el sistema calculará sobrantes o faltantes.
                        </div>
                        <div style="display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap;">
                            <input
                                type="number"
                                step="0.01"
                                wire:model="countedCashAmount"
                                placeholder="Efectivo contado Q"
                                style="flex: 1; min-width: 130px; border-radius: 0.5rem; border: 1px solid #349AC8; padding: 0.4rem 0.6rem; font-size: 0.82rem; background: transparent; font-variant-numeric: tabular-nums;"
                            />
                            <x-filament::button wire:click="closeRegisterBlind" color="warning" size="sm">
                                Cerrar Caja
                            </x-filament::button>
                        </div>
                    </div>
                @endif

                {{-- Bloque 4: Último Recibo Térmico (para entregar al cliente) --}}
                @if ($lastCompletedOrderId && $this->canViewInternalTicket)
                    <div style="border: 1px solid rgba(56, 109, 195, 0.4); border-radius: 0.6rem; padding: 0.75rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.5rem;">
                        <div>
                            <div style="font-size: 0.8rem; font-weight: 700;">Último Recibo Emitido</div>
                            <div x-show="showHelp" x-transition x-cloak style="font-size: 0.72rem; opacity: 0.75; line-height: 1.3;">
                                Abre la vista térmica de 80 mm en una pestaña nueva para imprimir el recibo del cliente.
                            </div>
                        </div>
                        <div>
                            <x-filament::button
                                tag="a"
                                href="{{ route('pos.orders.receipt', $lastCompletedOrderId) }}"
                                target="_blank"
                                color="primary"
                                size="sm"
                            >
                                Imprimir Recibo {{ $lastOrderNumber }}
                            </x-filament::button>
                        </div>
                    </div>
                @endif

                {{-- Bloque 5: Último Corte Z de Cierre de Turno --}}
                @if ($lastClosedSessionId)
                    <div style="border: 1px solid rgba(16, 185, 129, 0.45); background: rgba(16, 185, 129, 0.06); border-radius: 0.6rem; padding: 0.75rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.5rem;">
                        <div>
                            <div style="font-size: 0.8rem; font-weight: 700;">Corte Z de Turno #{{ $lastClosedSessionId }}</div>
                            <div x-show="showHelp" x-transition x-cloak style="font-size: 0.72rem; opacity: 0.75; line-height: 1.3;">
                                Imprime el Corte Z en formato 80 mm para firma o descárgalo en Excel con logotipo.
                            </div>
                        </div>
                        <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                            <x-filament::button
                                tag="a"
                                href="{{ route('pos.cash-sessions.corte-z', $lastClosedSessionId) }}"
                                target="_blank"
                                color="primary"
                                size="sm"
                            >
                                Imprimir Corte Z
                            </x-filament::button>
                            <x-filament::button
                                tag="a"
                                href="{{ route('pos.cash-sessions.excel', $lastClosedSessionId) }}"
                                target="_blank"
                                color="success"
                                size="sm"
                            >
                                Excel Corte Z
                            </x-filament::button>
                        </div>
                    </div>
                @endif
            </div>
        </x-filament::section>

        {{-- Ventanita de Registro de Ventas del Día (Tu Turno Actual) --}}
        @if ($this->openSession)
            @php
                $dailyStats = $this->currentSessionStats;
                $dailyOrders = $dailyStats['orders'];
            @endphp
            <div x-data="{ showDailySales: true }">
                <x-filament::section>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
                            <div style="font-size: 0.95rem; font-weight: 700;">
                                Registro de Ventas del Día (Turno #{{ $this->openSession->id }})
                            </div>
                            <x-filament::badge color="info">
                                {{ $dailyStats['orders_count'] }} venta(s)
                            </x-filament::badge>
                        </div>

                        <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap; font-variant-numeric: tabular-nums;">
                            <div style="padding: 0.3rem 0.75rem; border-radius: 0.55rem; border: 1px solid rgba(16, 185, 129, 0.45); background: rgba(16, 185, 129, 0.12); font-size: 0.88rem; font-weight: 800; color: #10B981;">
                                Total acumulado: Q{{ number_format($dailyStats['total_sales'], 2) }}
                            </div>
                            <button
                                type="button"
                                @click="showDailySales = ! showDailySales"
                                style="padding: 0.3rem 0.6rem; border-radius: 0.45rem; border: 1px solid rgba(148, 163, 184, 0.45); font-size: 0.74rem; font-weight: 600; cursor: pointer; background: rgba(148, 163, 184, 0.1);"
                                x-text="showDailySales ? 'Ocultar lista' : 'Mostrar lista'"
                            ></button>
                        </div>
                    </div>

                    <div x-show="showDailySales" x-transition style="margin-top: 0.7rem;">
                        @if ($dailyOrders->isEmpty())
                            <div style="font-size: 0.8rem; opacity: 0.74; padding: 0.4rem 0;">
                                Aún no has registrado ventas en este turno. Cada venta que cobres aparecerá aquí y se irá sumando al total del día.
                            </div>
                        @else
                            <div style="max-height: 185px; overflow-y: auto; overflow-x: auto;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 0.78rem; font-variant-numeric: tabular-nums;">
                                    <thead>
                                        <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.38); text-align: left;">
                                            <th style="padding: 0.38rem 0.45rem;">Hora</th>
                                            <th style="padding: 0.38rem 0.45rem;">Recibo</th>
                                            <th style="padding: 0.38rem 0.45rem;">Productos vendidos</th>
                                            <th style="padding: 0.38rem 0.45rem;">Pago</th>
                                            <th style="padding: 0.38rem 0.45rem; text-align: right;">Monto</th>
                                            <th style="padding: 0.38rem 0.45rem; text-align: center;">Recibo</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($dailyOrders as $dailyOrder)
                                            @php
                                                $groupedItems = [];
                                                foreach ($dailyOrder->items as $ordItem) {
                                                    $label = ($ordItem->product?->name ?? 'Producto') . ' (' . ($ordItem->presentation?->name ?? 'Unidad') . ')';
                                                    $groupedItems[$label] = ($groupedItems[$label] ?? 0) + (int) $ordItem->quantity;
                                                }
                                                $paymentLabel = match ($dailyOrder->payment_method) {
                                                    'efectivo' => 'Efectivo',
                                                    'tarjeta_pos' => 'Tarjeta POS',
                                                    'transferencia' => 'Transferencia',
                                                    'mixto' => 'Mixto',
                                                    default => ucfirst((string) $dailyOrder->payment_method),
                                                };
                                            @endphp
                                            <tr style="border-bottom: 1px solid rgba(148, 163, 184, 0.18);">
                                                <td style="padding: 0.38rem 0.45rem; white-space: nowrap;">
                                                    {{ $dailyOrder->created_at?->format('H:i') }}
                                                </td>
                                                <td style="padding: 0.38rem 0.45rem; white-space: nowrap; font-weight: 600;">
                                                    {{ $dailyOrder->order_number }}
                                                </td>
                                                <td style="padding: 0.38rem 0.45rem;">
                                                    {{ collect($groupedItems)->map(fn (int $q, string $l): string => "{$q}× {$l}")->implode(', ') }}
                                                </td>
                                                <td style="padding: 0.38rem 0.45rem; white-space: nowrap;">
                                                    {{ $paymentLabel }}
                                                </td>
                                                <td style="padding: 0.38rem 0.45rem; text-align: right; font-weight: 700; color: #10B981; white-space: nowrap;">
                                                    Q{{ number_format((float) $dailyOrder->total, 2) }}
                                                </td>
                                                <td style="padding: 0.38rem 0.45rem; text-align: center; white-space: nowrap;">
                                                    <a
                                                        href="{{ route('pos.orders.receipt', $dailyOrder) }}"
                                                        target="_blank"
                                                        style="color: #38BDF8; font-weight: 600; text-decoration: none;"
                                                    >
                                                        Imprimir
                                                    </a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </x-filament::section>
            </div>
        @endif

        {{-- Cuerpo principal del POS --}}
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 1.25rem; align-items: start;">
            {{-- Panel Izquierdo: Escáner USB HID + Catálogo con botones por presentación --}}
            <x-filament::section>
                <x-slot name="heading">
                    Escáner y Búsqueda (Unidad / Blíster / Caja)
                </x-slot>

                <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                    <div style="display: flex; gap: 0.5rem;">
                        <input
                            id="pos-barcode-input"
                            type="text"
                            wire:model="barcodeInput"
                            wire:keydown.enter="scanBarcode"
                            autofocus
                            placeholder="Escanear código de barras de presentación o SKU + Enter..."
                            style="flex: 1; border-radius: 0.5rem; border: 2px solid #386DC3; padding: 0.55rem 0.75rem; font-size: 0.9rem; background: transparent;"
                        />
                        <x-filament::button wire:click="scanBarcode" color="primary">
                            Agregar
                        </x-filament::button>
                    </div>

                    <input
                        type="text"
                        wire:model.live.debounce.300ms="searchQuery"
                        placeholder="Buscar por nombre, principio activo, uso terapéutico, ubicación (ej. I1), SKU o código..."
                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.75rem; font-size: 0.875rem; background: transparent;"
                    />

                    <label style="display: inline-flex; align-items: center; gap: 0.45rem; font-size: 0.78rem; opacity: 0.85; cursor: pointer;">
                        <input type="checkbox" wire:model.live="showOutOfStock" />
                        <span>Mostrar agotados de esta sucursal</span>
                    </label>

                    @if ($this->promotionalOffers->isNotEmpty())
                        <div style="border: 1px solid rgba(98, 88, 196, 0.42); background: rgba(98, 88, 196, 0.08); border-radius: 0.65rem; padding: 0.7rem; display: flex; flex-direction: column; gap: 0.6rem;">
                            <div style="font-size: 0.8rem; font-weight: 700; display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; flex-wrap: wrap;">
                                <span>Ofertas y Combos Disponibles (Elegir sabor / lote)</span>
                                <span style="font-size: 0.7rem; opacity: 0.75;">Haz clic en una oferta para elegir el producto o lote</span>
                            </div>

                            <div style="display: flex; gap: 0.45rem; flex-wrap: wrap;">
                                @foreach ($this->promotionalOffers as $offer)
                                    @php
                                        $isOpen = $activeOfferId === $offer['id'];
                                    @endphp
                                    <button
                                        type="button"
                                        wire:click="selectOffer({{ $offer['id'] }})"
                                        style="display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.4rem 0.65rem; border-radius: 0.5rem; border: 1.5px solid {{ $isOpen ? '#6258C4' : 'rgba(98, 88, 196, 0.45)' }}; background: {{ $isOpen ? 'rgba(98, 88, 196, 0.25)' : 'rgba(255, 255, 255, 0.05)' }}; font-size: 0.76rem; font-weight: 700; cursor: pointer;"
                                    >
                                        <span>{{ $offer['name'] }}</span>
                                        <span style="padding: 0.08rem 0.4rem; border-radius: 999px; background: rgba(56, 109, 195, 0.22); font-size: 0.7rem;">
                                            {{ $offer['value_label'] }}
                                        </span>
                                    </button>
                                @endforeach
                            </div>

                            @if ($this->activeOfferPicker)
                                @php $picker = $this->activeOfferPicker; @endphp
                                <div style="border-top: 1px dashed rgba(148, 163, 184, 0.45); padding-top: 0.55rem; display: flex; flex-direction: column; gap: 0.5rem;">
                                    <div style="font-size: 0.74rem; line-height: 1.35;">
                                        <strong>Regla:</strong> {{ $picker['description'] }}
                                        @if ($picker['eligible'])
                                            <span style="margin-left: 0.4rem; color: #10B981; font-weight: 700;">
                                                ✓ Oferta aplicada (-Q{{ number_format($picker['calculated_amount'], 2) }})
                                            </span>
                                        @elseif ($picker['reason'])
                                            <span style="margin-left: 0.4rem; color: #F59E0B; font-weight: 600;">
                                                ({{ $picker['reason'] }})
                                            </span>
                                        @endif
                                    </div>

                                    @if (empty($picker['entries']))
                                        <div style="font-size: 0.75rem; opacity: 0.75;">
                                            No hay productos o lotes vigentes con existencias para esta oferta en la sucursal activa.
                                        </div>
                                    @else
                                        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0.55rem;">
                                            @foreach ($picker['entries'] as $entry)
                                                <div style="border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 0.55rem; padding: 0.55rem; display: flex; flex-direction: column; gap: 0.4rem; background: rgba(15, 23, 42, 0.22);">
                                                    <div style="display: flex; justify-content: space-between; align-items: start; gap: 0.35rem;">
                                                        <div style="font-weight: 700; font-size: 0.8rem; line-height: 1.2;">{{ $entry['name'] }}</div>
                                                        <x-filament::badge :color="$entry['stock_base'] > 0 ? 'success' : 'danger'">
                                                            {{ $entry['stock_base'] > 0 ? $entry['stock_formatted'] : 'Agotado' }}
                                                        </x-filament::badge>
                                                    </div>

                                                    @if ($entry['mode'] === 'lote')
                                                        <div style="font-size: 0.7rem; color: #38BDF8; font-weight: 600;">
                                                            Lote fijo: {{ $entry['batch_label'] }}
                                                        </div>
                                                    @elseif (! empty($entry['batches']))
                                                        <select
                                                            wire:model="offerSelectedBatchByProduct.{{ $entry['product_id'] }}"
                                                            style="width: 100%; border-radius: 0.4rem; border: 1px solid rgba(148, 163, 184, 0.45); padding: 0.28rem 0.45rem; font-size: 0.7rem; background: transparent;"
                                                        >
                                                            <option value="" style="color: #111827;">Automático (FEFO — vence antes)</option>
                                                            @foreach ($entry['batches'] as $bOpt)
                                                                <option value="{{ $bOpt['id'] }}" style="color: #111827;">{{ $bOpt['label'] }}</option>
                                                            @endforeach
                                                        </select>
                                                    @endif

                                                    <div style="display: flex; flex-direction: column; gap: 0.3rem;">
                                                        @foreach ($entry['presentations'] as $pres)
                                                            @php $canAddOffer = $entry['stock_base'] >= $pres['units_per_pack']; @endphp
                                                            <button
                                                                type="button"
                                                                wire:click="addOfferItemToCart({{ $picker['id'] }}, {{ $pres['id'] }}, {{ $entry['fixed_batch_id'] ? $entry['fixed_batch_id'] : 'null' }})"
                                                                @disabled(! $canAddOffer)
                                                                style="display: flex; justify-content: space-between; align-items: center; width: 100%; padding: 0.32rem 0.5rem; border-radius: 0.4rem; border: 1px solid rgba(98, 88, 196, 0.55); font-size: 0.74rem; font-weight: 600; cursor: {{ $canAddOffer ? 'pointer' : 'not-allowed' }}; opacity: {{ $canAddOffer ? '1' : '0.45' }}; background: rgba(98, 88, 196, 0.14);"
                                                            >
                                                                <span>+ {{ $pres['name'] }}</span>
                                                                <span>Q{{ number_format($pres['price'], 2) }}</span>
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif

                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(245px, 1fr)); gap: 0.75rem; max-height: 560px; overflow-y: auto;">
                        @forelse ($this->catalogProducts as $item)
                            <div style="border: 1px solid rgba(156, 163, 175, 0.35); border-radius: 0.65rem; padding: 0.75rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.55rem;">
                                <div>
                                    <div style="display: flex; gap: 0.6rem; align-items: flex-start; margin-bottom: 0.25rem;">
                                        @if (! empty($item['image_url']))
                                            <img
                                                src="{{ $item['image_url'] }}"
                                                alt="{{ $item['name'] }}"
                                                loading="lazy"
                                                style="width: 54px; height: 54px; object-fit: cover; border-radius: 0.55rem; border: 1px solid rgba(56, 109, 195, 0.25); flex-shrink: 0; background: #FFFFFF;"
                                            />
                                        @else
                                            <div
                                                aria-hidden="true"
                                                style="width: 54px; height: 54px; border-radius: 0.55rem; border: 1px dashed rgba(148, 163, 184, 0.45); display: flex; align-items: center; justify-content: center; flex-shrink: 0; background: rgba(56, 109, 195, 0.06); color: #386DC3;"
                                            >
                                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" style="width: 24px; height: 24px;">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.75 3.104v5.714a2.25 2.25 0 0 1-.659 1.591L5 14.5M9.75 3.104c-.251.023-.501.05-.75.082m.75-.082a24.301 24.301 0 0 1 4.5 0m0 0v5.714c0 .597.237 1.17.659 1.591L19.8 15.3M14.25 3.104c.251.023.501.05.75.082M19.8 15.3l-1.57.393A9.065 9.065 0 0 1 12 15a9.065 9.065 0 0 0-6.23-.693L5 14.5m14.8.8 1.402 1.402c1.232 1.232.65 3.318-1.067 3.611A48.309 48.309 0 0 1 12 21c-2.773 0-5.491-.235-8.135-.687-1.718-.293-2.3-2.379-1.067-3.61L5 14.5" />
                                                </svg>
                                            </div>
                                        @endif
                                        <div style="flex: 1; min-width: 0;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.35rem; flex-wrap: wrap; margin-bottom: 0.2rem;">
                                                <span style="font-size: 0.7rem; opacity: 0.75;">{{ $item['sku'] }}</span>
                                                <x-filament::badge :color="$item['stock_base'] > 0 ? 'success' : 'danger'">
                                                    {{ $item['stock_base'] > 0 ? $item['stock_formatted'] : 'Agotado' }}
                                                </x-filament::badge>
                                            </div>
                                            <div style="font-weight: 600; font-size: 0.875rem; line-height: 1.25;">
                                                {{ $item['name'] }}
                                            </div>
                                        </div>
                                    </div>
                                    @if (! empty($item['shelf_location']))
                                        <div style="margin-top: 0.25rem;">
                                            <x-filament::badge color="info">
                                                Ubicación: {{ $item['shelf_location'] }}
                                            </x-filament::badge>
                                        </div>
                                    @endif
                                    @if ($item['active_ingredient'])
                                        <div style="font-size: 0.75rem; opacity: 0.75; margin-top: 0.15rem;">
                                            {{ $item['active_ingredient'] }}
                                        </div>
                                    @endif
                                    @if ($item['therapeutic_use'] || $item['dosage_instructions'])
                                        <div style="margin-top: 0.35rem; padding: 0.35rem 0.45rem; border-radius: 0.4rem; background: rgba(52, 154, 200, 0.08); border: 1px solid rgba(52, 154, 200, 0.25); font-size: 0.7rem; line-height: 1.3;">
                                            @if ($item['therapeutic_use'])
                                                <div><strong>Uso:</strong> {{ \Illuminate\Support\Str::limit($item['therapeutic_use'], 90) }}</div>
                                            @endif
                                            @if ($item['dosage_instructions'])
                                                <div><strong>Dosis:</strong> {{ \Illuminate\Support\Str::limit($item['dosage_instructions'], 90) }}</div>
                                            @endif
                                        </div>
                                    @endif
                                    @if ($item['requires_prescription'])
                                        <div style="margin-top: 0.25rem;">
                                            <x-filament::badge color="warning">Requiere receta</x-filament::badge>
                                        </div>
                                    @endif
                                </div>

                                {{-- Botones directos por presentación (Unidad, Blíster, Caja) --}}
                                <div style="display: flex; flex-direction: column; gap: 0.35rem; margin-top: 0.25rem;">
                                    @foreach ($item['presentations'] as $pres)
                                        @php
                                            $canAdd = $item['stock_base'] >= $pres['units_per_pack'];
                                        @endphp
                                        <button
                                            type="button"
                                            wire:click="addPresentationToCart({{ $pres['id'] }})"
                                            @disabled(! $canAdd)
                                            style="display: flex; justify-content: space-between; align-items: center; width: 100%; padding: 0.38rem 0.55rem; border-radius: 0.45rem; border: 1px solid rgba(56, 109, 195, 0.45); font-size: 0.78rem; font-weight: 600; cursor: {{ $canAdd ? 'pointer' : 'not-allowed' }}; opacity: {{ $canAdd ? '1' : '0.45' }}; background: rgba(56, 109, 195, 0.08); font-variant-numeric: tabular-nums;"
                                        >
                                            <span>+ {{ $pres['name'] }}</span>
                                            <span>Q{{ number_format($pres['price'], 2) }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <div style="grid-column: 1 / -1; text-align: center; padding: 2rem; opacity: 0.7;">
                                No se encontraron productos con esa búsqueda.
                            </div>
                        @endforelse
                    </div>
                </div>
            </x-filament::section>

            {{-- Panel Derecho: Carrito, Cliente (C/F) y Cobro (Efectivo rápido / Tarjeta / Mixto) --}}
            <x-filament::section>
                <x-slot name="heading">
                    Ticket de Venta en Curso
                </x-slot>

                <div style="display: flex; flex-direction: column; gap: 1rem;">
                    @if (empty($cart))
                        <div style="text-align: center; padding: 1.75rem; border: 1px dashed rgba(156, 163, 175, 0.5); border-radius: 0.5rem; opacity: 0.75;">
                            Escanea un código de barras o elige una presentación (Unidad / Blíster / Caja).
                        </div>
                    @else
                        <div style="overflow-x: auto;">
                            <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem;">
                                <thead>
                                    <tr style="border-bottom: 1px solid rgba(156, 163, 175, 0.35); text-align: left;">
                                        <th style="padding: 0.4rem 0;">Producto / Presentación</th>
                                        <th style="padding: 0.4rem; text-align: center;">Cant.</th>
                                        <th style="padding: 0.4rem; text-align: right;">Subt.</th>
                                        <th style="padding: 0.4rem;"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($cart as $lineKey => $line)
                                        <tr style="border-bottom: 1px solid rgba(156, 163, 175, 0.2);">
                                            <td style="padding: 0.5rem 0;">
                                                <div style="font-weight: 600;">{{ $line['name'] }}</div>
                                                <div style="font-size: 0.75rem; opacity: 0.8;">
                                                    {{ $line['presentation_name'] }} — Q{{ number_format($line['price'], 2) }}
                                                    ({{ $line['quantity'] * $line['units_per_pack'] }} u. base)
                                                </div>
                                                @if (! empty($line['batch_label']))
                                                    <div style="margin-top: 0.15rem; font-size: 0.7rem; color: #38BDF8; font-weight: 600;">
                                                        Lote: {{ $line['batch_label'] }}
                                                    </div>
                                                @endif
                                            </td>
                                            <td style="padding: 0.5rem; text-align: center;">
                                                <div style="display: inline-flex; align-items: center; gap: 0.25rem;">
                                                    <x-filament::button wire:click="decrementQty('{{ $lineKey }}')" size="xs" color="gray">-</x-filament::button>
                                                    <input
                                                        type="number"
                                                        min="1"
                                                        value="{{ $line['quantity'] }}"
                                                        wire:change="updateQty('{{ $lineKey }}', $event.target.value)"
                                                        style="width: 48px; text-align: center; border-radius: 0.35rem; border: 1px solid #CBD5E1; padding: 0.2rem; background: transparent;"
                                                    />
                                                    <x-filament::button wire:click="incrementQty('{{ $lineKey }}')" size="xs" color="gray">+</x-filament::button>
                                                </div>
                                            </td>
                                            <td style="padding: 0.5rem; text-align: right; font-weight: 600;">
                                                Q{{ number_format($line['price'] * $line['quantity'], 2) }}
                                            </td>
                                            <td style="padding: 0.5rem; text-align: right;">
                                                <x-filament::button wire:click="removeItem('{{ $lineKey }}')" size="xs" color="danger">
                                                    x
                                                </x-filament::button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    {{-- Cliente / FEL: oculto mientras la farmacia factura manualmente (FEL_ENABLED=false) --}}
                    @if ($this->isFelEnabled)
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem;">
                            <div>
                                <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">NIT o DPI/CUI (+ Enter)</label>
                                <div style="display: flex; gap: 0.35rem;">
                                    <input
                                        type="text"
                                        wire:model="customerNit"
                                        wire:keydown.enter.prevent="lookupCustomerNit"
                                        placeholder="CF o 12345678"
                                        style="flex: 1; min-width: 0; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                    />
                                    <x-filament::button wire:click="lookupCustomerNit" size="xs" color="gray">
                                        Buscar
                                    </x-filament::button>
                                </div>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Nombre Fiscal / Receptor</label>
                                <input
                                    type="text"
                                    wire:model="customerName"
                                    placeholder="Consumidor Final"
                                    style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                />
                            </div>
                        </div>

                        @if ($this->cartTotal >= (float) config('fel.cf_max_amount', 2500) && in_array(strtoupper(trim($customerNit)), ['', 'CF', 'C/F'], true))
                            <div style="padding: 0.5rem 0.75rem; border-radius: 0.5rem; border: 1px solid #ef4444; background: rgba(239, 68, 68, 0.12); color: #ef4444; font-size: 0.78rem; font-weight: 600;">
                                Aviso SAT: Ventas iguales o mayores a Q{{ number_format((float) config('fel.cf_max_amount', 2500), 2) }} requieren NIT o DPI/CUI (no se permite CF).
                            </div>
                        @endif
                    @endif

                    {{-- Descuentos autorizados por el administrador --}}
                    @if ($this->availableDiscounts->isNotEmpty())
                        <div style="padding: 0.65rem 0.75rem; border-radius: 0.6rem; border: 1px solid rgba(98, 88, 196, 0.35); background: rgba(98, 88, 196, 0.06); display: flex; flex-direction: column; gap: 0.45rem;">
                            <label style="display: block; font-size: 0.75rem; font-weight: 700;">Descuento / Oferta autorizada (opcional)</label>
                            <select
                                wire:model.live="selectedDiscountId"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.42rem 0.6rem; font-size: 0.82rem; background: transparent;"
                            >
                                <option value="" style="color: #111827;">Sin descuento</option>
                                @foreach ($this->availableDiscounts as $disc)
                                    <option
                                        value="{{ $disc['id'] }}"
                                        style="color: #111827;"
                                        @disabled(! $disc['eligible'])
                                    >
                                        {{ $disc['name'] }} ({{ $disc['value_label'] }})
                                        @if ($disc['eligible'])
                                            — -Q{{ number_format($disc['calculated_amount'], 2) }}
                                        @else
                                            — {{ $disc['reason'] }}
                                        @endif
                                    </option>
                                @endforeach
                            </select>

                            @php
                                $pickedDiscount = $selectedDiscountId
                                    ? $this->availableDiscounts->firstWhere('id', (int) $selectedDiscountId)
                                    : null;
                            @endphp
                            @if ($pickedDiscount)
                                <div style="font-size: 0.74rem; line-height: 1.35; opacity: 0.9;">
                                    <strong>Condición:</strong> {{ $pickedDiscount['description'] }}
                                    @if (! $pickedDiscount['eligible'])
                                        <div style="color: #EF4444; font-weight: 600; margin-top: 0.15rem;">
                                            {{ $pickedDiscount['reason'] }}
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Método de Pago y Botones Rápidos --}}
                    <div style="display: flex; flex-direction: column; gap: 0.65rem;">
                        <div>
                            <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Forma de Cobro</label>
                            <select
                                wire:model.live="paymentMode"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                            >
                                <option value="efectivo" style="color: #111827;">Efectivo</option>
                                <option value="tarjeta_pos" style="color: #111827;">Tarjeta (POS físico externo)</option>
                                <option value="transferencia" style="color: #111827;">Transferencia bancaria</option>
                                <option value="mixto" style="color: #111827;">Pago Mixto (Efectivo + Tarjeta/Transferencia)</option>
                            </select>
                        </div>

                        @if ($paymentMode === 'efectivo')
                            <div style="display: flex; gap: 0.35rem; flex-wrap: wrap;">
                                <x-filament::button wire:click="setQuickCash(5)" size="xs" color="gray">Q5</x-filament::button>
                                <x-filament::button wire:click="setQuickCash(10)" size="xs" color="gray">Q10</x-filament::button>
                                <x-filament::button wire:click="setQuickCash(20)" size="xs" color="gray">Q20</x-filament::button>
                                <x-filament::button wire:click="setQuickCash(50)" size="xs" color="gray">Q50</x-filament::button>
                                <x-filament::button wire:click="setQuickCash(100)" size="xs" color="gray">Q100</x-filament::button>
                                <x-filament::button wire:click="setQuickCash(200)" size="xs" color="gray">Q200</x-filament::button>
                                <x-filament::button wire:click="setExactCash" size="xs" color="info">Exacto</x-filament::button>
                            </div>
                            <div>
                                <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Efectivo Recibido (Q)</label>
                                <input
                                    type="number"
                                    step="0.01"
                                    wire:model.live.debounce.300ms="cashAmount"
                                    placeholder="{{ number_format($this->cartTotal, 2) }}"
                                    style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.9rem; background: transparent;"
                                />
                            </div>
                        @elseif ($paymentMode === 'tarjeta_pos' || $paymentMode === 'transferencia')
                            <div>
                                <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">
                                    {{ $paymentMode === 'tarjeta_pos' ? 'No. Autorización / Váucher (opcional)' : 'No. Boleta / Referencia (opcional)' }}
                                </label>
                                <input
                                    type="text"
                                    wire:model="referenceNumber"
                                    placeholder="Ej. AUTH-98412"
                                    style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                />
                            </div>
                        @elseif ($paymentMode === 'mixto')
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem;">
                                <div>
                                    <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Parte en Efectivo (Q)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        wire:model.live.debounce.300ms="cashAmount"
                                        placeholder="0.00"
                                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                    />
                                </div>
                                <div>
                                    <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Segundo Método</label>
                                    <select
                                        wire:model="secondaryMethod"
                                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                    >
                                        <option value="tarjeta_pos" style="color: #111827;">Tarjeta POS</option>
                                        <option value="transferencia" style="color: #111827;">Transferencia</option>
                                    </select>
                                </div>
                                <div>
                                    <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Monto 2do Método (Q)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        wire:model.live.debounce.300ms="cardAmount"
                                        placeholder="0.00"
                                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                    />
                                </div>
                                <div>
                                    <label style="display: block; font-size: 0.75rem; font-weight: 600; margin-bottom: 0.2rem;">Referencia / Váucher</label>
                                    <input
                                        type="text"
                                        wire:model="referenceNumber"
                                        placeholder="Opcional"
                                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                                    />
                                </div>
                            </div>
                        @endif
                    </div>

                    <input
                        type="text"
                        wire:model="notes"
                        placeholder="Notas u observaciones de la venta (opcional)"
                        style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                    />

                    {{-- Resumen Total y Vuelto --}}
                    <div style="border-top: 1px solid rgba(203, 213, 225, 0.6); padding-top: 0.75rem; display: flex; flex-direction: column; gap: 0.35rem; font-variant-numeric: tabular-nums;">
                        @if ($this->appliedDiscountAmount > 0)
                            <div style="display: flex; justify-content: space-between; font-size: 0.9rem; opacity: 0.85;">
                                <span>Subtotal:</span>
                                <span>Q{{ number_format($this->cartSubtotal, 2) }}</span>
                            </div>
                            <div style="display: flex; justify-content: space-between; font-size: 0.9rem; color: #6258C4; font-weight: 600;">
                                <span>Descuento ({{ $this->appliedDiscount['name'] ?? '' }}):</span>
                                <span>-Q{{ number_format($this->appliedDiscountAmount, 2) }}</span>
                            </div>
                        @endif
                        <div style="display: flex; justify-content: space-between; font-size: 1.25rem; font-weight: 700;">
                            <span>TOTAL A COBRAR:</span>
                            <span style="color: #386DC3;">Q{{ number_format($this->cartTotal, 2) }}</span>
                        </div>
                        @if ($paymentMode === 'efectivo' || $paymentMode === 'mixto')
                            <div style="display: flex; justify-content: space-between; font-size: 1.1rem; font-weight: 700; color: #10B981;">
                                <span>Vuelto / Cambio:</span>
                                <span>Q{{ number_format($this->changeGiven, 2) }}</span>
                            </div>
                        @endif
                    </div>

                    <div style="display: flex; gap: 0.5rem; justify-content: flex-end;">
                        <x-filament::button wire:click="clearCart" color="gray" :disabled="empty($cart)">
                            Vaciar
                        </x-filament::button>
                        <x-filament::button wire:click="checkout" color="primary" :disabled="empty($cart)">
                            Cobrar y Descontar FEFO
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </div>
    </div>

    {{-- Alertas sonoras Web Audio API para lector de código de barras (éxito vs error) --}}
    <script>
        if (! window.__azurPosBeepRegistered) {
            window.__azurPosBeepRegistered = true;
            window.addEventListener('pos-beep', (event) => {
                try {
                    const ctx = new (window.AudioContext || window.webkitAudioContext)();
                    const osc = ctx.createOscillator();
                    const gain = ctx.createGain();
                    osc.connect(gain);
                    gain.connect(ctx.destination);

                    if (event.detail?.type === 'error') {
                        osc.type = 'sawtooth';
                        osc.frequency.setValueAtTime(220, ctx.currentTime);
                        gain.gain.setValueAtTime(0.12, ctx.currentTime);
                        osc.start();
                        osc.stop(ctx.currentTime + 0.22);
                    } else {
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(880, ctx.currentTime);
                        gain.gain.setValueAtTime(0.08, ctx.currentTime);
                        osc.start();
                        osc.stop(ctx.currentTime + 0.09);
                    }
                } catch (e) {}

                const input = document.getElementById('pos-barcode-input');
                if (input) input.focus();
            });
        }
    </script>
</x-filament-panels::page>
