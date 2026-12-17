# MANO-FACTURA — ERP & POS Local para Autoservicio / Supermercado (Colombia)

Sistema de punto de venta (TPV) y administración comercial estilo **Mayasis Empresas (SGC)** construido sobre **Dolibarr 24.0 + XAMPP (PHP 8.2 + MariaDB)**, pensado para supermercados y autoservicios mayoristas en Colombia (**COP**, IVA `0% / 5% / 19%`, listas **Detal** y **Mayorista**, báscula electrónica y 0 mensualidades).

---

## Módulos incluidos

### 1. Caja / Punto de Venta (`htdocs/takepos/`)
- **`F12` — Búsqueda rápida en vivo:** por código de barras, código interno (`codmer`) o nombre, respetando automáticamente la tarifa **Detal (Nivel 1)** o **Mayorista (Nivel 2)** del cliente seleccionado.
- **`F5` — Peso / cantidad manual:** aplica directo al último producto del ticket.
- **`F8` — Báscula electrónica:** soporte para puerto serial COM/USB (Web Serial API) y modo teclado HID.
- **`F7` — Cambiar precio unitario:** cambia el precio del último producto agregado.
- **`F4` / Editar:** modo edición para seleccionar y modificar o eliminar cualquier línea anterior del ticket.
- **`Intro` / `Av Pág` — Cobrar e imprimir:**
  - Cálculo en vivo de **Vuelto / Cambio** con botones rápidos en COP.
  - **4 medios de pago:** Efectivo (Caja), Tarjeta / Datáfono, Transferencia / Nequi y **Crédito / Fiado** (cartera).
  - Selector de fecha de factura editable desde caja.
  - **Vista previa del ticket 80mm** obligatoria antes de imprimir.
- **Permite facturar sin stock / inventario negativo** sin bloquear la cola de caja.

### 2. Panel Administrativo ERP de 8 pestañas (`htdocs/custom/maxpos/`)
1. **Productos y Costos:** crear/editar productos con código de barras (o generarlo EAN-13), **Costo sin IVA / con IVA sincronizados**, precios **Detal (N1)**, **Mayorista (N2)** y **Mínimo**, cálculo de márgenes en vivo y ajuste masivo de precios por porcentaje y categoría.
2. **Compras, Costos, Proveedores y CxP:** ingreso de facturas de compra (`CMP-YYMM-XXXX`) escaneando productos, comparación de costo anterior vs nuevo costo, actualización automática de costos/precios/stock, gestión de proveedores y abonos de Cuentas por Pagar.
3. **Clientes y Cartera (Fiado):** directorio de clientes con nivel de precio (`Detal N1` / `Mayorista N2`) y cupo de crédito, control de facturas fiadas con días de mora y registro de abonos a Caja o Banco.
4. **Conteo Físico, Mermas y Kardex:** conteo físico rápido con pistola (estilo SGC Conteo), registro de mermas/vencidos y Kardex detallado por producto.
5. **Habladores / Etiquetas de Precio (`labels_print.php`):** impresión en grilla de 3 columnas con precio Detal grande, precio Mayorista y código de barras vectorial **Code 128** (100% offline).
6. **Cierre de Caja & Retiro % (`closure_print.php`):** arqueo por denominaciones de billetes COP, base inicial, gastos, ingresos, calculadora de retiro del **15%** (o cualquier `%` sobre ventas, efectivo o utilidad), utilidad bruta real descontando costos y tirilla térmica Z de 80mm.
7. **Reporte Mensual y Facturas:** consolidado por rango de fechas, top 20 productos más vendidos, ventas/utilidad por departamento y exportación a CSV para Excel.
8. **Seguridad (Cajeros Solo TPV) y Copias de Seguridad SQL:** creación de cajeros con permisos exclusivos para facturar (bloqueados del Panel Admin, costos y utilidades) y respaldo completo de la base de datos con `mysqldump` en 1 clic.

---

## Estructura del repositorio

```text
MANO-FACTURA/
├── htdocs/
│   ├── custom/maxpos/
│   │   ├── init_db.php          # Creación automática de las 6 tablas llx_maxpos_*
│   │   ├── index.php            # Panel Administrativo ERP (8 módulos)
│   │   ├── erp_modules.js       # Lógica frontend de Compras, Cartera, Conteo, Kardex y Backups
│   │   ├── api.php              # API de Productos, Costos, Multiprecios, Cierre de Caja y Reportes
│   │   ├── api_erp.php          # API de Compras, CxP, Clientes, Cartera, Conteo, Cajeros y Backups
│   │   ├── labels_print.php     # Impresión de habladores con código de barras Code 128 SVG
│   │   └── closure_print.php    # Tirilla térmica 80mm de Cierre de Caja Z
│   └── takepos/
│       ├── index.php            # TPV mejorado (F12, F5, F8, F7, F4, Intro/Av Pág, Fiado)
│       ├── invoice.php          # Manejo de precios/cantidades en TPV
│       └── receipt.php          # Plantilla térmica 80mm del ticket de venta
├── sql/
│   └── schema_maxpos.sql        # Tablas llx_maxpos_* y constantes recomendadas de Dolibarr
├── instalar.ps1                 # Instalador automático sobre XAMPP / Dolibarr 24.0
└── .gitignore
```

---

## Instalación en un PC nuevo (Windows + XAMPP)

1. Instala **XAMPP (PHP 8.2 + MariaDB)**.
2. Clona **Dolibarr 24.0** en `C:\xampp\htdocs\dolibarr`:
   ```powershell
   cd C:\xampp\htdocs
   git clone -b 24.0 --depth 1 https://github.com/Dolibarr/dolibarr.git
   ```
3. Completa el asistente inicial de Dolibarr y asegúrate de activar los módulos **Productos**, **Terceros**, **Facturas**, **Stock**, **Bancos/Cajas**, **Códigos de barras** y **TakePOS**.
4. Clona este repositorio y ejecuta el instalador:
   ```powershell
   git clone https://github.com/jesusnavas1913/MANO-FACTURA.git
   cd MANO-FACTURA
   .\instalar.ps1
   ```
5. Aplica `sql/schema_maxpos.sql` en tu base de datos `dolibarr` (las tablas `llx_maxpos_*` también se crean automáticamente al abrir el Panel Admin).
6. Abre:
   - **Caja (TPV):** `http://localhost/dolibarr/htdocs/takepos/index.php`
   - **Panel Admin ERP:** `http://localhost/dolibarr/htdocs/custom/maxpos/index.php`
