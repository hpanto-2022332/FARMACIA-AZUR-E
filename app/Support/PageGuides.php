<?php

namespace App\Support;

use App\Services\SystemSettingsService;

class PageGuides
{
    /**
     * Etiquetas amigables en español de cada pantalla para el editor de guías.
     *
     * @return array<string, string>
     */
    public static function availableScreens(): array
    {
        return [
            'filament.admin.pages.dashboard' => 'Inicio (Panel Principal)',
            'filament.admin.pages.pos-cashier-page' => 'Caja / Punto de Venta (POS)',
            'filament.admin.resources.products.index' => 'Medicamentos y Productos',
            'filament.admin.resources.inventory-batches.index' => 'Lotes y Vencimientos (FEFO)',
            'filament.admin.resources.inventory-movements.index' => 'Historial de Movimientos (Kardex)',
            'filament.admin.resources.laboratories.index' => 'Casas Farmacéuticas',
            'filament.admin.resources.categories.index' => 'Categorías',
            'filament.admin.resources.discounts.index' => 'Descuentos Autorizados',
            'filament.admin.resources.cash-sessions.index' => 'Turnos y Arqueo de Caja',
            'filament.admin.resources.orders.index' => 'Registro Interno de Ventas',
            'filament.admin.pages.monthly-accounting-page' => 'Cierre Mensual por Sede',
            'filament.admin.pages.sales-analytics-page' => 'Analítica y Gráficas de Ventas',
            'filament.admin.pages.inventory-excel-import-page' => 'Respaldos y Limpieza de Inventario',
            'filament.admin.resources.branches.index' => 'Sucursales',
            'filament.admin.resources.users.index' => 'Usuarios y Roles',
            'filament.admin.pages.system-settings-page' => 'Parametrización y Guías',
            'filament.admin.auth.profile' => 'Mi Perfil y Contraseña',
        ];
    }

    /**
     * Guías originales (respaldo si el Super Admin no las ha editado).
     *
     * @return array<string, array{title: string, summary: string, tips: array<int, string>}>
     */
    public static function defaultGuides(): array
    {
        return [
            'filament.admin.pages.dashboard' => [
                'title' => 'Panel Principal',
                'summary' => 'Aquí ves el estado general del inventario, productos por agotarse y tu sesión activa según tu sucursal.',
                'tips' => [
                    'Los indicadores muestran medicamentos activos, existencias totales, productos por agotarse y próximos a vencer.',
                    'Si eres Super Admin o Supervisora puedes filtrar por Sumpango, Ciudad de Guatemala o ver ambas sedes.',
                ],
            ],
            'filament.admin.pages.pos-cashier-page' => [
                'title' => 'Caja / Punto de Venta',
                'summary' => 'Registra ventas rápidas únicamente de los productos con existencias en la sucursal seleccionada.',
                'tips' => [
                    '1) Abre tu turno con el fondo inicial. 2) Escanea el código de barras o busca por nombre, uso o ubicación.',
                    'Si hay ofertas activas (combos, sabores o lotes específicos), elígelas en "Ofertas y Combos Disponibles" para seleccionar sabor o lote.',
                    'Al cerrar tu turno, cuenta el efectivo físico e ingrésalo en el arqueo ciego.',
                ],
            ],
            'filament.admin.resources.branches.index' => [
                'title' => 'Gestión de Sucursales',
                'summary' => 'Administra las sedes físicas de Farmacia AZUR-E S.A. (Sumpango y Ciudad de Guatemala). Solo visible para el Super Admin.',
                'tips' => [
                    'Cada sucursal mantiene su propio inventario por lotes y sus propios turnos de caja.',
                ],
            ],
            'filament.admin.resources.users.index' => [
                'title' => 'Usuarios Internos y Roles',
                'summary' => 'Registra cuentas de empleados, configura su usuario corto o correo de acceso y restablece contraseñas olvidadas.',
                'tips' => [
                    'Cada persona puede iniciar sesión usando su "Usuario" corto (ej. empleada1) o su correo completo.',
                    'Asigna una sucursal específica a cada empleada o déjala en "Ambas sucursales" para supervisoras y Super Admin.',
                    'Si un empleado olvida su contraseña, usa "Cambiar contraseña" en su fila sin necesidad de correo.',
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
                    'Haz clic en el número de la columna "Medicamentos" o en "Ver medicamentos" para desplegar la lista completa de productos de esa casa farmacéutica con sus existencias por sucursal.',
                ],
            ],
            'filament.admin.resources.products.index' => [
                'title' => 'Catálogo de Medicamentos, Empaque, Precios y Existencias',
                'summary' => 'Paso 1: escribe el nombre. Paso 2: elige si es Tabletas, Cápsulas, Polvo/Sobres, Suero, Jarabe, etc. El formulario solo te mostrará las opciones que sí aplican a ese producto.',
                'tips' => [
                    'Para Tabletas o Cápsulas podrás indicar unidades por blíster y blísters por caja. Para Sueros, Jarabes o Cremas solo ingresa cuántos frascos/tubos hay.',
                    'Puedes crear o editar una Categoría o Casa Farmacéutica directamente desde el botón "+" / lápiz dentro del formulario sin salir de aquí.',
                    'Usa el botón "Ingresar existencias" en cada fila para sumar stock nuevo y "Editar existencias" si hubo un error de conteo (ej. ingresaste 7 y eran 6).',
                    'Usa "Precios" en cada fila para cambiar precios rápido. Solo el Super Admin puede eliminar productos sin ventas.',
                ],
            ],
            'filament.admin.resources.inventory-batches.index' => [
                'title' => 'Inventario por Lotes y Vencimientos',
                'summary' => 'Controla las existencias reales por lote, fecha de vencimiento y ubicación en cada sucursal.',
                'tips' => [
                    'El sistema descuenta automáticamente primero el lote que vence antes (FEFO).',
                    'Usa "Editar" para corregir directamente la existencia, fecha o lote (queda trazado en Kardex), o "Movimiento / Ajuste" para entradas, mermas o bajas por vencimiento.',
                ],
            ],
            'filament.admin.resources.inventory-movements.index' => [
                'title' => 'Historial de Movimientos (Kardex)',
                'summary' => 'Registro completo e inalterable de cada entrada, salida, venta en mostrador y ajuste.',
                'tips' => [
                    'Por seguridad y auditoría contable, ningún usuario puede editar ni borrar registros del historial.',
                ],
            ],
            'filament.admin.resources.orders.index' => [
                'title' => 'Registro Interno de Ventas por Sede (Exclusivo Super Admin)',
                'summary' => 'Consulta interna separada en pestañas para Sumpango y Ciudad de Guatemala, mostrando fecha, hora, empleado, productos vendidos y descuentos.',
                'tips' => [
                    'Usa "Resumen por empleado" arriba para comparar totales por cajero o "Historial empleado" en cada fila para ver todas sus ventas.',
                    'Usa las pestañas superiores para revisar por separado Sumpango y Ciudad de Guatemala, y filtra por empleado o fechas.',
                    'Usa "Anular Venta" solo para revertir una operación: devuelve el stock al lote y registra la devolución.',
                ],
            ],
            'filament.admin.resources.discounts.index' => [
                'title' => 'Descuentos y Ofertas',
                'summary' => 'Crea descuentos (%) o monto fijo, y ofertas por combo y precio fijo (ej. 3 blísters x Q10 o 2 sueros x Q25) eligiendo productos/sabores o lotes específicos.',
                'tips' => [
                    'Usa "Oferta / Combo por cantidad y precio fijo" para armar paquetes combinables en Caja (ej. sabores de suero o blísters participantes).',
                    'Usa "Lotes específicos del inventario" cuando la oferta aplique únicamente a ciertos lotes vigentes; en Caja se descontará exactamente del lote elegido.',
                    'Solo el Super Admin crea, edita o elimina descuentos y ofertas; las empleadas aplican los que cumplan las reglas.',
                ],
            ],
            'filament.admin.pages.inventory-excel-import-page' => [
                'title' => 'Respaldos y Limpieza de Inventario',
                'summary' => 'Crea respaldos del inventario y, solo el Super Admin, limpia el inventario cargado anteriormente desde Google Sheets / Excel.',
                'tips' => [
                    'La carga automática desde Google Sheets / Excel está desactivada: el inventario se ingresa manualmente desde "Medicamentos y Productos".',
                    'Antes de limpiar, el sistema guarda un respaldo automático que puedes restaurar desde la tabla de respaldos.',
                ],
            ],
            'filament.admin.resources.cash-sessions.index' => [
                'title' => 'Turnos, Corte Z y Ventas por Turno',
                'summary' => 'Controla aperturas de turno por sede, ingresos/retiros menores, cierres con arqueo ciego y el detalle de ventas de cada empleado.',
                'tips' => [
                    'Haz clic en "Ver ventas del turno" para revisar cada venta registrada en ese turno con su hora exacta y productos.',
                    'Al cerrar el turno se habilitan "Corte Z" (ticket 80 mm) y "Excel" con logotipo.',
                ],
            ],
            'filament.admin.pages.monthly-accounting-page' => [
                'title' => 'Cierre Mensual Contable por Sede',
                'summary' => 'Muestra las ventas, descuentos, métodos de pago y cierres de caja separados para Sumpango y Ciudad de Guatemala.',
                'tips' => [
                    'Cada sede tiene su propia tabla de ventas, su Top 5 del mes, su botón "Cerrar mes" y su descarga de Excel (.xlsx).',
                ],
            ],
            'filament.admin.pages.sales-analytics-page' => [
                'title' => 'Analítica Semanal y Mensual de Ventas',
                'summary' => 'Consulta gráficas interactivas de ventas, crecimiento contra el período anterior, ganancia estimada, productos más y menos vendidos y desempeño por empleada.',
                'tips' => [
                    'Alterna entre Semanal, Mensual y Últimos 30 días o usa "← Anterior / Siguiente →" para comparar períodos pasados.',
                    'Revisa "Lo que MENOS se vende / Sin rotación" para detectar capital inmovilizado en estantería y lanzar promociones o descuentos.',
                    'Usa "Descargar Excel Lo Vendido (.xlsx)" para obtener el reporte exacto del período filtrado.',
                ],
            ],
            'filament.admin.pages.system-settings-page' => [
                'title' => 'Parametrización del Sistema e Instrucciones',
                'summary' => 'Edita reglas generales, valores sugeridos de empaque/alertas, el aviso fijo de Caja y las guías que aparecen en cada pantalla.',
                'tips' => [
                    'Cualquier cambio en los parámetros o guías se refleja al instante para todas las empleadas y supervisoras.',
                    'Si editas una guía y quieres volver al texto original, pulsa "Restablecer texto original".',
                ],
            ],
            'filament.admin.auth.profile' => [
                'title' => 'Mi Perfil y Cambio de Contraseña',
                'summary' => 'Actualiza tu nombre visible y cambia tu contraseña personal en cualquier momento.',
                'tips' => [
                    'Si olvidaste tu contraseña y no puedes entrar, pide al Super Administrador que la restablezca desde Usuarios y Roles.',
                ],
            ],
        ];
    }

    /**
     * Devuelve la guía contextual de la ruta (prioriza textos personalizados por el Super Admin).
     *
     * @return array{title: string, summary: string, tips: array<int, string>}|null
     */
    public static function forRoute(?string $routeName): ?array
    {
        if (! $routeName) {
            return null;
        }

        $override = app(SystemSettingsService::class)->getGuideOverride($routeName);
        if ($override !== null) {
            return $override;
        }

        return static::defaultGuides()[$routeName] ?? null;
    }

    public static function forCurrentRoute(): ?array
    {
        return static::forRoute(request()->route()?->getName());
    }
}
