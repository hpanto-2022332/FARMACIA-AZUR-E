# Especificación Técnica: Sistema de Inventario Multi-Sucursal y Tienda en Línea (Farmacia)

> **Propósito de este documento:** Servir como guía maestra y contexto técnico para el desarrollo paso a paso en **Antigravity IDE**. El proyecto se construirá por fases, priorizando código limpio, modular y seguro.

---

## 1. Descripción General del Proyecto
Sistema web integral desarrollado en **Laravel** para una farmacia con **2 sucursales** en Guatemala:
1. **Sucursal Sumpango**
2. **Sucursal Ciudad de Guatemala**

El sistema se divide en dos grandes áreas dentro de un mismo repositorio:
* **Panel Administrativo Interno (Fase 1 - Prioridad actual):** Gestión de usuarios, roles, catálogo de medicamentos, control de inventario por sucursal, lotes, fechas de vencimiento, Kardex y traslados entre sucursales.
* **Tienda en Línea Pública (Fase 2 - Pendiente de Brand Book):** Catálogo estilo supermercado (búsqueda rápida, categorías, carrito de compras y pedidos con envío a domicilio o retiro en tienda según el stock real de cada sucursal).

---

## 2. Stack Tecnológico y Entorno Local
El entorno de desarrollo ya cuenta con **PHP, XAMPP (Apache + MySQL) y Composer** instalados localmente.

* **Backend:** PHP 8.2+ / Laravel (última versión estable).
* **Base de Datos:** MySQL (gestionada localmente mediante XAMPP, compatible con migraciones estándar de Laravel).
* **Panel Administrativo:** **FilamentPHP** (v3) para acelerar CRUDs, tablas, filtros y reportes internos.
* **Roles y Permisos:** `spatie/laravel-permission` (integrable con Filament Shield).
* **Frontend (Fase 2):** Tailwind CSS + Blade / Livewire (preparado para inyectar colores y tipografías del *Brand Book* cuando sea entregado).
* **Control de Versiones:** Git.

---

## 3. Reglas de Negocio y Seguridad (Obligatorias)

1. **Encapsulamiento de Usuarios Internos:**
   * **NO** existe registro público para el panel administrativo.
   * Únicamente el usuario con rol **Administrador (Super Admin)** puede crear, editar, asignar sucursal o desactivar cuentas de empleados.
   * Separación estricta de tablas: el personal interno vive en `users` y los compradores de la tienda en línea vivirán en `customers`.
2. **Control de Acceso por Sucursal:**
   * El **Super Admin** (`branch_id = null`) tiene visibilidad global de Sumpango y Ciudad de Guatemala.
   * Los roles operativos (Farmacéutico, Bodeguero, Encargado de Sucursal) pertenecen a una sucursal específica y solo pueden gestionar el inventario de su propia sucursal.
3. **Inventario por Lotes y Vencimiento (FEFO):**
   * El stock **nunca** es una columna numérica simple en `products`.
   * Se controla mediante `inventory_batches` (lote + fecha de vencimiento + sucursal) para aplicar el principio **FEFO** (*First Expired, First Out* / Primero en vencer, primero en salir).
4. **Auditoría Total (Kardex):**
   * Toda entrada, salida, ajuste o traslado debe generar automáticamente un registro inmutable en `inventory_movements`.
5. **Integridad de Stock:**
   * Toda operación que modifique cantidades de inventario debe ejecutarse dentro de `DB::transaction()` utilizando bloqueos pesimistas (`lockForUpdate()`) para evitar inconsistencias o stock negativo.

---

## 4. Diseño de Base de Datos (Esquema Inicial)

### Módulo A: Sucursales y Personal (Fase 1)
* **`branches`**: `id`, `name`, `code` (único), `address`, `phone`, `is_active`, `timestamps`.
* **`users`**: `id`, `branch_id` *(nullable, FK -> branches)*, `name`, `email` (único), `password`, `is_active`, `timestamps`.
* *Tablas de Spatie Laravel-Permission*: `roles`, `permissions`, `model_has_roles`, etc.

### Módulo B: Catálogo de Productos (Fase 1)
* **`categories`**: `id`, `parent_id` *(nullable, FK -> categories)*, `name`, `slug` (único), `image_path` *(nullable)*, `is_active`, `timestamps`.
* **`laboratories`**: `id`, `name` (único), `is_active`, `timestamps`.
* **`products`**: `id`, `category_id` *(FK)*, `laboratory_id` *(nullable, FK)*, `sku` (único), `barcode` *(nullable, único)*, `name`, `slug` (único), `active_ingredient` *(principio activo)*, `description` *(text, nullable)*, `price` (`decimal(10,2)`), `image_path` *(nullable)*, `requires_prescription` (`boolean`, default `false`), `min_stock_alert` (`integer`, default `5`), `is_active`, `timestamps`.

### Módulo C: Inventario Multi-Sucursal y Kardex (Fase 1)
* **`inventory_batches`**: `id`, `branch_id` *(FK)*, `product_id` *(FK)*, `batch_number`, `expiration_date` (`date`), `quantity` (`integer`), `cost_price` (`decimal(10,2)`), `timestamps`.
* **`inventory_movements`**: `id`, `branch_id` *(FK)*, `inventory_batch_id` *(FK)*, `user_id` *(FK)*, `type` (`enum`: `entrada`, `salida`, `venta`, `traslado_salida`, `traslado_entrada`, `ajuste`, `vencido`), `quantity` (`integer`), `notes` *(nullable)*, `reference_type` *(nullable)*, `reference_id` *(nullable)*, `timestamps`.
* **`stock_transfers`**: `id`, `from_branch_id` *(FK)*, `to_branch_id` *(FK)*, `requested_by` *(FK -> users)*, `approved_by` *(nullable, FK -> users)*, `status` (`enum`: `pendiente`, `en_transito`, `recibido`, `cancelado`), `notes` *(nullable)*, `timestamps`.
* **`stock_transfer_items`**: `id`, `stock_transfer_id` *(FK)*, `product_id` *(FK)*, `inventory_batch_id` *(FK)*, `quantity` (`integer`), `timestamps`.

### Módulo D: Clientes y Pedidos Online (Preparado para Fase 2)
* **`customers`**: `id`, `name`, `email` (único), `phone`, `nit` *(nullable)*, `password`, `timestamps`.
* **`customer_addresses`**: `id`, `customer_id` *(FK)*, `branch_id` *(FK)*, `label`, `address_line`, `zone_or_municipality`, `reference` *(nullable)*, `timestamps`.
* **`orders`**: `id`, `order_number` (único), `customer_id` *(FK)*, `branch_id` *(FK)*, `delivery_type` (`delivery`, `pickup`), `customer_address_id` *(nullable, FK)*, `order_status` (`pendiente`, `confirmado`, `preparando`, `en_camino`, `entregado`, `cancelado`), `subtotal`, `delivery_fee`, `total`, `prescription_image_path` *(nullable)*, `notes` *(nullable)*, `timestamps`.
* **`order_items`**: `id`, `order_id` *(FK)*, `product_id` *(FK)*, `inventory_batch_id` *(nullable, FK)*, `quantity`, `unit_price`, `subtotal`, `timestamps`.

---

## 5. Plan de Desarrollo por Fases

### Fase 0: Configuración Base (Empezar aquí)
- [x] Crear proyecto Laravel limpio y configurar `.env` para conectar con MySQL de XAMPP.
- [ ] Instalar y configurar **FilamentPHP** y **Spatie Laravel-Permission**.
- [ ] Crear todas las migraciones y modelos de la **Fase 1** con sus relaciones Eloquent.
- [ ] Crear Seeders con datos de prueba: las 2 sucursales (Sumpango y Ciudad de Guatemala), 1 usuario Super Admin, roles base y 15 medicamentos ficticios con lotes y fechas de vencimiento.

### Fase 1: Panel Administrativo e Inventario
- [ ] Deshabilitar registro público y restringir la creación de usuarios solo al Super Admin.
- [ ] CRUD de Sucursales, Categorías, Laboratorios y Productos.
- [ ] Gestión de Inventario por Lotes con alertas visuales de **stock bajo** y **productos próximos a vencer** (30, 60 y 90 días).
- [ ] Registro automático de Kardex (`inventory_movements`) mediante Observers o Services.
- [ ] Módulo de traslados de inventario entre Sumpango y Ciudad de Guatemala.

### Fase 2: Tienda en Línea (En espera de Brand Book y requerimientos finales)
- [ ] Aplicar colores, tipografías y logotipo oficial en `tailwind.config.js`.
- [ ] Catálogo público con selector de sucursal, buscador por nombre o principio activo y carrito de compras.
- [ ] Flujo de pedidos (envío a domicilio o retiro en sucursal) conectado al stock real.

---

## 6. Directrices para el Agente de Desarrollo (Antigravity IDE)
* **Alcance actual:** Trabajar únicamente en la **Fase 0** y **Fase 1**. No implementar pasarelas de pago ni diseñar todavía la tienda pública hasta que se incorpore el *Brand Book*.
* **Datos temporales:** Mientras la empresa entrega el listado real de productos y lineamientos visuales, utilizar *Factories* y *Seeders* realistas de farmacia para probar toda la lógica.
* **Claridad y aprendizaje:** Mantener la lógica de negocio encapsulada en clases `App\Services\*` (por ejemplo, `InventoryService`) y agregar comentarios breves en español explicando las partes clave del código.
* **Paso a paso:** Antes de generar módulos grandes, confirmar la estructura de archivos y avanzar tarea por tarea para poder probar en el navegador local de XAMPP.

