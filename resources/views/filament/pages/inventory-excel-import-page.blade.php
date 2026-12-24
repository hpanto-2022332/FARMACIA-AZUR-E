<x-filament-panels::page>
    <div style="display: flex; flex-direction: column; gap: 1.25rem;">
        @if (! $this->importEnabled)
            <x-filament::section>
                <div style="font-size: 0.88rem; line-height: 1.5;">
                    <strong>El inventario ahora se ingresa manualmente.</strong>
                    Agrega cada medicamento desde <em>Medicamentos y Productos</em> (con su stock inicial) o usa el botón
                    <em>Ingresar existencias</em> en la fila de cada producto. La carga desde Google Sheets / Excel está desactivada.
                    En esta pantalla puedes crear respaldos y, solo el Super Admin, limpiar el inventario cargado anteriormente.
                </div>
            </x-filament::section>
        @else
        {{-- Paso 1: Sucursal independiente y Google Sheets / Excel --}}
        <x-filament::section>
            <x-slot name="heading">
                1. Seleccionar Sucursal y Fuente (Google Sheets por Sucursal o Excel .xlsx/.csv)
            </x-slot>

            <div style="display: flex; flex-direction: column; gap: 1rem;">
                <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end; justify-content: space-between;">
                    <div style="min-width: 260px; flex: 1;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.35rem;">
                            Sucursal destino del inventario
                        </label>
                        @if ($this->hasGlobalBranchAccess)
                            <select
                                wire:model.live="defaultBranchId"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.88rem; font-weight: 600; background: transparent;"
                            >
                                @foreach ($this->branches as $branch)
                                    <option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>
                                @endforeach
                            </select>
                        @else
                            <div style="padding: 0.48rem 0.7rem; border-radius: 0.5rem; border: 1px solid #CBD5E1; font-size: 0.88rem; font-weight: 600;">
                                {{ auth()->user()?->branch?->name ?? 'Mi Sucursal' }}
                            </div>
                        @endif
                    </div>

                    @if ($this->selectedBranch?->last_sheet_synced_at)
                        <x-filament::badge color="success">
                            Última sincronización: {{ $this->selectedBranch->last_sheet_synced_at->format('d/m/Y H:i') }}
                        </x-filament::badge>
                    @else
                        <x-filament::badge color="gray">
                            Sucursal aún sin sincronizar
                        </x-filament::badge>
                    @endif

                    <a
                        href="{{ route('inventory.import.template') }}"
                        target="_blank"
                        style="display: inline-flex; align-items: center; gap: 0.45rem; background: #10B981; color: #FFFFFF; padding: 0.55rem 1rem; border-radius: 0.5rem; font-size: 0.85rem; font-weight: 600; text-decoration: none;"
                    >
                        Descargar Plantilla Excel (.xlsx)
                    </a>
                </div>

                {{-- Opción A: Google Sheets independiente de esta sucursal --}}
                <div style="padding: 0.85rem; border-radius: 0.65rem; border: 1px solid rgba(56, 109, 195, 0.35); background: rgba(56, 109, 195, 0.05); display: flex; flex-direction: column; gap: 0.6rem;">
                    <div style="font-size: 0.84rem; font-weight: 700; color: #386DC3;">
                        Opción A: Google Sheets exclusivo de {{ $this->selectedBranch?->name ?? 'esta sucursal' }}
                    </div>
                    <div style="font-size: 0.75rem; opacity: 0.82;">
                        Pega el enlace de Google Sheets de esta sucursal (compartido en modo <em>"Cualquier persona con el enlace puede ver"</em>). Cada sucursal conserva su propio enlace e inventario independiente.
                    </div>
                    <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                        <input
                            type="url"
                            wire:model="googleSheetUrl"
                            placeholder="https://docs.google.com/spreadsheets/d/..."
                            style="flex: 1; min-width: 260px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.85rem; background: transparent;"
                        />
                        <x-filament::button wire:click="saveGoogleSheetUrl" color="gray" size="sm">
                            Guardar enlace
                        </x-filament::button>
                        <x-filament::button wire:click="loadFromGoogleSheet" wire:loading.attr="disabled" color="primary" size="sm">
                            Cargar Google Sheet de {{ $this->selectedBranch?->code ?? 'Sucursal' }}
                        </x-filament::button>
                    </div>
                </div>

                {{-- Opción B: Archivo local Excel / CSV --}}
                <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: flex-end;">
                    <div style="min-width: 260px; flex: 1;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.35rem;">
                            Opción B: Subir archivo Excel (.xlsx) o CSV para {{ $this->selectedBranch?->name ?? 'esta sucursal' }}
                        </label>
                        <input
                            type="file"
                            wire:model="spreadsheetFile"
                            accept=".xlsx,.csv,.txt"
                            style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.6rem; font-size: 0.85rem; background: transparent;"
                        />
                        <div wire:loading wire:target="spreadsheetFile, loadFromGoogleSheet" style="font-size: 0.78rem; color: #386DC3; margin-top: 0.25rem; font-weight: 600;">
                            Leyendo hojas y columnas del inventario...
                        </div>
                    </div>

                    <div style="min-width: 240px;">
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.35rem;">
                            Modo de actualización de existencias
                        </label>
                        <select
                            wire:model="stockMode"
                            style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.48rem 0.7rem; font-size: 0.85rem; background: transparent;"
                        >
                            <option value="replace">Reemplazar stock exacto del Sheet/Excel</option>
                            <option value="add">Sumar cantidades al stock actual (+)</option>
                        </select>
                    </div>
                </div>

                <div style="display: flex; flex-wrap: wrap; gap: 1.25rem; font-size: 0.82rem;">
                    <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
                        <input type="checkbox" wire:model="createAutoBackup" />
                        <span>Crear <strong>Backup automático</strong> antes de importar (recomendado)</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 0.45rem; cursor: pointer;">
                        <input type="checkbox" wire:model="strictBranchScope" />
                        <span>Aislar importación únicamente en <strong>{{ $this->selectedBranch?->name ?? 'la sucursal seleccionada' }}</strong></span>
                    </label>
                </div>
            </div>
        </x-filament::section>

        {{-- Paso 2: Parametrización de columnas --}}
        @if (! empty($headers))
            <x-filament::section>
                <x-slot name="heading">
                    2. Parametrización de Columnas ({{ count($headers) }} columnas detectadas — {{ $totalRows }} filas en {{ $this->selectedBranch?->name }})
                </x-slot>

                <div style="font-size: 0.82rem; opacity: 0.85; margin-bottom: 0.85rem;">
                    Las columnas de <strong>Casa Farmacéutica</strong> se mapean automáticamente, y toda columna marcada como <strong>"Guardar como parámetro adicional (JSON)"</strong> se guarda por separado en esta sucursal y en la ficha del medicamento.
                </div>

                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.84rem;">
                        <thead>
                            <tr style="border-bottom: 1px solid #CBD5E1; text-align: left;">
                                <th style="padding: 0.5rem 0.4rem;">Columna en Hoja</th>
                                <th style="padding: 0.5rem 0.4rem;">Ejemplo Fila 1</th>
                                <th style="padding: 0.5rem 0.4rem;">Parámetro en Base de Datos</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($headers as $colIdx => $colName)
                                <tr style="border-bottom: 1px solid rgba(203, 213, 225, 0.45);">
                                    <td style="padding: 0.5rem 0.4rem; font-weight: 600;">{{ $colName }}</td>
                                    <td style="padding: 0.5rem 0.4rem; opacity: 0.8; max-width: 240px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                        {{ $previewRows[0][$colIdx] ?? '-' }}
                                    </td>
                                    <td style="padding: 0.5rem 0.4rem;">
                                        <select
                                            wire:model="columnMapping.{{ $colIdx }}"
                                            style="width: 100%; min-width: 280px; border-radius: 0.45rem; border: 1px solid #CBD5E1; padding: 0.38rem 0.55rem; font-size: 0.82rem; background: transparent;"
                                        >
                                            <option value="{{ \App\Services\InventoryExcelImportService::EXTRA_MAPPING_KEY }}">
                                                Guardar como parámetro adicional (JSON)
                                            </option>
                                            <option value="{{ \App\Services\InventoryExcelImportService::IGNORE_MAPPING_KEY }}">
                                                -- Ignorar esta columna --
                                            </option>
                                            @foreach ($this->standardFieldOptions as $fieldKey => $fieldLabel)
                                                <option value="{{ $fieldKey }}">{{ $fieldLabel }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div style="display: flex; justify-content: flex-end; margin-top: 1rem;">
                    <x-filament::button
                        wire:click="executeImport"
                        wire:loading.attr="disabled"
                        color="primary"
                        size="lg"
                    >
                        Importar {{ $totalRows }} Fila(s) a {{ $this->selectedBranch?->name ?? 'Sucursal' }}
                    </x-filament::button>
                </div>
            </x-filament::section>

            {{-- Vista previa --}}
            @if (! empty($previewRows))
                <x-filament::section>
                    <x-slot name="heading">
                        3. Vista Previa (Primeras {{ count($previewRows) }} filas)
                    </x-slot>

                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse; font-size: 0.78rem;">
                            <thead>
                                <tr style="border-bottom: 1px solid #CBD5E1; text-align: left;">
                                    @foreach ($headers as $colName)
                                        <th style="padding: 0.4rem; white-space: nowrap;">{{ $colName }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($previewRows as $pRow)
                                    <tr style="border-bottom: 1px solid rgba(203, 213, 225, 0.35);">
                                        @foreach ($headers as $cIdx => $colName)
                                            <td style="padding: 0.38rem 0.4rem; white-space: nowrap;">
                                                {{ \Illuminate\Support\Str::limit($pRow[$cIdx] ?? '', 35) }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endif
        @endif

        {{-- Resultado de importación --}}
        @if ($importResult)
            <x-filament::section>
                <x-slot name="heading">
                    Resultado de la Importación
                </x-slot>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 0.75rem;">
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1;">
                        <div style="font-size: 0.75rem; opacity: 0.75;">Productos Creados</div>
                        <div style="font-size: 1.4rem; font-weight: 700; color: #10B981;">{{ $importResult['created_products'] }}</div>
                    </div>
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1;">
                        <div style="font-size: 0.75rem; opacity: 0.75;">Productos Actualizados</div>
                        <div style="font-size: 1.4rem; font-weight: 700; color: #386DC3;">{{ $importResult['updated_products'] }}</div>
                    </div>
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1;">
                        <div style="font-size: 0.75rem; opacity: 0.75;">Presentaciones</div>
                        <div style="font-size: 1.4rem; font-weight: 700;">{{ $importResult['presentations_saved'] }}</div>
                    </div>
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1;">
                        <div style="font-size: 0.75rem; opacity: 0.75;">Lotes Actualizados</div>
                        <div style="font-size: 1.4rem; font-weight: 700;">{{ $importResult['batches_imported'] }}</div>
                    </div>
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #CBD5E1;">
                        <div style="font-size: 0.75rem; opacity: 0.75;">Params Extra (JSON)</div>
                        <div style="font-size: 1.4rem; font-weight: 700; color: #6258C4;">{{ $importResult['extra_columns_saved'] }}</div>
                    </div>
                </div>

                @if (! empty($importResult['errors']))
                    <div style="margin-top: 0.9rem; padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #EF4444; background: rgba(239, 68, 68, 0.08); font-size: 0.8rem;">
                        <strong>Observaciones / Filas con error ({{ count($importResult['errors']) }}):</strong>
                        <ul style="margin: 0.4rem 0 0 1.1rem;">
                            @foreach ($importResult['errors'] as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-filament::section>
        @endif
        @endif

        {{-- Sección 4: Respaldos (Backups) automáticos y manuales --}}
        <x-filament::section>
            <x-slot name="heading">
                4. Respaldos (Backups) de Inventario y Restauración
            </x-slot>

            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center; margin-bottom: 1rem;">
                <input
                    type="text"
                    wire:model="backupNotes"
                    placeholder="Nota opcional del respaldo (ej. Antes de inventario físico diciembre)"
                    style="flex: 1; min-width: 240px; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.7rem; font-size: 0.85rem; background: transparent;"
                />
                <x-filament::button wire:click="createManualBackup(false)" color="info" size="sm">
                    Respaldo de {{ $this->selectedBranch?->code ?? 'Sucursal' }}
                </x-filament::button>
                @if ($this->hasGlobalBranchAccess)
                    <x-filament::button wire:click="createManualBackup(true)" color="gray" size="sm">
                        Respaldo Global (Ambas)
                    </x-filament::button>
                @endif
            </div>

            @if ($this->backups->isEmpty())
                <div style="font-size: 0.85rem; opacity: 0.75;">
                    Aún no hay respaldos registrados. Se generará uno automáticamente antes de tu primera importación o al pulsar "Backup".
                </div>
            @else
                <div style="overflow-x: auto;">
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.82rem; font-variant-numeric: tabular-nums;">
                        <thead>
                            <tr style="border-bottom: 1px solid #CBD5E1; text-align: left;">
                                <th style="padding: 0.45rem;">#</th>
                                <th style="padding: 0.45rem;">Fecha</th>
                                <th style="padding: 0.45rem;">Alcance</th>
                                <th style="padding: 0.45rem;">Tipo</th>
                                <th style="padding: 0.45rem;">Descripción</th>
                                <th style="padding: 0.45rem; text-align: right;">Prod. / Lotes</th>
                                <th style="padding: 0.45rem; text-align: right;">Tamaño</th>
                                <th style="padding: 0.45rem; text-align: right;">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->backups as $bkp)
                                <tr style="border-bottom: 1px solid rgba(203, 213, 225, 0.4);">
                                    <td style="padding: 0.45rem;">#{{ $bkp->id }}</td>
                                    <td style="padding: 0.45rem; white-space: nowrap;">{{ $bkp->created_at?->format('d/m/Y H:i') }}</td>
                                    <td style="padding: 0.45rem;">{{ $bkp->branch?->name ?? 'Global (Ambas)' }}</td>
                                    <td style="padding: 0.45rem;">
                                        <x-filament::badge :color="$bkp->type === 'manual' ? 'info' : (in_array($bkp->type, ['pre_restore', 'pre_purge'], true) ? 'warning' : 'success')">
                                            {{ strtoupper($bkp->type) }}
                                        </x-filament::badge>
                                    </td>
                                    <td style="padding: 0.45rem;">
                                        <div>{{ $bkp->label }}</div>
                                        @if ($bkp->notes)
                                            <div style="font-size: 0.72rem; opacity: 0.75;">{{ $bkp->notes }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 0.45rem; text-align: right;">{{ $bkp->products_count }} / {{ $bkp->batches_count }}</td>
                                    <td style="padding: 0.45rem; text-align: right;">{{ number_format($bkp->size_bytes / 1024, 1) }} KB</td>
                                    <td style="padding: 0.45rem; text-align: right; white-space: nowrap;">
                                        <a
                                            href="{{ route('inventory.backups.download', $bkp) }}"
                                            target="_blank"
                                            style="color: #386DC3; font-weight: 600; text-decoration: none; margin-right: 0.65rem;"
                                        >
                                            Descargar (.json)
                                        </a>
                                        @if ($this->isSuperAdmin)
                                            <button
                                                type="button"
                                                wire:click="restoreBackup({{ $bkp->id }})"
                                                wire:confirm="¿Restaurar el respaldo #{{ $bkp->id }}? Se creará un respaldo de seguridad automático previo y las existencias volverán a este punto."
                                                style="background: none; border: none; color: #F59E0B; font-weight: 700; cursor: pointer; font-size: 0.82rem;"
                                            >
                                                Restaurar
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        @if ($this->isSuperAdmin)
            <x-filament::section>
                <x-slot name="heading">
                    5. Limpiar inventario cargado (solo Super Admin)
                </x-slot>

                <div style="display: flex; flex-direction: column; gap: 0.85rem;">
                    <div style="padding: 0.75rem; border-radius: 0.5rem; border: 1px solid #EF4444; background: rgba(239, 68, 68, 0.08); font-size: 0.82rem; line-height: 1.5;">
                        <strong>Atención:</strong> elimina los medicamentos, lotes y existencias que se cargaron desde Google Sheets / Excel.
                        Se conservan los productos y lotes que ya tienen ventas, devoluciones o traslados. Antes de borrar se guarda un
                        respaldo automático que puedes restaurar en la tabla de arriba.
                    </div>

                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end;">
                        <div style="min-width: 240px;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.3rem;">Sucursal a limpiar</label>
                            <select
                                wire:model.live="purgeBranch"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.7rem; font-size: 0.85rem; background: transparent;"
                            >
                                <option value="all" style="color: #111827;">Ambas sucursales</option>
                                @foreach ($this->branches as $branch)
                                    <option value="{{ $branch->id }}" style="color: #111827;">{{ $branch->name }} ({{ $branch->code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div style="min-width: 240px; flex: 1;">
                            <label style="display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.3rem;">Escribe ELIMINAR para confirmar</label>
                            <input
                                type="text"
                                wire:model="purgeConfirmation"
                                placeholder="ELIMINAR"
                                style="width: 100%; border-radius: 0.5rem; border: 1px solid #CBD5E1; padding: 0.45rem 0.7rem; font-size: 0.85rem; background: transparent;"
                            />
                        </div>
                        <x-filament::button
                            wire:click="purgeInventory"
                            wire:loading.attr="disabled"
                            wire:confirm="¿Seguro? Se limpiará el inventario de {{ $this->purgeTargetLabel }} (se guarda un respaldo antes)."
                            color="danger"
                        >
                            Limpiar inventario ({{ $this->purgeTargetLabel }})
                        </x-filament::button>
                    </div>

                    <label style="display: inline-flex; align-items: flex-start; gap: 0.5rem; font-size: 0.82rem; cursor: pointer;">
                        <input type="checkbox" wire:model.live="purgeIncludeSales" style="margin-top: 0.2rem;" />
                        <span>
                            <strong>Vaciar también ventas de prueba, turnos de caja y traslados</strong> de {{ $this->purgeTargetLabel }}
                            (reinicio completo desde cero; si lo dejas desmarcado, los lotes con ventas se ponen en 0 y se desactivan sus productos).
                        </span>
                    </label>

                    @if ($purgeResult)
                        <div style="font-size: 0.82rem; line-height: 1.6;">
                            <strong>Resultado:</strong>
                            Productos eliminados: {{ $purgeResult['products_deleted'] }} ·
                            Lotes eliminados: {{ $purgeResult['batches_deleted'] }} ·
                            Lotes con ventas puestos en 0: {{ $purgeResult['batches_zeroed'] ?? 0 }} ·
                            Productos con ventas desactivados: {{ $purgeResult['products_deactivated'] ?? 0 }} ·
                            Ventas de prueba eliminadas: {{ $purgeResult['orders_deleted'] ?? 0 }} ·
                            Casas eliminadas: {{ $purgeResult['laboratories_deleted'] }} ·
                            Categorías eliminadas: {{ $purgeResult['categories_deleted'] }} ·
                            Respaldo #{{ $purgeResult['backup_id'] }}
                        </div>
                    @endif
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
