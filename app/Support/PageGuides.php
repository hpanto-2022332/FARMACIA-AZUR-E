<?php

namespace App\Support;

class PageGuides
{
    /**
     * Devuelve la guía contextual (título, resumen y consejos) de la ruta administrativa actual.
     *
     * @return array{title: string, summary: string, tips: array<int, string>}|null
     */
    public static function forRoute(?string $routeName): ?array
    {
        if (! $routeName) {
            return null;
        }

        $guides = [
            'filament.admin.pages.dashboard' => [
                'title' => 'Panel Principal (Dashboard)',
                'summary' => 'Aquí ves el estado general del inventario y tu sesión activa según tu rol y sucursal asignada.',
                'tips' => [
                    'Los indicadores muestran medicamentos activos, lotes con stock bajo y lotes próximos a vencer (30, 60 y 90 días).',
                    'Si eres Super Admin o Supervisora ves datos de ambas sucursales; si eres empleada de sucursal ves únicamente los de tu sucursal.',
                ],
            ],
            'filament.admin.resources.branches.index' => [
                'title' => 'Gestión de Sucursales',
                'summary' => 'Administra las sedes físicas de Farmacia AZUR-E S.A. (Sumpango y Ciudad de Guatemala) y su configuración fiscal. Solo visible para el Super Admin.',
                'tips' => [
                    'Cada sucursal mantiene su propio inventario por lotes y turnos de caja.',
                    'Los datos de establecimiento SAT quedan guardados para cuando la empresa active facturación electrónica FEL.',
                ],
            ],
            'filament.admin.resources.users.index' => [
                'title' => 'Usuarios Internos, Roles y Contraseñas',
                'summary' => 'Registra y controla las cuentas de empleados (no existe registro público). Solo el Super Admin tiene acceso aquí.',
                'tips' => [
                    'Asigna una sucursal específica a cada empleada o déjala en "Ambas sucursales" para supervisoras y Super Admin.',
                    'Si un empleado olvida su contraseña, usa el botón "Cambiar contraseña" directamente en su fila sin necesidad de correo electrónico.',
                ],
            ],
            'filament.admin.resources.categories.index' => [
                'title' => 'Categorías y Subcategorías',
                'summary' => 'Organiza el catálogo de medicamentos por grupos terapéuticos o líneas de producto.',
                'tips' => [
                    'Puedes crear subcategorías eligiendo una "Categoría padre" (ej. Analgésicos -> Pediátricos).',
                ],
            ],
            'filament.admin.resources.laboratories.index' => [
                'title' => 'Casas Farmacéuticas',
                'summary' => 'Catálogo de casas farmacéuticas / laboratorios fabricantes asociados a los medicamentos.',
                'tips' => [
                    'Cada hoja de Google Sheets o Excel sincroniza automáticamente la columna de Casa Farmacéutica aquí.',
                ],
            ],
            'filament.admin.resources.products.index' => [
                'title' => 'Catálogo de Medicamentos y Presentaciones',
                'summary' => 'Define cada medicamento, su unidad mínima base (ej. Pastilla, Frasco), su ubicación en estantería por sucursal y sus presentaciones de venta (Unidad, Medio Blíster, Blíster, Caja, Sobre).',
                'tips' => [
                    'Usa el botón "Agregar presentación" dentro del formulario para definir cada forma de venta y escanear su código de barras.',
                    'En el campo "Ubicación / Estantería" puedes indicar o revisar el estante (ej. I1, A8, D1, L2) que también se sincroniza desde Excel/Google Sheets y se ve en Caja (POS).',
                    'Por seguridad, solo el Super Administrador puede eliminar productos del catálogo (si ya tienen ventas, se bloquea y se recomienda desactivarlo).',
                ],
            ],
            'filament.admin.resources.inventory-batches.index' => [
                'title' => 'Inventario por Lotes y Vencimientos (FEFO)',
                'summary' => 'Controla las existencias reales por lote, fecha de vencimiento, ubicación y sucursal aplicando FEFO (Primero en vencer, primero en salir).',
                'tips' => [
                    'En "Registrar nuevo lote" puedes pistolear el código de barras para seleccionar el producto y su presentación automáticamente.',
                    'Si ingresas por presentación (ej. 5 x Caja x100), el sistema convierte a unidades base (500 pastillas) y registra la entrada en el Kardex.',
                    'Usa "Movimiento / Ajuste" para entradas manuales, mermas o bajas por vencimiento. Solo el Super Administrador puede eliminar lotes sin ventas ni traslados.',
                ],
            ],
            'filament.admin.resources.inventory-movements.index' => [
                'title' => 'Kardex de Auditoría (Inmutable)',
                'summary' => 'Historial completo e inalterable de cada entrada, salida, venta en mostrador, ajuste e importación.',
                'tips' => [
                    'Por seguridad y auditoría contable, ningún usuario (ni el Super Admin) puede editar ni borrar registros del Kardex.',
                    'Usa los filtros superiores para revisar movimientos por sucursal o por tipo (Venta POS, Entrada, Ajuste, Devolución).',
                ],
            ],
            'filament.admin.resources.stock-transfers.index' => [
                'title' => 'Traslados entre Sucursales',
                'summary' => 'Envía mercadería de una sucursal a otra (por ejemplo de Sumpango a Ciudad de Guatemala) conservando lote, costo y vencimiento.',
                'tips' => [
                    '1) Solicita el traslado eligiendo sucursal origen, destino y lotes FEFO. 2) Origen presiona "Despachar (Salida)" (descuenta origen).',
                    '3) Cuando llega físicamente a destino, destino presiona "Recibir (Entrada)" para sumar el lote y cerrar el Kardex.',
                ],
            ],
            'filament.admin.resources.orders.index' => [
                'title' => 'Registro Interno de Ventas (Exclusivo Super Admin)',
                'summary' => 'Consulta interna de todas las ventas registradas en mostrador, tickets de control de 80 mm y anulaciones (oculto para empleadas y supervisoras).',
                'tips' => [
                    'Cuando activen FEL en el futuro (FEL_ENABLED=true), aquí aparecerán también las certificaciones y reintentos ante la SAT.',
                    'Haz clic en "Ticket 80mm" para ver o imprimir el comprobante interno.',
                    'Usa "Anular Venta" solo para revertir una operación: devuelve el stock al lote FEFO y registra la devolución en Kardex.',
                ],
            ],
            'filament.admin.pages.inventory-excel-import-page' => [
                'title' => 'Sincronizar Google Sheets / Excel por Sucursal y Respaldos',
                'summary' => 'Importa inventarios independientes para Sumpango y Ciudad de Guatemala desde Google Sheets o Excel (.xlsx/.csv) con respaldo automático.',
                'tips' => [
                    '1) Elige la sucursal (Sumpango o Ciudad de Guatemala), pega su URL de Google Sheets o sube su Excel. 2) Antes de aplicar cambios, el sistema guarda un Backup automático.',
                    'Las columnas "Casa Farmacéutica", "Descripción" (uso terapéutico) y "Ubicacion" (estantería/anaquel) se parametrizan automáticamente; cualquier columna extra queda guardada por sucursal en JSON.',
                    'Si ocurre un error o se borran datos, el Super Admin puede restaurar cualquier respaldo anterior desde la tabla inferior.',
                ],
            ],
            'filament.admin.resources.cash-sessions.index' => [
                'title' => 'Turnos, Corte Z y Arqueos Ciegos de Caja',
                'summary' => 'Controla aperturas de turno, ingresos/retiros menores de efectivo, cierres con arqueo ciego e impresión de Corte Z.',
                'tips' => [
                    'Durante un turno abierto el cajero no ve el saldo esperado; al cerrar cuenta el efectivo físico e ingresa el monto contado.',
                    'Al cerrar el turno se habilitan los botones "Corte Z" (ticket térmico 80 mm imprimible para firmar) y "Excel" (detalle completo con logotipo).',
                ],
            ],
            'filament.admin.pages.monthly-accounting-page' => [
                'title' => 'Cierre Mensual Contable y Libros Excel',
                'summary' => 'Consolida ventas brutas, anulaciones, IVA débito fiscal FEL (12%), métodos de pago y arqueos de caja del mes por sucursal o global.',
                'tips' => [
                    'Descarga en un clic el libro Excel (.xlsx) con el logotipo oficial de Farmacia AZUR-E S.A. en 3 pestañas: Resumen Contable, Libro de Ventas FEL y Cortes de Caja.',
                    'Antes de ejecutar "Cerrar Mes Contable", verifica que no queden turnos de caja abiertos en el período para congelar los saldos exactos.',
                ],
            ],
            'filament.admin.auth.profile' => [
                'title' => 'Mi Perfil y Cambio de Contraseña',
                'summary' => 'Actualiza tu nombre visible y cambia tu contraseña personal en cualquier momento.',
                'tips' => [
                    'Si eres empleada o supervisora, puedes cambiar tu nombre y contraseña aquí mismo (tu correo de acceso queda protegido y solo lo cambia el Super Administrador).',
                    'Si olvidaste tu contraseña y no puedes entrar, pide al Super Administrador que la restablezca desde Usuarios y Roles.',
                ],
            ],
        ];

        return $guides[$routeName] ?? null;
    }

    public static function forCurrentRoute(): ?array
    {
        return static::forRoute(request()->route()?->getName());
    }
}
