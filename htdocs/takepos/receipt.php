<?php
/* Copyright (C) 2007-2008 Jeremie Ollivier    <jeremie.o@laposte.net>
 * Copyright (C) 2011-2023 Laurent Destailleur <eldy@users.sourceforge.net>
 * Copyright (C) 2012      Marcos García       <marcosgdf@gmail.com>
 * Copyright (C) 2018      Andreu Bisquerra    <jove@bisquerra.com>
 * Copyright (C) 2019      Josep Lluís Amador  <joseplluis@lliuretic.cat>
 * Copyright (C) 2021      Nicolas ZABOURI     <info@inovea-conseil.com>
 * Copyright (C) 2024-2025	MDW					<mdeweerd@users.noreply.github.com>
 * Copyright (C) 2024-2025  Frédéric France         <frederic.france@free.fr>
 * Copyright (C) 202        Ferran Marcet      <fmarcet@2byte.es>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 *	\file       htdocs/takepos/receipt.php
 *	\ingroup    takepos
 *	\brief      Page to show a receipt.
 */


// Include the main.inc.php (note: when file is included into send.php, $action is already set and main.inc.php was already loaded)
/**
 * @var string $action
 * @var string $nojs
 */
if (!isset($action)) {
	//if (! defined('NOREQUIREUSER'))	define('NOREQUIREUSER', '1');	// Not disabled cause need to load personalized language
	//if (! defined('NOREQUIREDB'))		define('NOREQUIREDB', '1');		// Not disabled cause need to load personalized language
	//if (! defined('NOREQUIRESOC'))		define('NOREQUIRESOC', '1');
	//if (! defined('NOREQUIRETRAN'))		define('NOREQUIRETRAN', '1');
	if (!defined('NOTOKENRENEWAL')) {
		define('NOTOKENRENEWAL', '1');
	}
	if (!defined('NOREQUIREMENU')) {
		define('NOREQUIREMENU', '1');
	}
	if (!defined('NOREQUIREHTML')) {
		define('NOREQUIREHTML', '1');
	}
	if (!defined('NOREQUIREAJAX')) {
		define('NOREQUIREAJAX', '1');
	}

	require '../main.inc.php'; // If this file is called from send.php avoid load again
}
/**
 * @var Conf $conf
 * @var DoliDB $db
 * @var HookManager $hookmanager
 * @var Societe $mysoc
 * @var Translate $langs
 * @var User $user
 */
include_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
include_once DOL_DOCUMENT_ROOT.'/blockedlog/lib/blockedlog.lib.php';

$langs->loadLangs(array("main", "bills", "cashdesk", "companies"));

$place = (GETPOST('place', 'aZ09') ? GETPOST('place', 'aZ09') : 0); // $place is id of table for Bar or Restaurant

$facid = GETPOSTINT('facid');

$action = GETPOST('action', 'aZ09');
$gift = GETPOSTINT('gift');

if (!$user->hasRight('takepos', 'run')) {
	accessforbidden();
}


/*
 * Actions
 */

// None


/*
 * View
 */

if (!$facid && (string) $place != '' && !empty($_SESSION["takeposterminal"])) {
	$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."facture";
	$sql .= " WHERE ref = '(PROV-POS".$db->escape($_SESSION["takeposterminal"]."-".$place).")'";
	$sql .= " AND entity IN (".getEntity('invoice').")";

	$resql = $db->query($sql);
	$obj = $db->fetch_object($resql);
	if ($obj) {
		$facid = $obj->rowid;
	}
}
$object = new Facture($db);

if ($facid > 0 && !GETPOST('specimen')) {
	$result = $object->fetch($facid);
	// Only an invoice of the POS, in an entity of the user, can be printed from the POS
	if ($result <= 0 || $object->module_source != 'takepos' || !in_array($object->entity, explode(',', getEntity('invoice')))) {
		accessforbidden();
	}
} else {
	$object->initAsSpecimen('takepos');
}

// Standalone ultra-clean HTML document (DO NOT call top_htmlhead which injects Dolibarr eldy CSS and breaks 80mm thermal roll cut height!)
print '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Ticket '.dol_escape_htmltag((string) $object->ref).'</title></head><body>';

// Record entry in blocked logs each time we print a receipt
if (!GETPOST('specimen') && empty($nojs)) {
	print "
	<script>
		(function() {
			try {
				var fd = new URLSearchParams();
				fd.append('id', '".((int) $object->id)."');
				fd.append('element', '".dol_escape_js($object->element)."');
				fd.append('action', 'DOC_PREVIEW');
				fd.append('lang', '".dol_escape_js($langs->defaultlang)."');
				fd.append('token', '".currentToken()."');
				fetch('".DOL_URL_ROOT."/blockedlog/ajax/block-add.php', {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: fd.toString()
				}).catch(function(e) { console.error('blockedlog:', e); });
			} catch (e) {}
		})();
	</script>";
}

// Call to external receipt modules factory if it exists and if we can (not allowed in some cases)
if (isALNERunningVersion()) {
	// If LNE version, we force parameters.
	$conf->global->TAKEPOS_SHOW_HT_RECEIPT = 1;
	$conf->global->TAKEPOS_TICKET_VAT_GROUPPED = 1;
	$conf->global->TAKEPOS_PRINT_PAYMENT_METHOD = 1;
	$conf->global->TAKEPOS_GIFT_RECEIPT = 0;
	$conf->global->TAKEPOS_PRINT_WITHOUT_DETAILS = 0;
} else {
	$parameters = array();
	$hookmanager->initHooks(array('takeposfrontend'));
	$reshook = $hookmanager->executeHooks('TakeposReceipt', $parameters, $object);
	if (!empty($hookmanager->resPrint)) {
		print $hookmanager->resPrint;
		return;	// Receipt page can be called by the takepos/send.php page that use ob_start/end so we must use return and not exit to stop page
	}
}

// IMPORTANT: This file is sended to 'Takepos Printing' application. Keep basic file. No external files as css, js... If you need images use absolute path.

// Helper functions for crisp Colombian COP formatting and quantity display
if (!function_exists('maxpos_rec_cop')) {
	function maxpos_rec_cop($val) {
		$num = round((float) $val);
		return ($num < 0 ? '-' : '').'$ '.number_format(abs($num), 0, ',', '.');
	}
}
if (!function_exists('maxpos_rec_qty')) {
	function maxpos_rec_qty($q) {
		$f = (float) $q;
		if (abs($f - round($f)) < 0.0005) {
			return number_format(round($f), 0, ',', '.');
		}
		return rtrim(rtrim(number_format($f, 3, ',', '.'), '0'), ',');
	}
}

// Store info
$storeName = trim((string) $mysoc->name);
if ($storeName === '') {
	$storeName = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista'));
}
$nitStore = trim((string) getDolGlobalString('MAIN_INFO_SIREN', ''));
$addrStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS', ''));
$townStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TOWN', ''));
$telStore = trim((string) getDolGlobalString('MAIN_INFO_SOCIETE_TEL', ''));
$regStore = trim((string) getDolGlobalString('MAXPOS_STORE_REGIME', ''));

// Optional extra header text (avoid duplicating store name)
$constFreeTextHdr = 'TAKEPOS_HEADER'.(empty($_SESSION['takeposterminal']) ? '0' : $_SESSION['takeposterminal']);
$hdrA = trim((string) getDolGlobalString('TAKEPOS_HEADER'));
$hdrB = trim((string) getDolGlobalString($constFreeTextHdr));
if (strcasecmp($hdrB, $storeName) === 0) $hdrB = '';
if (strcasecmp($hdrA, $storeName) === 0) $hdrA = '';
$extraHeaderHtml = '';
if ($hdrA !== '' || $hdrB !== '') {
	$newfreetext = '';
	$substitutionarray = getCommonSubstitutionArray($langs);
	complete_substitutions_array($substitutionarray, $langs, $object);
	if ($hdrA !== '') {
		$newfreetext .= make_substitutions($hdrA, $substitutionarray);
	}
	if ($hdrB !== '') {
		$newfreetext .= ($newfreetext !== '' ? "\n" : '').make_substitutions($hdrB, $substitutionarray);
	}
	$extraHeaderHtml = nl2br($newfreetext);
}

if ($object->status == Facture::STATUS_DRAFT) {
	$canprintifnotvalidate = true;
	if (isALNERunningVersion()) {
		$canprintifnotvalidate = false;
	}
	if (!$canprintifnotvalidate && empty($facid) && !GETPOST('specimen')) {
		print "Error: Printing ticket is not allowed when invoice is not validated/paid.";
		exit;
	}
}

// Customer info & price list
$soc = new Societe($db);
if ($object->socid > 0) {
	$soc->fetch($object->socid);
} elseif (!empty($_SESSION["takeposterminal"])) {
	$soc->fetch(getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$_SESSION["takeposterminal"]));
}
$customerName = !empty($soc->name) ? $soc->name : 'Consumidor Final';
$customerNit = !empty($soc->idprof1) ? trim((string) $soc->idprof1) : '';
$priceListLabel = ((int) $soc->price_level === 2) ? 'Lista 2 (MAYORISTA)' : 'Lista 1 (DETAL)';

// Cashier info
$cashierName = '';
$authorUid = !empty($object->user_creation_id) ? (int) $object->user_creation_id : (!empty($object->user_author_id) ? (int) $object->user_author_id : (!empty($object->user_author) ? (int) $object->user_author : 0));
if ($authorUid > 0) {
	$uAuth = new User($db);
	if ($uAuth->fetch($authorUid) > 0) {
		$cashierName = trim($uAuth->getFullName($langs));
		if ($cashierName === '') $cashierName = (string) $uAuth->login;
	}
}
if ($cashierName === '' && !empty($user)) {
	$cashierName = trim($user->getFullName($langs));
	if ($cashierName === '') $cashierName = (string) $user->login;
}

// Terminal label
$terminalNum = GETPOST('specimen') ? '99' : ($object->pos_source ? $object->pos_source : '1');
$terminalLabel = trim((string) getDolGlobalString('TAKEPOS_TERMINAL_NAME_'.$terminalNum, 'Caja '.$terminalNum));
if ($terminalLabel === '') $terminalLabel = 'Caja '.$terminalNum;

// Increment print counter ONLY on real print (not on-screen iframe preview forcenoautoopen=1)
if ($object->status == $object::STATUS_CLOSED && !GETPOST('specimen') && !GETPOST('forcenoautoopen')) {
	$sql = "UPDATE ".MAIN_DB_PREFIX."facture SET pos_print_counter = pos_print_counter + 1";
	$sql .= " WHERE rowid = ".((int) $object->id);
	$db->query($sql);
	$object->pos_print_counter += 1;
}
$isADuplicata = (!GETPOST('forcenoautoopen') && $object->pos_print_counter >= 2) || (GETPOST('forcenoautoopen') && $object->pos_print_counter >= 1);
$isCreditNote = ((int) $object->type === Facture::TYPE_CREDIT_NOTE);

// Invoice ref text
$refDisplay = (empty($facid) || GETPOST('specimen')) ? '99999' : (string) $object->ref;

// Fetch payments early so we know exact payment time, total paid, change, and credit balance
$paymentRows = array();
$totalPaid = 0.0;
$lastPayRaw = '';
$payMethodLabels = array(
	'LIQ' => 'Efectivo',
	'CB'  => 'Tarjeta / Datáfono',
	'VIR' => 'Transf. / Nequi',
	'CHQ' => 'Cheque',
	'PRE' => 'Débito Automático',
	'VAD' => 'Pago Online'
);

if (empty($facid) || GETPOST('specimen')) {
	$paymentRows[] = array(
		'code' => 'LIQ',
		'label' => 'Efectivo',
		'applied' => (float) $object->total_ttc,
		'received' => (float) $object->total_ttc,
		'change' => 0.0,
		'currency' => $conf->currency,
		'is_multi' => false
	);
	$totalPaid = (float) $object->total_ttc;
} else {
	$sql = "SELECT p.pos_change as pos_change, p.datep as datep, p.fk_paiement, p.num_paiement as num,";
	$sql .= " f.multicurrency_code,";
	$sql .= " pf.amount as amount, pf.multicurrency_amount,";
	$sql .= " cp.code, cp.libelle";
	$sql .= " FROM ".MAIN_DB_PREFIX."paiement_facture as pf, ".MAIN_DB_PREFIX."facture as f, ".MAIN_DB_PREFIX."paiement as p";
	$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."c_paiement as cp ON p.fk_paiement = cp.id";
	$sql .= " WHERE pf.fk_facture = f.rowid AND pf.fk_paiement = p.rowid AND pf.fk_facture = ".((int) $facid);
	$sql .= " ORDER BY p.datep ASC, p.rowid ASC";

	$resql = $db->query($sql);
	if ($resql) {
		while ($row = $db->fetch_object($resql)) {
			$isMulti = (isModEnabled('multicurrency') && $object->multicurrency_tx != 1);
			$applied = $isMulti ? (float) $row->multicurrency_amount : (float) $row->amount;
			$chg = (!$isMulti && $row->code == 'LIQ' && (float) $row->pos_change > 0) ? (float) $row->pos_change : 0.0;
			$received = $applied + $chg;
			$code = (string) $row->code;
			$lbl = isset($payMethodLabels[$code]) ? $payMethodLabels[$code] : ($row->libelle ? $row->libelle : $langs->transnoentitiesnoconv("PaymentTypeShort".$code));
			$paymentRows[] = array(
				'code' => $code,
				'label' => $lbl,
				'applied' => $applied,
				'received' => $received,
				'change' => $chg,
				'currency' => $isMulti ? (string) $row->multicurrency_code : (string) $conf->currency,
				'is_multi' => $isMulti
			);
			$totalPaid += (float) $row->amount;
			if (!empty($row->datep)) {
				$lastPayRaw = (string) $row->datep;
			}
		}
	}
}

// Compute crisp local Date & Time for invoice header (America/Bogota server time)
$invDateStr = $object->date ? date('d/m/Y', (int) $object->date) : date('d/m/Y');
if ($lastPayRaw !== '' && ($tsPay = strtotime($lastPayRaw)) !== false) {
	$invTimeStr = date('h:i A', $tsPay);
} elseif (!empty($object->date_creation)) {
	$invTimeStr = date('h:i A', (int) $object->date_creation);
} else {
	$invTimeStr = date('h:i A');
}

// Balance / credit check
$balanceDue = (!$isCreditNote && $object->status != Facture::STATUS_DRAFT)
	? max(0.0, round((float) $object->total_ttc - $totalPaid, 2))
	: 0.0;

// Signature ID if LNE/blockedlog active
$signatureDisplay = '';
if (isALNERunningVersion() && isModEnabled('blockedlog') && $object->status > $object::STATUS_DRAFT) {
	$unalterablelogid = 'UNDEFINED';
	$sql = "SELECT signature FROM ".MAIN_DB_PREFIX."blockedlog";
	$sql .= " WHERE action = 'BILL_VALIDATE' AND element = 'facture' AND ref_object = '".$db->escape($object->ref)."'";
	$sql .= $db->order('rowid', 'DESC');
	$sql .= $db->plimit(1);
	$resql = $db->query($sql);
	if ($resql && ($objSig = $db->fetch_object($resql))) {
		$unalterablelogid = $objSig->signature;
	}
	$signatureDisplay = dol_trunc(strtoupper($unalterablelogid), 10);
}

// Group VAT breakdown cleanly (sorted by rate: 0%, 5%, 19%)
$vatGroups = array();
$totalItemsCount = 0;
$totalUnitsCount = 0.0;
if (!empty($object->lines)) {
	foreach ($object->lines as $ln) {
		$totalItemsCount++;
		$totalUnitsCount += (float) $ln->qty;
		$rateNum = round((float) $ln->tva_tx, 2);
		$rateKey = sprintf('%06.2f', $rateNum);
		if (!isset($vatGroups[$rateKey])) {
			$vatGroups[$rateKey] = array('rate' => $rateNum, 'base' => 0.0, 'iva' => 0.0, 'ttc' => 0.0);
		}
		$vatGroups[$rateKey]['base'] += (float) $ln->total_ht;
		$vatGroups[$rateKey]['iva'] += (float) $ln->total_tva;
		$vatGroups[$rateKey]['ttc'] += (float) $ln->total_ttc;
	}
	ksort($vatGroups);
}
?>

<style>
html, body {
	margin: 0 !important;
	padding: 0 !important;
	background: #e2e8f0 !important;
	color: #000 !important;
	font-family: 'Segoe UI', Arial, Helvetica, sans-serif !important;
	-webkit-font-smoothing: antialiased;
}
#maxpos-ticket, #maxpos-ticket * {
	box-sizing: border-box !important;
	color: #000 !important;
	font-family: 'Segoe UI', Arial, Helvetica, sans-serif !important;
	line-height: 1.32;
}
#maxpos-ticket {
	width: 302px;
	max-width: 100%;
	margin: 6px auto 10px auto;
	padding: 12px 11px 14px 11px;
	background: #fff !important;
	border: 1px solid #cbd5e1;
	border-radius: 3px;
	box-shadow: 0 2px 10px rgba(15, 23, 42, 0.12);
	font-size: 12px;
}
#maxpos-ticket .rec-center { text-align: center !important; }
#maxpos-ticket .rec-right { text-align: right !important; }
#maxpos-ticket .rec-left { text-align: left !important; }
#maxpos-ticket .rec-num {
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

/* Header */
#maxpos-ticket .rec-store-name {
	font-size: 16.5px;
	font-weight: 900;
	letter-spacing: 0.4px;
	text-transform: uppercase;
	margin: 0 0 3px 0;
	line-height: 1.18;
}
#maxpos-ticket .rec-store-meta {
	font-size: 11px;
	line-height: 1.38;
	margin: 0;
}
#maxpos-ticket .rec-extra-hdr {
	font-size: 11px;
	margin: 4px 0 0 0;
}

/* Dividers */
#maxpos-ticket .rec-hr-solid {
	border: 0;
	border-top: 1.5px solid #000;
	margin: 7px 0;
}
#maxpos-ticket .rec-hr-dash {
	border: 0;
	border-top: 1px dashed #333;
	margin: 7px 0;
}

/* Status Banner */
#maxpos-ticket .rec-status-banner {
	margin: 6px 0;
	padding: 4px 6px;
	border: 1.5px solid #000;
	background: #f1f5f9 !important;
	text-align: center;
	font-size: 11px;
	font-weight: 900;
	letter-spacing: 0.4px;
	text-transform: uppercase;
}

/* Document Title + Ref */
#maxpos-ticket .rec-doc-box {
	text-align: center;
	margin: 4px 0 6px 0;
}
#maxpos-ticket .rec-doc-type {
	font-size: 10.5px;
	font-weight: 800;
	letter-spacing: 0.8px;
	text-transform: uppercase;
}
#maxpos-ticket .rec-doc-ref {
	font-size: 15px;
	font-weight: 900;
	letter-spacing: 0.6px;
	margin-top: 1px;
}

/* Metadata 2-col table */
#maxpos-ticket table.rec-meta-tbl {
	width: 100%;
	border-collapse: collapse;
	margin: 0;
	background: transparent !important;
}
#maxpos-ticket table.rec-meta-tbl tr {
	background: transparent !important;
}
#maxpos-ticket table.rec-meta-tbl td {
	padding: 1.5px 0 !important;
	border: 0 !important;
	font-size: 11.2px;
	vertical-align: top;
	background: transparent !important;
}
#maxpos-ticket table.rec-meta-tbl td.k {
	font-weight: 700;
	width: 36%;
	white-space: nowrap;
	padding-right: 6px !important;
}
#maxpos-ticket table.rec-meta-tbl td.v {
	text-align: right;
	word-break: break-word;
}

/* Items Header & Rows (2-line supermarket style) */
#maxpos-ticket .rec-items-head {
	display: flex;
	justify-content: space-between;
	align-items: center;
	border-top: 1.5px solid #000;
	border-bottom: 1.5px solid #000;
	padding: 4px 0;
	margin-top: 6px;
	font-size: 10.5px;
	font-weight: 900;
	text-transform: uppercase;
	letter-spacing: 0.3px;
}
#maxpos-ticket .rec-item {
	padding: 4.5px 0;
	border-bottom: 1px dotted #888;
}
#maxpos-ticket .rec-item:last-child {
	border-bottom: 1.5px solid #000;
}
#maxpos-ticket .rec-item-name {
	font-size: 11.8px;
	font-weight: 700;
	line-height: 1.24;
	word-break: break-word;
}
#maxpos-ticket .rec-item-ref {
	font-size: 10px;
	font-weight: 600;
	margin-right: 3px;
}
#maxpos-ticket .rec-item-sub {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	margin-top: 2px;
	font-size: 11.2px;
}
#maxpos-ticket .rec-item-calc {
	font-variant-numeric: tabular-nums;
}
#maxpos-ticket .rec-item-iva {
	font-size: 9.8px;
	margin-left: 4px;
}
#maxpos-ticket .rec-item-tot {
	font-size: 12.2px;
	font-weight: 800;
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
	padding-left: 8px;
}

/* Item count strip */
#maxpos-ticket .rec-count-row {
	display: flex;
	justify-content: space-between;
	font-size: 10.8px;
	font-weight: 700;
	padding: 4px 0 2px 0;
}

/* Totals block */
#maxpos-ticket table.rec-tot-tbl {
	width: 100%;
	border-collapse: collapse;
	margin: 4px 0 0 0;
	background: transparent !important;
}
#maxpos-ticket table.rec-tot-tbl tr {
	background: transparent !important;
}
#maxpos-ticket table.rec-tot-tbl td {
	padding: 2px 0 !important;
	border: 0 !important;
	font-size: 11.8px;
	background: transparent !important;
}
#maxpos-ticket table.rec-tot-tbl td.val {
	text-align: right;
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
	font-weight: 700;
}

/* Prominent Grand Total Box */
#maxpos-ticket .rec-grand-box {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	border-top: 2px solid #000;
	border-bottom: 2px solid #000;
	background: #f1f5f9 !important;
	padding: 7px 5px;
	margin: 6px 0;
}
#maxpos-ticket .rec-grand-lbl {
	font-size: 13px;
	font-weight: 900;
	text-transform: uppercase;
	letter-spacing: 0.3px;
}
#maxpos-ticket .rec-grand-val {
	font-size: 18px;
	font-weight: 900;
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

/* Payment & Change Box */
#maxpos-ticket .rec-sec-title {
	font-size: 10px;
	font-weight: 900;
	text-transform: uppercase;
	letter-spacing: 0.6px;
	margin: 7px 0 3px 0;
	border-bottom: 1px dashed #333;
	padding-bottom: 2px;
}
#maxpos-ticket .rec-change-row td {
	font-size: 13px !important;
	font-weight: 900 !important;
	padding-top: 4px !important;
	border-top: 1px dashed #000 !important;
}
#maxpos-ticket .rec-due-box {
	margin-top: 5px;
	padding: 5px 6px;
	border: 1.5px solid #000;
	display: flex;
	justify-content: space-between;
	font-size: 12px;
	font-weight: 900;
}

/* Compact VAT breakdown table */
#maxpos-ticket table.rec-vat-tbl {
	width: 100%;
	border-collapse: collapse;
	margin-top: 2px;
	background: transparent !important;
}
#maxpos-ticket table.rec-vat-tbl th,
#maxpos-ticket table.rec-vat-tbl td {
	padding: 2px 2px !important;
	border: 0 !important;
	font-size: 10.6px;
	background: transparent !important;
	font-variant-numeric: tabular-nums;
}
#maxpos-ticket table.rec-vat-tbl th {
	font-weight: 800;
	border-bottom: 1px solid #333 !important;
	text-align: right;
}
#maxpos-ticket table.rec-vat-tbl th:first-child,
#maxpos-ticket table.rec-vat-tbl td:first-child {
	text-align: left;
}
#maxpos-ticket table.rec-vat-tbl td {
	text-align: right;
}

/* Footer & Barcode */
#maxpos-ticket .rec-footer {
	text-align: center;
	font-size: 11.2px;
	font-weight: 700;
	margin-top: 8px;
	padding-top: 6px;
	border-top: 1px dashed #333;
}
#maxpos-ticket .rec-paynote {
	text-align: center;
	font-size: 10.5px;
	margin-top: 6px;
	padding: 4px 5px;
	border: 1px dashed #444;
}
#maxpos-ticket .rec-barcode {
	text-align: center;
	margin-top: 8px;
}
#maxpos-ticket .rec-barcode-txt {
	font-family: 'Courier New', Courier, monospace !important;
	font-size: 10px;
	font-weight: 700;
	letter-spacing: 1.5px;
	margin-top: 1px;
}
#maxpos-ticket .rec-printed-at {
	text-align: center;
	font-size: 9.5px;
	margin-top: 6px;
	opacity: 0.85;
}

@media print {
	/* CRITICAL FOR POS-80C / 80mm CONTINUOUS ROLL THERMAL PRINTERS:
	   @page { margin: 0 } disables Edge/Chrome headers & footers (URL + 1/1 at 3276mm)
	   so the thermal driver stops & cuts immediately after the last printed line! */
	@page {
		margin: 0 !important;
	}
	html, body {
		width: 71mm !important;
		height: auto !important;
		min-height: 0 !important;
		max-height: none !important;
		background: transparent !important;
		margin: 0 !important;
		padding: 0 !important;
		overflow: visible !important;
	}
	#maxpos-ticket {
		width: 71mm !important;
		max-width: 71mm !important;
		height: auto !important;
		margin: 0 !important;
		padding: 1.5mm 2mm 3mm 2mm !important;
		border: 0 !important;
		border-radius: 0 !important;
		box-shadow: none !important;
		background: transparent !important;
	}
	#maxpos-ticket .rec-grand-box,
	#maxpos-ticket .rec-status-banner {
		background: transparent !important;
	}
}
</style>

<div id="maxpos-ticket">
	<!-- 1. Encabezado del Negocio -->
	<div class="rec-center">
		<div class="rec-store-name"><?php echo dolPrintHTML($storeName); ?></div>
		<div class="rec-store-meta">
			<?php if ($nitStore !== '') echo '<b>NIT:</b> '.dolPrintHTML($nitStore).'<br>'; ?>
			<?php if ($addrStore !== '' || $townStore !== '') echo dolPrintHTML(trim($addrStore.($townStore ? ' — '.$townStore : ''))).'<br>'; ?>
			<?php if ($telStore !== '') echo '<b>Tel:</b> '.dolPrintHTML($telStore).'<br>'; ?>
			<?php if ($regStore !== '') echo dolPrintHTML($regStore).'<br>'; ?>
		</div>
		<?php if ($extraHeaderHtml !== '') { ?>
			<div class="rec-extra-hdr"><?php echo $extraHeaderHtml; ?></div>
		<?php } ?>
	</div>

	<hr class="rec-hr-solid">

	<!-- 2. Tipo de Documento y Número -->
	<div class="rec-doc-box">
		<div class="rec-doc-type">
			<?php
			if ($isCreditNote) {
				echo 'NOTA CRÉDITO / DEVOLUCIÓN';
			} elseif ($gift == 1) {
				echo 'COMPROBANTE DE REGALO';
			} else {
				echo dolPrintHTML(getDolGlobalString('TAKEPOS_RECEIPT_NAME') ?: 'FACTURA DE VENTA POS');
			}
			?>
		</div>
		<div class="rec-doc-ref"><?php echo dolPrintHTML($refDisplay); ?></div>
	</div>

	<?php if (GETPOST('specimen')) { ?>
		<div class="rec-status-banner">*** DOCUMENTO DE PRUEBA ***</div>
	<?php } elseif ($isCreditNote) { ?>
		<div class="rec-status-banner">*** ANULACIÓN / NOTA CRÉDITO ***</div>
	<?php } elseif ($object->status == Facture::STATUS_DRAFT) { ?>
		<div class="rec-status-banner">*** RECIBO PROVISIONAL (SIN PAGAR) ***</div>
	<?php } elseif ($balanceDue > 0.01) { ?>
		<div class="rec-status-banner">*** VENTA A CRÉDITO / FIADO ***</div>
	<?php } elseif ($isADuplicata) { ?>
		<div class="rec-status-banner">*** COPIA / REIMPRESIÓN<?php echo getDolGlobalString('TAKEPOS_SHOW_PRINT_COUNTER_ON_RECEIPT') ? ' #'.($object->pos_print_counter - 1) : ''; ?> ***</div>
	<?php } ?>

	<!-- 3. Datos de Venta -->
	<table class="rec-meta-tbl">
		<tr>
			<td class="k">Fecha / Hora:</td>
			<td class="v rec-num"><?php echo dolPrintHTML($invDateStr.'  '.$invTimeStr); ?></td>
		</tr>
		<tr>
			<td class="k">Caja / Cajero:</td>
			<td class="v"><?php echo dolPrintHTML($terminalLabel.($cashierName !== '' ? ' · '.$cashierName : '')); ?></td>
		</tr>
		<?php if (getDolGlobalString('TAKEPOS_SHOW_CUSTOMER', '1')) { ?>
		<tr>
			<td class="k">Cliente:</td>
			<td class="v"><b><?php echo dolPrintHTML($customerName); ?></b></td>
		</tr>
		<?php $invNoteName = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($object->note_public ?? '')))); if ($invNoteName !== '') { ?>
		<tr>
			<td class="k">Nombre / Ped:</td>
			<td class="v"><b><?php echo dolPrintHTML($invNoteName); ?></b></td>
		</tr>
		<?php } ?>
		<?php if ($customerNit !== '') { ?>
		<tr>
			<td class="k">NIT / C.C.:</td>
			<td class="v rec-num"><?php echo dolPrintHTML($customerNit); ?></td>
		</tr>
		<?php } ?>
		<tr>
			<td class="k">Tarifa:</td>
			<td class="v"><b><?php echo dolPrintHTML($priceListLabel); ?></b></td>
		</tr>
		<?php } ?>
		<?php if ($signatureDisplay !== '') { ?>
		<tr>
			<td class="k">Firma ID:</td>
			<td class="v rec-num"><?php echo dolPrintHTML($signatureDisplay); ?></td>
		</tr>
		<?php } ?>
	</table>

	<!-- 4. Detalle de Productos (2 líneas por ítem estilo supermercado) -->
	<div class="rec-items-head">
		<span>Descripción &nbsp;/&nbsp; Cant × P.Unit</span>
		<span><?php echo ($gift != 1) ? 'Total' : 'Cant.'; ?></span>
	</div>

	<div class="rec-items-list">
	<?php
	if ($action == 'without_details') {
		$qtyW = GETPOSTINT('qty') > 0 ? GETPOSTINT('qty') : 1;
		$unitW = ($qtyW > 0) ? ((float) $object->total_ttc / $qtyW) : (float) $object->total_ttc;
		$lblW = trim((string) GETPOST('label', 'alphanohtml'));
		if ($lblW === '') $lblW = 'Consumo / Varios';
		$totalItemsCount = 1;
		$totalUnitsCount = (float) $qtyW;
		?>
		<div class="rec-item">
			<div class="rec-item-name"><?php echo dolPrintHTML($lblW); ?></div>
			<div class="rec-item-sub">
				<span class="rec-item-calc">
					<?php echo maxpos_rec_qty($qtyW); ?><?php if ($gift != 1) echo ' × '.maxpos_rec_cop($unitW); ?>
				</span>
				<span class="rec-item-tot"><?php echo ($gift != 1) ? maxpos_rec_cop($object->total_ttc) : maxpos_rec_qty($qtyW); ?></span>
			</div>
		</div>
		<?php
	} else {
		foreach ($object->lines as $line) {
			$lQty = (float) $line->qty;
			$lUnitTtc = (abs($lQty) > 0.0001) ? ((float) $line->total_ttc / $lQty) : (float) $line->subprice;
			$lName = !empty($line->product_label) ? trim((string) $line->product_label) : trim((string) strip_tags((string) $line->desc));
			if ($lName === '') $lName = 'Producto';
			$lRef = !empty($line->product_ref) ? trim((string) $line->product_ref) : '';
			$lIva = round((float) $line->tva_tx, 1);
			$ivaTag = ($lIva > 0) ? ('IVA '.$lIva.'%') : 'Exento';
			?>
		<div class="rec-item">
			<div class="rec-item-name"><?php echo dolPrintHTML($lName); ?></div>
			<div class="rec-item-sub">
				<span class="rec-item-calc">
					<?php echo maxpos_rec_qty($lQty); ?>
					<?php if ($gift != 1) { ?>
						× <?php echo maxpos_rec_cop($lUnitTtc); ?>
						<span class="rec-item-iva">(<?php echo $ivaTag; ?>)</span>
					<?php } ?>
				</span>
				<span class="rec-item-tot">
					<?php echo ($gift != 1) ? maxpos_rec_cop($line->total_ttc) : maxpos_rec_qty($lQty); ?>
				</span>
			</div>
		</div>
			<?php
		}
	}
	?>
	</div>

	<div class="rec-count-row">
		<span>Artículos: <?php echo (int) $totalItemsCount; ?></span>
		<span class="rec-num">Cant. total: <?php echo maxpos_rec_qty($totalUnitsCount); ?></span>
	</div>

	<?php if ($gift != 1) { ?>
	<!-- 5. Totales -->
	<table class="rec-tot-tbl">
		<tr>
			<td>Subtotal (Base antes de IVA)</td>
			<td class="val"><?php echo maxpos_rec_cop($object->total_ht); ?></td>
		</tr>
		<tr>
			<td>Total IVA</td>
			<td class="val"><?php echo maxpos_rec_cop($object->total_tva); ?></td>
		</tr>
		<?php if (($mysoc->localtax1_assuj == "1" && $mysoc->useLocalTax(1)) || price2num($object->total_localtax1, 'MU')) { ?>
		<tr>
			<td><?php echo dolPrintHTML($langs->trans("TotalLT1")); ?></td>
			<td class="val"><?php echo maxpos_rec_cop($object->total_localtax1); ?></td>
		</tr>
		<?php } ?>
		<?php if (($mysoc->localtax2_assuj == "1" && $mysoc->useLocalTax(2)) || price2num($object->total_localtax2, 'MU')) { ?>
		<tr>
			<td><?php echo dolPrintHTML($langs->trans("TotalLT2")); ?></td>
			<td class="val"><?php echo maxpos_rec_cop($object->total_localtax2); ?></td>
		</tr>
		<?php } ?>
	</table>

	<div class="rec-grand-box">
		<span class="rec-grand-lbl"><?php echo $isCreditNote ? 'TOTAL DEVOLUCIÓN' : 'TOTAL A PAGAR'; ?></span>
		<span class="rec-grand-val"><?php echo maxpos_rec_cop($object->total_ttc); ?></span>
	</div>

	<?php
	if (isModEnabled('multicurrency') && !empty($_SESSION["takeposcustomercurrency"]) && $_SESSION["takeposcustomercurrency"] != "" && $conf->currency != $_SESSION["takeposcustomercurrency"]) {
		include_once DOL_DOCUMENT_ROOT.'/multicurrency/class/multicurrency.class.php';
		$multicurrency = new MultiCurrency($db);
		$multicurrency->fetch(0, $_SESSION["takeposcustomercurrency"]);
		echo '<table class="rec-tot-tbl"><tr><td>Total '.$_SESSION["takeposcustomercurrency"].'</td><td class="val">'.price($object->total_ttc * $multicurrency->rate->rate, 1, '', 1, -1, -1, $_SESSION["takeposcustomercurrency"]).'</td></tr></table>';
	}
	?>

	<!-- 6. Medios de Pago y Vuelto -->
	<?php
	if (isALNERunningVersion()) {
		$conf->global->TAKEPOS_PRINT_PAYMENT_METHOD = 1;
	}
	if (getDolGlobalString('TAKEPOS_PRINT_PAYMENT_METHOD', '1')) {
		?>
		<div class="rec-sec-title">Forma de Pago</div>
		<table class="rec-tot-tbl">
		<?php
		if (!empty($paymentRows)) {
			foreach ($paymentRows as $pr) {
				$payAmtTxt = $pr['is_multi']
					? price($pr['received'], 1, '', 1, -1, -1, $pr['currency'])
					: maxpos_rec_cop($pr['received']);
				$payLbl = $pr['label'].(($pr['code'] === 'LIQ' && $pr['change'] > 0) ? ' recibido' : '');
				echo '<tr><td>'.dolPrintHTML($payLbl).'</td><td class="val">'.$payAmtTxt.'</td></tr>';
				if ($pr['code'] === 'LIQ' && $pr['change'] > 0) {
					echo '<tr class="rec-change-row"><td>VUELTO / CAMBIO</td><td class="val">'.maxpos_rec_cop($pr['change']).'</td></tr>';
				}
			}
		} elseif ($balanceDue > 0.01) {
			echo '<tr><td>Modalidad</td><td class="val">CRÉDITO / FIADO</td></tr>';
		} elseif ($object->status == Facture::STATUS_DRAFT) {
			echo '<tr><td>Estado</td><td class="val">Pendiente de cobro</td></tr>';
		}
		?>
		</table>
		<?php if ($balanceDue > 0.01) { ?>
			<div class="rec-due-box">
				<span>SALDO PENDIENTE</span>
				<span class="rec-num"><?php echo maxpos_rec_cop($balanceDue); ?></span>
			</div>
		<?php } ?>
		<?php
	}
	?>

	<!-- 7. Desglose de Impuestos (IVA) -->
	<?php if (!empty($vatGroups)) { ?>
		<div class="rec-sec-title">Desglose de IVA</div>
		<table class="rec-vat-tbl">
			<thead>
				<tr>
					<th>Tarifa</th>
					<th>Base</th>
					<th>IVA</th>
					<th>Total</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($vatGroups as $vg) {
					$rLbl = ($vg['rate'] > 0) ? ('IVA '.rtrim(rtrim(number_format($vg['rate'], 1, '.', ''), '0'), '.').'%') : 'IVA 0%';
					?>
				<tr>
					<td><?php echo $rLbl; ?></td>
					<td><?php echo maxpos_rec_cop($vg['base']); ?></td>
					<td><?php echo maxpos_rec_cop($vg['iva']); ?></td>
					<td><b><?php echo maxpos_rec_cop($vg['ttc']); ?></b></td>
				</tr>
				<?php } ?>
			</tbody>
		</table>
	<?php } ?>
	<?php } // end if $gift != 1 ?>

	<!-- 8. Pie de Página y Código de Barras -->
	<?php
	$constFreeText = 'TAKEPOS_FOOTER'.(empty($_SESSION['takeposterminal']) ? '0' : $_SESSION['takeposterminal']);
	$footerFinal = '';
	if (getDolGlobalString('TAKEPOS_FOOTER') || getDolGlobalString($constFreeText)) {
		$substitutionarray = getCommonSubstitutionArray($langs);
		complete_substitutions_array($substitutionarray, $langs, $object);
		if (getDolGlobalString($constFreeText)) {
			$footerFinal .= make_substitutions(getDolGlobalString($constFreeText), $substitutionarray);
		}
		if (getDolGlobalString('TAKEPOS_FOOTER')) {
			$footerFinal .= ($footerFinal !== '' ? "\n" : '').make_substitutions(getDolGlobalString('TAKEPOS_FOOTER'), $substitutionarray);
		}
	} else {
		$footerFinal = '¡Gracias por su compra en '.$storeName.'!';
	}
	?>
	<div class="rec-footer"><?php echo nl2br($footerFinal); ?></div>

	<?php
	$payNoteStore = trim((string) getDolGlobalString('MAXPOS_PAYMENT_NOTE', ''));
	if ($payNoteStore !== '') {
		print '<div class="rec-paynote">'.nl2br(dolPrintHTML($payNoteStore)).'</div>';
	}

	// Crisp offline Code 128B barcode of Invoice Ref for fast returns / lookup
	if (!empty($object->ref) && !GETPOST('specimen')) {
		$bcPatterns = [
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
		$bcClean = preg_replace('/[^\x20-\x7E]/', '', (string) $object->ref);
		if ($bcClean !== '') {
			$bcCodes = [104];
			$bcChk = 104;
			$bcLen = strlen($bcClean);
			for ($bi = 0; $bi < $bcLen; $bi++) {
				$bv = ord($bcClean[$bi]) - 32;
				$bcCodes[] = $bv;
				$bcChk += $bv * ($bi + 1);
			}
			$bcCodes[] = $bcChk % 103;
			$bcCodes[] = 106;
			$bx = 6;
			$bRects = '';
			foreach ($bcCodes as $bc) {
				$bPat = $bcPatterns[$bc] ?? '212222';
				for ($bj = 0; $bj < strlen($bPat); $bj++) {
					$bw = (int) $bPat[$bj];
					if ($bj % 2 === 0) $bRects .= '<rect x="'.$bx.'" y="0" width="'.$bw.'" height="26" fill="#000"/>';
					$bx += $bw;
				}
			}
			$bTotW = $bx + 6;
			print '<div class="rec-barcode">';
			print '<svg viewBox="0 0 '.$bTotW.' 26" width="88%" height="26" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">'.$bRects.'</svg>';
			print '<div class="rec-barcode-txt">'.dolPrintHTML($bcClean).'</div>';
			print '</div>';
		}
	}

	if (isALNEQualifiedVersion() || isALNERunningVersion()) {
		$langs->load("blockedlog");
		print '<div class="rec-center" style="font-size:10px;margin-top:6px;"><i>';
		$infotoshow = '';
		if ($mysoc->country_code == 'FR') {
			$islne = isALNEQualifiedVersion(1, 1);
			if ($islne) {
				if (preg_match('/\-/', DOL_VERSION)) {
					$infotoshow = $langs->trans("LNECandidatePOSSystem");
				} else {
					$infotoshow = $langs->trans("LNECertifiedPOSSystem");
				}
			}
		}
		if ($infotoshow) print $infotoshow."<br>";
		if ($mysoc->idprof2) {
			print $langs->transcountry("ProfId2Short", $mysoc->country_code).': '.$mysoc->idprof2;
		} elseif ($mysoc->idprof1) {
			print $langs->transcountry("ProfId1Short", $mysoc->country_code).': '.$mysoc->idprof1;
		} else {
			print 'ERROR: SIREN/SIRET not defined. Ticket not valid !!!';
		}
		if ($mysoc->tva_intra) {
			print ' - '.$langs->trans("VATIntra").': '.$mysoc->tva_intra;
		}
		print "</i></div>\n";
	}
	?>
	<div class="rec-printed-at">
		Impreso: <?php echo date('d/m/Y h:i A'); ?>
	</div>
</div>

<?php
if (!GETPOST('forcenoautoopen') && !GETPOST('specimen') && empty($nojs)) {
	?>
	<script type="text/javascript">
	<?php
	if ($facid) {
		print 'console.log("ref = '.$object->ref.' - pos_print_counter = '.$object->pos_print_counter.'");';
		print 'window.print();';
	} //Avoid print when is specimen
	?>
	</script>
	<?php
}

print "</body>";
?>
</html>
