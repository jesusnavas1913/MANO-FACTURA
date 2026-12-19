<?php
/**
 * Cuaderno Contable Mensual (Libro de Capital del Negocio + Porcentaje 15% + Bold/Nequi/Efectivo/Base/Compras)
 * para Max Ahorro Mayorista.
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
@ini_set('display_errors', '0');

if (!defined('MAXPOS_LEDGER_LIB_ONLY')) {
	if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
	if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
	if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
	if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
	if (!defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

	require '../../main.inc.php';
	require_once __DIR__.'/init_db.php';
}

require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

/* ==================== HELPERS ==================== */

function maxpos_lg_json($arr, $httpCode = 200) {
	while (ob_get_level() > 0) @ob_end_clean();
	if ($httpCode !== 200) http_response_code($httpCode);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit;
}

function maxpos_lg_num($raw) {
	if ($raw === null || $raw === '') return 0.0;
	if (is_int($raw) || is_float($raw)) return (float) $raw;
	$s = preg_replace('/[^0-9.,-]/', '', (string) $raw);
	if ($s === '' || $s === '-' || $s === '.' || $s === ',') return 0.0;
	if (preg_match('/^-?\d+(\.\d{3})+(,\d+)?$/', $s)) {
		$s = str_replace('.', '', $s);
		$s = str_replace(',', '.', $s);
	} elseif (preg_match('/^-?\d+(,\d{3})+(\.\d+)?$/', $s)) {
		$s = str_replace(',', '', $s);
	} elseif (substr_count($s, '.') > 1) {
		$s = str_replace('.', '', $s);
	} else {
		$s = str_replace(',', '.', $s);
	}
	return is_numeric($s) ? (float) $s : 0.0;
}

function maxpos_lg_clean($s) {
	$s = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $s);
	$s = preg_replace('/\s+/', ' ', $s);
	return trim($s);
}

function maxpos_lg_valid_ym($ym) {
	return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $ym) ? (string) $ym : date('Y-m');
}

function maxpos_lg_valid_date($d) {
	return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d) ? (string) $d : date('Y-m-d');
}

function maxpos_lg_round_step($val, $step) {
	$step = (int) $step;
	if ($step <= 1) return round((float) $val, 2);
	return round(((float) $val) / $step) * $step;
}

function maxpos_lg_month_name($ym) {
	$months = [
		'01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
		'05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
		'09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
	];
	$parts = explode('-', $ym);
	return ($months[$parts[1] ?? '01'] ?? 'Mes').' '.($parts[0] ?? date('Y'));
}

/**
 * Trae datos reales del TPV, Compras y Movimientos para un rango de fechas [from, to].
 */
function maxpos_lg_tpv_range($db, $entity, $fromDate, $toDate) {
	$days = [];
	$escFrom = $db->escape($fromDate);
	$escTo = $db->escape($toDate);

	// 1. Ventas cobradas por fecha (estrictamente sobre dinero recibido — igual que Cierre de Caja)
	$sqlPay = "SELECT DATE(p.datep) AS d, cp.code, COALESCE(SUM(pf.amount), 0) AS amt
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=pf.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE f.entity=".(int) $entity." AND f.fk_statut IN (1,2)
		AND DATE(p.datep)>='".$escFrom."' AND DATE(p.datep)<='".$escTo."'
		GROUP BY DATE(p.datep), cp.code";
	$rPay = $db->query($sqlPay);
	while ($rPay && ($o = $db->fetch_object($rPay))) {
		$d = (string) $o->d;
		if (!isset($days[$d])) {
			$days[$d] = ['base' => 0.0, 'cash' => 0.0, 'bold' => 0.0, 'nequi' => 0.0, 'other' => 0.0, 'sales_total' => 0.0, 'purchases' => 0.0, 'purchases_notes' => [], 'expenses' => 0.0, 'expenses_notes' => []];
		}
		$amt = (float) $o->amt;
		if ($o->code === 'LIQ') $days[$d]['cash'] += $amt;
		elseif ($o->code === 'CB') $days[$d]['bold'] += $amt;
		elseif ($o->code === 'VIR') $days[$d]['nequi'] += $amt;
		else $days[$d]['other'] += $amt;
		$days[$d]['sales_total'] += $amt;
	}

	// 2. Compras / pagos reales a proveedores del día (pagos registrados en maxpos_purchase_payment + contado)
	$sqlPurPay = "SELECT pp.date_pay AS d, pp.amount, p.supplier_name, pp.concept
		FROM ".MAIN_DB_PREFIX."maxpos_purchase_payment pp
		LEFT JOIN ".MAIN_DB_PREFIX."maxpos_purchase p ON p.rowid=pp.fk_purchase
		WHERE pp.entity=".(int) $entity." AND pp.date_pay>='".$escFrom."' AND pp.date_pay<='".$escTo."'";
	$rPP = $db->query($sqlPurPay);
	while ($rPP && ($o = $db->fetch_object($rPP))) {
		$d = (string) $o->d;
		if (!isset($days[$d])) {
			$days[$d] = ['base' => 0.0, 'cash' => 0.0, 'bold' => 0.0, 'nequi' => 0.0, 'other' => 0.0, 'sales_total' => 0.0, 'purchases' => 0.0, 'purchases_notes' => [], 'expenses' => 0.0, 'expenses_notes' => []];
		}
		$days[$d]['purchases'] += (float) $o->amount;
		$lbl = trim((string) ($o->supplier_name ?: $o->concept));
		if ($lbl !== '' && count($days[$d]['purchases_notes']) < 4) {
			$days[$d]['purchases_notes'][] = $lbl;
		}
	}

	// 3. Base de caja y gastos registrados en Cierre de Caja
	$sqlMov = "SELECT date_mov AS d, mov_type, amount, concept
		FROM ".MAIN_DB_PREFIX."maxpos_cash_movement
		WHERE entity=".(int) $entity." AND date_mov>='".$escFrom."' AND date_mov<='".$escTo."'";
	$rMov = $db->query($sqlMov);
	while ($rMov && ($o = $db->fetch_object($rMov))) {
		$d = (string) $o->d;
		if (!isset($days[$d])) {
			$days[$d] = ['base' => 0.0, 'cash' => 0.0, 'bold' => 0.0, 'nequi' => 0.0, 'other' => 0.0, 'sales_total' => 0.0, 'purchases' => 0.0, 'purchases_notes' => [], 'expenses' => 0.0, 'expenses_notes' => []];
		}
		$amt = (float) $o->amount;
		if ($o->mov_type === 'OPENING') {
			$days[$d]['base'] += $amt;
		} elseif ($o->mov_type === 'EXPENSE') {
			// Evitar contar pagos a proveedores que ya entraron como compras
			$cLow = mb_strtolower((string) $o->concept, 'UTF-8');
			if (strpos($cLow, 'compra ') === 0 || strpos($cLow, 'abono compra') === 0) continue;
			$days[$d]['expenses'] += $amt;
			$lbl = trim((string) $o->concept);
			if ($lbl !== '' && count($days[$d]['expenses_notes']) < 4) {
				$days[$d]['expenses_notes'][] = $lbl;
			}
		}
	}

	foreach ($days as $d => $v) {
		$days[$d]['base'] = round($v['base'], 2);
		$days[$d]['cash'] = round($v['cash'], 2);
		$days[$d]['bold'] = round($v['bold'], 2);
		$days[$d]['nequi'] = round($v['nequi'], 2);
		$days[$d]['other'] = round($v['other'], 2);
		$days[$d]['sales_total'] = round($v['sales_total'], 2);
		$days[$d]['purchases'] = round($v['purchases'], 2);
		$days[$d]['purchases_note'] = implode(', ', array_unique($v['purchases_notes']));
		$days[$d]['expenses'] = round($v['expenses'], 2);
		$days[$d]['expenses_note'] = implode(', ', array_unique($v['expenses_notes']));
	}
	return $days;
}

/**
 * Calcula todo el cuaderno mensual con saldos acumulados día a día,
 * exactamente igual que los dos cuadernos del negocio + desglose Bold/Nequi/Efectivo/Base.
 */
function maxpos_lg_get_month_data($db, $entity, $ym, $includePrevSuggestion = true) {
	$ym = maxpos_lg_valid_ym($ym);
	$fromDate = $ym.'-01';
	$toDate = date('Y-m-t', strtotime($fromDate));
	$escYm = $db->escape($ym);

	// 1. Configuración del mes
	$cfg = [
		'ym' => $ym,
		'exists' => false,
		'auto_carried' => false,
		'initial_business_cash' => 0.0,
		'initial_pct_balance' => 0.0,
		'default_pct' => 15.0,
		'round_step' => 100,
		'real_cash_held' => 0.0,
		'real_bold_held' => 0.0,
		'real_nequi_held' => 0.0,
		'real_base_held' => 0.0,
		'notes' => '',
	];
	$rCfg = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."maxpos_ledger_month WHERE entity=".(int) $entity." AND ym='".$escYm."' LIMIT 1");
	if ($rCfg && ($oc = $db->fetch_object($rCfg))) {
		$cfg['exists'] = true;
		$cfg['initial_business_cash'] = round((float) $oc->initial_business_cash, 2);
		$cfg['initial_pct_balance'] = round((float) $oc->initial_pct_balance, 2);
		$cfg['default_pct'] = (float) $oc->default_pct;
		$cfg['round_step'] = (int) $oc->round_step;
		$cfg['real_cash_held'] = round((float) $oc->real_cash_held, 2);
		$cfg['real_bold_held'] = round((float) $oc->real_bold_held, 2);
		$cfg['real_nequi_held'] = round((float) $oc->real_nequi_held, 2);
		$cfg['real_base_held'] = round((float) $oc->real_base_held, 2);
		$cfg['notes'] = (string) ($oc->notes ?? '');
	}

	// 1b. Arrastre automático del mes anterior cuando el mes aún no tiene saldo inicial guardado
	$prevInfo = null;
	if ($includePrevSuggestion) {
		$prevYm = date('Y-m', strtotime($fromDate.' -1 month'));
		$rHasPrev = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."maxpos_ledger_day WHERE entity=".(int) $entity." AND date_entry LIKE '".$db->escape($prevYm)."-%'");
		$hasPrevDays = ($rHasPrev && ($ohp = $db->fetch_object($rHasPrev)) && (int) $ohp->n > 0);
		$rHasPrevCfg = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."maxpos_ledger_month WHERE entity=".(int) $entity." AND ym='".$db->escape($prevYm)."' LIMIT 1");
		if ($hasPrevDays || ($rHasPrevCfg && $db->num_rows($rHasPrevCfg) > 0)) {
			$prevData = maxpos_lg_get_month_data($db, $entity, $prevYm, false);
			$prevInfo = [
				'ym' => $prevYm,
				'label' => maxpos_lg_month_name($prevYm),
				'business_balance' => $prevData['totals']['final_business_cash'],
				'pct_balance' => $prevData['totals']['final_pct_balance'],
			];
			if (!$cfg['exists']) {
				$cfg['initial_business_cash'] = $prevInfo['business_balance'];
				$cfg['auto_carried'] = true;
			}
		}
	}

	// 2. Datos TPV en vivo del mes (ventas cobradas, compras pagadas, base y gastos)
	$tpvMap = maxpos_lg_tpv_range($db, $entity, $fromDate, $toDate);

	// 3. Combinar filas guardadas + días con movimiento en vivo del TPV (sin pisar días ya guardados)
	$savedByDate = [];
	$rDays = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."maxpos_ledger_day WHERE entity=".(int) $entity." AND date_entry>='".$db->escape($fromDate)."' AND date_entry<='".$db->escape($toDate)."' ORDER BY date_entry ASC");
	while ($rDays && ($od = $db->fetch_object($rDays))) {
		$savedByDate[(string) $od->date_entry] = $od;
	}

	$allDates = array_keys($savedByDate);
	foreach ($tpvMap as $tpvDate => $tv) {
		if (!isset($savedByDate[$tpvDate]) && ($tv['sales_total'] > 0 || $tv['purchases'] > 0 || $tv['base'] > 0 || $tv['expenses'] > 0)) {
			$allDates[] = $tpvDate;
		}
	}
	sort($allDates);

	$rows = [];
	$runningBusiness = $cfg['initial_business_cash'];
	$runningPct = $cfg['initial_pct_balance'];

	$sumBase = 0.0;
	$sumCash = 0.0;
	$sumBold = 0.0;
	$sumNequi = 0.0;
	$sumOther = 0.0;
	$sumSales = 0.0;
	$sumPurchases = 0.0;
	$sumCapAdj = 0.0;
	$sumPct = 0.0;
	$sumPctExp = 0.0;

	foreach ($allDates as $d) {
		$dayNum = (int) substr($d, 8, 2);
		$tpvDay = $tpvMap[$d] ?? null;
		$tpvTotal = $tpvDay ? $tpvDay['sales_total'] : 0.0;

		if (isset($savedByDate[$d])) {
			$od = $savedByDate[$d];
			$rowId = (int) $od->rowid;
			$isLiveTpv = 0;
			$base = round((float) $od->base_caja, 2);
			$sCash = round((float) $od->sales_cash, 2);
			$sBold = round((float) $od->sales_bold, 2);
			$sNequi = round((float) $od->sales_nequi, 2);
			$sOther = round((float) $od->sales_other, 2);
			$sTotal = round($sCash + $sBold + $sNequi + $sOther, 2);
			if ($sTotal <= 0 && (float) $od->sales_total > 0) {
				$sTotal = round((float) $od->sales_total, 2);
			}
			$purchases = round((float) $od->purchases_total, 2);
			$purNote = (string) ($od->purchases_note ?? '');
			$capAdj = round((float) $od->capital_adjust, 2);
			$pctRate = (float) $od->pct_rate;
			$pctManual = ((int) $od->pct_manual === 1);
			$pctAmount = $pctManual
				? round((float) $od->pct_amount, 2)
				: maxpos_lg_round_step($sTotal * ($pctRate / 100.0), $cfg['round_step']);
			$pctExp = round((float) $od->pct_expense, 2);
			$pctExpConcept = (string) ($od->pct_expense_concept ?? '');
			$cntBus = round((float) ($od->count_cash_business ?? 0), 2);
			$cntDrw = round((float) ($od->count_cash_drawer ?? 0), 2);
			$cntBold = round((float) ($od->count_bold ?? 0), 2);
			$cntNequi = round((float) ($od->count_nequi ?? 0), 2);
			$notes = (string) ($od->notes ?? '');
		} else {
			// Día EN VIVO tomado automáticamente de facturas cobradas, compras y caja TPV
			$rowId = 0;
			$isLiveTpv = 1;
			$base = round((float) ($tpvDay['base'] ?? 0), 2);
			$sCash = round((float) ($tpvDay['cash'] ?? 0), 2);
			$sBold = round((float) ($tpvDay['bold'] ?? 0), 2);
			$sNequi = round((float) ($tpvDay['nequi'] ?? 0), 2);
			$sOther = round((float) ($tpvDay['other'] ?? 0), 2);
			$sTotal = round($sCash + $sBold + $sNequi + $sOther, 2);
			$purchases = round((float) ($tpvDay['purchases'] ?? 0), 2);
			$purNote = (string) ($tpvDay['purchases_note'] ?? '');
			$capAdj = 0.0;
			$pctRate = (float) $cfg['default_pct'];
			$pctManual = false;
			$pctAmount = maxpos_lg_round_step($sTotal * ($pctRate / 100.0), $cfg['round_step']);
			$pctExp = round((float) ($tpvDay['expenses'] ?? 0), 2);
			$pctExpConcept = (string) ($tpvDay['expenses_note'] ?? '');
			$cntBus = 0.0;
			$cntDrw = 0.0;
			$cntBold = 0.0;
			$cntNequi = 0.0;
			$notes = 'En vivo desde TPV';
		}

		// Detectar si el día usa Conteo Global (Ef. Negocio + Ef. Caja + Base + Bold + Nequi + Compras -> Venta, 15% y Queda)
		$isGlobalMode = ($cntBus > 0 || $cntDrw > 0 || $cntBold > 0 || $cntNequi > 0);
		$plataGlobal = 0.0;
		if ($isGlobalMode) {
			$plataGlobal = round($cntBus + $cntDrw + $base + $cntBold + $cntNequi, 2);
			// Venta del día = (Plata Global + Compras pagadas hoy) - Efectivo Anterior del Negocio
			$sTotal = round(($plataGlobal + $purchases) - $runningBusiness, 2);
			$pctAmount = $pctManual
				? round($pctAmount, 2)
				: ($sTotal > 0 ? maxpos_lg_round_step($sTotal * ($pctRate / 100.0), $cfg['round_step']) : 0.0);
			// Queda en Cuaderno = Plata Global - Porcentaje (+ Ajuste si hubo)
			$runningBusiness = round($plataGlobal - $pctAmount + $capAdj, 2);
		} else {
			// Día clásico / histórico (Dic 1-17) o día en vivo del TPV antes del conteo global nocturno
			$pctAmount = $pctManual
				? round($pctAmount, 2)
				: ($sTotal > 0 ? maxpos_lg_round_step($sTotal * ($pctRate / 100.0), $cfg['round_step']) : 0.0);
			$runningBusiness = round($runningBusiness + $sTotal - $purchases - $pctAmount + $capAdj, 2);
		}
		// Cuaderno Porcentaje (15%): Saldo = Anterior + Porcentaje - Gasto del %
		$runningPct = round($runningPct + $pctAmount - $pctExp, 2);

		$tpvDiff = ($tpvTotal > 0) ? round($sTotal - $tpvTotal, 2) : 0.0;

		$sumBase += $base;
		$sumCash += $sCash;
		$sumBold += $sBold;
		$sumNequi += $sNequi;
		$sumOther += $sOther;
		$sumSales += $sTotal;
		$sumPurchases += $purchases;
		$sumCapAdj += $capAdj;
		$sumPct += $pctAmount;
		$sumPctExp += $pctExp;

		$rows[] = [
			'id' => $rowId,
			'is_live_tpv' => $isLiveTpv,
			'is_global_mode' => $isGlobalMode ? 1 : 0,
			'plata_global' => $plataGlobal,
			'date' => $d,
			'day' => $dayNum,
			'base_caja' => $base,
			'sales_cash' => $sCash,
			'sales_bold' => $sBold,
			'sales_nequi' => $sNequi,
			'sales_other' => $sOther,
			'sales_total' => $sTotal,
			'purchases_total' => $purchases,
			'purchases_note' => $purNote,
			'capital_adjust' => $capAdj,
			'pct_rate' => $pctRate,
			'pct_manual' => $pctManual ? 1 : 0,
			'pct_amount' => $pctAmount,
			'pct_expense' => $pctExp,
			'pct_expense_concept' => $pctExpConcept,
			'count_cash_business' => $cntBus,
			'count_cash_drawer' => $cntDrw,
			'count_bold' => $cntBold,
			'count_nequi' => $cntNequi,
			'notes' => $notes,
			'business_balance' => $runningBusiness,
			'pct_balance' => $runningPct,
			'combined_balance' => round($runningBusiness + $runningPct, 2),
			'tpv_sales_total' => $tpvTotal,
			'tpv_diff' => $tpvDiff,
		];
	}

	// 4. Cartera pendiente (Fiado CxC) y Deuda Proveedores (CxP) globales para visión financiera completa
	$cxcPending = 0.0;
	$rCxc = $db->query("SELECT COALESCE(SUM(f.total_ttc - COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture=f.rowid), 0)), 0) AS owed
		FROM ".MAIN_DB_PREFIX."facture f
		WHERE f.entity=".(int) $entity." AND f.type=0 AND f.fk_statut=1 AND f.paye=0");
	if ($rCxc && ($ocx = $db->fetch_object($rCxc))) $cxcPending = max(0.0, round((float) $ocx->owed, 2));

	$cxpPending = 0.0;
	$rCxp = $db->query("SELECT COALESCE(SUM(total_ttc - paid_amount), 0) AS debt
		FROM ".MAIN_DB_PREFIX."maxpos_purchase
		WHERE entity=".(int) $entity." AND status<>'PAGADA'");
	if ($rCxp && ($ocp = $db->fetch_object($rCxp))) $cxpPending = max(0.0, round((float) $ocp->debt, 2));

	$totalRealHeld = round($cfg['real_cash_held'] + $cfg['real_bold_held'] + $cfg['real_nequi_held'] + $cfg['real_base_held'], 2);
	$totalBooks = round($runningBusiness + $runningPct + $cfg['real_base_held'], 2);
	$globalDiff = round($totalRealHeld - $totalBooks, 2);
	$daysCount = count($rows);

	return [
		'ok' => true,
		'ym' => $ym,
		'month_label' => maxpos_lg_month_name($ym),
		'config' => $cfg,
		'prev_month' => $prevInfo,
		'rows' => $rows,
		'totals' => [
			'days_count' => $daysCount,
			'sum_base' => round($sumBase, 2),
			'sum_sales_cash' => round($sumCash, 2),
			'sum_sales_bold' => round($sumBold, 2),
			'sum_sales_nequi' => round($sumNequi, 2),
			'sum_sales_other' => round($sumOther, 2),
			'sum_sales_total' => round($sumSales, 2),
			'sum_purchases' => round($sumPurchases, 2),
			'sum_capital_adjust' => round($sumCapAdj, 2),
			'sum_pct_amount' => round($sumPct, 2),
			'sum_pct_expense' => round($sumPctExp, 2),
			'final_business_cash' => $runningBusiness,
			'final_pct_balance' => $runningPct,
			'combined_business_pct' => round($runningBusiness + $runningPct, 2),
			'total_books_with_base' => $totalBooks,
			'total_real_held' => $totalRealHeld,
			'global_diff' => $globalDiff,
			'cxc_pending' => $cxcPending,
			'cxp_pending' => $cxpPending,
			'net_liquid_worth' => round($runningBusiness + $runningPct + $cxcPending - $cxpPending, 2),
			'avg_daily_sales' => $daysCount > 0 ? round($sumSales / $daysCount, 2) : 0.0,
			'purchase_to_sales_pct' => $sumSales > 0 ? round(($sumPurchases / $sumSales) * 100, 1) : 0.0,
		],
	];
}

/**
 * Construye el archivo Excel (.xlsx) de 3 hojas igual a los 2 cuadernos + vista completa Bold/Nequi/Base.
 */
function maxpos_lg_build_excel($data) {
	$sp = new Spreadsheet();
	$sp->getProperties()
		->setCreator('Max Ahorro Mayorista')
		->setTitle('Cuaderno Contable - '.$data['month_label']);

	$headStyle = [
		'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
		'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '111111']],
		'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
	];
	$totStyle = [
		'font' => ['bold' => true, 'size' => 11],
		'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F4F4F5']],
		'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '111111']]],
	];

	// ===== HOJA 1: CUADERNO COMPLETO (BOLD + NEQUI + EFECTIVO + BASE + COMPRAS + NEGOCIO + 15%) =====
	$s1 = $sp->getActiveSheet();
	$s1->setTitle('Cuaderno Completo');
	$s1->setCellValue('A1', 'CUADERNO CONTABLE MENSUAL — MAX AHORRO MAYORISTA — '.strtoupper($data['month_label']));
	$s1->getStyle('A1')->getFont()->setBold(true)->setSize(13);

	$s1->setCellValue('A2', 'Capital Inicial Negocio:');
	$s1->setCellValue('B2', $data['config']['initial_business_cash']);
	$s1->setCellValue('D2', 'Saldo Inicial %:');
	$s1->setCellValue('E2', $data['config']['initial_pct_balance']);
	$s1->setCellValue('G2', 'Porcentaje Diario:');
	$s1->setCellValue('H2', $data['config']['default_pct'].'%');
	$s1->getStyle('B2')->getNumberFormat()->setFormatCode('#,##0');
	$s1->getStyle('E2')->getNumberFormat()->setFormatCode('#,##0');

	$h1 = ['Día', 'Fecha', 'Ef. Negocio', 'Ef. Caja', 'Base', 'Bold', 'Nequi', 'Compras', 'Plata Global', 'Venta del Día', 'Queda Negocio', 'Porcentaje (%)', 'Gasto %', 'Concepto Gasto', 'Saldo %'];
	foreach ($h1 as $i => $h) $s1->setCellValueByColumnAndRow($i + 1, 4, $h);
	$s1->getStyle('A4:O4')->applyFromArray($headStyle);
	$s1->getRowDimension(4)->setRowHeight(24);
	$s1->freezePane('A5');

	$r = 5;
	foreach ($data['rows'] as $row) {
		$s1->setCellValueByColumnAndRow(1, $r, $row['day']);
		$s1->setCellValueByColumnAndRow(2, $r, $row['date']);
		$s1->setCellValueByColumnAndRow(3, $r, $row['count_cash_business']);
		$s1->setCellValueByColumnAndRow(4, $r, $row['count_cash_drawer']);
		$s1->setCellValueByColumnAndRow(5, $r, $row['base_caja']);
		$s1->setCellValueByColumnAndRow(6, $r, $row['count_bold']);
		$s1->setCellValueByColumnAndRow(7, $r, $row['count_nequi']);
		$s1->setCellValueByColumnAndRow(8, $r, $row['purchases_total']);
		$s1->setCellValueByColumnAndRow(9, $r, $row['plata_global']);
		$s1->setCellValueByColumnAndRow(10, $r, $row['sales_total']);
		$s1->setCellValueByColumnAndRow(11, $r, $row['business_balance']);
		$s1->setCellValueByColumnAndRow(12, $r, $row['pct_amount']);
		$s1->setCellValueByColumnAndRow(13, $r, $row['pct_expense']);
		$s1->setCellValueByColumnAndRow(14, $r, $row['pct_expense_concept']);
		$s1->setCellValueByColumnAndRow(15, $r, $row['pct_balance']);
		$r++;
	}

	$t = $data['totals'];
	$s1->setCellValueByColumnAndRow(1, $r, 'TOTAL');
	$s1->setCellValueByColumnAndRow(2, $r, $t['days_count'].' días');
	$s1->setCellValueByColumnAndRow(8, $r, $t['sum_purchases']);
	$s1->setCellValueByColumnAndRow(10, $r, $t['sum_sales_total']);
	$s1->setCellValueByColumnAndRow(11, $r, $t['final_business_cash']);
	$s1->setCellValueByColumnAndRow(12, $r, $t['sum_pct_amount']);
	$s1->setCellValueByColumnAndRow(13, $r, $t['sum_pct_expense']);
	$s1->setCellValueByColumnAndRow(14, $r, 'Saldo Final ->');
	$s1->setCellValueByColumnAndRow(15, $r, $t['final_pct_balance']);
	$s1->getStyle("A{$r}:O{$r}")->applyFromArray($totStyle);
	$s1->getStyle("C5:M{$r}")->getNumberFormat()->setFormatCode('#,##0');
	$s1->getStyle("O5:O{$r}")->getNumberFormat()->setFormatCode('#,##0');
	$w1 = [7, 12, 14, 14, 12, 14, 14, 14, 15, 15, 16, 14, 13, 22, 16];
	foreach ($w1 as $i => $w) $s1->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);

	// ===== HOJA 2: CAPITAL NEGOCIO (IGUAL A FOTO 2: DÍA | VENTA | COMPRA | EFECTIVO NEGOCIO) =====
	$s2 = $sp->createSheet();
	$s2->setTitle('Capital Negocio');
	$s2->setCellValue('A1', strtoupper($data['month_label']).' — EFECTIVO DEL NEGOCIO (VENTA - COMPRA - 15%)');
	$s2->getStyle('A1')->getFont()->setBold(true)->setSize(12);
	$h2 = ['Día', 'Venta', 'Compra', 'Porcentaje (-)', 'Efectivo del Negocio', 'Detalle Compras'];
	foreach ($h2 as $i => $h) $s2->setCellValueByColumnAndRow($i + 1, 3, $h);
	$s2->getStyle('A3:F3')->applyFromArray($headStyle);
	$r2 = 4;
	$s2->setCellValue('A4', 'INI');
	$s2->setCellValue('E4', $data['config']['initial_business_cash']);
	$s2->setCellValue('F4', 'Saldo inicial del mes');
	$r2 = 5;
	foreach ($data['rows'] as $row) {
		$s2->setCellValueByColumnAndRow(1, $r2, $row['day']);
		$s2->setCellValueByColumnAndRow(2, $r2, $row['sales_total']);
		$s2->setCellValueByColumnAndRow(3, $r2, $row['purchases_total']);
		$s2->setCellValueByColumnAndRow(4, $r2, $row['pct_amount']);
		$s2->setCellValueByColumnAndRow(5, $r2, $row['business_balance']);
		$s2->setCellValueByColumnAndRow(6, $r2, $row['purchases_note']);
		$r2++;
	}
	$s2->setCellValueByColumnAndRow(1, $r2, 'TOTAL');
	$s2->setCellValueByColumnAndRow(2, $r2, $t['sum_sales_total']);
	$s2->setCellValueByColumnAndRow(3, $r2, $t['sum_purchases']);
	$s2->setCellValueByColumnAndRow(4, $r2, $t['sum_pct_amount']);
	$s2->setCellValueByColumnAndRow(5, $r2, $t['final_business_cash']);
	$s2->getStyle("A{$r2}:F{$r2}")->applyFromArray($totStyle);
	$s2->getStyle("B4:E{$r2}")->getNumberFormat()->setFormatCode('#,##0');
	foreach ([8, 16, 16, 15, 20, 30] as $i => $w) $s2->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);

	// ===== HOJA 3: PORCENTAJE Y GASTOS (IGUAL A FOTO 1: DÍA | PORCENTAJE | CONCEPTO Y GASTO | SALDO) =====
	$s3 = $sp->createSheet();
	$s3->setTitle('Porcentaje y Gastos');
	$s3->setCellValue('A1', strtoupper($data['month_label']).' — PORCENTAJE ('.$data['config']['default_pct'].'%) Y GASTOS');
	$s3->getStyle('A1')->getFont()->setBold(true)->setSize(12);
	$h3 = ['Día', 'Porcentaje', 'Concepto Gasto', 'Gasto (-)', 'Saldo'];
	foreach ($h3 as $i => $h) $s3->setCellValueByColumnAndRow($i + 1, 3, $h);
	$s3->getStyle('A3:E3')->applyFromArray($headStyle);
	$s3->setCellValue('A4', 'INI');
	$s3->setCellValue('C4', 'Saldo inicial del mes');
	$s3->setCellValue('E4', $data['config']['initial_pct_balance']);
	$r3 = 5;
	foreach ($data['rows'] as $row) {
		$s3->setCellValueByColumnAndRow(1, $r3, $row['day']);
		$s3->setCellValueByColumnAndRow(2, $r3, $row['pct_amount']);
		$s3->setCellValueByColumnAndRow(3, $r3, $row['pct_expense_concept']);
		$s3->setCellValueByColumnAndRow(4, $r3, $row['pct_expense']);
		$s3->setCellValueByColumnAndRow(5, $r3, $row['pct_balance']);
		$r3++;
	}
	$s3->setCellValueByColumnAndRow(1, $r3, 'TOTAL');
	$s3->setCellValueByColumnAndRow(2, $r3, $t['sum_pct_amount']);
	$s3->setCellValueByColumnAndRow(4, $r3, $t['sum_pct_expense']);
	$s3->setCellValueByColumnAndRow(5, $r3, $t['final_pct_balance']);
	$s3->getStyle("A{$r3}:E{$r3}")->applyFromArray($totStyle);
	$s3->getStyle("B4:B{$r3}")->getNumberFormat()->setFormatCode('#,##0');
	$s3->getStyle("D4:E{$r3}")->getNumberFormat()->setFormatCode('#,##0');
	foreach ([8, 16, 28, 16, 18] as $i => $w) $s3->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);

	$sp->setActiveSheetIndex(0);
	return $sp;
}

/* ==================== HTTP CONTROLLER ==================== */
if (!defined('MAXPOS_LEDGER_LIB_ONLY')) {
	if (!$user->admin && !$user->hasRight('produit', 'creer')) {
		maxpos_lg_json(['ok' => false, 'error' => 'Acceso restringido a Administradores.'], 403);
	}

	$action = GETPOST('action', 'aZ09');
	$entity = (int) $conf->entity;

	/* ---------- 1. OBTENER MES COMPLETO ---------- */
	if ($action === 'get_month') {
		$ym = maxpos_lg_valid_ym(GETPOST('ym', 'alphanohtml'));
		if (function_exists('maxpos_ensure_daily_backup')) {
			maxpos_ensure_daily_backup(false);
		}
		maxpos_lg_json(maxpos_lg_get_month_data($db, $entity, $ym, true));
	}

	/* ---------- 2. GUARDAR CONFIGURACIÓN / SALDOS INICIALES Y ARQUEO GLOBAL ---------- */
	if ($action === 'save_month_config') {
		$ym = maxpos_lg_valid_ym(GETPOST('ym', 'alphanohtml'));
		$initBus = round(maxpos_lg_num(GETPOST('initial_business_cash', 'alphanohtml')), 2);
		$initPct = round(maxpos_lg_num(GETPOST('initial_pct_balance', 'alphanohtml')), 2);
		$defPct = max(0.0, min(100.0, maxpos_lg_num(GETPOST('default_pct', 'alphanohtml'))));
		$roundStep = (int) GETPOSTINT('round_step');
		if (!in_array($roundStep, [1, 50, 100, 500], true)) $roundStep = 100;
		$realCash = round(maxpos_lg_num(GETPOST('real_cash_held', 'alphanohtml')), 2);
		$realBold = round(maxpos_lg_num(GETPOST('real_bold_held', 'alphanohtml')), 2);
		$realNequi = round(maxpos_lg_num(GETPOST('real_nequi_held', 'alphanohtml')), 2);
		$realBase = round(maxpos_lg_num(GETPOST('real_base_held', 'alphanohtml')), 2);
		$notes = maxpos_lg_clean(GETPOST('notes', 'alphanohtml'));

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_ledger_month
			(entity, ym, initial_business_cash, initial_pct_balance, default_pct, round_step, real_cash_held, real_bold_held, real_nequi_held, real_base_held, notes)
			VALUES (".$entity.", '".$db->escape($ym)."', ".$initBus.", ".$initPct.", ".$defPct.", ".$roundStep.", ".$realCash.", ".$realBold.", ".$realNequi.", ".$realBase.", '".$db->escape($notes)."')
			ON DUPLICATE KEY UPDATE
				initial_business_cash=VALUES(initial_business_cash),
				initial_pct_balance=VALUES(initial_pct_balance),
				default_pct=VALUES(default_pct),
				round_step=VALUES(round_step),
				real_cash_held=VALUES(real_cash_held),
				real_bold_held=VALUES(real_bold_held),
				real_nequi_held=VALUES(real_nequi_held),
				real_base_held=VALUES(real_base_held),
				notes=VALUES(notes)";
		if (!$db->query($sql)) {
			maxpos_lg_json(['ok' => false, 'error' => 'Error guardando configuración: '.$db->lasterror()]);
		}
		if (function_exists('maxpos_ensure_daily_backup')) {
			maxpos_ensure_daily_backup(false);
		}
		maxpos_lg_json(maxpos_lg_get_month_data($db, $entity, $ym, true));
	}

	/* ---------- 3. TRAER SALDO FINAL DEL MES ANTERIOR ---------- */
	if ($action === 'carry_prev_month') {
		$ym = maxpos_lg_valid_ym(GETPOST('ym', 'alphanohtml'));
		$includePct = GETPOSTINT('include_pct') === 1;
		$prevYm = date('Y-m', strtotime($ym.'-01 -1 month'));
		$prevData = maxpos_lg_get_month_data($db, $entity, $prevYm, false);
		$initBus = $prevData['totals']['final_business_cash'];
		$initPct = $includePct ? $prevData['totals']['final_pct_balance'] : 0.0;

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_ledger_month (entity, ym, initial_business_cash, initial_pct_balance)
			VALUES (".$entity.", '".$db->escape($ym)."', ".$initBus.", ".$initPct.")
			ON DUPLICATE KEY UPDATE initial_business_cash=".$initBus.", initial_pct_balance=".$initPct;
		$db->query($sql);
		if (function_exists('maxpos_ensure_daily_backup')) {
			maxpos_ensure_daily_backup(false);
		}
		maxpos_lg_json(maxpos_lg_get_month_data($db, $entity, $ym, true));
	}

	/* ---------- 4. TRAER VENTAS Y COMPRAS DEL TPV PARA UN DÍA ---------- */
	if ($action === 'get_tpv_day') {
		$date = maxpos_lg_valid_date(GETPOST('date', 'alphanohtml'));
		$map = maxpos_lg_tpv_range($db, $entity, $date, $date);
		$d = $map[$date] ?? [
			'base' => 0.0, 'cash' => 0.0, 'bold' => 0.0, 'nequi' => 0.0, 'other' => 0.0,
			'sales_total' => 0.0, 'purchases' => 0.0, 'purchases_note' => '', 'expenses' => 0.0, 'expenses_note' => '',
		];
		maxpos_lg_json(['ok' => true, 'date' => $date, 'tpv' => $d]);
	}

	/* ---------- 5. GUARDAR / ACTUALIZAR UN DÍA DEL CUADERNO ---------- */
	if ($action === 'save_day') {
		$date = maxpos_lg_valid_date(GETPOST('date', 'alphanohtml'));
		$ym = substr($date, 0, 7);

		// Obtener configuración del mes para % y redondeo por defecto
		$defPct = 15.0;
		$roundStep = 100;
		$rCfg = $db->query("SELECT default_pct, round_step FROM ".MAIN_DB_PREFIX."maxpos_ledger_month WHERE entity=".$entity." AND ym='".$db->escape($ym)."' LIMIT 1");
		if ($rCfg && ($oc = $db->fetch_object($rCfg))) {
			$defPct = (float) $oc->default_pct;
			$roundStep = (int) $oc->round_step;
		}

		$base = round(maxpos_lg_num(GETPOST('base_caja', 'alphanohtml')), 2);
		$sCash = round(maxpos_lg_num(GETPOST('sales_cash', 'alphanohtml')), 2);
		$sBold = round(maxpos_lg_num(GETPOST('sales_bold', 'alphanohtml')), 2);
		$sNequi = round(maxpos_lg_num(GETPOST('sales_nequi', 'alphanohtml')), 2);
		$sOther = round(maxpos_lg_num(GETPOST('sales_other', 'alphanohtml')), 2);
		$sTotal = round($sCash + $sBold + $sNequi + $sOther, 2);

		$purchases = round(maxpos_lg_num(GETPOST('purchases_total', 'alphanohtml')), 2);
		$purNote = maxpos_lg_clean(GETPOST('purchases_note', 'alphanohtml'));
		$capAdj = round(maxpos_lg_num(GETPOST('capital_adjust', 'alphanohtml')), 2);

		$pctRateIn = GETPOST('pct_rate', 'alphanohtml');
		$pctRate = ($pctRateIn !== '') ? max(0.0, min(100.0, maxpos_lg_num($pctRateIn))) : $defPct;
		$pctManual = GETPOSTINT('pct_manual') === 1 ? 1 : 0;
		$pctAmountIn = maxpos_lg_num(GETPOST('pct_amount', 'alphanohtml'));
		$pctAmount = $pctManual ? round($pctAmountIn, 2) : maxpos_lg_round_step($sTotal * ($pctRate / 100.0), $roundStep);

		$pctExp = round(maxpos_lg_num(GETPOST('pct_expense', 'alphanohtml')), 2);
		$pctExpConcept = maxpos_lg_clean(GETPOST('pct_expense_concept', 'alphanohtml'));
		$cntBus = round(maxpos_lg_num(GETPOST('count_cash_business', 'alphanohtml')), 2);
		$cntDrw = round(maxpos_lg_num(GETPOST('count_cash_drawer', 'alphanohtml')), 2);
		$cntBold = round(maxpos_lg_num(GETPOST('count_bold', 'alphanohtml')), 2);
		$cntNequi = round(maxpos_lg_num(GETPOST('count_nequi', 'alphanohtml')), 2);
		$fromGlobal = GETPOSTINT('from_global') === 1;
		$notes = maxpos_lg_clean(GETPOST('notes', 'alphanohtml'));

		$sql = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_ledger_day
			(entity, date_entry, base_caja, sales_cash, sales_bold, sales_nequi, sales_other, sales_total, purchases_total, purchases_note, capital_adjust, pct_rate, pct_manual, pct_amount, pct_expense, pct_expense_concept, count_cash_business, count_cash_drawer, count_bold, count_nequi, notes, fk_user)
			VALUES (".$entity.", '".$db->escape($date)."', ".$base.", ".$sCash.", ".$sBold.", ".$sNequi.", ".$sOther.", ".$sTotal.", ".$purchases.", '".$db->escape($purNote)."', ".$capAdj.", ".$pctRate.", ".$pctManual.", ".$pctAmount.", ".$pctExp.", '".$db->escape($pctExpConcept)."', ".$cntBus.", ".$cntDrw.", ".$cntBold.", ".$cntNequi.", '".$db->escape($notes)."', ".(int) $user->id.")
			ON DUPLICATE KEY UPDATE
				base_caja=VALUES(base_caja),
				sales_cash=VALUES(sales_cash),
				sales_bold=VALUES(sales_bold),
				sales_nequi=VALUES(sales_nequi),
				sales_other=VALUES(sales_other),
				sales_total=VALUES(sales_total),
				purchases_total=VALUES(purchases_total),
				purchases_note=VALUES(purchases_note),
				capital_adjust=VALUES(capital_adjust),
				pct_rate=VALUES(pct_rate),
				pct_manual=VALUES(pct_manual),
				pct_amount=VALUES(pct_amount),
				pct_expense=VALUES(pct_expense),
				pct_expense_concept=VALUES(pct_expense_concept),
				count_cash_business=VALUES(count_cash_business),
				count_cash_drawer=VALUES(count_cash_drawer),
				count_bold=VALUES(count_bold),
				count_nequi=VALUES(count_nequi),
				notes=VALUES(notes),
				fk_user=VALUES(fk_user)";
		if (!$db->query($sql)) {
			maxpos_lg_json(['ok' => false, 'error' => 'Error guardando día: '.$db->lasterror()]);
		}
		if ($fromGlobal) {
			$realCashAll = round($cntBus + $cntDrw, 2);
			$rChkM = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."maxpos_ledger_month WHERE entity=".$entity." AND ym='".$db->escape($ym)."' LIMIT 1");
			if ($rChkM && $db->num_rows($rChkM) > 0) {
				$db->query("UPDATE ".MAIN_DB_PREFIX."maxpos_ledger_month SET real_cash_held=".$realCashAll.", real_bold_held=".$cntBold.", real_nequi_held=".$cntNequi.", real_base_held=".$base." WHERE entity=".$entity." AND ym='".$db->escape($ym)."'");
			} else {
				// Preservar arrastre automático del mes anterior al crear el registro del mes por primera vez
				$prevYm = date('Y-m', strtotime($ym.'-01 -1 month'));
				$prevData = maxpos_lg_get_month_data($db, $entity, $prevYm, false);
				$carryBus = (float) ($prevData['totals']['final_business_cash'] ?? 0);
				$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_ledger_month (entity, ym, initial_business_cash, initial_pct_balance, real_cash_held, real_bold_held, real_nequi_held, real_base_held)
					VALUES (".$entity.", '".$db->escape($ym)."', ".$carryBus.", 0, ".$realCashAll.", ".$cntBold.", ".$cntNequi.", ".$base.")");
			}
		}
		if (function_exists('maxpos_ensure_daily_backup')) {
			maxpos_ensure_daily_backup(false);
		}
		maxpos_lg_json(maxpos_lg_get_month_data($db, $entity, $ym, true));
	}

	/* ---------- 6. ELIMINAR UN DÍA ---------- */
	if ($action === 'delete_day') {
		$date = maxpos_lg_valid_date(GETPOST('date', 'alphanohtml'));
		$ym = substr($date, 0, 7);
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."maxpos_ledger_day WHERE entity=".$entity." AND date_entry='".$db->escape($date)."'");
		if (function_exists('maxpos_ensure_daily_backup')) {
			maxpos_ensure_daily_backup(false);
		}
		maxpos_lg_json(maxpos_lg_get_month_data($db, $entity, $ym, true));
	}

	/* ---------- 7. EXPORTAR CUADERNO MENSUAL A EXCEL (.xlsx 3 HOJAS) ---------- */
	if ($action === 'export_xlsx') {
		$ym = maxpos_lg_valid_ym(GETPOST('ym', 'alphanohtml'));
		$data = maxpos_lg_get_month_data($db, $entity, $ym, true);
		$sp = maxpos_lg_build_excel($data);
		$fname = 'CUADERNO_CONTABLE_MAX_AHORRO_'.$ym.'.xlsx';

		while (ob_get_level() > 0) @ob_end_clean();
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="'.$fname.'"');
		header('Cache-Control: max-age=0');
		(new Xlsx($sp))->save('php://output');
		$sp->disconnectWorksheets();
		exit;
	}

	maxpos_lg_json(['ok' => false, 'error' => 'Acción no válida en Cuaderno Contable.'], 400);
}
