# Especificación Técnica: Sistema de Inventario, POS, FEL y Tienda en Línea — Farmacia AZUR-E

> **Propósito de este documento:** Servir como guía maestra y contexto técnico para el desarrollo paso a paso en **Antigravity IDE**. El proyecto se construirá por fases, priorizando código limpio, modular y seguro.

## 1. Descripción General del Proyecto

Sistema web integral desarrollado en **Laravel** para **Farmacia AZUR-E**, operando con **2 sucursales** en Guatemala:

1. **Sucursal Sumpango**
2. **Sucursal Ciudad de Guatemala**

El sistema se divide en tres áreas dentro de un mismo repositorio:

* **Panel Administrativo e Inventario (Fase 1 - Activo):** Gestión de usuarios, roles, catálogo de medicamentos con múltiples presentaciones (caja, blíster, unidad), control de inventario en unidades mínimas por sucursal, lotes, fechas de vencimiento, Kardex y traslados entre sucursales.
* **Vista de Ventas en Mostrador / POS y Facturación FEL (Fase 2 - Activo):** Punto de venta rápido para cajeros con lectura de código de barras USB, venta de productos individuales/fraccionados, cobros normales (efectivo, tarjeta en POS físico, transferencia y pago mixto), descuento automático FEFO, impresión de ticket térmico (80 mm), arqueo ciego de caja, control de anulaciones e integración desacoplada con **FEL (SAT)** mediante Certificador autorizado.
* **Tienda en Línea Pública (Fase 3 - Futura expansión / Pendiente de Brand Book):** Catálogo estilo supermercado *mobile-first* e instalable como PWA (búsqueda rápida, categorías, carrito de compras y pedidos con envío a domicilio o retiro en tienda según el stock real de cada sucursal y presentaciones habilitadas para venta web).

## 2. Stack Tecnológico y Entorno Local

El entorno de desarrollo local en Windows cuenta con **PHP, Composer, MySQL 8.0 (Workbench)** y Laravel conectado a la base de datos `farmacia_azur_e`.

* **Backend:** PHP 8.2+ / Laravel (última versión estable).
* **Base de Datos:** MySQL 8.0 (`farmacia_azur_e`).
* **Panel Administrativo:** **FilamentPHP** para CRUDs, tablas, filtros y reportes internos.
* **Roles y Permisos:** `spatie/laravel-permission` (integrable con Filament Shield).
* **Interactividad (POS y Tienda):** Livewire + Tailwind CSS + Blade (preparado para inyectar colores y tipografías del *Brand Book* cuando sea entregado).
* **Control de Versiones:** Git / GitHub (repositorio privado con ramas `main` y `develop`).
* **Despliegue / Producción:** Railway (con MySQL administrado) + Cloudflare R2 para archivos (fotos de productos, recetas y respaldos XML/PDF de FEL).

## 3. Reglas de Negocio y Seguridad (Obligatorias)

1. **Encapsulamiento de Usuarios Internos:**
   * **NO** existe registro público para el panel administrativo ni para el POS.
   * Únicamente el usuario con rol **Administrador (Super Admin)** puede crear, editar, asignar sucursal o desactivar cuentas de empleados.
   * Separación estricta de tablas: el personal interno vive en `users` y los compradores de la tienda en línea vivirán en `customers`.

2. **Control de Acceso por Sucursal:**
   * El **Super Admin** (`branch_id = null`) tiene visibilidad global de Sumpango y Ciudad de Guatemala.
   * Los roles operativos (Farmacéutico, Cajero, Bodeguero, Encargado de Sucursal) pertenecen a una sucursal específica y solo pueden vender o gestionar el inventario de su propia sucursal.

3. **Inventario en Unidades Mínimas y Venta Fraccionada (Caja / Blíster / Unidad):**
   * El stock **nunca** se guarda con decimales ni como una columna numérica simple en `products`.
   * Toda cantidad en `inventory_batches` se almacena siempre como **número entero en la unidad mínima vendible** (ej. pastillas, sobres, cápsulas o frascos si no se fracciona).
   * Cada producto tiene una o más filas en `product_presentations` indicando su factor de conversión (`units_per_pack`), su propio precio de venta, su código de barras y si está habilitada para la tienda en línea (`sell_online`).
   * **Entradas de bodega:** El usuario puede ingresar stock seleccionando una presentación (ej. *"5 Cajas"*); el sistema multiplica automáticamente `cantidad × units_per_pack` antes de sumar al lote.
   * **Visualización amigable:** En el panel administrativo, el stock total debe mostrarse desglosado según las presentaciones del producto (ej. `2 cajas, 3 blísters y 4 u. (234 total)`).

4. **Lotes, Vencimiento (FEFO) y Auditoría Total (Kardex):**
   * Se aplica el principio **FEFO** (*First Expired, First Out* / Primero en vencer, primero en salir) al descontar unidades de `inventory_batches`.
   * Toda entrada, salida, venta en mostrador, venta en línea, anulación, ajuste o traslado debe generar automáticamente un registro inmutable en `inventory_movements`.
   * Toda operación que modifique cantidades de inventario debe ejecutarse dentro de `DB::transaction()` utilizando bloqueos pesimistas (`lockForUpdate()`) para evitar inconsistencias o stock negativo.

5. **Reglas de Ventas en Mostrador (POS) y Hardware:**
   * **Lector de código de barras (USB HID):** Búsqueda instantánea por `barcode` (buscando primero en `product_presentations` y como respaldo en `products.sku`) al recibir `Enter`. Debe mantener *auto-focus* permanente en el input, agrupar escaneos repetidos (`+1`) y reproducir alertas de sonido (éxito vs. error/sin stock).
   * **Venta rápida y fraccionada:** Permite elegir al instante entre Unidad, Blíster o Caja desde el buscador o carrito, y vender a **Consumidor Final (C/F)** sin obligar a registrar cliente.
   * **Cobros normales (sin pasarela bancaria):**
     * **Efectivo:** Botones rápidos (`Q20`, `Q50`, `Q100`, `Q200`, `Exacto`) y cálculo visible de vuelto.
     * **Tarjeta (POS físico externo):** Registro del método con campo opcional para número de autorización/váucher.
     * **Transferencia:** Campo opcional para número de boleta/referencia.
     * **Pago mixto:** Permite dividir el total de una venta entre dos o más métodos (ej. parte en efectivo y parte con tarjeta) mediante la tabla `order_payments`.
   * **Impresión y gaveta:** Vista de ticket térmico de **80 mm** pensada para impresión directa con Chrome en modo `--kiosk --kiosk-printing` (la gaveta RJ11 se abre automáticamente por pulso de la impresora térmica).
   * **Control de caja (Arqueo ciego):** Apertura de turno con fondo inicial, registro de retiros/egresos menores de caja y cierre ciego donde el cajero ingresa el efectivo contado sin ver el saldo esperado; el sistema calcula automáticamente sobrantes o faltantes.
   * **Anulaciones:** Restringidas a **Administrador** o **Encargado de Sucursal**; devuelven automáticamente las `units_deducted` al lote original y registran movimiento `devolucion` en el Kardex.

6. **Reglas de Facturación Electrónica en Línea (FEL - SAT Guatemala):**
   * **Arquitectura desacoplada (Adapter/Provider):** La comunicación con el Certificador autorizado (Infile, Digifact, Megaprint, etc.) debe implementarse detrás de una interfaz `App\Contracts\FelProviderInterface` (`certifyOrder()`, `cancelInvoice()`, `emitCreditNote()`, `lookupNit()`) consumida por `App\Services\FelService`. Esto permite cambiar de certificador o usar un proveedor `FakeFelProvider` (Sandbox/pruebas locales) sin tocar el POS ni la tienda.
   * **Establecimientos por sucursal:** Cada sucursal en `branches` guarda su `fel_establishment_code` (número de establecimiento ante SAT) y dirección fiscal exacta para emitir DTEs separados para Sumpango y Ciudad de Guatemala.
   * **Régimen tributario configurable:** Soportar configuración en `.env` o tabla de ajustes para régimen **General (`FACT` con IVA 12%)** o **Pequeño Contribuyente (`FPEQ` sin desglose de IVA)**.
   * **Consulta de NIT/CUI:** En el POS, al ingresar un NIT o DPI/CUI y presionar `Enter`, consultar la API del certificador para autocompletar el nombre fiscal; por defecto usar `CF` / `Consumidor Final` (respetando el monto máximo legal vigente para `CF`).
   * **Resiliencia e Idempotencia (no trabar la caja):**
     1. Primero se guarda la venta y se descuenta el inventario en `OrderService` dentro de `DB::transaction()`.
     2. Luego se invoca `FelService` enviando un `idempotency_key` único por orden (ej. `AZURE-ORD-1045`) para evitar facturas duplicadas ante dobles clics o lentitud de red.
     3. Si la SAT o el internet fallan al momento de cobrar, la venta queda registrada con `fel_status = 'failed'` y el sistema permite **Reintentar certificar** manualmente o mediante un Job en cola.
   * **Anulaciones y Notas de Crédito:** Al anular una venta ya certificada, se debe invocar la anulación FEL con el `fel_uuid` original. Para devoluciones parciales se contempla la emisión de Nota de Crédito (`NCRE`).
   * **Ticket 80 mm con datos FEL:** Cuando una venta tenga factura certificada, el ticket térmico debe imprimir Serie, Número de DTE, Número de Autorización (`fel_uuid`), fecha/hora de certificación, NIT y nombre del receptor, y datos del Certificador.

## 4. Diseño de Base de Datos (Esquema Completo)

### Módulo A: Sucursales y Personal (Fase 1)

* **`branches`**: `id`, `name`, `code` (único), `address`, `phone`, `fel_establishment_code` *(string, nullable — código de establecimiento SAT)*, `fiscal_address` *(nullable)*, `municipality` *(nullable)*, `department` *(nullable)*, `is_active`, `timestamps`.
* **`users`**: `id`, `branch_id` *(nullable, FK -> branches)*, `name`, `email` (único), `password`, `is_active`, `has_email_authentication`, `timestamps`.
* *Tablas de Spatie Laravel-Permission*: `roles`, `permissions`, `model_has_roles`, etc.

### Módulo B: Catálogo de Productos y Presentaciones (Fase 1)

* **`categories`**: `id`, `parent_id` *(nullable, FK -> categories)*, `name`, `slug` (único), `image_path` *(nullable)*, `is_active`, `timestamps`.
* **`laboratories`**: `id`, `name` (único), `is_active`, `timestamps`.
* **`products`**: `id`, `category_id` *(FK)*, `laboratory_id` *(nullable, FK)*, `sku` (único), `name`, `slug` (único), `active_ingredient` *(principio activo, indexado)*, `base_unit_name` *(ej. `Pastilla`, `Sobre`, `Frasco`, `Unidad`)*, `description` *(text, nullable)*, `image_path` *(nullable)*, `requires_prescription` (`boolean`, default `false`), `min_stock_alert` (`integer`, default `10` en unidades base), `is_active`, `timestamps`.
* **`product_presentations`**: `id`, `product_id` *(FK -> products, cascade)*, `name` *(ej. `Unidad`, `Blíster x10`, `Caja x100`)*, `units_per_pack` (`integer`, default `1`, mínimo `1`), `barcode` *(nullable, único, indexado para POS)*, `price` (`decimal(10,2)`), `is_default_pos` (`boolean`, default `false`), `sell_online` (`boolean`, default `true`), `is_active` (`boolean`, default `true`), `timestamps`.

### Módulo C: Inventario Multi-Sucursal y Kardex (Fase 1)

* **`inventory_batches`**: `id`, `branch_id` *(FK)*, `product_id` *(FK)*, `batch_number`, `expiration_date` (`date`), `quantity` (`integer`, siempre en unidades base), `cost_price` (`decimal(10,4)` costo unitario base), `timestamps`.
* **`inventory_movements`**: `id`, `branch_id` *(FK)*, `inventory_batch_id` *(FK)*, `user_id` *(FK)*, `type` (`enum`: `entrada`, `salida`, `venta`, `venta_pos`, `venta_online`, `devolucion`, `traslado_salida`, `traslado_entrada`, `ajuste`, `vencido`), `quantity` (`integer`, en unidades base), `notes` *(nullable)*, `reference_type` *(nullable)*, `reference_id` *(nullable)*, `timestamps`.
* **`stock_transfers`**: `id`, `from_branch_id` *(FK)*, `to_branch_id` *(FK)*, `requested_by` *(FK -> users)*, `approved_by` *(nullable, FK -> users)*, `status` (`enum`: `pendiente`, `en_transito`, `recibido`, `cancelado`), `notes` *(nullable)*, `timestamps`.
* **`stock_transfer_items`**: `id`, `stock_transfer_id` *(FK)*, `product_id` *(FK)*, `inventory_batch_id` *(FK)*, `quantity` (`integer`, en unidades base), `timestamps`.

### Módulo D: Ventas en Mostrador (POS), Caja, Facturación FEL, Clientes y Pedidos Online (Fases 2 y 3)

* **`customers`**: `id`, `name`, `email` *(nullable, único)*, `phone` *(nullable)*, `nit` *(nullable, default `'CF'`)*, `password` *(nullable)*, `timestamps`.
* **`customer_addresses`**: `id`, `customer_id` *(FK)*, `branch_id` *(FK)*, `label`, `address_line`, `zone_or_municipality`, `reference` *(nullable)*, `timestamps`.
* **`cash_sessions`**: `id`, `branch_id` *(FK)*, `user_id` *(FK -> cajero)*, `opened_at` (`timestamp`), `closed_at` (`timestamp, nullable`), `opening_amount` (`decimal(10,2)`), `expected_cash` (`decimal(10,2), nullable`), `counted_cash` (`decimal(10,2), nullable`), `difference` (`decimal(10,2), nullable`), `status` (`enum`: `abierta`, `cerrada`), `notes` *(nullable)*, `timestamps`.
* **`cash_movements`** *(ingresos/retiros menores durante el turno)*: `id`, `cash_session_id` *(FK)*, `user_id` *(FK)*, `type` (`enum`: `ingreso`, `retiro`), `amount` (`decimal(10,2)`), `reason`, `timestamps`.
* **`orders`**: `id`, `order_number` (único), `channel` (`enum`: `pos`, `online`), `branch_id` *(FK)*, `customer_id` *(nullable, FK -> null para C/F)*, `cashier_id` *(nullable, FK -> users)*, `cash_session_id` *(nullable, FK -> cash_sessions)*, `delivery_type` (`enum`: `in_store`, `delivery`, `pickup`), `customer_address_id` *(nullable, FK)*, `order_status` (`enum`: `pendiente`, `confirmado`, `preparando`, `en_camino`, `entregado`, `completado`, `anulado`, `cancelado`), `subtotal` (`decimal(10,2)`), `delivery_fee` (`decimal(10,2)`, default `0`), `total` (`decimal(10,2)`), `change_given` (`decimal(10,2)`, default `0`), `prescription_image_path` *(nullable)*, `notes` *(nullable)*, `timestamps`.
* **`order_payments`** *(soporta pagos simples y pagos mixtos)*: `id`, `order_id` *(FK)*, `payment_method` (`enum`: `efectivo`, `tarjeta_pos`, `transferencia`, `pos_contra_entrega`), `amount` (`decimal(10,2)`), `reference_number` *(nullable: número de váucher o boleta)*, `timestamps`.
* **`order_items`**: `id`, `order_id` *(FK)*, `product_id` *(FK)*, `product_presentation_id` *(FK -> product_presentations)*, `inventory_batch_id` *(nullable al crear pedido online, obligatorio al cobrar en POS o despachar)*, `quantity` (`integer`, cantidad de la presentación vendida, ej. `2` blísters), `units_deducted` (`integer`, total de unidades base descontadas del lote, ej. `20` pastillas), `unit_price` (`decimal(10,2)`), `subtotal` (`decimal(10,2)`), `timestamps`.
* **`invoices`** *(Facturación Electrónica FEL - SAT)*: `id`, `order_id` *(FK -> orders)*, `branch_id` *(FK -> branches)*, `dte_type` (`enum`: `FACT`, `FPEQ`, `NCRE`, default `'FACT'`), `idempotency_key` (único, ej. `AZURE-ORD-1045`), `receiver_nit` (`string`, default `'CF'`), `receiver_name` (`string`, default `'Consumidor Final'`), `receiver_address` (`string`, default `'Ciudad'`), `subtotal` (`decimal(10,2)`), `iva_amount` (`decimal(10,2)`, default `0`), `total` (`decimal(10,2)`), `fel_uuid` *(nullable, único — Número de Autorización SAT)*, `fel_serie` *(nullable)*, `fel_numero` *(nullable)*, `fel_certified_at` (`timestamp, nullable`), `fel_status` (`enum`: `pending`, `certified`, `failed`, `cancelled`, default `'pending'`), `fel_error_message` (`text, nullable`), `fel_xml_path` *(nullable — ruta en Cloudflare R2)*, `fel_pdf_url` *(nullable)*, `cancelled_at` (`timestamp, nullable`), `cancellation_reason` *(nullable)*, `timestamps`.

## 5. Plan de Desarrollo por Fases

### Fase 0: Configuración Base (Completada)

* [x] Crear proyecto Laravel y conectar `.env` con MySQL 8.0 (`farmacia_azur_e`).
* [x] Verificar instalación y configuración de **FilamentPHP** y **Spatie Laravel-Permission**.
* [x] Actualizar migraciones y modelos de la **Fase 1** para incluir `product_presentations`, stock en unidades base y campos fiscales en `branches`.
* [x] Crear Seeders realistas: 2 sucursales (Sumpango y Ciudad de Guatemala), 1 Super Admin, roles base y 15 medicamentos con presentaciones múltiples.

### Fase 1: Panel Administrativo e Inventario Multi-Sucursal (Completada)

* [x] Deshabilitar registro público y restringir la creación de usuarios solo al Super Admin.
* [x] CRUD de Sucursales (incluyendo datos fiscales FEL), Categorías, Laboratorios y Productos con *Repeater* en Filament para administrar `product_presentations` dentro del mismo formulario del producto.
* [x] Ingreso de mercadería por lotes permitiendo elegir la presentación comprada (conversión automática a unidades base).
* [x] Gestión de Inventario por Lotes con stock formateado (cajas/blísters/unidades) y alertas visuales de **stock bajo** y **próximos a vencer** (30, 60 y 90 días).
* [x] Registro automático de Kardex (`inventory_movements`) mediante `App\Services\InventoryService`.
* [x] Módulo de traslados de inventario entre Sumpango y Ciudad de Guatemala.

### Fase 2: Vista de Ventas en Mostrador / POS y Preparación FEL (Completada)

* [x] Gestión de apertura de turno, retiros menores (`cash_movements`) y cierre con **arqueo ciego** (`cash_sessions`).
* [x] Interfaz de caja rápida en Livewire optimizada para teclado y escáner USB HID (*auto-focus* permanente, agrupación de escaneos repetidos, sonidos de confirmación/error).
* [x] Buscador híbrido: por código de barras de presentación, SKU, nombre o principio activo, con selector rápido de presentación (Unidad / Blíster / Caja) y validación de stock disponible en la sucursal del cajero.
* [x] Campo de NIT/CUI en caja (por defecto `CF`) con consulta automática mediante `FelService::lookupNit()`.
* [x] Modal de cobro con soporte para **Efectivo** (botones Q20, Q50, Q100, Q200, Exacto y vuelto grande), **Tarjeta POS físico**, **Transferencia** y **Pago Mixto** (`order_payments`).
* [x] Descuento automático FEFO en unidades base (`units_deducted`) y registro de `venta_pos` en `inventory_movements` dentro de `DB::transaction()`.
* [x] Crear tabla `invoices`, interfaz `FelProviderInterface`, `FakeFelProvider` (para pruebas sin bloquear el avance) y `FelService` con soporte para certificación, reintento ante fallos y anulación FEL.
* [x] Vista de comprobante/ticket térmico (**80 mm**) lista para `window.print()` con Chrome `--kiosk-printing`, mostrando datos FEL cuando `fel_status = 'certified'`.
* [x] Acción de **Anular venta** (solo Admin/Encargado) que devuelve las `units_deducted` al lote original, registra `devolucion` en el Kardex y anula el DTE en FEL si estaba certificado.
* [ ] *(Cuando se contrate el Certificador)*: Implementar el provider real (ej. `InfileFelProvider` o `DigifactFelProvider`) usando credenciales Sandbox antes de pasar a producción.

### Fase 3: Tienda en Línea *(En espera de Brand Book y requerimientos finales / Futura expansión)*

* [ ] Aplicar colores, tipografías y logotipo oficial de **AZUR-E** en `tailwind.config.js` con enfoque *mobile-first* y configuración PWA (`manifest.json` + `sw.js`).
* [ ] Catálogo público con selector de sucursal, mostrando únicamente presentaciones con `sell_online = true` y stock real disponible.
* [ ] Flujo de pedidos (envío a domicilio o retiro en sucursal) y panel de despacho por sucursal con emisión de factura FEL.

## 6. Directrices para el Agente de Desarrollo (Antigravity IDE)

* **Alcance actual:** Asegurar que la **Fase 1** incorpore `product_presentations`, stock en unidades base y campos fiscales en `branches` antes de iniciar la **Fase 2 (POS)**. No diseñar todavía la tienda pública (Fase 3) hasta recibir el *Brand Book* y acordar la siguiente etapa de expansión.
* **Encapsulamiento de lógica (preparado para futura App Móvil):** Toda modificación de inventario, conversión de presentaciones, descuento FEFO, cobro y facturación FEL debe vivir en clases de servicio (`App\Services\InventoryService`, `App\Services\OrderService`, `App\Services\CashSessionService`, `App\Services\FelService`), nunca dispersa en controladores o componentes Livewire.
* **Claridad y aprendizaje:** Agregar comentarios breves en español explicando la lógica clave (especialmente conversiones de unidades, transacciones FEFO, cálculos de arqueo e integración FEL).
* **Paso a paso:** Trabajar en tareas pequeñas tocando pocos archivos a la vez para probar en el navegador local, revisar en MySQL Workbench y hacer `git commit` antes de avanzar.
