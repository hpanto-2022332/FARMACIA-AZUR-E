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
                'summary' => 'Aquí ves el estado general del sistema en tiempo real según tu rol y sucursal asignada.',
                'tips' => [
                    'Los indicadores muestran medicamentos activos, lotes con stock bajo, lotes próximos a vencer (30, 60 y 90 días) y traslados en curso.',
                    'Si eres Super Admin ves los datos globales de Sumpango y Ciudad de Guatemala; si eres empleado de sucursal ves solo los de tu sucursal.',
                ],
            ],
            'filament.admin.resources.branches.index' => [
                'title' => 'Gestión de Sucursales y Establecimientos FEL',
                'summary' => 'Administra las sedes físicas de Farmacia AZUR-E (Sumpango y Ciudad de Guatemala) y su código de establecimiento SAT. Solo visible para el Super Admin.',
                'tips' => [
                    'Cada sucursal mantiene su propio inventario por lotes, turnos de caja y código de establecimiento FEL para facturación.',
                    'Si desactivas una sucursal, deja de aparecer disponible para ventas o traslados.',
                ],
            ],
            'filament.admin.resources.users.index' => [
                'title' => 'Usuarios Internos y Roles',
                'summary' => 'Registra y controla las cuentas de empleados (no existe registro público). Solo el Super Admin tiene acceso aquí.',
                'tips' => [
                    'Asigna una sucursal específica a cajeros, farmacéuticos, bodegueros y encargados, o déjala en "Global (Super Admin)".',
                    'Puedes activar el código 2FA por correo para cada empleado o desactivar una cuenta al instante con "Usuario activo".',
                ],
            ],
            'filament.admin.resources.categories.index' => [
                'title' => 'Categorías y Subcategorías',
                'summary' => 'Organiza el catálogo de medicamentos por grupos terapéuticos o líneas de producto.',
                'tips' => [
                    'Puedes crear subcategorías eligiendo una "Categoría padre" (ej. Analgésicos -> Pediátricos).',
                    'El slug se genera automáticamente para la futura tienda en línea.',
                ],
            ],
            'filament.admin.resources.laboratories.index' => [
                'title' => 'Laboratorios Fabricantes',
                'summary' => 'Catálogo de laboratorios y marcas farmacéuticas asociadas a los productos.',
                'tips' => [
                    'Mantén activos los laboratorios con los que trabaja la farmacia para filtrar medicamentos fácilmente.',
                ],
            ],
            'filament.admin.resources.products.index' => [
                'title' => 'Catálogo de Medicamentos y Presentaciones',
                'summary' => 'Define cada medicamento, su unidad mínima base (ej. Pastilla, Frasco) y sus presentaciones de venta (Unidad, Blíster, Caja).',
                'tips' => [
                    'Escanea el código de barras de cada presentación directamente en el campo "Código de barras" dentro del formulario.',
                    'El stock mostrado en la tabla se calcula automáticamente desde los lotes vigentes y se desglosa en cajas, blísters y unidades.',
                ],
            ],
            'filament.admin.resources.inventory-batches.index' => [
                'title' => 'Inventario por Lotes y Vencimientos (FEFO)',
                'summary' => 'Controla las existencias reales por lote, fecha de vencimiento y sucursal aplicando FEFO (Primero en vencer, primero en salir).',
                'tips' => [
                    'En "Registrar nuevo lote" puedes pistolear el código de barras para seleccionar el producto y su presentación automáticamente.',
                    'Si ingresas por presentación (ej. 5 x Caja x100), el sistema convierte a unidades base (500 pastillas) y registra la entrada en el Kardex.',
                    'Usa "Movimiento / Ajuste" para entradas manuales, mermas o bajas por vencimiento sin alterar el historial.',
                ],
            ],
            'filament.admin.resources.inventory-movements.index' => [
                'title' => 'Kardex de Auditoría (Inmutable)',
                'summary' => 'Historial completo e inalterable de cada entrada, salida, venta en mostrador, devolución y traslado entre sucursales.',
                'tips' => [
                    'Por seguridad y auditoría contable, ningún usuario (ni el Super Admin) puede editar ni borrar registros del Kardex.',
                    'Usa los filtros superiores para revisar movimientos por sucursal o por tipo (Venta POS, Devolución, Traslado, etc.).',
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
                'title' => 'Historial de Ventas, Facturas FEL y Anulaciones',
                'summary' => 'Consulta todos los tickets cobrados en Caja (POS), verifica su estado de certificación FEL ante la SAT, reimprime tickets de 80 mm y gestiona anulaciones.',
                'tips' => [
                    'Si una factura quedó en estado "Fallida" por corte de internet o SAT, usa el botón "Reintentar FEL" sin perder la venta.',
                    'Haz clic en "Ticket 80mm" para abrir el comprobante térmico con los datos DTE FEL listo para imprimir.',
                    'Solo el Super Admin o Encargado de Sucursal ven el botón "Anular Venta", el cual devuelve las unidades al lote, registra devolución en Kardex y anula el DTE en FEL.',
                ],
            ],
            'filament.admin.resources.cash-sessions.index' => [
                'title' => 'Turnos y Arqueos Ciegos de Caja',
                'summary' => 'Controla aperturas de turno, ingresos/retiros menores de efectivo y cierres con arqueo ciego.',
                'tips' => [
                    'Durante un turno abierto el cajero no ve el saldo esperado; al cerrar cuenta el efectivo físico e ingresa el monto contado.',
                    'El sistema calcula automáticamente la diferencia (sobrante o faltante) considerando fondo inicial, ventas en efectivo, vueltos y retiros.',
                ],
            ],
            'filament.admin.auth.profile' => [
                'title' => 'Mi Perfil y Seguridad (2FA)',
                'summary' => 'Actualiza tu nombre, correo, contraseña y activa o desactiva tu verificación en 2 pasos por correo electrónico.',
                'tips' => [
                    'Al activar la verificación por correo, cada vez que inicies sesión recibirás un código de 6 dígitos en tu buzón.',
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
