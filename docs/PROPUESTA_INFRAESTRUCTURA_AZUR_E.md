# Propuesta Técnica y Presupuesto de Infraestructura — Sistema Integral AZUR-E

**Plan de Puesta en Producción (Etapa 1) — Sucursales Sumpango y Ciudad de Guatemala**

- **Sucursal Sumpango (`SUM-01`):** `0 calle 3-36 zona 4, Sumpango, Sacatepéquez`
- **Sucursal Ciudad de Guatemala (`GUA-01`):** `29 avenida 21-52, zona 5, Col. La Palmita, Ciudad de Guatemala`
- **Teléfono Corporativo (ambas sucursales):** `+502 4796 7489`

> **Resumen Ejecutivo:** Esta propuesta detalla la infraestructura en la nube necesaria para poner en operación inmediata el sistema web de inventario por sucursal, punto de venta (POS) interno, sincronización con Google Sheets/Excel y cierres contables de **Farmacia AZUR-E S.A.** El plan refleja exactamente la **Etapa 1 terminada** y prioriza **costos mensuales mínimos**: los servicios de facturación electrónica en vivo (FEL), traslados entre sucursales, tienda en línea y correos SMTP quedan preparados en el código, sin generar cobros mientras gerencia no solicite activarlos.

---

## 1. Alcance Entregado del Sistema (Etapa 1 — Listo para Producción)

El sistema está listo para operar de forma simultánea y centralizada en las dos sucursales con paneles en tiempo real:

* **Inventario Multi-Sucursal Aislado, Lotes (FEFO) y Google Sheets / Excel *(Entregado)*:**
  * Inventario independiente para Sumpango y Ciudad de Guatemala, clasificado por **Casas Farmacéuticas**, con campos de **uso terapéutico** (*¿Para qué sirve?*), **dosis recomendada** y presentaciones fraccionadas (**Tabletas/Cápsulas:** Unidad, Medio Blíster, Blíster, Caja; **Polvo/Sobres:** Sobre Unidad, Caja).
  * Sincronizador parametrizable desde Google Sheets / Excel (`.xlsx`/`.csv`) con **backups automáticos JSON** antes de cada importación, Dashboard con filtro global o por sucursal, alertas de vencimiento (30/60/90 días) y **Kardex inmutable**.
* **Punto de Venta (POS), Caja y Privacidad Contable *(Entregado)*:**
  * Ventas ágiles con lector USB de código de barras o búsqueda por nombre, principio activo o uso terapéutico; cobros en efectivo, tarjeta (POS físico), transferencia y pagos mixtos; descuento automático FEFO y **arqueo ciego de caja**.
  * Opera en **modo registro interno rápido** mientras la farmacia factura manualmente; el **Registro Interno de Ventas** y los **tickets internos** son visibles únicamente para el **Super Administrador**.
* **Cierres Contables y Exportaciones Excel con Logotipo *(Entregado)*:**
  * Generación de **Corte Z de turno** (ticket térmico de 80 mm y Excel `.xlsx` con logotipo) y **Cierre Mensual Contable** (exclusivo del Super Administrador, con snapshot inmutable y libro Excel de 3 hojas: *Resumen Contable*, *Libro de Ventas* y *Cortes de Caja*).
* **Usuarios, Roles, Identidad Visual y Guías Integradas *(Entregado)*:**
  * 9 cuentas iniciales configuradas: **1 Super Administrador** (control total + restablecimiento de contraseñas en 1 clic sin SMTP), **2 Supervisoras multi-sucursal** (operación, bodega y Google Sheets en ambas sucursales sin acceso a registros internos ni usuarios) y **6 Empleadas** (3 por sucursal, restringidas a Caja y Bodega de su sede).
  * Incluye edición propia de nombre/contraseña, guías interactivas en cada vista e identidad gráfica oficial AZUR-E S.A.
* **Base Escalable para Expansión Futura *(Etapa 2 / Futuro)*:**
  * La base de datos y los servicios dejan preparada la lógica de **Facturación Electrónica FEL (SAT Guatemala)**, **Envíos y Traslados entre Sucursales**, **Tienda en Línea Pública** y **Correos Automáticos / 2FA SMTP** (desactivados por configuración para mantener el sistema liviano y sin gastos extra hoy).

---

## 2. Inversión Indispensable para Salir a Producción HOY (Etapa 1)

Para iniciar operaciones sin gastos innecesarios, el sistema funcionará desde el primer día mediante el enlace seguro HTTPS incluido en la plataforma en la nube, sin requerir compra inmediata de dominio propio, certificador FEL ni correos corporativos.

| Servicio | Proveedor | Función en el Sistema | Costo Estimado |
| :--- | :--- | :--- | :--- |
| **Servidor Web + Base de Datos MySQL + Volumen** | **Railway** (Plan Hobby, US East) | Aloja la aplicación web (Docker PHP 8.3 / Laravel 13), la base de datos MySQL 24/7 con baja latencia hacia Guatemala, certificado SSL HTTPS automático y volumen persistente para backups JSON. | **$5 – $10 USD / mes** *(~Q40 – Q80 / mes; incluye \$5 de uso en Plan Hobby)* |
| **Hojas de Inventario por Sucursal** | **Google Sheets** (Cuenta Google empresarial) | Mantiene las dos hojas de inventario independientes (Sumpango y Ciudad de Guatemala) conectadas al importador por sucursal del sistema. | **Q0 / mes** *(Plan gratuito)* |
| **Monitoreo de Disponibilidad** | **UptimeRobot** (+ Endpoint `/up` integrado) | Supervisión automática 24/7 cada 5 minutos para alertar de inmediato si el servidor llegara a presentar alguna caída. | **Q0 / mes** *(Plan gratuito)* |

---

## 3. Servicios Opcionales para Etapa 2 y Expansión Futura

Estos servicios **no son obligatorios para iniciar operaciones en Etapa 1**, pero se detallan como referencia para cuando gerencia decida activar dominio propio, correos institucionales, facturación electrónica FEL o tienda en línea:

| Concepto Opcional | Proveedor Sugerido | Beneficio para la Empresa | Costo Estimado |
| :--- | :--- | :--- | :--- |
| **Facturación Electrónica (FEL - SAT)** | **Guatefacturas / Infile** (Certificador SAT) | Emisión automática de DTE por API y consulta de NIT diferenciando los 2 establecimientos SAT (`Est. 1` Sumpango y `Est. 2` Guatemala) ya preconfigurados. | **Según cotización** *(por volumen mensual de DTEs)* |
| **Dominio Nacional (`.com.gt` / `.gt`)** | **UVG (`www.gt`)** | Identidad oficial guatemalteca. La UVG emite Recibo de Caja exonerado de impuestos. | **~Q200 – Q400 / año** |
| **Dominio Internacional (`.com`)** | **Cloudflare / Namecheap** | Alternativa económica para personalizar el enlace web del sistema y habilitar correos corporativos. | **$10 – $12 USD / año** *(~Q80 – Q95 / año)* |
| **Correos para Personal (Opción A)** | **Zoho Mail** | Hasta 5 buzones corporativos (gerencia, sucursales, compras) sin cuota mensual. | **Q0 / mes** *(hasta 5 buzones)* |
| **Correos para Personal (Opción B)** | **Google Workspace** | Correo corporativo Gmail + Google Drive empresarial compartido para respaldo administrativo. | **$6 – $7 USD / mes** *por cada usuario* |
| **Correos Automáticos del Sistema** | **Resend / Brevo + DNS** | Habilita recuperación de contraseñas por correo, verificación 2FA y envío automático de comprobantes sin caer en Spam. | **Q0 / mes** *(hasta 3,000 correos/mes)* |
| **Almacenamiento en la Nube** | **Cloudflare R2** | Resguardo externo de imágenes de catálogo y archivos XML/PDF cuando se activen Tienda en Línea o FEL. | **Q0 / mes** *(plan gratuito 10 GB)* |

> **Nota sobre futuras ampliaciones de software:** La activación e integración técnica de los módulos pausados (**conector API con certificador FEL**, **módulo de traslados/envíos entre sucursales** y **tienda en línea pública**) corresponden a etapas posteriores y se cotizarán por desarrollo adicional cuando la empresa decida habilitarlos.

---

## 4. Política de Propiedad, Pagos, Entrega y Próximos Pasos

* **Propiedad 100% de la Empresa en Cuentas Cloud:** La cuenta de **Railway** (y los futuros servicios como dominio o certificador FEL) se registrará con el correo corporativo de **Farmacia AZUR-E S.A.** y se pagará directamente con tarjeta de la empresa para mantener control administrativo y respaldo contable propio.
* **Acompañamiento de Entrega y Soporte Técnico:** La entrega definitiva incluye el despliegue en la cuenta de Railway de la empresa, las **9 cuentas iniciales operativas**, guías de uso dentro de cada pantalla y verificación de carga de ambos inventarios desde Google Sheets. El desarrollador conservará acceso técnico en el proyecto para mantenimiento y futuras fases bajo acuerdo.
* **Plan de Contingencia en Sucursales:** Dado que el sistema opera 24/7 en la nube desde cualquier navegador moderno, se recomienda contar con respaldo de internet móvil (datos 4G) en caja para continuar registrando ventas e inventario ante fallas temporales del proveedor local de internet.

---

**Presentado por (Desarrollo de Sistema)** — Proyecto Sistema Integral AZUR-E  
**Recibido / Aprobado por Gerencia** — Farmacia AZUR-E S.A.
