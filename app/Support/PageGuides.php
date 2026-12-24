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
                    'Haz clic en el número de la columna "Medicamentos" o en "Ver medicamentos" para desplegar la lista completa de productos de esa casa farmacéutica con sus existencias por sucursal.',
                ],
            ],
            'filament.admin.resources.products.index' => [
                'title' => 'Catálogo de Medicamentos, Empaque, Precios y Existencias',
                'summary' => 'Registra medicamentos con su foto opcional, empaque (unidades por blíster y blísters por caja), alerta de stock bajo parametrizable, precios y existencias iniciales por sucursal.',
                'tips' => [
                    'En "Empaque y conversiones" indica cuántas pastillas trae 1 blíster y cuántos blísters trae 1 caja. Al crear o usar "Ingresar existencias" puedes combinar cajas, blísters y unidades sueltas.',
                    'En "Alerta de stock bajo" elige Cajas, Blísters o Unidades (ej. 6 Blísters = 1 caja y media). El tablero muestra qué productos llegaron a ese mínimo.',
                    'Usa el botón "Precios" en cada fila para actualizar precios rápidamente, y ten presente que solo el Super Admin puede eliminar productos sin ventas.',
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
                'title' => 'Registro Interno de Ventas por Sede (Exclusivo Super Admin)',
                'summary' => 'Consulta interna separada en pestañas para Sumpango y Ciudad de Guatemala, mostrando fecha, hora, empleado, productos vendidos, descuentos y tickets de 80 mm.',
                'tips' => [
                    'Usa las pestañas superiores para revisar por separado Sumpango y Ciudad de Guatemala, y filtra por empleado o rango de fechas.',
                    'Usa "Anular Venta" solo para revertir una operación: devuelve el stock al lote FEFO y registra la devolución en Kardex.',
                ],
            ],
            'filament.admin.resources.discounts.index' => [
                'title' => 'Descuentos Autorizados',
                'summary' => 'Crea promociones o descuentos por porcentaje o monto fijo con una instrucción clara que verán las empleadas en Caja.',
                'tips' => [
                    'Solo el Super Admin crea, edita o elimina descuentos; las empleadas únicamente pueden elegir los que el sistema valide como elegibles en Caja.',
                    'Puedes limitar cada descuento por compra mínima, sucursal, fechas de vigencia o productos específicos.',
                ],
            ],
            'filament.admin.pages.inventory-excel-import-page' => [
                'title' => 'Respaldos y Limpieza de Inventario',
                'summary' => 'Crea respaldos del inventario y, solo el Super Admin, limpia el inventario cargado anteriormente desde Google Sheets / Excel.',
                'tips' => [
                    'La carga desde Google Sheets / Excel está desactivada: el inventario se ingresa manualmente desde "Medicamentos y Productos" con el botón "Ingresar existencias".',
                    'Antes de limpiar, el sistema guarda un respaldo automático (tipo PRE_PURGE) que puedes restaurar desde la tabla de respaldos.',
                    'La limpieza conserva los productos y lotes que ya tienen ventas, devoluciones o traslados para no perder el historial contable.',
                ],
            ],
            'filament.admin.resources.cash-sessions.index' => [
                'title' => 'Turnos, Corte Z y Ventas por Turno',
                'summary' => 'Controla aperturas de turno por sede, ingresos/retiros menores, cierres con arqueo ciego, Corte Z y el detalle de ventas realizadas por cada empleado en su turno.',
                'tips' => [
                    'Haz clic en "Ver ventas del turno" para revisar cada venta registrada en ese turno con la hora exacta y los productos vendidos.',
                    'Al cerrar el turno se habilitan "Corte Z" (ticket térmico 80 mm) y "Excel" (detalle completo con logotipo).',
                ],
            ],
            'filament.admin.pages.monthly-accounting-page' => [
                'title' => 'Cierre Mensual Contable por Sede',
                'summary' => 'Muestra las ventas, descuentos, métodos de pago y cierres de caja separados para Sumpango y Ciudad de Guatemala, cada uno con su propio botón de cierre y Excel.',
                'tips' => [
                    'Cada sede tiene su propia tabla de ventas, su propio botón "Cerrar mes" y su propia descarga de Excel (.xlsx) con el logotipo oficial.',
                    'Al final encontrarás un bloque plegable de solo lectura con el resumen consolidado de ambas sedes.',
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
