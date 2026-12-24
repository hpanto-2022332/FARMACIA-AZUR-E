# Entregables y Valor Agregado — Sistema Integral Farmacia AZUR-E S.A.

**Fecha:** Diciembre 2026  
**Sucursales cubiertas:** Sumpango (`SUM-01`) y Ciudad de Guatemala (`GUA-01`)  
**Estado:** Etapa 1 terminada, probada y lista para producción.

---

## A. Requerimientos Solicitados por Farmacia AZUR-E S.A. (100% Cumplidos)

| # | Requerimiento solicitado | Cómo quedó implementado |
|---|---|---|
| 1 | **Eliminar dependencia de Google Sheets** (errores al importar) e ingresar inventario manual | Importador desactivado (`INVENTORY_IMPORT_ENABLED=false`) con respaldos preservados. Ingreso manual directo desde **Productos** y **Bodega / Lotes** por cajas, blísters o unidades. |
| 2 | **Empaque parametrizable y descuento automático** (ej. 1 caja = 100 tab / 1 blíster = 10 o 20 tab) | Campos dinámicos de *Unidades por blíster*, *Blísters por caja* y *Unidades por caja*. Al vender unidad, medio blíster, blíster, sobre o caja en POS, descuenta automáticamente las unidades base del lote FEFO más próximo a vencer. |
| 3 | **Alertas de stock bajo parametrizables** (ej. avisar al quedar 1 caja o 6 blísters) | Configuración por producto en **cajas, blísters o unidades**. El Dashboard y los reportes calculan automáticamente la conversión a unidades base. |
| 4 | **Inventario estrictamente individual por sucursal** | En Caja (POS) y Productos, Sumpango únicamente ve y descuenta inventario de Sumpango, y Ciudad de Guatemala únicamente de Ciudad de Guatemala. |
| 5 | **Corte mensual separado por sede** | Cada sede tiene su propia tarjeta de resumen, tabla de ventas independiente, botón *"Cerrar mes"* y descarga Excel `.xlsx` exclusiva (además de vista consolidada solo lectura para Super Admin). |
| 6 | **Cantidad visible y editable desde la creación del producto** | Al crear un medicamento se puede registrar de una vez su sucursal, **cajas / blísters / unidades iniciales**, lote, vencimiento y costo; la tabla muestra existencias en formato legible. |
| 7 | **Casas Farmacéuticas desplegables** | Al hacer clic en el número de medicamentos o en *"Ver medicamentos"* de una Casa Farmacéutica se despliega el listado completo con existencias por sucursal. |
| 8 | **Foto del medicamento** | Carga de foto opcional en Productos, miniatura en la tabla de inventario y vista previa al buscar en Caja (POS). |
| 9 | **Ubicación física en estantería** | Campo único `Estantería / Ubicación` visible tanto en el catálogo como al vender en Caja (POS) y en los reportes Excel. |
| 10 | **Historial por empleada y por turno** | Desde *Usuarios y Roles* y *Turnos / Arqueo de Caja* el Super Admin puede consultar cada venta realizada por empleado/turno con productos y hora exacta. |
| 11 | **Descuentos autorizados con reglas** | El Super Admin crea descuentos (porcentaje o monto fijo) con sus instrucciones/condiciones; las empleadas ven la regla y lo aplican en Caja cuando corresponde. |
| 12 | **Usuarios, roles y cambio de contraseña sin correo** | 9 cuentas creadas (1 Super Admin, 2 Supervisoras multi-sucursal, 6 Empleadas). Cada usuario edita su nombre/contraseña y el Super Admin restablece contraseñas olvidadas en 1 clic. |
| 13 | **Privacidad contable e idioma 100% español** | Registro Interno de Ventas, cierres mensuales, analítica y eliminaciones reservados al Super Admin. Toda la interfaz traducida al español de Guatemala. |
| 14 | **Identidad visual oficial (Brand Book)** | Logos claros/oscuros en vistas, favicon en pestaña del navegador y logotipo PNG en encabezados de reportes Excel. |
| 15 | **Exportación de inventario a Excel con filtros** | Botón *"Descargar Excel"* en **Productos** y **Bodega** con logotipo AZUR-E, todos los parámetros y filtros por *Todo*, *En existencia*, *Stock bajo*, *Agotados*, *Por vencer*, *Bodega*, *Lo vendido* y *Total*. |

---

## B. Valor Agregado Extra Implementado (Sin Costo Adicional)

Estas funciones **no fueron solicitadas inicialmente**, pero se construyeron para convertir el sistema en una herramienta gerencial de nivel empresarial:

1. **Analítica Semanal y Mensual con Gráficas Interactivas (Chart.js local)**
   - Vista dedicada *Analítica y Gráficas de Ventas* con comparativos semanales, mensuales y últimos 30 días, navegación `← Anterior / Siguiente →`, **evolución diaria**, **Top 8 más vendidos**, comparativa **Sumpango vs Guatemala / Métodos de pago**, **Top 10 más vendidos**, **menor rotación / sin venta**, **Casas Farmacéuticas líderes** y **rendimiento por empleada** (ticket promedio incluido).
   - Gráfica compacta de **últimos 7 días** integrada en el Dashboard (exclusiva del Super Admin).
   - **Top 5 más vendidos del mes** incluido automáticamente dentro de cada cierre mensual por sede.
2. **Sugerencia Automática de Compra (Reorden Inteligente) + Excel**
   - Calcula la velocidad de venta de los últimos 30 días frente al stock actual y los días de cobertura configurables (ej. 14 días), estima la inversión en Quetzales y permite descargar la orden sugerida agrupada por Casa Farmacéutica en `.xlsx`.
3. **Clasificación ABC del Inventario (Pareto 80 / 15 / 5)**
   - Etiqueta cada medicamento en **A** (estrella — genera ~80% del ingreso), **B** (rotación media — ~15%) o **C** (baja rotación — ~5%) para priorizar presupuesto y estantería.
4. **Alerta de Inventario Estancado + Riesgo de Vencimiento**
   - Detecta medicamentos con stock vigente sin ventas en los últimos *N* días (configurable, defecto 60), calcula el **capital inmovilizado al costo (Q)**, marca en rojo los próximos a vencer y enlaza en 1 clic a *Descuentos Autorizados* para recuperar el lote.
5. **Metas Semanales y Mensuales por Sucursal**
   - Configuración individual para Sumpango y Ciudad de Guatemala con **barras de progreso en vivo** y monto faltante para alcanzar el objetivo.
6. **Ganancia Bruta Estimada y % de Margen**
   - Cálculo automático de ventas menos costo del lote descontado por FEFO (advierte claramente si existen lotes sin costo capturado).
7. **Panel "Parametrización y Guías" (Editable sin Programar)**
   - El Super Admin puede editar avisos fijos para Caja, mensaje de pie de ticket, valores sugeridos de empaque/alertas, días de vencimiento, cobertura de compra, días de estancamiento, metas por sede y **el texto de guía de cada pantalla**.
8. **Formulario Dinámico "Anti-Tontos" en Productos**
   - Oculta automáticamente campos de blísters/cajas cuando el producto es suero, jarabe, crema, ampolla o similar, autogenera SKU/slug y guía la creación paso a paso.
9. **Endurecimiento de Seguridad en Producción**
   - Redirección **HTTPS forzada** (respetando el healthcheck `/up` de Railway), **HSTS**, cookies `Secure` / `HttpOnly` / `SameSite=Lax`, encabezados **CSP**, `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `COOP` y ocultación de versiones Apache/PHP.
10. **Optimización Integral de Rendimiento**
    - **6 índices compuestos MySQL** nuevos, caché en memoria por petición, eliminación del polling automático cada 5s en Dashboard, `debounce` en búsqueda/cobros de Caja, compresión **Gzip** y caché de estáticos en Apache, y optimización de caché de rutas/vistas Laravel/Filament.
    - Corrección crítica de compatibilidad de caché en **Laravel 13** (`serializable_classes => false`) en la portada `/`.
11. **Rediseño Ejecutivo del Portal e Interfaz Glassmorphism**
    - Portal principal limpio en 2 columnas con glassmorphism sobrio ("menos IA") y efecto espejo interactivo en **Inicio y Dashboard**; el resto de vistas mantiene cristal esmerilado y neumorphism limpio para máxima legibilidad y velocidad.

---

## C. Módulos Preparados para Etapa 2 (Expansión Futura)

Estos módulos tienen su estructura de base de datos/código lista, pero permanecen apagados para no generar cobros ni complejidad mientras gerencia no los active:

- **Facturación Electrónica FEL (SAT Guatemala)** — integración API con Guatefacturas/Infile (`Est. 1` Sumpango y `Est. 2` Guatemala preconfigurados).
- **Traslados y Envíos entre Sucursales**.
- **Tienda en Línea Pública**.
- **Correos Automáticos y 2FA por SMTP** (Resend/Brevo).
