<?php
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');

require '../../main.inc.php';

if (!$user->admin && !$user->hasRight('produit', 'creer')) {
	accessforbidden();
}

$entity = (int) $conf->entity;
$companyName = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista');
$idsRaw = (string) GETPOST('ids', 'alphanohtml');
$groupId = GETPOSTINT('group_id');
$limit = min(120, max(1, GETPOSTINT('limit') ?: 48));

$where = ["p.entity=".$entity, "p.tosell=1"];
if ($idsRaw !== '') {
	$idList = array_filter(array_map('intval', explode(',', $idsRaw)), function($x) { return $x > 0; });
	if (!empty($idList)) {
		$where[] = "p.rowid IN (".implode(',', $idList).")";
	}
} elseif ($groupId > 0) {
	$where[] = "EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."categorie_product cp LEFT JOIN ".MAIN_DB_PREFIX."categorie c ON c.rowid=cp.fk_categorie WHERE cp.fk_product=p.rowid AND (c.rowid=".$groupId." OR c.fk_parent=".$groupId."))";
}

$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.price_ttc AS detal_ttc, p.fk_unit,
	(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayor_ttc
	FROM ".MAIN_DB_PREFIX."product p
	WHERE ".implode(' AND ', $where)."
	ORDER BY p.label ASC LIMIT ".$limit;
$res = $db->query($sql);
$items = [];
while ($res && ($o = $db->fetch_object($res))) {
	$items[] = $o;
}

// Lightweight self-contained Code 128B SVG renderer (100% offline, crisp vector bars)
function renderCode128Svg($text) {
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
	if ($clean === '') $clean = '0000';
	$codes = [104]; // Start B
	$checksum = 104;
	$len = strlen($clean);
	for ($i = 0; $i < $len; $i++) {
		$v = ord($clean[$i]) - 32;
		$codes[] = $v;
		$checksum += $v * ($i + 1);
	}
	$codes[] = $checksum % 103;
	$codes[] = 106; // Stop

	$x = 6;
	$rects = '';
	foreach ($codes as $c) {
		$pat = $patterns[$c] ?? '212222';
		for ($j = 0; $j < strlen($pat); $j++) {
			$w = (int) $pat[$j];
			if ($j % 2 === 0) {
				$rects .= '<rect x="'.$x.'" y="0" width="'.$w.'" height="30" fill="#000"/>';
			}
			$x += $w;
		}
	}
	$totalW = $x + 6;
	return '<svg viewBox="0 0 '.$totalW.' 30" width="100%" height="28" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">'.$rects.'</svg>';
}

function fmtp($v) {
	return '$ '.number_format(round((float) $v), 0, ',', '.');
}
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Etiquetas / Habladores de Precio — <?php echo dol_escape_htmltag($companyName); ?></title>
<style>
body {
	font-family: Arial, sans-serif;
	background: #f1f5f9;
	margin: 0;
	padding: 16px;
	color: #111;
}
.bar {
	max-width: 960px;
	margin: 0 auto 14px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	background: #142843;
	color: #fff;
	padding: 10px 14px;
	border-radius: 8px;
}
.btn {
	border: none;
	border-radius: 6px;
	padding: 8px 14px;
	font-weight: 700;
	cursor: pointer;
	font-size: 13px;
}
.btn-print { background: #16a34a; color: #fff; }
.btn-close { background: #64748b; color: #fff; }
.grid {
	max-width: 960px;
	margin: 0 auto;
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 8px;
}
.tag {
	background: #fff;
	border: 1.5px solid #1e293b;
	border-radius: 6px;
	padding: 8px 10px;
	page-break-inside: avoid;
	display: flex;
	flex-direction: column;
	justify-content: space-between;
	min-height: 122px;
}
.tag-store {
	font-size: 9px;
	font-weight: 800;
	color: #1f3b5c;
	text-transform: uppercase;
	display: flex;
	justify-content: space-between;
}
.tag-name {
	font-size: 12px;
	font-weight: 800;
	line-height: 1.2;
	margin: 4px 0;
	min-height: 28px;
	overflow: hidden;
}
.tag-prices {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	border-top: 1px dashed #cbd5e1;
	border-bottom: 1px dashed #cbd5e1;
	padding: 4px 0;
	margin-bottom: 4px;
}
.price-detal {
	font-size: 22px;
	font-weight: 900;
	color: #000;
}
.price-mayor {
	font-size: 11px;
	font-weight: 800;
	color: #15803d;
	text-align: right;
}
.tag-bar {
	text-align: center;
}
.tag-code {
	font-family: monospace;
	font-size: 10px;
	letter-spacing: 1px;
}
@media print {
	@page { margin: 8mm; }
	body { background: #fff; padding: 0; }
	.bar { display: none !important; }
	.grid { max-width: 100%; gap: 5px; }
}
</style>
</head>
<body>
<div class="bar">
	<div><b>🏷️ Habladores / Etiquetas de Precio</b> — <?php echo count($items); ?> etiqueta(s) listas</div>
	<div style="display:flex;gap:8px;">
		<button class="btn btn-print" onclick="window.print()">🖨️ Imprimir Etiquetas</button>
		<button class="btn btn-close" onclick="window.close()">Cerrar</button>
	</div>
</div>
<div class="grid">
	<?php foreach ($items as $p) {
		$bar = trim((string) ($p->barcode ?: $p->ref));
		$detal = (float) $p->detal_ttc;
		$mayor = $p->mayor_ttc !== null ? (float) $p->mayor_ttc : $detal;
		$unitTxt = ((int) $p->fk_unit === 2) ? '/ kg' : '';
	?>
	<div class="tag">
		<div class="tag-store">
			<span><?php echo dol_escape_htmltag($companyName); ?></span>
			<span>COD: <?php echo dol_escape_htmltag($p->ref); ?></span>
		</div>
		<div class="tag-name"><?php echo dol_escape_htmltag($p->label); ?></div>
		<div class="tag-prices">
			<div class="price-detal"><?php echo fmtp($detal); ?> <span style="font-size:11px;font-weight:700;"><?php echo $unitTxt; ?></span></div>
			<?php if ($mayor > 0 && abs($mayor - $detal) >= 1) { ?>
			<div class="price-mayor">MAYORISTA<br><?php echo fmtp($mayor); ?></div>
			<?php } ?>
		</div>
		<div class="tag-bar">
			<?php echo renderCode128Svg($bar); ?>
			<div class="tag-code"><?php echo dol_escape_htmltag($bar); ?></div>
		</div>
	</div>
	<?php } ?>
</div>
</body>
</html>
