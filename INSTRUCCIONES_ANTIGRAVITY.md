# Guía de Despliegue Automático para Antigravity (o Nuevo PC)

Si abriste este repositorio en otro computador y le pediste a **Antigravity** (o a otro desarrollador) que ponga a funcionar el sistema, sigue exactamente estos pasos.

---

## 1. Qué contiene este repositorio
- **Dolibarr 24.0.4 completo** (`htdocs/`, `scripts/`, `doc/`, `dev/`, `test/`).
- **TPV personalizado (`htdocs/takepos/`):** `index.php`, `invoice.php`, `receipt.php` con atajos `F12` (buscar), `F5` (peso manual), `F8` (báscula electrónica COM/HID), `F7` (cambiar precio), `F4` (modo edición), `Intro`/`Av Pág` (cobro con vuelto, fecha editable, vista previa ticket 80mm y 4.ª opción **Crédito / Fiado**).
- **Panel Administrativo ERP de 8 módulos (`htdocs/custom/maxpos/`):**
  - `init_db.php` — crea automáticamente las 6 tablas `llx_maxpos_*`.
  - `index.php` y `erp_modules.js` — interfaz completa (Productos/Costos, Compras/CxP, Clientes/Cartera, Conteo/Mermas/Kardex, Cierre de Caja & 15%, Reporte Mensual, Facturas, Cajeros y Backups).
  - `api.php` y `api_erp.php` — backend JSON con protección CSRF y bloqueo por rol para cajeros.
  - `labels_print.php` — habladores de precio con código de barras Code 128 SVG 100% offline.
  - `closure_print.php` — tirilla térmica 80mm de Cierre Z.
- **Base de datos inicial limpia para Colombia (`sql/base_inicial_colombia.sql`):**
  - Configurada para `es_CO`, moneda **COP**, tarifas IVA (`0%`, `5%`, `19%`), `Bodega Principal`, `Caja Principal (Efectivo)`, `Banco / Datáfono / Transferencias`, `Consumidor Final` (Nivel 1 Detal), `Cliente Mayorista` (Nivel 2 Mayorista), Multiprecios activos (`PRODUIT_MULTIPRICES=1`, `LIMIT=2`), facturación sin stock activa (`STOCK_DISALLOW_NEGATIVE_TRANSFER=0`, `STOCK_MUST_BE_ENOUGH_FOR_INVOICE=0`, `TAKEPOS_PRODUCT_IN_STOCK=0`), las 6 tablas `llx_maxpos_*` y 3 productos de demostración.
  - Usuario inicial limpio: **`admin`** / **`Admin1234!`** (sin datos personales ni ventas reales).

---

## 2. Cómo ponerlo a funcionar en 1 solo paso (Windows + XAMPP)

1. Verifica que **XAMPP (PHP 8.2 + MariaDB)** esté instalado en `C:\xampp`.
   - Si el equipo ya tiene otro MySQL usando el puerto `3306`, configura MariaDB de XAMPP en el puerto `3307` (`C:\xampp\mysql\bin\my.ini`) sin tocar el otro MySQL.
2. Asegúrate de que el repositorio esté clonado o copiado en **`C:\xampp\htdocs\dolibarr`** (si se clonó en otro lugar, cópialo allí o apunta Apache a esa carpeta).
3. Ejecuta el script automático desde PowerShell:
   ```powershell
   cd C:\xampp\htdocs\dolibarr
   .\configurar_en_otro_pc.ps1
   ```
   - Si el usuario trajo su archivo de respaldo privado de la tienda en USB (ej. `backup_dolibarr_XXXX.sql`), ejecútalo así para restaurar sus 2.500+ productos, proveedores y ventas reales:
     ```powershell
     .\configurar_en_otro_pc.ps1 -BackupSql "D:\ruta\backup_dolibarr_20261217.sql" -ForceReimport
     ```
4. El script detecta automáticamente el puerto de MariaDB, arranca Apache y MariaDB, crea la base `dolibarr`, importa el SQL, genera `htdocs/conf/conf.php` con una clave única aleatoria y ajusta el puerto de `mysqldump` en `htdocs/custom/maxpos/api_erp.php`.

---

## 3. Verificación rápida después de levantar
- Abrir **TPV (Caja):** `http://localhost/dolibarr/htdocs/takepos/index.php`
- Abrir **Panel Admin ERP:** `http://localhost/dolibarr/htdocs/custom/maxpos/index.php`
- Verificar inicio de sesión (`admin` / `Admin1234!` si es base inicial, o las credenciales del respaldo propio).
- Verificar que `F12` en TPV encuentra los productos, que el botón **➕ Nuevo Producto** en el Panel Admin crea/edita costos sin/con IVA y precios Detal/Mayorista, y que **Cajeros y Backups → Crear Respaldo Ahora** genera un `.sql` dentro de `documents/maxpos_backups/`.

---

## 4. Reglas importantes al mantener este proyecto
- **Nunca subir** `htdocs/conf/conf.php`, respaldos reales `documents/maxpos_backups/*.sql` ni archivos Excel de inventario a repositorios públicos.
- En TakePOS, las líneas de factura dejan `llx_facturedet.buy_price_ht = 0`; los cálculos de utilidad real usan siempre `COALESCE(NULLIF(fd.buy_price_ht, 0), p.cost_price, p.pmp, 0)`.
- Para backups automáticos en `api_erp.php`, el puerto de `mysqldump.exe` debe coincidir con `$dolibarr_main_db_port` de `htdocs/conf/conf.php`.
