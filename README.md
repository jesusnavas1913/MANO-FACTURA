# MANO-FACTURA — ERP & POS Completo (Dolibarr 24.0.4 + TakePOS + MaxPOS Colombia)

Repositorio **completo y listo para funcionar** del sistema de punto de venta (TPV) y administración comercial estilo **Mayasis Empresas (SGC)** sobre **Dolibarr 24.0.4 + XAMPP (PHP 8.2 + MariaDB)**, configurado para supermercados y autoservicios mayoristas en Colombia (**COP**, IVA `0% / 5% / 19%`, listas **Detal** y **Mayorista**, báscula electrónica y cero mensualidades).

> **¿Vas a abrir este repo en otro PC con Antigravity?** Lee [INSTRUCCIONES_ANTIGRAVITY.md](INSTRUCCIONES_ANTIGRAVITY.md) o simplemente dile a Antigravity: *"Lee INSTRUCCIONES_ANTIGRAVITY.md y ejecuta configurar_en_otro_pc.ps1 para poner a funcionar el sistema."*

---

## Instalación automática en 1 paso (Windows + XAMPP)

1. Instala **XAMPP (PHP 8.2 + MariaDB)** en `C:\xampp`.
2. Clona este repositorio en `C:\xampp\htdocs\dolibarr`:
   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/jesusnavas1913/MANO-FACTURA.git dolibarr
   cd dolibarr
   .\configurar_en_otro_pc.ps1
   ```
   *(El script inicia MariaDB/Apache, crea la base `dolibarr`, importa la configuración Colombia `sql/base_inicial_colombia.sql`, genera `htdocs/conf/conf.php` automáticamente y deja todo listo.)*
3. **¿Quieres pasar tus productos y ventas reales desde otro PC?**
   Desde el PC original haz clic en **Cajeros y Backups → Crear Respaldo Ahora**, copia ese `.sql` en una USB y en el PC nuevo ejecuta:
   ```powershell
   .\configurar_en_otro_pc.ps1 -BackupSql "D:\tu_usb\backup_dolibarr_XXXX.sql" -ForceReimport
   ```
4. Abre en el navegador:
   - **Caja / TPV:** `http://localhost/dolibarr/htdocs/takepos/index.php`
   - **Panel Admin ERP (8 módulos):** `http://localhost/dolibarr/htdocs/custom/maxpos/index.php`
   - **Dolibarr ERP base:** `http://localhost/dolibarr/htdocs/`
   - **Acceso inicial (base limpia):** usuario `admin` / clave `Admin1234!` *(cámbiala al iniciar)*.

Para arrancar los servicios cualquier día después de reiniciar Windows, ejecuta `.\iniciar_servidor.ps1`.

---

## Módulos personalizados incluidos

### 1. Caja / Punto de Venta (`htdocs/takepos/`)
- **`F12` — Buscador en vivo:** por código de barras, código interno (`codmer`) o nombre, aplicando automáticamente precio **Detal (Nivel 1)** o **Mayorista (Nivel 2)** según el cliente.
- **`F5` — Peso / cantidad manual** al último producto del ticket.
- **`F8` — Báscula electrónica:** compatible con puerto serial COM/USB (Web Serial API) y teclado HID.
- **`F7` — Cambiar precio unitario** del último producto.
- **`F4` / Editar:** permite seleccionar, editar o eliminar cualquier línea anterior del ticket.
- **`Intro` / `Av Pág` — Cobrar e imprimir:** cálculo de **Vuelto / Cambio**, fecha editable de factura, **Vista Previa del Ticket 80mm** obligatoria y **4 medios de pago** (Efectivo, Tarjeta/Datáfono, Transferencia/Nequi y **Crédito / Fiado**).
- **Facturación sin bloqueo por stock:** permite vender normalmente aunque el stock esté en 0 o negativo.

### 2. Panel Administrativo ERP (`htdocs/custom/maxpos/`)
1. **Productos y Costos:** crear/editar productos con código de barras (o generador EAN-13), **Costo sin IVA / con IVA sincronizados**, precios **Detal (N1)**, **Mayorista (N2)** y **Mínimo**, cálculo de márgenes en vivo y ajuste masivo de precios por porcentaje y categoría.
2. **Compras, Costos, Proveedores y CxP:** facturas de compra (`CMP-YYMM-XXXX`) escaneando productos, costo anterior vs nuevo costo, actualización automática de costos/precios/stock, proveedores y abonos de Cuentas por Pagar.
3. **Clientes y Cartera (Fiado):** creación de clientes con tarifa (`Detal N1` / `Mayorista N2`) y cupo de crédito, seguimiento de facturas a crédito con días de mora y abonos a Caja o Banco.
4. **Conteo Físico, Mermas y Kardex:** conteo físico con pistola (estilo SGC Conteo), registro de mermas/daños y Kardex completo por producto.
5. **Habladores / Etiquetas (`labels_print.php`):** grilla de 3 columnas con precio Detal, precio Mayorista y código de barras vectorial **Code 128** (100% offline).
6. **Cierre de Caja & 15% (`closure_print.php`):** arqueo por billetes COP, base, gastos, ingresos, calculadora de retiro del **15%** (o cualquier `%`), utilidad bruta real descontando costos y tirilla térmica Z 80mm.
7. **Reporte Mensual y Facturas:** consolidado por fechas, top 20 productos más vendidos, ventas/utilidad por grupo y exportación a CSV para Excel.
8. **Seguridad (Cajeros Solo TPV) y Copias de Seguridad SQL:** usuarios cajeros bloqueados del Panel Admin/costos/utilidades y respaldo completo `mysqldump` descargable en 1 clic.
