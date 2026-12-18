<?php
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');

require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';

if (!$user->hasRight('takepos', 'run') && !$user->admin && !$user->hasRight('facture', 'lire')) {
	accessforbidden();
}

$facid = GETPOSTINT('facid');
$inv = new Facture($db);
if ($facid <= 0 || $inv->fetch($facid) <= 0) {
	echo '<!DOCTYPE html><html><body style="font-family:Arial;padding:30px;"><h2>Factura no encontrada</h2></body></html>';
	exit;
}
$inv->fetch_lines();

$soc = new Societe($db);
if ($inv->socid > 0) $soc->fetch($inv->socid);

$companyName = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista');
$companyNit = trim((string) getDolGlobalString('MAIN_INFO_SIREN', ''));
$companyAddr = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS', ''));
$companyTown = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TOWN', ''));
$companyTel = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TEL', ''));
$companyMail = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_MAIL', ''));
$companyRegime = trim((string) getDolGlobalString('MAXPOS_STORE_REGIME', ''));
$footerNote = trim((string) getDolGlobalString('TAKEPOS_FOOTER1', 'Gracias por su compra en Max Ahorro Mayorista'));
$payNote = trim((string) getDolGlobalString('MAXPOS_PAYMENT_NOTE', ''));

// Fetch payments
$payments = [];
$totalPaid = 0.0;
$totalChange = 0.0;
$rPay = $db->query("SELECT p.datep, p.pos_change, pf.amount, cp.code, cp.libelle
	FROM ".MAIN_DB_PREFIX."paiement_facture pf
	JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
	LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
	WHERE pf.fk_facture=".$facid." ORDER BY p.datep ASC, p.rowid ASC");
$payLabels = ['LIQ' => 'Efectivo (Caja)', 'CB' => 'Tarjeta / Datáfono', 'VIR' => 'Transferencia / Nequi', 'CHQ' => 'Cheque'];
while ($rPay && ($op = $db->fetch_object($rPay))) {
	$amt = (float) $op->amount;
	$chg = (float) $op->pos_change;
	$totalPaid += $amt;
	$totalChange += $chg;
	$payments[] = [
		'date' => substr((string) $op->datep, 0, 16),
		'label' => $payLabels[$op->code] ?? ($op->libelle ?: $op->code),
		'code' => (string) $op->code,
		'amount' => $amt,
		'change' => $chg,
	];
}

// Group VAT breakdown
$vatGroups = [];
foreach ($inv->lines as $ln) {
	$rateKey = (string) round((float) $ln->tva_tx, 2);
	if (!isset($vatGroups[$rateKey])) {
		$vatGroups[$rateKey] = ['rate' => (float) $ln->tva_tx, 'base' => 0.0, 'iva' => 0.0, 'ttc' => 0.0];
	}
	$vatGroups[$rateKey]['base'] += (float) $ln->total_ht;
	$vatGroups[$rateKey]['iva'] += (float) $ln->total_tva;
	$vatGroups[$rateKey]['ttc'] += (float) $ln->total_ttc;
}
ksort($vatGroups);

$isCreditNote = ((int) $inv->type === Facture::TYPE_CREDIT_NOTE);
$balance = max(0.0, round((float) $inv->total_ttc - $totalPaid, 2));
$priceListLabel = ((int) $soc->price_level === 2) ? 'Lista 2 — MAYORISTA' : 'Lista 1 — DETAL';

function inv_cop($v) {
	$n = round((float) $v);
	return ($n < 0 ? '-' : '') . '$ ' . number_format(abs($n), 0, ',', '.');
}

function inv_code128_svg($text) {
	static $patterns = [
		'212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
		'221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
		'221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
		'212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
		'231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
		'231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
		'314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
		'112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
		'111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
		'214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
		'114131','311141','411131','211412','211214','211232','2331112'
	];
	$clean = preg_replace('/[^\x20-\x7E]/', '', (string) $text);
	if ($clean === '') return '';
	$codes = [104];
	$chk = 104;
	$len = strlen($clean);
	for ($i = 0; $i < $len; $i++) {
		$v = ord($clean[$i]) - 32;
		$codes[] = $v;
		$chk += $v * ($i + 1);
	}
	$codes[] = $chk % 103;
	$codes[] = 106;
	$x = 6;
	$rects = '';
	foreach ($codes as $c) {
		$pat = $patterns[$c] ?? '212222';
		for ($j = 0; $j < strlen($pat); $j++) {
			$w = (int) $pat[$j];
			if ($j % 2 === 0) $rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="30" fill="#0f172a"/>';
			$x += $w;
		}
	}
	return '<svg viewBox="0 0 '.($x + 6).' 30" width="180" height="30" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">'.$rects.'</svg>';
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title><?php echo $isCreditNote ? 'Nota Crédito' : 'Factura de Venta'; ?> <?php echo dol_escape_htmltag($inv->ref); ?> — <?php echo dol_escape_htmltag($companyName); ?></title>
<style>
* { box-sizing: border-box; }
body {
	font-family: 'Segoe UI', Arial, sans-serif;
	background: #e2e8f0;
	margin: 0;
	padding: 18px;
	color: #0f172a;
	font-size: 13px;
}
.actions-bar {
	max-width: 840px;
	margin: 0 auto 14px;
	background: #142843;
	color: #fff;
	padding: 10px 14px;
	border-radius: 8px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 8px;
	flex-wrap: wrap;
}
.btn {
	border: none;
	border-radius: 6px;
	padding: 8px 14px;
	font-weight: 700;
	font-size: 13px;
	cursor: pointer;
	text-decoration: none;
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
.btn-green { background: #16a34a; color: #fff; }
.btn-blue { background: #2563eb; color: #fff; }
.btn-gray { background: #64748b; color: #fff; }

.sheet {
	max-width: 840px;
	margin: 0 auto;
	background: #fff;
	border-radius: 8px;
	padding: 26px 30px;
	box-shadow: 0 8px 28px rgba(15,23,42,0.14);
}
.header {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 16px;
	border-bottom: 2.5px solid #142843;
	padding-bottom: 14px;
	margin-bottom: 16px;
}
.co-name {
	font-size: 22px;
	font-weight: 900;
	color: #142843;
	margin: 0 0 4px;
}
.co-meta {
	font-size: 12px;
	color: #334155;
	line-height: 1.5;
}
.doc-box {
	border: 2px solid #142843;
	border-radius: 8px;
	padding: 10px 14px;
	text-align: center;
	min-width: 230px;
	background: #f8fafc;
}
.doc-type {
	font-size: 11px;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0.7px;
	color: <?php echo $isCreditNote ? '#dc2626' : '#1f3b5c'; ?>;
}
.doc-ref {
	font-size: 19px;
	font-weight: 900;
	color: #0f172a;
	margin: 2px 0 6px;
}
.info-grid {
	display: grid;
	grid-template-columns: 1.35fr 1fr;
	gap: 12px;
	margin-bottom: 16px;
}
.info-card {
	border: 1px solid #cbd5e1;
	border-radius: 6px;
	padding: 10px 12px;
	background: #f8fafc;
	font-size: 12.5px;
	line-height: 1.55;
}
.info-card h4 {
	margin: 0 0 4px;
	font-size: 11px;
	text-transform: uppercase;
	color: #475569;
	letter-spacing: 0.5px;
}
table {
	width: 100%;
	border-collapse: collapse;
}
.items-tbl th {
	background: #142843;
	color: #fff;
	padding: 8px 8px;
	font-size: 12px;
	text-align: left;
}
.items-tbl td {
	padding: 7px 8px;
	border-bottom: 1px solid #e2e8f0;
	font-size: 12.5px;
}
.items-tbl tr:nth-child(even) td { background: #f8fafc; }
.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.summary-grid {
	display: grid;
	grid-template-columns: 1.25fr 1fr;
	gap: 16px;
	margin-top: 16px;
	align-items: start;
}
.mini-tbl th {
	background: #f1f5f9;
	color: #334155;
	padding: 5px 7px;
	font-size: 11.5px;
	border: 1px solid #cbd5e1;
	text-align: left;
}
.mini-tbl td {
	padding: 5px 7px;
	font-size: 12px;
	border: 1px solid #cbd5e1;
}
.totals-box {
	border: 1.5px solid #cbd5e1;
	border-radius: 8px;
	overflow: hidden;
}
.tot-row {
	display: flex;
	justify-content: space-between;
	padding: 7px 12px;
	border-bottom: 1px solid #e2e8f0;
	font-size: 13px;
}
.tot-row.grand {
	background: #142843;
	color: #fff;
	font-size: 18px;
	font-weight: 900;
	border-bottom: none;
}
.status-pill {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 12px;
	font-size: 11px;
	font-weight: 800;
}
.st-paid { background: #dcfce7; color: #166534; }
.st-credit { background: #fee2e2; color: #991b1b; }
.signatures {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 40px;
	margin-top: 34px;
	padding-top: 10px;
}
.sig-line {
	border-top: 1px solid #64748b;
	padding-top: 5px;
	text-align: center;
	font-size: 11.5px;
	color: #475569;
}
.footer {
	margin-top: 18px;
	text-align: center;
	font-size: 11.5px;
	color: #475569;
	border-top: 1px dashed #cbd5e1;
	padding-top: 10px;
}
@media print {
	@page { size: letter; margin: 10mm; }
	body { background: #fff; padding: 0; }
	.actions-bar { display: none !important; }
	.sheet { box-shadow: none; padding: 0; max-width: 100%; border-radius: 0; }
}
</style>
</head>
<body>

<div class="actions-bar">
	<div><b>📄 <?php echo $isCreditNote ? 'Nota Crédito' : 'Factura Normal (Carta)'; ?></b> — <?php echo dol_escape_htmltag($inv->ref); ?></div>
	<div style="display:flex;gap:8px;flex-wrap:wrap;">
		<button class="btn btn-green" onclick="window.print()">🖨️ Imprimir / Guardar PDF</button>
		<a class="btn btn-blue" href="<?php echo DOL_URL_ROOT; ?>/takepos/receipt.php?facid=<?php echo $facid; ?>&forcenoautoopen=1" target="_blank">🧾 Ver Tirilla 80mm</a>
		<button class="btn btn-gray" onclick="window.close()">Cerrar</button>
	</div>
</div>

<div class="sheet">
	<div class="header">
		<div>
			<div class="co-name"><?php echo dol_escape_htmltag($companyName); ?></div>
			<div class="co-meta">
				<?php if ($companyNit !== '') echo '<b>NIT:</b> '.dol_escape_htmltag($companyNit).'<br>'; ?>
				<?php if ($companyAddr !== '' || $companyTown !== '') echo dol_escape_htmltag(trim($companyAddr.($companyTown ? ' — '.$companyTown : ''))).'<br>'; ?>
				<?php if ($companyTel !== '') echo '<b>Teléfono:</b> '.dol_escape_htmltag($companyTel).' &nbsp; '; ?>
				<?php if ($companyMail !== '') echo '<b>Correo:</b> '.dol_escape_htmltag($companyMail); ?>
				<?php if ($companyTel !== '' || $companyMail !== '') echo '<br>'; ?>
				<?php if ($companyRegime !== '') echo dol_escape_htmltag($companyRegime); ?>
			</div>
		</div>
		<div class="doc-box">
			<div class="doc-type"><?php echo $isCreditNote ? 'Nota Crédito / Devolución' : 'Factura de Venta'; ?></div>
			<div class="doc-ref"><?php echo dol_escape_htmltag($inv->ref); ?></div>
			<div><?php echo inv_code128_svg($inv->ref); ?></div>
		</div>
	</div>

	<div class="info-grid">
		<div class="info-card">
			<h4>Datos del Cliente</h4>
			<b><?php echo dol_escape_htmltag($soc->name ?: 'Consumidor Final'); ?></b><br>
			<?php if (!empty($soc->idprof1)) echo 'NIT / Cédula: <b>'.dol_escape_htmltag($soc->idprof1).'</b><br>'; ?>
			<?php if (!empty($soc->phone)) echo 'Teléfono: '.dol_escape_htmltag($soc->phone).'<br>'; ?>
			<?php if (!empty($soc->address)) echo 'Dirección: '.dol_escape_htmltag($soc->address); ?>
		</div>
		<div class="info-card">
			<h4>Detalles del Documento</h4>
			Fecha: <b><?php echo dol_print_date($inv->date, 'day'); ?></b><br>
			Tarifa aplicada: <b><?php echo $priceListLabel; ?></b><br>
			Estado:
			<?php if ($isCreditNote) { ?>
				<span class="status-pill st-credit">NOTA CRÉDITO / ANULACIÓN</span>
			<?php } elseif ((int) $inv->paye === 1 || $balance <= 0.01) { ?>
				<span class="status-pill st-paid">PAGADA</span>
			<?php } else { ?>
				<span class="status-pill st-credit">CRÉDITO / SALDO <?php echo inv_cop($balance); ?></span>
			<?php } ?>
		</div>
	</div>

	<table class="items-tbl">
		<thead>
			<tr>
				<th style="width:76px;">Código</th>
				<th>Descripción del Producto</th>
				<th class="num" style="width:68px;">Cant.</th>
				<th class="num" style="width:110px;">V. Unitario</th>
				<th class="num" style="width:62px;">IVA</th>
				<th class="num" style="width:115px;">Total</th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($inv->lines as $ln) {
				$qty = (float) $ln->qty;
				$unitTtc = (abs($qty) > 0.0001) ? ((float) $ln->total_ttc / $qty) : (float) $ln->subprice;
				$name = !empty($ln->product_label) ? $ln->product_label : $ln->desc;
				$refP = !empty($ln->product_ref) ? $ln->product_ref : '—';
			?>
			<tr>
				<td><b><?php echo dol_escape_htmltag($refP); ?></b></td>
				<td><?php echo dol_escape_htmltag($name); ?></td>
				<td class="num"><?php echo rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.'); ?></td>
				<td class="num"><?php echo inv_cop($unitTtc); ?></td>
				<td class="num"><?php echo round((float) $ln->tva_tx, 1); ?>%</td>
				<td class="num"><b><?php echo inv_cop($ln->total_ttc); ?></b></td>
			</tr>
			<?php } ?>
		</tbody>
	</table>

	<div class="summary-grid">
		<div>
			<table class="mini-tbl" style="margin-bottom:10px;">
				<thead>
					<tr>
						<th>Tarifa IVA</th>
						<th class="num">Base Gravable</th>
						<th class="num">Valor IVA</th>
						<th class="num">Total</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($vatGroups as $vg) { ?>
					<tr>
						<td>IVA <?php echo round($vg['rate'], 1); ?>%</td>
						<td class="num"><?php echo inv_cop($vg['base']); ?></td>
						<td class="num"><?php echo inv_cop($vg['iva']); ?></td>
						<td class="num"><b><?php echo inv_cop($vg['ttc']); ?></b></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>

			<?php if (!empty($payments)) { ?>
			<table class="mini-tbl">
				<thead>
					<tr>
						<th>Forma de Pago</th>
						<th>Fecha</th>
						<th class="num">Valor</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($payments as $p) { ?>
					<tr>
						<td><?php echo dol_escape_htmltag($p['label']); ?></td>
						<td><?php echo dol_escape_htmltag($p['date']); ?></td>
						<td class="num"><b><?php echo inv_cop($p['code'] === 'LIQ' && $p['change'] > 0 ? ($p['amount'] + $p['change']) : $p['amount']); ?></b></td>
					</tr>
					<?php if ($p['code'] === 'LIQ' && $p['change'] > 0) { ?>
					<tr>
						<td colspan="2" style="text-align:right;"><i>Vuelto / Cambio entregado:</i></td>
						<td class="num"><b><?php echo inv_cop($p['change']); ?></b></td>
					</tr>
					<?php } ?>
					<?php } ?>
				</tbody>
			</table>
			<?php } ?>
		</div>

		<div class="totals-box">
			<div class="tot-row"><span>Subtotal (Base antes de IVA)</span><b><?php echo inv_cop($inv->total_ht); ?></b></div>
			<div class="tot-row"><span>Total IVA</span><b><?php echo inv_cop($inv->total_tva); ?></b></div>
			<div class="tot-row grand"><span>TOTAL <?php echo $isCreditNote ? 'DEVOLUCIÓN' : 'A PAGAR'; ?></span><span><?php echo inv_cop($inv->total_ttc); ?></span></div>
			<?php if (!$isCreditNote && $balance > 0.01) { ?>
			<div class="tot-row" style="background:#fef2f2;color:#991b1b;"><span>Saldo Pendiente (Crédito)</span><b><?php echo inv_cop($balance); ?></b></div>
			<?php } ?>
		</div>
	</div>

	<?php if (!empty($inv->note_public)) { ?>
	<div style="margin-top:12px;padding:8px 10px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:6px;font-size:12px;">
		<b>Observaciones:</b> <?php echo nl2br(dol_escape_htmltag($inv->note_public)); ?>
	</div>
	<?php } ?>

	<div class="signatures">
		<div class="sig-line">Entregado / Facturado por — <?php echo dol_escape_htmltag($companyName); ?></div>
		<div class="sig-line">Recibido a satisfacción (Firma y C.C. / NIT)</div>
	</div>

	<div class="footer">
		<div><b><?php echo nl2br(dol_escape_htmltag($footerNote)); ?></b></div>
		<?php if ($payNote !== '') { ?>
		<div style="margin-top:4px;"><?php echo nl2br(dol_escape_htmltag($payNote)); ?></div>
		<?php } ?>
	</div>
</div>

</body>
</html>
