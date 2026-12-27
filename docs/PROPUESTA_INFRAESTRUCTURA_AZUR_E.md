# Propuesta Técnica, Alcance Entregado y Presupuesto — Sistema Integral AZUR-E

**Versión Final Etapa 1 (Lista para Producción) — Sucursales Sumpango y Ciudad de Guatemala**

- **Sucursal Sumpango (`SUM-01`):** `0 calle 3-36 zona 4, Sumpango, Sacatepéquez`
- **Sucursal Ciudad de Guatemala (`GUA-01`):** `29 avenida 21-52, zona 5, Col. La Palmita, Ciudad de Guatemala`
- **Teléfono Corporativo (ambas sucursales):** `+502 4796 7489`
- **Fecha de actualización:** Diciembre 2026

> **Resumen Ejecutivo:** Esta propuesta presenta el sistema web integral terminado y operativo en la nube para **Farmacia AZUR-E S.A.**, cubriendo control de inventario independiente por sucursal, punto de venta (POS) interno, descuentos autorizados, cierres contables por sede, analítica semanal/mensual con gráficas, sugerencias inteligentes de compra y exportaciones Excel con logotipo corporativo. El plan prioriza **costos mensuales mínimos en Railway**, dejando preparados (sin costo adicional hoy) los módulos de expansión futura (**FEL en vivo**, **traslados entre sucursales**, **tienda en línea** y **correos SMTP**).

---

## 1. Alcance Entregado — Etapa 1 (100% Operativo)

* **Inventario Independiente por Sucursal, Empaque Parametrizable y Fotos:**
  * Ingreso manual ágil por **cajas, blísters o unidades**, con cálculo automático según la forma farmacéutica (oculta blísters en sueros/jarabes/cremas para evitar errores de captura).
  * **Alertas de stock bajo parametrizables** por caja, blíster o unidad, **foto del medicamento** visible en inventario y en Caja (POS), **ubicación física en estantería**, uso terapéutico (*¿Para qué sirve?*), dosis recomendada y SKU/slug autogenerados.
  * **Corrección directa de existencias** desde **"Editar existencias"** en Productos (en cajas/blísters/unidades) o al editar un lote, dejando ajuste automático en **Kardex**.
  * Catálogo desplegable de **Casas Farmacéuticas** (listado con un clic), **creación y edición en línea de Categorías y Casas Farmacéuticas** dentro del formulario de Productos (sin salir de la vista), respaldo histórico JSON y depuración segura por sucursal.
* **Punto de Venta (POS), Ofertas/Combos Parametrizables e Historial por Empleada:**
  * Aislamiento estricto por sucursal validado en servidor: la caja de Sumpango muestra únicamente stock de Sumpango y la de Guatemala únicamente stock de Guatemala.
  * Lector USB de código de barras, **atajos de teclado rápidos (`F2` buscador, `F4` cobrar, `F9` confirmar)**, búsqueda por nombre/uso/ubicación, **descuentos y ofertas/combos por cantidad y precio fijo** (ej. *3 blísters x Q10*, *2 sueros x Q25*), selector en Caja para elegir **sabor/producto** y **lote específico** (descuento exacto de ese lote), pagos mixtos, FEFO anti-deadlock y **arqueo ciego de caja**.
  * **Historial detallado por empleada y por turno** dentro de **Registro Interno de Ventas** (filtro + resumen por empleada con productos y hora exacta) y **Turnos / Arqueo de Caja**, reservado exclusivamente al **Super Administrador**.
* **Cierres Mensuales por Sede y Exportaciones Excel (`.xlsx`) con Logotipo:**
  * **Corte Z** por turno (ticket térmico 80 mm + Excel) y **Cierre Mensual separado por sede** con tabla de ventas independiente, **Top 5 más vendidos del mes**, protección única contra cierres duplicados y **bloqueo de anulación en meses cerrados**.
  * **Exportador filtrable de Inventario a Excel (`.xlsx`)** con logotipo AZUR-E S.A. y todos los parámetros: *Todo*, *En existencia*, *Stock bajo* (incluyendo stock `0` y lotes vencidos), *Agotados*, *Por vencer*, *Registro de bodega*, *Lo vendido*, *Sugerencia de compra* y *Registro total*.
* **Analítica Semanal/Mensual e Inteligencia Comercial (Exclusivo Super Admin):**
  * Gráficas interactivas locales (**Chart.js**, sin CDN externo, responsive sin desbordamiento): evolución diaria, Top 8 más vendidos y comparativa por sucursal o método de pago, más gráfica de últimos 7 días y KPI **Ventas de Hoy (Q)** en el Dashboard (sin alertas duplicadas).
  * **Top 10 más vendidos** y **lo que menos se vende / sin rotación** con capital inmovilizado al costo.
  * **Sugerencia automática de compra** (reorden inteligente con Excel ordenable por Casa Farmacéutica), **clasificación ABC (80/15/5)**, **alerta de inventario estancado (>N días)** con enlace directo a descuentos y **metas semanales/mensuales por sucursal** con barra de progreso.
* **Control de Personal, Acceso Flexible, Parametrización y Seguridad Web:**
  * **9 cuentas iniciales:** 1 Super Admin (control total + restablecimiento de contraseñas sin SMTP), 2 Supervisoras multi-sucursal (sin acceso a ventas internas ni borrados) y 6 Empleadas (3 por sede, limitadas a su inventario y caja).
  * **Inicio de sesión por nombre de usuario (`username`) o correo electrónico**, con provisión inicial segura en producción mediante variables de entorno en Railway (`INITIAL_ADMIN_PASSWORD`, `INITIAL_STAFF_PASSWORD`) sin sobrescribir claves rotadas.
  * Vista de **Parametrización y Guías** editable por el Super Admin para cambiar avisos en Caja, valores sugeridos de empaque/alertas, cobertura de compra, días de estancamiento, metas por sede y guías de cada pantalla.
  * **Seguridad de producción:** redirección automática a **HTTPS**, **HSTS**, cookies `Secure` / `HttpOnly` / `SameSite=Lax`, encabezados **CSP**, `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y ocultación de versiones Apache/PHP.

---

## 2. Resumen de Valor Agregado Extra Implementado (Sin Costo Adicional)

Además de cubrir al 100% los requerimientos solicitados por gerencia y empleadas, el sistema integra mejoras de nivel empresarial detalladas en [ENTREGABLES_Y_VALOR_AGREGADO_AZUR_E.md](./ENTREGABLES_Y_VALOR_AGREGADO_AZUR_E.md):

* Inteligencia comercial completa: **reorden automático**, **clasificación ABC**, **alertas de inventario estancado** y **metas semanales/mensuales por sede**.
* **Gráficas interactivas locales** (Chart.js sin dependencias externas) y **ganancia bruta estimada con % de margen**.
* **Exportador `.xlsx` multi-hoja con logotipo** y **8 modos de filtrado** (incluyendo orden sugerida de compra).
* **Panel "Parametrización y Guías"** editable sin tocar código + formulario dinámico anti-errores en Productos.
* **Auditoría técnica de seguridad e integridad transaccional:** validación de sede en servidor, autorización *fail-closed*, bloqueo obligatorio de turno abierto en POS (`lockForUpdate`), FEFO anti-deadlock, folios de venta resistentes a colisiones, bloqueo de meses cerrados y resguardo fiscal FEL CF (`> Q2,500`).
* **Eliminación de N+1 + CSS corporativo cacheable:** alertas de Dashboard sin consultas N+1, hoja `public/css/azur-brand.css` con caché HTTP, 6 índices compuestos MySQL, fin de polling cada 5s, debounce en Caja, compresión Gzip y caché de estáticos en Apache.
* **Pruebas automatizadas + CI en GitHub Actions:** `14` pruebas (`57` assertions) sobre MySQL real blindadas para no afectar nunca producción ni BD local (`.github/workflows/ci.yml`), cubriendo combos/sabores, ofertas por lote específico y corrección directa de existencias.
* **Seguridad reforzada:** HTTPS forzado, HSTS, CSP compatible, cookies seguras, provisión de credenciales por variables de entorno en Railway y control estricto de permisos por rol.
* **Diseño oficial AZUR-E (Brand Book):** Glassmorphism + Neumorphism suave y efecto espejo limitado al portal de Inicio y Dashboard.

---

## 3. Inversión Indispensable para Operación en Producción (Etapa 1)

| Servicio | Proveedor | Función en el Sistema | Costo Estimado |
| :--- | :--- | :--- | :--- |
| **Servidor Web + MySQL + Volumen** | **Railway** (Plan Hobby, US East) | Aloja la aplicación (Docker PHP 8.3 / Laravel 13), MySQL 24/7, SSL HTTPS automático y **Volume en `/var/www/html/storage/app`** para fotos de medicamentos y respaldos. | **$10 – $12 USD / mes** *(~Q80 – Q95 / mes; operación 24/7 los 30–31 días, incluye \$5 base en Hobby)* |
| **Monitoreo de Disponibilidad** | **UptimeRobot** (+ `/up` integrado) | Supervisión automática 24/7 cada 5 minutos con alerta inmediata ante caídas (ruta `/up` excluida de redirección HTTPS). | **Q0 / mes** *(Plan gratuito)* |

---

## 4. Servicios Opcionales para Etapa 2 y Expansión Futura

| Concepto Opcional | Proveedor Sugerido | Beneficio para la Empresa | Costo Estimado |
| :--- | :--- | :--- | :--- |
| **Facturación Electrónica (FEL - SAT)** | **Guatefacturas / Infile** | Emisión automática de DTE por API diferenciando `Est. 1` (Sumpango) y `Est. 2` (Guatemala). | **Según cotización** *(por volumen DTE)* |
| **Dominio Nacional (`.com.gt` / `.gt`)** | **UVG (`www.gt`)** | Identidad oficial guatemalteca con recibo exonerado. | **~Q200 – Q400 / año** |
| **Dominio Internacional (`.com`)** | **Cloudflare / Namecheap** | Alternativa económica para personalizar el enlace web. | **$10 – $12 USD / año** *(~Q80 – Q95 / año)* |
| **Correos Corporativos** | **Zoho Mail / Google Workspace** | Buzones institucionales para gerencia y sucursales. | **Q0** *(Zoho, hasta 5)* / **$6–$7 por usuario/mes** |
| **Correos Automáticos del Sistema** | **Resend / Brevo + DNS** | Recuperación por correo, 2FA y envío digital de comprobantes. | **Q0 / mes** *(hasta 3,000 correos/mes)* |
| **Almacenamiento Externo** | **Cloudflare R2** | Resguardo de imágenes y XML/PDF para Tienda en Línea o FEL. | **Q0 / mes** *(hasta 10 GB)* |

---

## 5. Propiedad, Entrega y Continuidad

* **Propiedad 100% de la Empresa:** La cuenta de Railway (y futuros dominios o certificador FEL) se administra con el correo corporativo y tarjeta de **Farmacia AZUR-E S.A.**
* **Entrega Lista para Operar:** Incluye despliegue activo en producción, 9 cuentas iniciales, guías editables dentro de cada vista, exportaciones Excel con logotipo y soporte técnico acordado para futuras fases.
* **Continuidad:** Se recomienda internet móvil 4G de respaldo en caja para mantener ventas ininterrumpidas ante fallos del proveedor local.

---

**Presentado por (Desarrollo de Sistema)** — Proyecto Sistema Integral AZUR-E  
**Recibido / Aprobado por Gerencia** — Farmacia AZUR-E S.A.
