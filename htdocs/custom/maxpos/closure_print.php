<?php
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');

require '../../main.inc.php';
require_once __DIR__.'/init_db.php';

if (!$user->admin && !$user->hasRight('produit', 'creer')) {
	accessforbidden();
}

$cid = GETPOSTINT('id');
$entity = (int) $conf->entity;
$companyName = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista');

$res = $db->query("SELECT c.*, u.login AS user_login FROM ".MAIN_DB_PREFIX."maxpos_cash_closure c LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid=c.fk_user WHERE c.rowid=".$cid." AND c.entity=".$entity." LIMIT 1");
$c = $res ? $db->fetch_object($res) : null;
if (!$c) {
	echo "Cierre de caja no encontrado.";
	exit;
}

function fmtcop($v) {
	$n = round((float) $v);
	return ($n < 0 ? '-' : '') . '$ ' . number_format(abs($n), 0, ',', '.');
}

$baseNames = ['SALES' => 'Ventas totales', 'CASH' => 'Efectivo caja', 'PROFIT' => 'Utilidad bruta'];
$baseTxt = $baseNames[$c->withdraw_base] ?? $c->withdraw_base;

$movs = [];
$rM = $db->query("SELECT datetime_mov, mov_type, amount, pct_applied, concept FROM ".MAIN_DB_PREFIX."maxpos_cash_movement WHERE entity=".$entity." AND date_mov='".$db->escape($c->date_closure)."' ORDER BY rowid ASC");
while ($rM && ($om = $db->fetch_object($rM))) {
	$movs[] = $om;
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Cierre de Caja #<?php echo (int) $c->rowid; ?> — <?php echo dol_escape_htmltag($c->date_closure); ?></title>
<style>
body {
	font-family: 'Courier New', Courier, monospace;
	font-size: 13px;
	color: #111;
	background: #f1f5f9;
	margin: 0;
	padding: 14px;
}
.actions {
	max-width: 320px;
	margin: 0 auto 10px;
	display: flex;
	gap: 8px;
	justify-content: center;
}
.btn {
	border: none;
	border-radius: 6px;
	padding: 9px 14px;
	font-family: Arial, sans-serif;
	font-size: 13px;
	font-weight: 700;
	cursor: pointer;
}
.btn-print { background: #15803d; color: #fff; }
.btn-close { background: #475569; color: #fff; }
.ticket {
	width: 300px;
	margin: 0 auto;
	background: #fff;
	padding: 12px;
	border: 1px solid #cbd5e1;
	box-shadow: 0 2px 10px rgba(0,0,0,0.1);
}
.center { text-align: center; }
.right { text-align: right; }
.sep { border-top: 1px dashed #333; margin: 8px 0; }
table { width: 100%; border-collapse: collapse; }
td { padding: 2px 0; vertical-align: top; }
.big { font-size: 15px; font-weight: 700; }
@media print {
	@page { margin: 0 !important; }
	html, body {
		width: 71mm !important;
		height: auto !important;
		min-height: 0 !important;
		background: transparent !important;
		margin: 0 !important;
		padding: 0 !important;
		overflow: visible !important;
	}
	.actions { display: none !important; }
	.ticket {
		border: none !important;
		box-shadow: none !important;
		width: 71mm !important;
		max-width: 71mm !important;
		margin: 0 !important;
		padding: 1.5mm 2mm 3mm 2mm !important;
		background: transparent !important;
	}
}
</style>
</head>
<body>
<div class="actions">
	<button class="btn btn-print" id="btn-direct-closure" onclick="printClosureDirect()">⚡ Imprimir Directo (Térmica)</button>
	<button class="btn btn-close" style="background:#1d4ed8;" onclick="window.print()">🖨️ Navegador</button>
	<button class="btn btn-close" onclick="window.close()">Cerrar</button>
</div>
<script>
async function printClosureDirect() {
	var btn = document.getElementById('btn-direct-closure');
	var old = btn.textContent;
	btn.disabled = true;
	btn.textContent = '⏳ Imprimiendo...';
	try {
		var fd = new URLSearchParams();
		fd.append('action', 'print_closure');
		fd.append('token', '<?php echo currentToken(); ?>');
		fd.append('id', '<?php echo (int) $c->rowid; ?>');
		var r = await fetch('api_print.php', { method: 'POST', credentials: 'same-origin', body: fd });
		var data = await r.json();
		if (data && data.ok) {
			alert('✅ Cierre de caja enviado directo a ' + (data.printer || 'impresora térmica') + ' con corte automático.');
		} else {
			alert('⚠️ ' + ((data && data.error) || 'No se pudo imprimir directo. Usa el botón Navegador.'));
		}
	} catch (e) {
		alert('⚠️ Error enviando a impresora térmica. Usa el botón Navegador.');
	} finally {
		btn.disabled = false;
		btn.textContent = old;
	}
}
</script>
<div class="ticket">
	<div class="center">
		<div class="big"><?php echo dol_escape_htmltag($companyName); ?></div>
		<div><b>CIERRE DE CAJA (Z) #<?php echo (int) $c->rowid; ?></b></div>
		<div>Fecha caja: <?php echo dol_escape_htmltag($c->date_closure); ?></div>
		<div>Generado: <?php echo dol_escape_htmltag($c->date_creation); ?></div>
		<div>Caja: <?php echo (int) $c->terminal; ?> · Usuario: <?php echo dol_escape_htmltag($c->user_login ?: 'admin'); ?></div>
	</div>
	<div class="sep"></div>
	<table>
		<tr><td>Facturas emitidas:</td><td class="right"><b><?php echo (int) $c->invoices_count; ?></b></td></tr>
		<tr><td>Subtotal (sin IVA):</td><td class="right"><?php echo fmtcop($c->total_ht); ?></td></tr>
		<tr><td>IVA recaudado:</td><td class="right"><?php echo fmtcop($c->total_tva); ?></td></tr>
		<tr class="big"><td>TOTAL VENTAS:</td><td class="right"><?php echo fmtcop($c->sales_total); ?></td></tr>
	</table>
	<div class="sep"></div>
	<div><b>MEDIOS DE PAGO</b></div>
	<table>
		<tr><td>Efectivo:</td><td class="right"><?php echo fmtcop($c->sales_cash); ?></td></tr>
		<tr><td>Tarjeta / Datáfono:</td><td class="right"><?php echo fmtcop($c->sales_card); ?></td></tr>
		<tr><td>Transferencia:</td><td class="right"><?php echo fmtcop($c->sales_transfer); ?></td></tr>
		<?php if ((float) $c->sales_other > 0) { ?>
		<tr><td>Otros:</td><td class="right"><?php echo fmtcop($c->sales_other); ?></td></tr>
		<?php } ?>
	</table>
	<div class="sep"></div>
	<div><b>UTILIDAD Y RETIRO % DEL DÍA</b></div>
	<table>
		<tr><td>Costo vendido:</td><td class="right"><?php echo fmtcop($c->total_cost); ?></td></tr>
		<tr><td>Utilidad bruta:</td><td class="right"><b><?php echo fmtcop($c->gross_profit); ?></b></td></tr>
		<tr><td>Retiro (<?php echo (float) $c->withdraw_pct; ?>% / <?php echo dol_escape_htmltag($baseTxt); ?>):</td><td class="right"><b><?php echo fmtcop($c->withdraw_amount); ?></b></td></tr>
	</table>
	<div class="sep"></div>
	<div><b>ARQUEO DE EFECTIVO</b></div>
	<table>
		<tr><td>Base inicial:</td><td class="right"><?php echo fmtcop($c->opening_amount); ?></td></tr>
		<tr><td>+ Ventas efectivo:</td><td class="right"><?php echo fmtcop($c->sales_cash); ?></td></tr>
		<?php if ((float) $c->inflows_total > 0) { ?>
		<tr><td>+ Ingresos extra:</td><td class="right"><?php echo fmtcop($c->inflows_total); ?></td></tr>
		<?php } ?>
		<tr><td>- Gastos caja:</td><td class="right"><?php echo fmtcop($c->expenses_total); ?></td></tr>
		<tr><td>- Retiros %:</td><td class="right"><?php echo fmtcop($c->withdraw_amount); ?></td></tr>
		<tr class="big"><td>Esperado en caja:</td><td class="right"><?php echo fmtcop($c->expected_cash); ?></td></tr>
		<tr class="big"><td>Efectivo contado:</td><td class="right"><?php echo fmtcop($c->counted_cash); ?></td></tr>
		<tr class="big"><td>Diferencia:</td><td class="right"><?php echo fmtcop($c->diff_cash); ?></td></tr>
	</table>
	<?php if (!empty($movs)) { ?>
	<div class="sep"></div>
	<div><b>DETALLE MOVIMIENTOS</b></div>
	<table>
		<?php foreach ($movs as $m) { ?>
		<tr>
			<td style="font-size:11px;"><?php echo dol_escape_htmltag(substr($m->concept, 0, 24)); ?></td>
			<td class="right" style="font-size:11px;"><?php echo fmtcop($m->amount); ?></td>
		</tr>
		<?php } ?>
	</table>
	<?php } ?>
	<?php if (!empty($c->notes)) { ?>
	<div class="sep"></div>
	<div><b>Obs:</b> <?php echo dol_escape_htmltag($c->notes); ?></div>
	<?php } ?>
	<div class="sep"></div>
	<br><br>
	<div class="center">__________________________<br>Firma Cajero / Administrador</div>
	<br>
</div>
</body>
</html>
