<?php
/**
 * MaxPOS Direct Thermal ESC/POS Printer API (Windows winspool RAW — POS-80C / 80mm / 58mm)
 * Sends exact binary ESC/POS receipts with hardware auto-cut and zero roll waste.
 */

if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');

require '../../main.inc.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

header('Content-Type: application/json; charset=utf-8');

if (!$user->hasRight('takepos', 'run') && !$user->admin && !$user->hasRight('facture', 'lire')) {
	http_response_code(403);
	echo json_encode(['ok' => false, 'error' => 'Sin permisos para imprimir.']);
	exit;
}

$action = GETPOST('action', 'aZ09');

function maxpos_pr_json($arr) {
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit;
}

function maxpos_pr_cop($val) {
	$num = round((float) $val);
	return ($num < 0 ? '-' : '').'$ '.number_format(abs($num), 0, ',', '.');
}

function maxpos_pr_qty($q) {
	$f = (float) $q;
	if (abs($f - round($f)) < 0.0005) {
		return number_format(round($f), 0, ',', '.');
	}
	return rtrim(rtrim(number_format($f, 3, ',', '.'), '0'), ',');
}

/**
 * Convert UTF-8 Spanish text to clean CP850 bytes for ESC/POS thermal printers (ESC t 2).
 */
function maxpos_pr_cp850($str) {
	$str = (string) $str;
	// Replace common Unicode typography with crisp printable equivalents
	$str = str_replace(
		['—', '–', '·', '×', '“', '”', '‘', '’', '…', '€', "\xC2\xA0"],
		['-', '-', '-', 'x', '"', '"', "'", "'", '...', 'EUR', ' '],
		$str
	);
	if (function_exists('iconv')) {
		$conv = @iconv('UTF-8', 'CP850//TRANSLIT//IGNORE', $str);
		if ($conv !== false) return $conv;
	}
	// Fallback pure ASCII mapping
	$map = [
		'Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ñ'=>'N','Ü'=>'U',
		'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u',
		'¡'=>'!','¿'=>'?','°'=>'o'
	];
	$ascii = strtr($str, $map);
	return preg_replace('/[^\x20-\x7E\r\n]/', ' ', $ascii);
}

/**
 * Pad left & right text to exact thermal column width (UTF-8 aware).
 */
function maxpos_pr_lr($left, $right, $cols) {
	$l = rtrim((string) $left);
	$r = trim((string) $right);
	$lenL = function_exists('mb_strlen') ? mb_strlen($l, 'UTF-8') : strlen($l);
	$lenR = function_exists('mb_strlen') ? mb_strlen($r, 'UTF-8') : strlen($r);
	if ($lenL + 1 + $lenR > $cols) {
		$maxL = max(4, $cols - $lenR - 1);
		$l = function_exists('mb_substr') ? mb_substr($l, 0, $maxL, 'UTF-8') : substr($l, 0, $maxL);
		$lenL = function_exists('mb_strlen') ? mb_strlen($l, 'UTF-8') : strlen($l);
	}
	$spaces = max(1, $cols - $lenL - $lenR);
	return $l.str_repeat(' ', $spaces).$r;
}

/**
 * Wrap long lines cleanly to column width.
 */
function maxpos_pr_wrap($text, $cols) {
	$text = trim(preg_replace('/\s+/', ' ', (string) $text));
	if ($text === '') return [];
	$words = explode(' ', $text);
	$lines = [];
	$cur = '';
	foreach ($words as $w) {
		$wLen = function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') : strlen($w);
		$cLen = function_exists('mb_strlen') ? mb_strlen($cur, 'UTF-8') : strlen($cur);
		if ($cur === '') {
			while ($wLen > $cols) {
				$lines[] = function_exists('mb_substr') ? mb_substr($w, 0, $cols, 'UTF-8') : substr($w, 0, $cols);
				$w = function_exists('mb_substr') ? mb_substr($w, $cols, null, 'UTF-8') : substr($w, $cols);
				$wLen = function_exists('mb_strlen') ? mb_strlen($w, 'UTF-8') : strlen($w);
			}
			$cur = $w;
		} elseif ($cLen + 1 + $wLen <= $cols) {
			$cur .= ' '.$w;
		} else {
			$lines[] = $cur;
			$cur = $w;
		}
	}
	if ($cur !== '') $lines[] = $cur;
	return $lines;
}

function maxpos_pr_list_windows() {
	$ps1 = __DIR__.DIRECTORY_SEPARATOR.'escpos_send.ps1';
	if (!file_exists($ps1) || stripos(PHP_OS_FAMILY, 'Win') === false) {
		return ['ok' => false, 'printers' => [], 'error' => 'Impresión directa solo disponible en Windows'];
	}
	$cmd = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File '.escapeshellarg($ps1).' -ListPrinters 2>&1';
	$out = [];
	$rc = 0;
	@exec($cmd, $out, $rc);
	$raw = trim(implode("\n", $out));
	$decoded = json_decode($raw, true);
	if (is_array($decoded) && isset($decoded['ok'])) {
		// Ensure printers is always a list (PowerShell ConvertTo-Json turns 1-element arrays into object in some versions)
		if (isset($decoded['printers']) && is_array($decoded['printers']) && isset($decoded['printers']['name'])) {
			$decoded['printers'] = [$decoded['printers']];
		}
		return $decoded;
	}
	return ['ok' => false, 'printers' => [], 'error' => 'No se pudieron consultar impresoras: '.$raw];
}

function maxpos_pr_send_raw($printerName, $rawBytes, $docName = 'MaxPOS Ticket') {
	$ps1 = __DIR__.DIRECTORY_SEPARATOR.'escpos_send.ps1';
	if (!file_exists($ps1) || stripos(PHP_OS_FAMILY, 'Win') === false) {
		return ['ok' => false, 'error' => 'Impresión directa solo disponible en Windows'];
	}
	$tmpFile = tempnam(sys_get_temp_dir(), 'mpos_');
	if (!$tmpFile) {
		return ['ok' => false, 'error' => 'No se pudo crear archivo temporal de impresión'];
	}
	file_put_contents($tmpFile, $rawBytes);
	$cmd = 'powershell.exe -NoProfile -ExecutionPolicy Bypass -File '.escapeshellarg($ps1)
		.' -PrinterName '.escapeshellarg($printerName)
		.' -FilePath '.escapeshellarg($tmpFile)
		.' -DocName '.escapeshellarg($docName).' 2>&1';
	$out = [];
	$rc = 0;
	@exec($cmd, $out, $rc);
	@unlink($tmpFile);
	$raw = trim(implode("\n", $out));
	$decoded = json_decode($raw, true);
	if (is_array($decoded) && isset($decoded['ok'])) {
		return $decoded;
	}
	return ['ok' => false, 'error' => $raw !== '' ? $raw : 'Error enviando datos a la impresora'];
}

function maxpos_pr_get_config($autoDetect = true) {
	$printer = trim((string) getDolGlobalString('MAXPOS_THERMAL_PRINTER', ''));
	$cols = (int) getDolGlobalInt('MAXPOS_THERMAL_COLS', 48);
	if ($cols < 30 || $cols > 64) $cols = 48;
	$cut = (int) getDolGlobalString('MAXPOS_THERMAL_CUT', '1');
	$drawer = (int) getDolGlobalString('MAXPOS_THERMAL_DRAWER', '0');
	$enabled = getDolGlobalString('MAXPOS_THERMAL_ENABLED', '');

	$printers = [];
	if ($autoDetect || $printer === '') {
		$res = maxpos_pr_list_windows();
		if (!empty($res['printers'])) {
			$printers = $res['printers'];
			if ($printer === '') {
				foreach ($printers as $p) {
					if (!empty($p['is_thermal'])) {
						$printer = (string) $p['name'];
						break;
					}
				}
			}
		}
	}
	$isEnabled = ($enabled === '') ? ($printer !== '') : ((int) $enabled === 1);

	return [
		'printer' => $printer,
		'cols' => $cols,
		'cut' => $cut ? 1 : 0,
		'drawer' => $drawer ? 1 : 0,
		'enabled' => $isEnabled ? 1 : 0,
		'printers' => $printers,
	];
}

// ===== ACTION: list_printers =====
if ($action === 'list_printers') {
	$cfg = maxpos_pr_get_config(true);
	maxpos_pr_json(['ok' => true, 'config' => $cfg]);
}

// ===== ACTION: save_printer_config =====
if ($action === 'save_printer_config') {
	if (!$user->admin) {
		http_response_code(403);
		maxpos_pr_json(['ok' => false, 'error' => 'Solo el administrador puede cambiar la impresora térmica.']);
	}
	$printer = trim((string) GETPOST('printer', 'restricthtml'));
	$cols = GETPOSTINT('cols');
	if (!in_array($cols, [32, 42, 48], true)) $cols = 48;
	$cut = GETPOSTINT('cut') ? '1' : '0';
	$drawer = GETPOSTINT('drawer') ? '1' : '0';
	$enabled = GETPOSTINT('enabled') ? '1' : '0';

	dolibarr_set_const($db, 'MAXPOS_THERMAL_PRINTER', $printer, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'MAXPOS_THERMAL_COLS', (string) $cols, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'MAXPOS_THERMAL_CUT', $cut, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'MAXPOS_THERMAL_DRAWER', $drawer, 'chaine', 0, '', $conf->entity);
	dolibarr_set_const($db, 'MAXPOS_THERMAL_ENABLED', $enabled, 'chaine', 0, '', $conf->entity);

	maxpos_pr_json(['ok' => true, 'message' => 'Configuración de impresora térmica guardada.']);
}

// ===== ACTION: print_test =====
if ($action === 'print_test') {
	$cfg = maxpos_pr_get_config(true);
	$printer = trim((string) GETPOST('printer', 'restricthtml')) ?: $cfg['printer'];
	if ($printer === '') {
		maxpos_pr_json(['ok' => false, 'error' => 'No hay ninguna impresora térmica seleccionada.']);
	}
	$cols = $cfg['cols'];
	$sep = str_repeat('=', $cols);
	$dash = str_repeat('-', $cols);

	$buf = "\x1B\x40"; // ESC @ init
	$buf .= "\x1B\x74\x02"; // CP850
	$buf .= "\x1B\x61\x01"; // Center
	$buf .= "\x1B\x45\x01\x1D\x21\x11"; // Bold + Double W/H
	$buf .= maxpos_pr_cp850(strtoupper(getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'MAX AHORRO MAYORISTA')))."\n";
	$buf .= "\x1D\x21\x00\x1B\x45\x00";
	$buf .= maxpos_pr_cp850("PRUEBA DE IMPRESION DIRECTA ESC/POS")."\n";
	$buf .= $sep."\n";
	$buf .= "\x1B\x61\x00"; // Left
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Impresora:", $printer, $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Ancho papel:", ($cols >= 48 ? "80mm (48 col)" : "58mm ($cols col)"), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Fecha / Hora:", date('d/m/Y h:i A'), $cols))."\n";
	$buf .= $dash."\n";
	$buf .= "\x1B\x61\x01";
	$buf .= maxpos_pr_cp850("Corte automatico OK - Sin desperdicio de rollo")."\n";
	$buf .= "\n\n\n\n";
	if ($cfg['cut']) $buf .= "\x1D\x56\x42\x00";
	if ($cfg['drawer']) $buf .= "\x1B\x70\x00\x19\xFA";

	if (GETPOSTINT('dry_run') === 1) {
		maxpos_pr_json(['ok' => true, 'dry_run' => true, 'printer' => $printer, 'bytes' => strlen($buf)]);
	}
	$res = maxpos_pr_send_raw($printer, $buf, 'MaxPOS Test');
	maxpos_pr_json($res);
}

// ===== ACTION: print_receipt =====
if ($action === 'print_receipt') {
	$facid = GETPOSTINT('facid');
	$gift = GETPOSTINT('gift');
	$dryRun = (GETPOSTINT('dry_run') === 1);
	if ($facid <= 0) {
		maxpos_pr_json(['ok' => false, 'error' => 'ID de factura inválido.']);
	}

	$object = new Facture($db);
	if ($object->fetch($facid) <= 0 || !in_array($object->entity, explode(',', getEntity('invoice')))) {
		maxpos_pr_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	}
	if (empty($object->lines)) {
		$object->fetch_lines();
	}

	$cfg = maxpos_pr_get_config(true);
	$printer = trim((string) GETPOST('printer', 'restricthtml')) ?: $cfg['printer'];
	if (!$dryRun && $printer === '') {
		maxpos_pr_json(['ok' => false, 'error' => 'No hay impresora térmica configurada. Ve a Admin → Negocio o usa Imprimir Navegador.']);
	}

	$cols = $cfg['cols'];
	$sepEq = str_repeat('=', $cols);
	$sepDash = str_repeat('-', $cols);

	// Store info
	$storeName = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_NOM', $mysoc->name ?: 'Max Ahorro Mayorista'));
	$nitStore = trim((string) getDolGlobalString('MAIN_INFO_SIREN', ''));
	$addrStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS', ''));
	$townStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TOWN', ''));
	$telStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TEL', ''));
	$regStore = trim((string) getDolGlobalString('MAXPOS_STORE_REGIME', ''));
	$payNoteStore = trim((string) getDolGlobalString('MAXPOS_PAYMENT_NOTE', ''));
	$footerFinal = trim((string) getDolGlobalString('TAKEPOS_FOOTER1', getDolGlobalString('TAKEPOS_FOOTER', 'Gracias por su compra en '.$storeName)));

	// Customer
	$soc = new Societe($db);
	if ($object->socid > 0) $soc->fetch($object->socid);
	$customerName = !empty($soc->name) ? $soc->name : 'Consumidor Final';
	$customerNit = !empty($soc->idprof1) ? trim((string) $soc->idprof1) : '';
	$priceListLabel = ((int) $soc->price_level === 2) ? 'Lista 2 (MAYORISTA)' : 'Lista 1 (DETAL)';

	// Cashier
	$cashierName = '';
	$authorUid = !empty($object->user_creation_id) ? (int) $object->user_creation_id : (!empty($object->user_author_id) ? (int) $object->user_author_id : 0);
	if ($authorUid > 0) {
		$uAuth = new User($db);
		if ($uAuth->fetch($authorUid) > 0) {
			$cashierName = trim($uAuth->getFullName($langs)) ?: (string) $uAuth->login;
		}
	}
	if ($cashierName === '') $cashierName = trim($user->getFullName($langs)) ?: (string) $user->login;

	$terminalNum = $object->pos_source ? $object->pos_source : '1';
	$terminalLabel = trim((string) getDolGlobalString('TAKEPOS_TERMINAL_NAME_'.$terminalNum, 'Caja '.$terminalNum));
	$isCreditNote = ((int) $object->type === Facture::TYPE_CREDIT_NOTE);

	// Payments
	$paymentRows = [];
	$totalPaid = 0.0;
	$lastPayRaw = '';
	$payMethodLabels = ['LIQ' => 'Efectivo', 'CB' => 'Tarjeta / Datafono', 'VIR' => 'Transf. / Nequi', 'CHQ' => 'Cheque'];
	$sqlPay = "SELECT p.pos_change, p.datep, pf.amount, cp.code, cp.libelle
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE pf.fk_facture=".(int) $facid." ORDER BY p.datep ASC, p.rowid ASC";
	$resPay = $db->query($sqlPay);
	while ($resPay && ($rp = $db->fetch_object($resPay))) {
		$applied = (float) $rp->amount;
		$chg = ($rp->code === 'LIQ' && (float) $rp->pos_change > 0) ? (float) $rp->pos_change : 0.0;
		$paymentRows[] = [
			'code' => (string) $rp->code,
			'label' => $payMethodLabels[$rp->code] ?? ($rp->libelle ?: $rp->code),
			'received' => $applied + $chg,
			'change' => $chg,
		];
		$totalPaid += $applied;
		if (!empty($rp->datep)) $lastPayRaw = (string) $rp->datep;
	}

	$invDateStr = $object->date ? date('d/m/Y', (int) $object->date) : date('d/m/Y');
	if ($lastPayRaw !== '' && ($tsPay = strtotime($lastPayRaw)) !== false) {
		$invTimeStr = date('h:i A', $tsPay);
	} elseif (!empty($object->date_creation)) {
		$invTimeStr = date('h:i A', (int) $object->date_creation);
	} else {
		$invTimeStr = date('h:i A');
	}

	$balanceDue = (!$isCreditNote && $object->status != Facture::STATUS_DRAFT)
		? max(0.0, round((float) $object->total_ttc - $totalPaid, 2))
		: 0.0;

	// Build ESC/POS binary buffer + plain text preview
	$ESC_INIT   = "\x1B\x40";
	$ESC_CP850  = "\x1B\x74\x02";
	$ALIGN_L    = "\x1B\x61\x00";
	$ALIGN_C    = "\x1B\x61\x01";
	$BOLD_ON    = "\x1B\x45\x01";
	$BOLD_OFF   = "\x1B\x45\x00";
	$SIZE_NORM  = "\x1D\x21\x00";
	$SIZE_TALL  = "\x1D\x21\x01"; // Double height (fits full 48 chars!)
	$SIZE_BIG   = "\x1D\x21\x11"; // Double width & height (24 chars on 80mm)

	$buf = $ESC_INIT.$ESC_CP850;
	$preview = [];

	$addLine = function($txt, $align = 'L', $bold = false, $size = 'N') use (&$buf, &$preview, $ALIGN_L, $ALIGN_C, $BOLD_ON, $BOLD_OFF, $SIZE_NORM, $SIZE_TALL, $SIZE_BIG) {
		$buf .= ($align === 'C' ? $ALIGN_C : $ALIGN_L);
		if ($bold) $buf .= $BOLD_ON;
		if ($size === 'B') $buf .= $SIZE_BIG;
		elseif ($size === 'T') $buf .= $SIZE_TALL;
		$buf .= maxpos_pr_cp850($txt)."\n";
		if ($size !== 'N') $buf .= $SIZE_NORM;
		if ($bold) $buf .= $BOLD_OFF;
		$preview[] = $txt;
	};

	// 1. Header
	$titleSize = (strlen($storeName) <= ($cols / 2)) ? 'B' : 'T';
	$addLine(strtoupper($storeName), 'C', true, $titleSize);
	if ($nitStore !== '') $addLine('NIT: '.$nitStore, 'C');
	if ($addrStore !== '' || $townStore !== '') {
		foreach (maxpos_pr_wrap(trim($addrStore.($townStore ? ' - '.$townStore : '')), $cols) as $al) {
			$addLine($al, 'C');
		}
	}
	if ($telStore !== '') $addLine('Tel: '.$telStore, 'C');
	if ($regStore !== '') {
		foreach (maxpos_pr_wrap($regStore, $cols) as $rl) $addLine($rl, 'C');
	}
	$addLine($sepEq, 'L');

	// 2. Document Title & Ref
	$docTitle = $isCreditNote ? 'NOTA CREDITO / DEVOLUCION' : ($gift == 1 ? 'COMPROBANTE DE REGALO' : 'FACTURA DE VENTA POS');
	$addLine($docTitle, 'C', true);
	$addLine((string) $object->ref, 'C', true, 'T');

	if ($isCreditNote) $addLine('*** ANULACION / NOTA CREDITO ***', 'C', true);
	elseif ($object->status == Facture::STATUS_DRAFT) $addLine('*** RECIBO PROVISIONAL (SIN PAGAR) ***', 'C', true);
	elseif ($balanceDue > 0.01) $addLine('*** VENTA A CREDITO / FIADO ***', 'C', true);
	elseif ((int) $object->pos_print_counter >= 1 && !$dryRun) $addLine('*** COPIA / REIMPRESION ***', 'C', true);

	// 3. Metadata
	$addLine(maxpos_pr_lr('Fecha / Hora:', $invDateStr.' '.$invTimeStr, $cols));
	$addLine(maxpos_pr_lr('Caja / Cajero:', $terminalLabel.' - '.$cashierName, $cols));
	$addLine(maxpos_pr_lr('Cliente:', $customerName, $cols));
	$invNoteName = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($object->note_public ?? ''))));
	if ($invNoteName !== '') {
		$addLine(maxpos_pr_lr('Nombre/Ped:', $invNoteName, $cols), 'L', true);
	}
	if ($customerNit !== '') $addLine(maxpos_pr_lr('NIT / C.C.:', $customerNit, $cols));
	$addLine(maxpos_pr_lr('Tarifa:', $priceListLabel, $cols), 'L', true);

	// 4. Items
	$addLine($sepEq);
	$addLine(maxpos_pr_lr('DESCRIPCION / CANT x P.UNIT', ($gift != 1 ? 'TOTAL' : 'CANT'), $cols), 'L', true);
	$addLine($sepDash);

	$vatGroups = [];
	$itemsCount = 0;
	$unitsCount = 0.0;
	foreach ($object->lines as $ln) {
		$itemsCount++;
		$lQty = (float) $ln->qty;
		$unitsCount += $lQty;
		$lUnitTtc = (abs($lQty) > 0.0001) ? ((float) $ln->total_ttc / $lQty) : (float) $ln->subprice;
		$lName = !empty($ln->product_label) ? trim((string) $ln->product_label) : trim((string) strip_tags((string) $ln->desc));
		if ($lName === '') $lName = 'Producto';
		$titleFull = $lName;
		$lIva = round((float) $ln->tva_tx, 1);
		$ivaTag = ($lIva > 0) ? ('IVA '.$lIva.'%') : 'Exento';

		$rateKey = sprintf('%06.2f', round((float) $ln->tva_tx, 2));
		if (!isset($vatGroups[$rateKey])) {
			$vatGroups[$rateKey] = ['rate' => round((float) $ln->tva_tx, 2), 'base' => 0.0, 'iva' => 0.0, 'ttc' => 0.0];
		}
		$vatGroups[$rateKey]['base'] += (float) $ln->total_ht;
		$vatGroups[$rateKey]['iva'] += (float) $ln->total_tva;
		$vatGroups[$rateKey]['ttc'] += (float) $ln->total_ttc;

		foreach (maxpos_pr_wrap($titleFull, $cols) as $nl) {
			$addLine($nl, 'L', true);
		}
		if ($gift != 1) {
			$leftCalc = '  '.maxpos_pr_qty($lQty).' x '.maxpos_pr_cop($lUnitTtc).' ('.$ivaTag.')';
			$addLine(maxpos_pr_lr($leftCalc, maxpos_pr_cop($ln->total_ttc), $cols));
		} else {
			$addLine(maxpos_pr_lr('  Cantidad:', maxpos_pr_qty($lQty), $cols));
		}
	}
	ksort($vatGroups);

	$addLine($sepDash);
	$addLine(maxpos_pr_lr('Articulos: '.$itemsCount, 'Cant. total: '.maxpos_pr_qty($unitsCount), $cols));

	if ($gift != 1) {
		$addLine(maxpos_pr_lr('Subtotal (Base):', maxpos_pr_cop($object->total_ht), $cols));
		$addLine(maxpos_pr_lr('Total IVA:', maxpos_pr_cop($object->total_tva), $cols));
		$addLine($sepEq);
		$totLbl = $isCreditNote ? 'TOTAL DEVOLUCION:' : 'TOTAL A PAGAR:';
		$addLine(maxpos_pr_lr($totLbl, maxpos_pr_cop($object->total_ttc), $cols), 'L', true, 'T');
		$addLine($sepEq);

		// 5. Payment methods
		$addLine('FORMA DE PAGO', 'L', true);
		if (!empty($paymentRows)) {
			foreach ($paymentRows as $pr) {
				$lbl = $pr['label'].(($pr['code'] === 'LIQ' && $pr['change'] > 0) ? ' recibido:' : ':');
				$addLine(maxpos_pr_lr($lbl, maxpos_pr_cop($pr['received']), $cols));
				if ($pr['code'] === 'LIQ' && $pr['change'] > 0) {
					$addLine(maxpos_pr_lr('VUELTO / CAMBIO:', maxpos_pr_cop($pr['change']), $cols), 'L', true, 'T');
				}
			}
		} elseif ($balanceDue > 0.01) {
			$addLine(maxpos_pr_lr('Modalidad:', 'CREDITO / FIADO', $cols));
		}
		if ($balanceDue > 0.01) {
			$addLine(maxpos_pr_lr('SALDO PENDIENTE:', maxpos_pr_cop($balanceDue), $cols), 'L', true);
		}

		// 6. VAT breakdown
		if (!empty($vatGroups)) {
			$addLine($sepDash);
			$addLine('DESGLOSE DE IVA', 'L', true);
			if ($cols >= 44) {
				$w1 = 9; $w2 = 13; $w3 = 12; $w4 = $cols - $w1 - $w2 - $w3;
				$addLine(
					str_pad('Tarifa', $w1).
					str_pad('Base', $w2, ' ', STR_PAD_LEFT).
					str_pad('IVA', $w3, ' ', STR_PAD_LEFT).
					str_pad('Total', $w4, ' ', STR_PAD_LEFT),
					'L', true
				);
				foreach ($vatGroups as $vg) {
					$rLbl = 'IVA '.rtrim(rtrim(number_format($vg['rate'], 1, '.', ''), '0'), '.').'%';
					$addLine(
						str_pad($rLbl, $w1).
						str_pad(maxpos_pr_cop($vg['base']), $w2, ' ', STR_PAD_LEFT).
						str_pad(maxpos_pr_cop($vg['iva']), $w3, ' ', STR_PAD_LEFT).
						str_pad(maxpos_pr_cop($vg['ttc']), $w4, ' ', STR_PAD_LEFT)
					);
				}
			} else {
				foreach ($vatGroups as $vg) {
					$rLbl = 'IVA '.rtrim(rtrim(number_format($vg['rate'], 1, '.', ''), '0'), '.').'%';
					$addLine(maxpos_pr_lr($rLbl.' Base '.maxpos_pr_cop($vg['base']), 'IVA '.maxpos_pr_cop($vg['iva']), $cols));
				}
			}
		}
	}

	// 7. Footer + Native ESC/POS Code 128 Barcode
	$addLine($sepDash);
	foreach (maxpos_pr_wrap($footerFinal, $cols) as $fl) {
		$addLine($fl, 'C', true);
	}
	if ($payNoteStore !== '') {
		foreach (explode("\n", $payNoteStore) as $pl) {
			foreach (maxpos_pr_wrap($pl, $cols) as $pw) $addLine($pw, 'C');
		}
	}

	$bcClean = preg_replace('/[^\x20-\x7E]/', '', (string) $object->ref);
	if ($bcClean !== '') {
		// Plain centered reference (avoids clone ESC/POS firmware misreading binary GS k barcode length bytes)
		$addLine('Ref: '.$bcClean, 'C', true);
	}
	$addLine('Impreso: '.date('d/m/Y h:i A'), 'C');

	// Clean short feed (4 lines) + Universal Hardware Auto-Cut (GS V 66 0) + optional Cash Drawer
	$buf .= "\n\n\n\n";
	$hasCut = false;
	if ($cfg['cut']) {
		$buf .= "\x1D\x56\x42\x00";
		$hasCut = true;
	}
	if ($cfg['drawer'] || GETPOSTINT('open_drawer') === 1) {
		$buf .= "\x1B\x70\x00\x19\xFA";
	}

	if ($dryRun) {
		maxpos_pr_json([
			'ok' => true,
			'dry_run' => true,
			'printer' => $printer,
			'ref' => $object->ref,
			'cols' => $cols,
			'bytes' => strlen($buf),
			'has_cut_cmd' => $hasCut,
			'preview_text' => implode("\n", $preview),
		]);
	}

	$res = maxpos_pr_send_raw($printer, $buf, 'Factura '.$object->ref);
	if (!empty($res['ok'])) {
		if ($object->status == $object::STATUS_CLOSED) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET pos_print_counter = pos_print_counter + 1 WHERE rowid = ".(int) $object->id);
		}
		$res['ref'] = $object->ref;
	}
	maxpos_pr_json($res);
}

// ===== ACTION: print_closure =====
if ($action === 'print_closure') {
	if (!$user->admin && !$user->hasRight('produit', 'creer')) {
		http_response_code(403);
		maxpos_pr_json(['ok' => false, 'error' => 'Sin permisos para imprimir cierres.']);
	}
	$cid = GETPOSTINT('id');
	$entity = (int) $conf->entity;
	$res = $db->query("SELECT c.*, u.login AS user_login FROM ".MAIN_DB_PREFIX."maxpos_cash_closure c LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid=c.fk_user WHERE c.rowid=".$cid." AND c.entity=".$entity." LIMIT 1");
	$c = $res ? $db->fetch_object($res) : null;
	if (!$c) maxpos_pr_json(['ok' => false, 'error' => 'Cierre de caja no encontrado.']);

	$cfg = maxpos_pr_get_config(true);
	$printer = trim((string) GETPOST('printer', 'restricthtml')) ?: $cfg['printer'];
	if ($printer === '') maxpos_pr_json(['ok' => false, 'error' => 'No hay impresora térmica configurada.']);

	$cols = $cfg['cols'];
	$sepEq = str_repeat('=', $cols);
	$sepDash = str_repeat('-', $cols);
	$companyName = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista');

	$buf = "\x1B\x40\x1B\x74\x02";
	$buf .= "\x1B\x61\x01\x1B\x45\x01\x1D\x21\x01".maxpos_pr_cp850(strtoupper($companyName))."\n\x1D\x21\x00";
	$buf .= maxpos_pr_cp850("CIERRE DE CAJA (Z) #".(int) $c->rowid)."\n\x1B\x45\x00";
	$buf .= maxpos_pr_cp850("Fecha caja: ".$c->date_closure)."\n";
	$buf .= maxpos_pr_cp850("Generado: ".$c->date_creation)."\n";
	$buf .= maxpos_pr_cp850("Caja: ".(int) $c->terminal." - Usuario: ".($c->user_login ?: 'admin'))."\n";
	$buf .= "\x1B\x61\x00".$sepEq."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Facturas emitidas:", (string) (int) $c->invoices_count, $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Subtotal (sin IVA):", maxpos_pr_cop($c->total_ht), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("IVA recaudado:", maxpos_pr_cop($c->total_tva), $cols))."\n";
	$buf .= "\x1B\x45\x01\x1D\x21\x01".maxpos_pr_cp850(maxpos_pr_lr("TOTAL VENTAS:", maxpos_pr_cop($c->sales_total), $cols))."\n\x1D\x21\x00\x1B\x45\x00";
	$buf .= $sepDash."\n\x1B\x45\x01MEDIOS DE PAGO\n\x1B\x45\x00";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Efectivo:", maxpos_pr_cop($c->sales_cash), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Tarjeta / Datafono:", maxpos_pr_cop($c->sales_card), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Transferencia:", maxpos_pr_cop($c->sales_transfer), $cols))."\n";
	$buf .= $sepDash."\n\x1B\x45\x01UTILIDAD Y RETIRO %\n\x1B\x45\x00";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Costo vendido:", maxpos_pr_cop($c->total_cost), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Utilidad bruta:", maxpos_pr_cop($c->gross_profit), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Retiro (".(float)$c->withdraw_pct."%):", maxpos_pr_cop($c->withdraw_amount), $cols))."\n";
	$buf .= $sepDash."\n\x1B\x45\x01ARQUEO DE EFECTIVO\n\x1B\x45\x00";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Base inicial:", maxpos_pr_cop($c->opening_amount), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("+ Ventas efectivo:", maxpos_pr_cop($c->sales_cash), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("- Gastos caja:", maxpos_pr_cop($c->expenses_total), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("- Retiros %:", maxpos_pr_cop($c->withdraw_amount), $cols))."\n";
	$buf .= "\x1B\x45\x01".maxpos_pr_cp850(maxpos_pr_lr("Esperado en caja:", maxpos_pr_cop($c->expected_cash), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Efectivo contado:", maxpos_pr_cop($c->counted_cash), $cols))."\n";
	$buf .= maxpos_pr_cp850(maxpos_pr_lr("Diferencia:", maxpos_pr_cop($c->diff_cash), $cols))."\n\x1B\x45\x00";
	$buf .= $sepDash."\n\n\n\x1B\x61\x01____________________________\nFirma Cajero / Administrador\n\n\n\n";
	if ($cfg['cut']) $buf .= "\x1D\x56\x42\x00";

	if (GETPOSTINT('dry_run') === 1) {
		maxpos_pr_json(['ok' => true, 'dry_run' => true, 'printer' => $printer, 'bytes' => strlen($buf)]);
	}
	$resSend = maxpos_pr_send_raw($printer, $buf, 'Cierre Caja #'.$cid);
	maxpos_pr_json($resSend);
}

// ===== ACTION: open_drawer (Pulso RJ11 ESC/POS para abrir cajón monedero) =====
if ($action === 'open_drawer') {
	$cfg = maxpos_pr_get_config(true);
	$printer = trim((string) GETPOST('printer', 'restricthtml')) ?: $cfg['printer'];
	if ($printer === '') maxpos_pr_json(['ok' => false, 'error' => 'No hay impresora térmica configurada para abrir el cajón.']);
	$buf = "\x1B\x70\x00\x19\xFA\x1B\x70\x01\x19\xFA";
	if (GETPOSTINT('dry_run') === 1) {
		maxpos_pr_json(['ok' => true, 'dry_run' => true, 'printer' => $printer, 'bytes' => strlen($buf)]);
	}
	$resSend = maxpos_pr_send_raw($printer, $buf, 'Abrir Cajon');
	maxpos_pr_json($resSend);
}

maxpos_pr_json(['ok' => false, 'error' => 'Acción desconocida']);

