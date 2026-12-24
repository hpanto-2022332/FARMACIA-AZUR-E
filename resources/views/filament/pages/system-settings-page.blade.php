<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        {{-- Sección 1: Instrucciones y reglas de Caja y Tickets --}}
        <x-filament::section>
            <x-slot name="heading">
                1. Reglas y Avisos para Caja (POS) y Tickets
            </x-slot>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 0.9rem;">
                <div style="grid-column: 1 / -1;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">
                        Aviso fijo en Caja para las empleadas (opcional)
                    </label>
                    <textarea
                        wire:model="posCashierNotice"
                        rows="2"
                        placeholder="Ej. Recordatorio: antes de aplicar el descuento de Adulto Mayor solicita el DPI. Cierra tu caja al terminar el turno."
                        style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.55rem 0.75rem; font-size: 0.86rem; background: transparent;"
                    ></textarea>
                    <div style="font-size: 0.75rem; opacity: 0.75; margin-top: 0.2rem;">
                        Si escribes algo aquí, aparecerá como un recuadro destacado en la parte superior de Caja para todo el personal.
                    </div>
                </div>

                <div>
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">
                        Fondo inicial sugerido al abrir caja (Q)
                    </label>
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        wire:model="defaultOpeningCash"
                        style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.86rem; background: transparent;"
                    />
                </div>

                <div style="grid-column: span 2 / span 2;">
                    <label style="display: block; font-size: 0.82rem; font-weight: 700; margin-bottom: 0.3rem;">
                        Mensaje al pie del ticket impreso
                    </label>
                    <input
                        type="text"
                        wire:model="receiptFooterMessage"
                        style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.86rem; background: transparent;"
                    />
                </div>
            </div>
        </x-filament::section>

        {{-- Sección 2: Valores sugeridos al crear medicamentos y alertas --}}
        <x-filament::section>
            <x-slot name="heading">
                2. Valores Sugeridos de Empaque y Días de Alerta de Vencimiento
            </x-slot>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.9rem;">
                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Unidades por blíster (Tabletas/Cápsulas)
                    </label>
                    <input type="number" min="1" wire:model="defaultUnitsPerBlister" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Blísters por caja (Tabletas/Cápsulas)
                    </label>
                    <input type="number" min="1" wire:model="defaultBlistersPerBox" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Sobres por caja (Polvo / Sobres)
                    </label>
                    <input type="number" min="1" wire:model="defaultSobresPerBox" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Cantidad alerta mínima sugerida
                    </label>
                    <input type="number" min="0" wire:model="defaultAlertQuantity" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Unidad alerta sugerida
                    </label>
                    <select wire:model="defaultAlertUnit" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;">
                        <option value="unidad" style="color: #111827;">Unidades / Frascos / Sobres</option>
                        <option value="blister" style="color: #111827;">Blísters (solo tabletas/cápsulas)</option>
                        <option value="caja" style="color: #111827;">Cajas</option>
                    </select>
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Vencimiento crítico (rojo, ≤ días)
                    </label>
                    <input type="number" min="1" wire:model="expiryDaysCritical" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Vencimiento alerta (amarillo, ≤ días)
                    </label>
                    <input type="number" min="2" wire:model="expiryDaysWarning" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Vencimiento próximo (azul, ≤ días)
                    </label>
                    <input type="number" min="3" wire:model="expiryDaysNotice" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                </div>
            </div>
        </x-filament::section>

        {{-- Sección 3: Inteligencia comercial, compras y metas por sucursal --}}
        <x-filament::section>
            <x-slot name="heading">
                3. Inteligencia Comercial, Compras y Metas por Sucursal
            </x-slot>

            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.9rem;">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                            Días de cobertura (sugerencia de compra)
                        </label>
                        <input type="number" min="1" max="120" wire:model="reorderCoverageDays" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                        <div style="font-size: 0.73rem; opacity: 0.72; margin-top: 0.2rem;">Ej. 14 días = sugerir stock para cubrir 2 semanas según ventas.</div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                            Días sin venta (inventario estancado)
                        </label>
                        <input type="number" min="7" max="365" wire:model="stagnantStockDays" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.86rem; background: transparent;" />
                        <div style="font-size: 0.73rem; opacity: 0.72; margin-top: 0.2rem;">Productos con stock que no venden en este plazo saldrán en alerta.</div>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 0.9rem;">
                    @foreach ($this->activeBranches as $branch)
                        <div style="border: 1px solid rgba(56, 109, 195, 0.22); border-radius: 0.65rem; padding: 0.75rem 0.9rem;">
                            <div style="font-size: 0.84rem; font-weight: 700; margin-bottom: 0.55rem;">
                                {{ $branch->name }} ({{ $branch->code }})
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.6rem;">
                                <div>
                                    <label style="display: block; font-size: 0.76rem; font-weight: 600; margin-bottom: 0.2rem;">Meta semanal (Q)</label>
                                    <input type="number" step="0.01" min="0" wire:model="weeklyGoals.{{ $branch->id }}" style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.42rem 0.6rem; font-size: 0.84rem; background: transparent;" />
                                </div>
                                <div>
                                    <label style="display: block; font-size: 0.76rem; font-weight: 600; margin-bottom: 0.2rem;">Meta mensual (Q)</label>
                                    <input type="number" step="0.01" min="0" wire:model="monthlyGoals.{{ $branch->id }}" style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.42rem 0.6rem; font-size: 0.84rem; background: transparent;" />
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div style="display: flex; justify-content: flex-end;">
                    <x-filament::button wire:click="saveParameters" color="primary">
                        Guardar parámetros del sistema
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>

        {{-- Sección 4: Editor de guías e instrucciones de cada pantalla --}}
        <x-filament::section>
            <x-slot name="heading">
                4. Editar Guías e Instrucciones de cada Pantalla
            </x-slot>

            <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                <div style="font-size: 0.82rem; opacity: 0.85;">
                    Elige una pantalla del sistema para cambiar el texto que ven las empleadas y supervisoras cuando presionan el botón <strong>Ver guía</strong>.
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                    <select
                        wire:model.live="selectedScreen"
                        style="min-width: 290px; flex: 1; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.88rem; font-weight: 600; background: transparent;"
                    >
                        @foreach ($this->screenOptions as $routeKey => $label)
                            <option value="{{ $routeKey }}" style="color: #111827;">{{ $label }}</option>
                        @endforeach
                    </select>

                    @if ($this->hasCustomGuide)
                        <x-filament::badge color="success">Guía personalizada</x-filament::badge>
                    @else
                        <x-filament::badge color="gray">Texto original</x-filament::badge>
                    @endif
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Título de la guía</label>
                    <input type="text" wire:model="guideTitle" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.88rem; background: transparent;" />
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">Resumen corto (qué se hace en esta pantalla)</label>
                    <textarea wire:model="guideSummary" rows="2" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.86rem; background: transparent;"></textarea>
                </div>

                <div>
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.25rem;">
                        Pasos o instrucciones (escribe una instrucción por línea)
                    </label>
                    <textarea wire:model="guideTipsText" rows="5" style="width: 100%; border-radius: 0.55rem; border: 1px solid #CBD5E1; padding: 0.5rem 0.7rem; font-size: 0.86rem; background: transparent;"></textarea>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 0.65rem; justify-content: flex-end;">
                    @if ($this->hasCustomGuide)
                        <x-filament::button wire:click="resetGuide" color="gray" wire:confirm="¿Volver al texto original de esta pantalla?">
                            Restablecer texto original
                        </x-filament::button>
                    @endif
                    <x-filament::button wire:click="saveGuide" color="primary">
                        Guardar guía de esta pantalla
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
