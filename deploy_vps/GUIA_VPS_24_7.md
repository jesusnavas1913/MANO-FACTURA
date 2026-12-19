# Guía Paso a Paso: Montar Max Ahorro Mayorista + Bot WhatsApp IA 24/7 en un VPS

Con esta guía dejas **todo tu sistema funcionando 24 horas al día aunque apagues tu computador**, con tus **2.581 productos, precios Detal/Mayorista, facturas, cierre de caja, cuaderno contable y Bot de WhatsApp IA** guardándose en una base de datos real en la nube.

---

## Paso 1: Comprar o crear tu servidor VPS (5 minutos)

Elige cualquiera de estos proveedores confiables y económicos:

| Proveedor | Plan recomendado | Precio aprox. | Notas |
| :--- | :--- | :--- | :--- |
| **Hostinger VPS** | **KVM 1** (1 vCPU, **4 GB RAM**, 50 GB NVMe) | ~\$5 USD/mes (~\$21.000 COP) | Muy fácil de usar, acepta tarjetas de Colombia y soporte en español. |
| **Hetzner Cloud** | **CX22** (2 vCPU, **4 GB RAM**, 40 GB SSD) | ~€4,35/mes (~\$20.000 COP) | Excelente rendimiento y estabilidad. |
| **DigitalOcean** | **Basic Droplet 2 GB RAM** | \$12 USD/mes | Muy estable, rápido de crear. |
| **Oracle Cloud** | **Always Free (ARM 24 GB RAM)** | **\$0/mes** (Gratis) | Gratis permanente, pero pide tarjeta de crédito real para verificar cuenta. |

### Qué elegir al crear el VPS (MUY IMPORTANTE):
1. **Sistema operativo:** **Ubuntu 24.04 LTS** (o Ubuntu 22.04 LTS) — *elige "Plain OS / Solo sistema operativo" (sin paneles pesados como cPanel ni CyberPanel)*.
2. **RAM mínima:** **2 GB RAM** (ideal **4 GB RAM** para que Apache + MariaDB + Bot WhatsApp vuelen).
3. **Ubicación:** **Estados Unidos (Este / Miami / Virginia)** o **Brasil** (la latencia más rápida desde Colombia).
4. **Contraseña `root`:** anota la **IP pública** del servidor (ej: `147.93.45.12`) y la **contraseña de `root`**.

---

## Paso 2: Subir tus 2.581 productos e instalar TODO en 1 solo clic

En este computador (con XAMPP encendido):
1. Haz doble clic en **`deploy_vps\SUBIR_Y_MONTAR_EN_VPS.bat`**.
2. Escribe la **IP pública** de tu VPS.
3. Presiona Enter en usuario (`root`).
4. Si compraste un dominio (ej: `caja.maxahorro.com` ya apuntando con registro DNS `A` a la IP de tu VPS), escríbelo para activar **candado HTTPS gratis automáticamente**; si todavía no tienes dominio, solo presiona **Enter**.
5. Escribe la contraseña `root` del VPS cuando te la pida.

En **2 a 3 minutos**, el instalador automático ([instalar_vps.sh](./instalar_vps.sh)):
- Instala Apache, PHP, MariaDB, Node.js 22 y Firewall UFW.
- Descarga tu código actualizado de `MANO-FACTURA`.
- Importa tu respaldo fresco con **todos tus 2.581 productos, precios, facturas, cierre y cuaderno contable**.
- Copia tu clave de IA (**Groq**) y personalidad del negocio al Bot.
- Deja encendido el **Bot WhatsApp IA 24/7** como servicio del sistema (`maxpos-bot.service`), que revive solo si el VPS se reinicia.
- Programa **copias de seguridad automáticas diarias** a las 2:00 AM (`/root/backups_maxahorro/`).

---

## Paso 3: Conectar tu WhatsApp 24/7 y asegurar tu clave

Al terminar la instalación, abre los enlaces que aparecen en pantalla:
- **Panel MaxPOS:** `http://TU-IP/custom/maxpos/index.php` (o `https://tu-dominio/custom/maxpos/index.php`)
- **Caja TakePOS:** `http://TU-IP/takepos/index.php`
- **Bot WhatsApp IA:** `http://TU-IP/custom/maxpos/index.php?tab=bot`

Solo haz estas **2 cosas** al entrar por primera vez al VPS:
1. **Cambia la contraseña de `admin` en Dolibarr** por una contraseña fuerte (Menú *Usuarios y Grupos* → `admin` → *Modificar contraseña*).
2. **Vincula tu WhatsApp en el VPS 24/7:**
   - Si todavía tenías vinculado el Bot viejo en este PC, desconéctalo primero desde tu celular (*Dispositivos vinculados*).
   - Entra a **Bot WhatsApp IA** en tu VPS → presiona **Mostrar QR WhatsApp** y escanéalo desde tu celular.
   - ¡Listo! Ya puedes apagar tu computador y tanto tu **Caja/Panel web** como tu **Bot de WhatsApp** seguirán funcionando 24/7.

---

## Comandos útiles en el VPS (por si algún día los necesitas)
- Ver estado del Bot WhatsApp 24/7: `systemctl status maxpos-bot`
- Ver logs del Bot en vivo: `journalctl -u maxpos-bot -f`
- Actualizar el sistema desde GitHub sin borrar tus datos:
  ```bash
  cd /var/www/maxahorro && git pull origin main && systemctl restart maxpos-bot
  ```
- Ver tus credenciales guardadas de BD: `cat /root/CREDENCIALES_MAXAHORRO.txt`
