# Especificación Técnica: Sistema de Inventario, POS y Cierres — Farmacia AZUR-E S.A.

> **Propósito de este documento:** Guía maestra y documentación técnica real del sistema de **Farmacia AZUR-E S.A.**, reflejando exactamente los módulos activos en operación y los módulos reservados en código para futuras etapas de expansión.

## 1. Descripción General y Alcance Activo

Sistema web integral desarrollado en **Laravel 13 + FilamentPHP v5 + Livewire** para **Farmacia AZUR-E S.A.**, operando con **2 sucursales** en Guatemala:

1. **Sucursal Sumpango (`SUM-01`)**
2. **Sucursal Ciudad de Guatemala (`GUA-01`)**

### Módulos Activos Hoy
* **Panel Administrativo, Catálogo y Bodega (Activo):**
  * Control de **2 sucursales**, **6 empleadas** (3 en Sumpango, 3 en Ciudad de Guatemala) y **2 supervisoras** multi-sucursal.
  * Catálogo farmacéutico con **forma farmacéutica** (`tableta`, `capsula`, `polvo_sobre`, `jarabe`, `crema`, `inyectable`, `gotas`, `otro`), **uso terapéutico** (*¿Para qué sirve?*), **dosis recomendada**, **parámetros extra en JSON (`extra_attributes`)** y presentaciones fraccionadas automáticas:
    * **Tabletas / Cápsulas:** `Unidad`, `Medio Blíster`, `Blíster`, `Caja`.
    * **Polvo / Sobres:** `Sobre (Unidad)`, `Caja`.
  * **Importador Parametrizable de Google Sheets / Excel por Sucursal (`.xlsx` / `.csv`):**
    * Cada sucursal (**Sumpango** y **Ciudad de Guatemala**) posee su propio enlace de **Google Sheets** (`branches.google_sheet_url`) y su propio inventario aislado (`branch_products` + `inventory_batches`).
    * La columna de marca/fabricante se parametriza como **Casa Farmacéutica** (antes *Laboratorios*), y toda columna adicional del Excel/Sheet queda guardada en `extra_attributes` JSON por producto y por sucursal.
  * **Respaldos (Backups) y Restauración:** Antes de cada importación se genera un backup automático en `inventory_backups` (`storage/app/private/backups/*.json`), además de backups manuales descargables y restauración protegida para **Super Admin**.
  * Inventario por lotes con vencimientos **FEFO**, alertas de stock bajo / caducidad (30, 60 y 90 días) y **Kardex inmutable**.
* **Caja / Punto de Venta Interno (Activo — modo registro rápido):**
  * Registro ágil de ventas internas (descuento automático FEFO + Kardex + arqueo ciego de caja) **sin emitir factura FEL en línea todavía** (`FEL_ENABLED=false`, mientras la farmacia factura manualmente).
  * Buscador por código de barras USB, nombre, principio activo o **uso terapéutico**, mostrando uso y dosis directamente en mostrador.
  * **Privacidad contable:** El **Registro Interno de Ventas** (`/admin/orders`) y los **tickets internos** (`/admin/pos/orders/{id}/receipt`) son visibles **únicamente para el Super Admin**.
* **Cierres Contables y Exportación Excel con Logotipo (Activo):**
  * **Corte Z de Turno:** Ticket imprimible de 80 mm y archivo `.xlsx` con el logotipo de Farmacia AZUR-E S.A.
  * **Cierre Mensual Contable (solo Super Admin):** Snapshot inmutable en `monthly_closings` + libro Excel `.xlsx` de 3 pestañas (`Resumen Contable`, `Libro de Ventas FEL`, `Cortes de Caja`) con logotipo corporativo incrustado.
* **Identidad Visual Oficial (Brand Book AZUR-E S.A.):**
  * Favicon SVG en pestañas del navegador, logotipos `logo-light.svg`, `logo-dark.svg`, `logo-ticket.svg` (térmico 80 mm) y `logo-excel.png`, paleta oficial (`#386DC3`, `#349AC8`, `#03C5CC`, `#6258C4`), tipografías `Outfit` y `Plus Jakarta Sans`, y degradado corporativo en login, portal `/` y avatar.

### Módulos Reservados para Expansión Futura (Controlados por Feature Flags)
La arquitectura de base de datos, servicios y vistas ya deja preparada la lógica para activar sin reescribir el sistema cuando la empresa lo solicite:

| Variable `.env` | Estado Actual | Módulo Reservado para el Futuro |
|---|---|---|
| `INVENTORY_IMPORT_ENABLED` | `false` | **Importador Google Sheets / Excel** (apagado: el inventario se ingresa manualmente desde Productos y `Ingresar existencias`; la pantalla conserva respaldos y limpieza segura) |
| `TRANSFERS_ENABLED` | `false` | **Envíos y Traslados entre Sucursales** (oculto para empleadas, supervisoras y dashboard) |
| `ONLINE_STORE_ENABLED` | `false` | **Tienda en Línea Pública (Fase 3 / PWA)** y campo `sell_online` en presentaciones |
| `FEL_ENABLED` | `false` | **Facturación Electrónica FEL (SAT Guatemala)** en vivo (arquitectura `FelProviderInterface` lista) |
| `AUTH_EMAIL_RESET_ENABLED` | `false` | **Recuperación de contraseña por correo SMTP** (hoy restablece solo Super Admin) |
| `AUTH_EMAIL_2FA_ENABLED` | `false` | **Verificación en 2 pasos (2FA) por correo SMTP** |

## 2. Stack Tecnológico y Entorno

* **Backend:** PHP 8.3+ / Laravel 13
* **Base de Datos:** MySQL 8.0 (`farmacia_azur_e`)
* **Panel Administrativo:** FilamentPHP v5 (con modo **SPA** activo y `BCRYPT_ROUNDS=10`)
* **Roles y Permisos:** `spatie/laravel-permission`
* **Generación y lectura Excel (`.xlsx`):** `App\Support\XlsxWorkbookBuilder` y `App\Support\SpreadsheetReader` en PHP puro con `ZipArchive` (sin dependencia de `ext-gd`)
* **Despliegue / Producción:** GitHub (`develop` / `main`) + Railway (MySQL administrado)

## 3. Reglas de Negocio y Roles de Usuario

1. **Encapsulamiento y Gestión de Contraseñas:**
   * **NO** existe registro público. Solo el **Super Admin** crea cuentas, cambia correos de acceso o asigna sucursal/rol.
   * **Auto-servicio de perfil:** Cualquier usuario autenticado puede editar su **nombre visible** y cambiar su propia **contraseña** en `/admin/profile` (el correo de acceso queda bloqueado para no-admin).
   * **Olvido de contraseña:** Sin SMTP real aún (`AUTH_EMAIL_RESET_ENABLED=false`), en el login se indica solicitar al **Super Admin**, quien restablece la contraseña en **1 clic** desde `Usuarios y Roles` (`Cambiar contraseña`).

2. **Matriz de Roles y Accesos:**
   * **`super_admin` (Administrador General — `branch_id = null`):** Acceso total a ambas sucursales, Usuarios y Roles, Sucursales, **Registro Interno de Ventas**, **Tickets internos**, **Cierre Mensual Contable**, Bodega, Importador Excel y Caja.
   * **`supervisora` (2 cuentas — `branch_id = null`):** Acceso operativo a **ambas sucursales** (Sumpango y Ciudad de Guatemala) en **Caja (POS)**, **Turnos / Corte Z**, **Catálogo** (Productos, Categorías, Laboratorios), **Bodega** (Lotes FEFO, Kardex) e **Importador Excel**. **Sin beneficios de Super Admin:** no ve Registro Interno de Ventas, Tickets, Cierre Mensual, Usuarios, Sucursales ni módulos futuros (`Traslados` / `Envíos` / `FEL`).
   * **`empleada` (6 cuentas: 3 Sumpango, 3 Ciudad de Guatemala):** Acceso limitado a **su sucursal asignada** para operar **Caja (POS)**, **Turnos / Corte Z**, **Catálogo** y **Bodega** (Lotes FEFO y Kardex). No ve Registro Interno de Ventas, Tickets, Importador Excel masivo, Cierre Mensual, Usuarios ni Sucursales.

3. **Inventario en Unidades Mínimas, FEFO y Kardex:**
   * Todo stock en `inventory_batches` se guarda como **entero en unidad mínima base** (`Tableta`, `Cápsula`, `Sobre`, `Frasco`, etc.).
   * Descuento estricto **FEFO** (*First Expired, First Out*) dentro de `DB::transaction()` con `lockForUpdate()`, generando movimiento inmutable en `inventory_movements`.

4. **Facturación FEL Desacoplada (Preparada para Futuro):**
   * `App\Contracts\FelProviderInterface` + `FakeFelProvider` + `App\Services\FelService` y tabla `invoices` permanecen listos. Mientras `FEL_ENABLED=false`, las ventas no invocan certificador ni exigen NIT en Caja.

## 4. Esquema Principal de Base de Datos

* **`branches`**: `id`, `name`, `code`, `address`, `phone`, `fel_establishment_code`, `fiscal_address`, `municipality`, `department`, `google_sheet_url`, `last_sheet_synced_at`, `is_active`, `timestamps`.
* **`users`**: `id`, `branch_id` *(nullable)*, `name`, `email`, `password`, `is_active`, `has_email_authentication`, `timestamps` + roles `spatie/laravel-permission`.
* **`categories`** / **`laboratories`** *(Mostrado en interfaz como **Casas Farmacéuticas**)*.
* **`products`**: `id`, `category_id`, `laboratory_id`, `sku`, `barcode`, `name`, `slug`, `active_ingredient`, `base_unit_name`, `pharmaceutical_form`, `description`, `therapeutic_use`, `dosage_instructions`, `extra_attributes` *(JSON)*, `price`, `image_path`, `requires_prescription`, `min_stock_alert`, `is_active`, `timestamps`.
* **`branch_products`**: `id`, `branch_id`, `product_id`, `is_available`, `shelf_location`, `extra_attributes` *(JSON específico de esa sucursal)*, `timestamps`.
* **`product_presentations`**: `id`, `product_id`, `name`, `units_per_pack`, `barcode`, `price`, `is_default_pos`, `sell_online`, `is_active`, `timestamps`.
* **`inventory_batches`** / **`inventory_movements`** (Kardex inmutable) / **`inventory_backups`** *(respaldos JSON automáticos y manuales)*.
* **`stock_transfers`** / **`stock_transfer_items`** *(reservadas para `TRANSFERS_ENABLED=true`)*.
* **`cash_sessions`** / **`cash_movements`**.
* **`orders`** / **`order_items`** / **`order_payments`** / **`invoices`** *(registro interno + FEL futura)*.
* **`monthly_closings`**: `id`, `branch_id` *(nullable)*, `year`, `month`, `closed_by`, `closed_at`, conteos de órdenes y DTE, totales (`gross_sales`, `voided_sales`, `net_sales`, `taxable_base`, `iva_amount`, `cash_sales`, `card_sales`, `transfer_sales`, `cash_ingresos`, `cash_retiros`, `cash_difference_total`), `notes`, `timestamps`.
* **`customers`** / **`customer_addresses`** *(reservadas para FEL nominal y Fase 3 Tienda Online)*.

## 5. Directrices para Futuras Etapas

* **Encapsulamiento en Servicios:** Toda regla de negocio vive en `app/Services/` (`InventoryService`, `InventoryExcelImportService`, `OrderService`, `CashSessionService`, `AccountingClosingService`, `AccountingExcelExportService`, `FelService`).
* **Activación de Módulos Futuros:** Para habilitar envíos/traslados, tienda en línea, FEL SAT o correos SMTP en su momento, activar el flag correspondiente en `.env` y ejecutar `php artisan optimize:clear` seguido de `php artisan optimize`.
* **Volumen Persistente en Railway (Fotos + Backups):** Montar un único volumen en `/var/www/html/storage/app` para conservar tanto las fotos subidas de medicamentos (`storage/app/public/products`) como los respaldos JSON (`storage/app/private/backups`) entre despliegues.
* **Nuevas Funcionalidades Activas (Etapa 1):**
  * **Empaque y alertas parametrizables:** `products.units_per_blister`, `blisters_per_box`, `units_per_box`, `alert_quantity`, `alert_unit` y `product_presentations.pack_type`; cálculo agrupado por producto y sucursal en `App\Support\StockAlerts` y tabla `LowStockAlertsTable` en el Dashboard.
  * **Ingreso manual de existencias:** sección inicial en creación de medicamento + acción `Ingresar existencias` por fila (`InventoryService::registerStockByPacks()`), aceptando cajas + blísters sueltos + unidades sueltas.
  * **Aislamiento estricto por sucursal:** Caja (POS) muestra únicamente productos con existencias vigentes en la sucursal seleccionada (con toggle opcional para agotados de esa misma sede), y el catálogo se filtra por sucursal para roles operativos.
  * **Cortes mensuales e historial por sede/empleado:** pestañas separadas por sede en Ventas y Turnos, paneles independientes por sede en `MonthlyAccountingPage`, y modales de ventas por turno y por empleado (`UserResource`).
  * **Casas farmacéuticas desplegables:** modal `Ver medicamentos` y contador clicable en `LaboratoryResource`.
  * **Descuentos autorizados:** tabla `discounts` + `discount_product` + columnas en `orders`, gestionados exclusivamente por `super_admin` y validados en servidor (`DiscountService` + `OrderService`).
