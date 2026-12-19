<?php
if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
if (!defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

require '../../main.inc.php';
require_once __DIR__.'/init_db.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

// Admin Panel ERP endpoints require admin or product-create permission (blocks Cashier-only users)
if (!$user->admin && !$user->hasRight('produit', 'creer')) {
	http_response_code(403);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['ok' => false, 'error' => 'Acceso solo para Administradores']);
	exit;
}

$action = GETPOST('action', 'aZ09');
$entity = (int) $conf->entity;
$warehouseId = getDolGlobalInt('CASHDESK_ID_WAREHOUSE1', 1);
$backupDir = DOL_DATA_ROOT.'/maxpos_backups';

// Direct file download for backup
if ($action === 'download_backup') {
	$fname = basename((string) GETPOST('file', 'alphanohtml'));
	if (!preg_match('/^backup_(dolibarr|auto|pre_import)_[0-9_]+\.sql$/', $fname)) {
		http_response_code(400);
		echo "Nombre de archivo inválido.";
		exit;
	}
	$full = $backupDir.'/'.$fname;
	if (!is_file($full)) {
		http_response_code(404);
		echo "Archivo no encontrado.";
		exit;
	}
	header('Content-Type: application/sql');
	header('Content-Disposition: attachment; filename="'.$fname.'"');
	header('Content-Length: '.filesize($full));
	readfile($full);
	exit;
}

header('Content-Type: application/json; charset=utf-8');

function erp_json($arr) {
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit;
}

function erp_clean($s) {
	$s = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $s);
	$s = preg_replace('/\s+/', ' ', $s);
	return trim($s);
}

function erp_valid_date($d) {
	return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d) ? $d : date('Y-m-d');
}

/* ==================== 1. PROVEEDORES (CREAR / EDITAR) ==================== */
if ($action === 'suppliers_list') {
	$q = erp_clean(GETPOST('q', 'alphanohtml'));
	$where = "s.entity=".$entity." AND s.fournisseur=1";
	if ($q !== '') {
		$esc = $db->escape($q);
		$where .= " AND (s.nom LIKE '%".$esc."%' OR s.siren LIKE '%".$esc."%' OR s.code_fournisseur LIKE '%".$esc."%')";
	}
	$sql = "SELECT s.rowid, s.nom, s.code_fournisseur, s.siren AS nit, s.phone, s.email, s.address,
		(SELECT COALESCE(SUM(p.total_ttc - p.paid_amount),0) FROM ".MAIN_DB_PREFIX."maxpos_purchase p WHERE p.entity=".$entity." AND p.fk_soc=s.rowid AND p.status='PENDIENTE') AS debt
		FROM ".MAIN_DB_PREFIX."societe s
		WHERE ".$where." ORDER BY s.nom ASC LIMIT 200";
	$res = $db->query($sql);
	$rows = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$rows[] = [
			'id' => (int) $o->rowid,
			'name' => $o->nom,
			'code' => (string) ($o->code_fournisseur ?? ''),
			'nit' => (string) ($o->nit ?? ''),
			'phone' => (string) ($o->phone ?? ''),
			'email' => (string) ($o->email ?? ''),
			'address' => (string) ($o->address ?? ''),
			'debt' => round((float) $o->debt, 2),
		];
	}
	erp_json(['ok' => true, 'items' => $rows]);
}

if ($action === 'save_supplier') {
	$id = GETPOSTINT('id');
	$name = erp_clean(GETPOST('name', 'alphanohtml'));
	$nit = erp_clean(GETPOST('nit', 'alphanohtml'));
	$phone = erp_clean(GETPOST('phone', 'alphanohtml'));
	$email = erp_clean(GETPOST('email', 'alphanohtml'));
	$address = erp_clean(GETPOST('address', 'alphanohtml'));

	if ($name === '') erp_json(['ok' => false, 'error' => 'El nombre del proveedor es obligatorio.']);

	$s = new Societe($db);
	if ($id > 0) {
		if ($s->fetch($id) <= 0) erp_json(['ok' => false, 'error' => 'Proveedor no encontrado.']);
		$s->name = $name;
		$s->idprof1 = $nit;
		$s->phone = $phone;
		$s->email = $email;
		$s->address = $address;
		$s->fournisseur = 1;
		$r = $s->update($id, $user);
		if ($r < 0) erp_json(['ok' => false, 'error' => $s->error.' '.implode('; ', $s->errors)]);
		erp_json(['ok' => true, 'id' => $id, 'message' => 'Proveedor actualizado.']);
	} else {
		$s->name = $name;
		$s->fournisseur = 1;
		$s->client = 0;
		$s->code_fournisseur = 'auto';
		$s->idprof1 = $nit;
		$s->phone = $phone;
		$s->email = $email;
		$s->address = $address;
		$s->country_id = 70;
		$s->tva_assuj = 1;
		$nid = $s->create($user);
		if ($nid < 0) erp_json(['ok' => false, 'error' => $s->error.' '.implode('; ', $s->errors)]);
		erp_json(['ok' => true, 'id' => (int) $nid, 'message' => 'Proveedor creado correctamente.']);
	}
}

/* ==================== 2. COMPRAS, ACTUALIZACIÓN DE COSTOS Y CxP ==================== */
if ($action === 'save_purchase') {
	$fkSoc = GETPOSTINT('supplier_id');
	$supInvoice = erp_clean(GETPOST('supplier_invoice', 'alphanohtml'));
	$datePur = erp_valid_date(GETPOST('date_purchase', 'alpha'));
	$dateDue = GETPOST('date_due', 'alpha');
	if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dateDue)) $dateDue = $datePur;
	$payMode = GETPOST('pay_mode', 'aZ09'); // CONTADO_CAJA, CONTADO_BANCO, CREDITO
	$initialPaid = round((float) str_replace(',', '.', (string) GETPOST('paid_amount', 'alpha')), 2);
	$notes = erp_clean(GETPOST('notes', 'alphanohtml'));
	$linesJson = GETPOST('lines_json', 'none');
	$lines = json_decode((string) $linesJson, true);

	if (!is_array($lines) || count($lines) === 0) {
		erp_json(['ok' => false, 'error' => 'Agrega al menos un producto a la factura de compra.']);
	}

	$supObj = null;
	$supName = 'Proveedor General';
	if ($fkSoc > 0) {
		$supObj = new Societe($db);
		if ($supObj->fetch($fkSoc) > 0) $supName = $supObj->name;
		else $supObj = null;
	}

	// Generate sequential ref CMP-YYMM-XXXX
	$prefix = 'CMP-'.date('ym').'-';
	$rSeq = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."maxpos_purchase WHERE entity=".$entity." AND ref_purchase LIKE '".$db->escape($prefix)."%'");
	$nSeq = ($rSeq && ($os = $db->fetch_object($rSeq))) ? ((int) $os->n + 1) : 1;
	$refPur = $prefix . str_pad((string) $nSeq, 4, '0', STR_PAD_LEFT);

	$totalHt = 0.0; $totalTva = 0.0; $totalTtc = 0.0;
	$cleanLines = [];

	foreach ($lines as $ln) {
		$pid = (int) ($ln['id'] ?? 0);
		$qty = (float) ($ln['qty'] ?? 0);
		$newCostTtc = round((float) ($ln['cost_ttc'] ?? 0), 2);
		$newDetal = round((float) ($ln['detal_ttc'] ?? 0), 2);
		$newMayor = round((float) ($ln['mayor_ttc'] ?? 0), 2);
		$updatePrices = !empty($ln['update_prices']);
		if ($pid <= 0 || $qty <= 0) continue;

		$prod = new Product($db);
		if ($prod->fetch($pid) <= 0) continue;

		$iva = isset($ln['iva']) ? (float) $ln['iva'] : (float) $prod->tva_tx;
		$oldCostHt = (float) $prod->cost_price > 0 ? (float) $prod->cost_price : (float) $prod->pmp;
		$oldCostTtc = round($oldCostHt * (1 + $iva / 100), 2);
		$newCostHt = ($newCostTtc > 0) ? round($newCostTtc / (1 + $iva / 100), 2) : $oldCostHt;
		$subTtc = round($qty * $newCostTtc, 2);
		$subHt = round($subTtc / (1 + $iva / 100), 2);
		$subTva = round($subTtc - $subHt, 2);

		$totalHt += $subHt;
		$totalTva += $subTva;
		$totalTtc += $subTtc;

		$cleanLines[] = [
			'prod' => $prod,
			'qty' => $qty,
			'iva' => $iva,
			'old_cost_ttc' => $oldCostTtc,
			'new_cost_ttc' => $newCostTtc,
			'new_cost_ht' => $newCostHt,
			'new_detal' => $newDetal,
			'new_mayor' => $newMayor,
			'update_prices' => $updatePrices,
			'sub_ttc' => $subTtc,
		];
	}

	if (empty($cleanLines)) {
		erp_json(['ok' => false, 'error' => 'No hay líneas válidas con cantidad mayor a 0.']);
	}

	$paidAmount = ($payMode === 'CREDITO') ? min($totalTtc, max(0.0, $initialPaid)) : $totalTtc;
	$status = ($paidAmount + 0.01 >= $totalTtc) ? 'PAGADA' : 'PENDIENTE';

	$sqlIns = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_purchase (entity, ref_purchase, supplier_invoice, fk_soc, supplier_name, date_purchase, date_due, pay_mode, total_ht, total_tva, total_ttc, paid_amount, status, notes, fk_user, date_creation) VALUES ("
		.$entity.", '".$db->escape($refPur)."', '".$db->escape($supInvoice)."', ".$fkSoc.", '".$db->escape($supName)."', '".$db->escape($datePur)."', '".$db->escape($dateDue)."', '".$db->escape($payMode)."', ".(float)$totalHt.", ".(float)$totalTva.", ".(float)$totalTtc.", ".(float)$paidAmount.", '".$db->escape($status)."', '".$db->escape($notes)."', ".(int)$user->id.", NOW())";
	if (!$db->query($sqlIns)) {
		erp_json(['ok' => false, 'error' => 'Error guardando compra: '.$db->lasterror()]);
	}
	$purId = (int) $db->last_insert_id(MAIN_DB_PREFIX.'maxpos_purchase');

	foreach ($cleanLines as $cl) {
		$prod = $cl['prod'];
		$pid = (int) $prod->id;

		// 1. Insert purchase line
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_purchase_line (fk_purchase, fk_product, product_ref, product_label, qty, old_cost_ttc, new_cost_ttc, iva_tx, new_detal_ttc, new_mayor_ttc, subtotal_ttc) VALUES ("
			.$purId.", ".$pid.", '".$db->escape($prod->ref)."', '".$db->escape($prod->label)."', ".(float)$cl['qty'].", ".(float)$cl['old_cost_ttc'].", ".(float)$cl['new_cost_ttc'].", ".(float)$cl['iva'].", ".(float)$cl['new_detal'].", ".(float)$cl['new_mayor'].", ".(float)$cl['sub_ttc'].")");

		// 2. Add stock to Bodega Principal
		$labelMov = 'Compra '.$refPur.($supInvoice ? ' (Fact. '.$supInvoice.')' : '').' - '.$supName;
		$prod->correct_stock($user, $warehouseId, $cl['qty'], 0, $labelMov, $cl['new_cost_ht']);

		// 3. Update Product cost_price & pmp
		if ($cl['new_cost_ht'] > 0) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."product SET cost_price=".(float)$cl['new_cost_ht'].", pmp=".(float)$cl['new_cost_ht'].", tva_tx=".(float)$cl['iva']." WHERE rowid=".$pid);
		}

		// 4. Update supplier buy price
		if ($supObj && $cl['new_cost_ht'] > 0) {
			$pf = new ProductFournisseur($db);
			$pf->id = $pid;
			$pf->ref = $prod->ref;
			$pf->update_buyprice(1, $cl['new_cost_ht'], $user, 'HT', $supObj, 0, $prod->ref, $cl['iva']);
		}

		// 5. Update Detal & Mayorista sale prices if requested
		if ($cl['update_prices'] && $cl['new_detal'] > 0) {
			$mPrice = ($cl['new_mayor'] > 0) ? $cl['new_mayor'] : $cl['new_detal'];
			$minP = min($cl['new_detal'], $mPrice);
			$prod->updatePrice($cl['new_detal'], 'TTC', $user, $cl['iva'], $minP, 1);
			$prod->updatePrice($mPrice, 'TTC', $user, $cl['iva'], $minP, 2);
		}
	}

	// If paid from Caja (CONTADO_CAJA or credit with cash downpayment), record cash expense so Cierre de Caja squares!
	if ($payMode === 'CONTADO_CAJA' && $paidAmount > 0) {
		$concept = 'Pago compra '.$refPur.' - '.$supName.($supInvoice ? ' ('.$supInvoice.')' : '');
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_cash_movement (entity, date_mov, datetime_mov, terminal, mov_type, amount, concept, fk_user) VALUES ("
			.$entity.", '".$db->escape($datePur)."', '".$db->escape($datePur.' '.date('H:i:s'))."', 1, 'EXPENSE', ".(float)$paidAmount.", '".$db->escape($concept)."', ".(int)$user->id.")");
	}
	if ($paidAmount > 0) {
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_purchase_payment (entity, fk_purchase, date_pay, amount, pay_mode, concept, fk_user, date_creation) VALUES ("
			.$entity.", ".$purId.", '".$db->escape($datePur)."', ".(float)$paidAmount.", '".$db->escape($payMode)."', 'Pago inicial compra ".$db->escape($refPur)."', ".(int)$user->id.", NOW())");
	}

	erp_json([
		'ok' => true,
		'id' => $purId,
		'ref' => $refPur,
		'total_ttc' => round($totalTtc, 2),
		'status' => $status,
		'message' => "Compra {$refPur} registrada. Inventario y costos actualizados.",
	]);
}

if ($action === 'list_purchases') {
	$status = GETPOST('status', 'aZ09'); // '', 'PENDIENTE', 'PAGADA'
	$where = "entity=".$entity;
	if ($status === 'PENDIENTE' || $status === 'PAGADA') {
		$where .= " AND status='".$db->escape($status)."'";
	}
	$res = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."maxpos_purchase WHERE ".$where." ORDER BY date_purchase DESC, rowid DESC LIMIT 150");
	$items = [];
	$totalDebt = 0.0;
	while ($res && ($o = $db->fetch_object($res))) {
		$balance = max(0.0, round((float)$o->total_ttc - (float)$o->paid_amount, 2));
		if ($o->status === 'PENDIENTE') $totalDebt += $balance;
		$items[] = [
			'id' => (int) $o->rowid,
			'ref' => $o->ref_purchase,
			'supplier_invoice' => $o->supplier_invoice,
			'supplier_id' => (int) $o->fk_soc,
			'supplier_name' => $o->supplier_name,
			'date_purchase' => $o->date_purchase,
			'date_due' => $o->date_due,
			'pay_mode' => $o->pay_mode,
			'total_ttc' => round((float) $o->total_ttc, 2),
			'paid_amount' => round((float) $o->paid_amount, 2),
			'balance' => $balance,
			'status' => $o->status,
			'notes' => (string) ($o->notes ?? ''),
		];
	}
	erp_json(['ok' => true, 'total_debt' => round($totalDebt, 2), 'items' => $items]);
}

if ($action === 'pay_supplier_debt') {
	$purId = GETPOSTINT('purchase_id');
	$amount = round((float) str_replace(',', '.', (string) GETPOST('amount', 'alpha')), 2);
	$payMode = GETPOST('pay_mode', 'aZ09') ?: 'CAJA';
	$datePay = erp_valid_date(GETPOST('date_pay', 'alpha'));
	$concept = erp_clean(GETPOST('concept', 'alphanohtml'));

	$rP = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."maxpos_purchase WHERE rowid=".$purId." AND entity=".$entity." LIMIT 1");
	$p = $rP ? $db->fetch_object($rP) : null;
	if (!$p) erp_json(['ok' => false, 'error' => 'Compra no encontrada.']);

	$balance = round((float)$p->total_ttc - (float)$p->paid_amount, 2);
	if ($amount <= 0 || $amount > $balance + 0.5) {
		erp_json(['ok' => false, 'error' => 'El abono debe ser mayor a 0 y no superar el saldo pendiente.']);
	}
	$newPaid = min((float)$p->total_ttc, round((float)$p->paid_amount + $amount, 2));
	$newStatus = ($newPaid + 0.01 >= (float)$p->total_ttc) ? 'PAGADA' : 'PENDIENTE';

	$db->query("UPDATE ".MAIN_DB_PREFIX."maxpos_purchase SET paid_amount=".(float)$newPaid.", status='".$db->escape($newStatus)."' WHERE rowid=".$purId);
	$desc = $concept !== '' ? $concept : ('Abono proveedor '.$p->supplier_name.' ('.$p->ref_purchase.')');
	$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_purchase_payment (entity, fk_purchase, date_pay, amount, pay_mode, concept, fk_user, date_creation) VALUES ("
		.$entity.", ".$purId.", '".$db->escape($datePay)."', ".(float)$amount.", '".$db->escape($payMode)."', '".$db->escape($desc)."', ".(int)$user->id.", NOW())");

	if ($payMode === 'CAJA') {
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_cash_movement (entity, date_mov, datetime_mov, terminal, mov_type, amount, concept, fk_user) VALUES ("
			.$entity.", '".$db->escape($datePay)."', '".$db->escape($datePay.' '.date('H:i:s'))."', 1, 'EXPENSE', ".(float)$amount.", '".$db->escape($desc)."', ".(int)$user->id.")");
	}
	erp_json(['ok' => true, 'status' => $newStatus, 'message' => 'Abono registrado correctamente.']);
}

/* ==================== 3. KARDEX POR PRODUCTO ==================== */
if ($action === 'product_kardex') {
	$pid = GETPOSTINT('product_id');
	$q = erp_clean(GETPOST('q', 'alphanohtml'));

	if ($pid <= 0 && $q !== '') {
		$esc = $db->escape($q);
		$rF = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."product WHERE entity=".$entity." AND (barcode='".$esc."' OR ref='".$esc."' OR label LIKE '%".$esc."%') LIMIT 1");
		if ($rF && ($of = $db->fetch_object($rF))) $pid = (int) $of->rowid;
	}
	if ($pid <= 0) erp_json(['ok' => false, 'error' => 'Producto no encontrado para Kardex.']);

	$rP = $db->query("SELECT p.rowid, p.ref, p.barcode, p.label, p.tva_tx, p.cost_price, p.pmp, p.price_ttc, p.fk_unit, COALESCE(ps.reel,0) AS stock
		FROM ".MAIN_DB_PREFIX."product p
		LEFT JOIN ".MAIN_DB_PREFIX."product_stock ps ON ps.fk_product=p.rowid AND ps.fk_entrepot=".$warehouseId."
		WHERE p.rowid=".$pid." AND p.entity=".$entity." LIMIT 1");
	$prod = $rP ? $db->fetch_object($rP) : null;
	if (!$prod) erp_json(['ok' => false, 'error' => 'Producto no encontrado.']);

	$rMov = $db->query("SELECT m.rowid, m.datem, m.value, m.price, m.type_mouvement, m.label, u.login
		FROM ".MAIN_DB_PREFIX."stock_mouvement m
		LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid=m.fk_user_author
		WHERE m.fk_product=".$pid." AND m.fk_entrepot=".$warehouseId."
		ORDER BY m.datem DESC, m.rowid DESC LIMIT 120");
	$movs = [];
	while ($rMov && ($om = $db->fetch_object($rMov))) {
		$movs[] = [
			'id' => (int) $om->rowid,
			'date' => $om->datem,
			'qty' => round((float) $om->value, 3),
			'cost_ht' => round((float) $om->price, 2),
			'type' => ((float) $om->value >= 0) ? 'ENTRADA' : 'SALIDA',
			'label' => (string) ($om->label ?? ''),
			'user' => (string) ($om->login ?? 'admin'),
		];
	}

	erp_json([
		'ok' => true,
		'product' => [
			'id' => (int) $prod->rowid,
			'ref' => $prod->ref,
			'barcode' => (string) ($prod->barcode ?? ''),
			'label' => $prod->label,
			'stock' => round((float) $prod->stock, 3),
			'cost_ttc' => round((float)$prod->cost_price * (1 + (float)$prod->tva_tx / 100), 2),
			'detal_ttc' => round((float) $prod->price_ttc, 2),
			'is_kg' => ((int) $prod->fk_unit === 2),
		],
		'movements' => $movs,
	]);
}

/* ==================== 4. CLIENTES Y CARTERA (CUENTAS POR COBRAR / FIADO) ==================== */
if ($action === 'customers_list') {
	$q = erp_clean(GETPOST('q', 'alphanohtml'));
	$where = "s.entity=".$entity." AND s.client IN (1,3)";
	if ($q !== '') {
		$esc = $db->escape($q);
		$where .= " AND (s.nom LIKE '%".$esc."%' OR s.siren LIKE '%".$esc."%' OR s.phone LIKE '%".$esc."%')";
	}
	$sql = "SELECT s.rowid, s.nom, s.code_client, s.siren AS nit, s.phone, s.email, s.address,
		COALESCE(s.price_level, 1) AS price_level,
		COALESCE(s.outstanding_limit, 0) AS credit_limit,
		(SELECT COALESCE(SUM(f.total_ttc),0) FROM ".MAIN_DB_PREFIX."facture f WHERE f.entity=".$entity." AND f.fk_soc=s.rowid AND f.fk_statut=1 AND f.paye=0) -
		(SELECT COALESCE(SUM(pf.amount),0) FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."facture f2 ON f2.rowid=pf.fk_facture WHERE f2.entity=".$entity." AND f2.fk_soc=s.rowid AND f2.fk_statut=1 AND f2.paye=0) AS debt
		FROM ".MAIN_DB_PREFIX."societe s
		WHERE ".$where." ORDER BY debt DESC, s.nom ASC LIMIT 200";
	$res = $db->query($sql);
	$rows = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$rows[] = [
			'id' => (int) $o->rowid,
			'name' => $o->nom,
			'code' => (string) ($o->code_client ?? ''),
			'nit' => (string) ($o->nit ?? ''),
			'phone' => (string) ($o->phone ?? ''),
			'email' => (string) ($o->email ?? ''),
			'address' => (string) ($o->address ?? ''),
			'price_level' => (int) $o->price_level,
			'credit_limit' => round((float) $o->credit_limit, 2),
			'debt' => max(0.0, round((float) $o->debt, 2)),
		];
	}
	erp_json(['ok' => true, 'items' => $rows]);
}

if ($action === 'save_customer') {
	$id = GETPOSTINT('id');
	$name = erp_clean(GETPOST('name', 'alphanohtml'));
	$nit = erp_clean(GETPOST('nit', 'alphanohtml'));
	$phone = erp_clean(GETPOST('phone', 'alphanohtml'));
	$address = erp_clean(GETPOST('address', 'alphanohtml'));
	$priceLevel = max(1, min(2, GETPOSTINT('price_level') ?: 1));
	$creditLimit = max(0.0, round((float) str_replace(',', '.', (string) GETPOST('credit_limit', 'alpha')), 2));

	if ($name === '') erp_json(['ok' => false, 'error' => 'El nombre del cliente es obligatorio.']);

	$c = new Societe($db);
	if ($id > 0) {
		if ($c->fetch($id) <= 0) erp_json(['ok' => false, 'error' => 'Cliente no encontrado.']);
		$c->name = $name;
		$c->idprof1 = $nit;
		$c->phone = $phone;
		$c->address = $address;
		$c->outstanding_limit = $creditLimit;
		$r = $c->update($id, $user);
		if ($r < 0) erp_json(['ok' => false, 'error' => $c->error.' '.implode('; ', $c->errors)]);
		$c->setPriceLevel($priceLevel, $user);
		erp_json(['ok' => true, 'id' => $id, 'message' => 'Cliente actualizado correctamente.']);
	} else {
		$c->name = $name;
		$c->client = 1;
		$c->fournisseur = 0;
		$c->code_client = 'auto';
		$c->idprof1 = $nit;
		$c->phone = $phone;
		$c->address = $address;
		$c->country_id = 70;
		$c->tva_assuj = 1;
		$c->outstanding_limit = $creditLimit;
		$nid = $c->create($user);
		if ($nid < 0) erp_json(['ok' => false, 'error' => $c->error.' '.implode('; ', $c->errors)]);
		$c->fetch($nid);
		$c->setPriceLevel($priceLevel, $user);
		erp_json(['ok' => true, 'id' => (int) $nid, 'message' => 'Cliente creado correctamente.']);
	}
}

if ($action === 'receivables_list') {
	$sql = "SELECT f.rowid, f.ref, f.datef, f.total_ttc, f.fk_soc, s.nom AS customer_name, s.phone, COALESCE(s.outstanding_limit,0) AS credit_limit,
		COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture=f.rowid), 0) AS paid
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.fk_statut=1 AND f.paye=0
		ORDER BY f.datef ASC, f.rowid ASC";
	$res = $db->query($sql);
	$items = [];
	$totalOwed = 0.0;
	$todayTs = strtotime(date('Y-m-d'));
	while ($res && ($o = $db->fetch_object($res))) {
		$bal = max(0.0, round((float)$o->total_ttc - (float)$o->paid, 2));
		if ($bal <= 0.01) continue;
		$totalOwed += $bal;
		$daysOld = max(0, (int) floor(($todayTs - strtotime($o->datef)) / 86400));
		$items[] = [
			'id' => (int) $o->rowid,
			'ref' => $o->ref,
			'date' => $o->datef,
			'days_old' => $daysOld,
			'customer_id' => (int) $o->fk_soc,
			'customer_name' => $o->customer_name ?: 'Cliente',
			'phone' => (string) ($o->phone ?? ''),
			'total_ttc' => round((float) $o->total_ttc, 2),
			'paid' => round((float) $o->paid, 2),
			'balance' => $bal,
		];
	}
	erp_json(['ok' => true, 'total_owed' => round($totalOwed, 2), 'items' => $items]);
}

if ($action === 'collect_receivable') {
	$facid = GETPOSTINT('facid');
	$amount = round((float) str_replace(',', '.', (string) GETPOST('amount', 'alpha')), 2);
	$payCode = GETPOST('pay_code', 'aZ09') ?: 'LIQ'; // LIQ, CB, VIR
	$datePay = erp_valid_date(GETPOST('date_pay', 'alpha'));
	$note = erp_clean(GETPOST('note', 'alphanohtml'));

	$inv = new Facture($db);
	if ($facid <= 0 || $inv->fetch($facid) <= 0) erp_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	$remain = round((float) $inv->getRemainToPay(), 2);
	if ($amount <= 0 || $amount > $remain + 1) {
		erp_json(['ok' => false, 'error' => "El abono debe ser entre 1 y {$remain} COP."]);
	}
	if ($amount > $remain) $amount = $remain;

	$rPm = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='".$db->escape($payCode)."' AND active=1 LIMIT 1");
	$pmId = ($rPm && ($op = $db->fetch_object($rPm))) ? (int) $op->id : 4;
	$bankId = ($payCode === 'LIQ') ? getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CASH1', 2) : getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CB1', 3);

	$db->begin();
	$pay = new Paiement($db);
	$pay->datepaye = strtotime($datePay.' '.date('H:i:s'));
	$pay->amounts = [$facid => $amount];
	$pay->paiementid = $pmId;
	$pay->num_payment = $note ?: 'Abono Cartera';
	$pay->note_private = $note;
	$pid = $pay->create($user, 1);
	if ($pid < 0) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error registrando abono: '.$pay->error]);
	}
	$resB = $pay->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankId, '', '');
	if ($resB < 0) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error en banco/caja: '.$pay->error]);
	}
	$newRemain = round((float) $inv->getRemainToPay(), 2);
	if ($newRemain <= 0.01) {
		$inv->setPaid($user);
	}
	// Note: Cash-basis accounting in daily_summary / save_closure / monthly_report automatically
	// counts this payment on $datePay as collected sale & cash/bank income (no duplicate INFLOW needed).
	$db->commit();
	erp_json(['ok' => true, 'remain' => max(0.0, $newRemain), 'message' => 'Pago / abono registrado: ya entró como venta cobrada del día ' . $datePay . '.']);
}

if ($action === 'merge_credit_invoices') {
	$rawIds = (string) GETPOST('ids', 'alphanohtml');
	$groupSame = GETPOSTINT('group_same') !== 0;
	$ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)), function ($v) { return $v > 0; })));
	if (count($ids) < 2) {
		erp_json(['ok' => false, 'error' => 'Selecciona al menos 2 facturas a crédito para unirlas en una sola.']);
	}

	$idsSql = implode(',', $ids);
	$resF = $db->query("SELECT f.rowid, f.ref, f.fk_soc, f.datef, f.type, f.fk_statut, f.paye, f.total_ht, f.total_tva, f.total_ttc,
		COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture=f.rowid), 0) AS paid,
		EXISTS(SELECT 1 FROM ".MAIN_DB_PREFIX."facture cn WHERE cn.fk_facture_source=f.rowid AND cn.type=2 AND cn.fk_statut>=1) AS is_annulled,
		s.nom AS customer_name
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.rowid IN (".$idsSql.")
		ORDER BY f.datef ASC, f.rowid ASC");
	$facs = [];
	while ($resF && ($of = $db->fetch_object($resF))) {
		$facs[] = $of;
	}
	if (count($facs) !== count($ids)) {
		erp_json(['ok' => false, 'error' => 'Alguna de las facturas seleccionadas ya no existe. Actualiza la lista.']);
	}

	$targetSocId = (int) $facs[0]->fk_soc;
	$customerName = (string) ($facs[0]->customer_name ?: 'Cliente');
	$oldRefs = [];
	$sumHt = 0.0;
	$sumTva = 0.0;
	$sumTtc = 0.0;
	$sumPaid = 0.0;

	foreach ($facs as $f) {
		if ((int) $f->type !== 0 || (int) $f->fk_statut !== 1 || (int) $f->paye !== 0) {
			erp_json(['ok' => false, 'error' => "La factura {$f->ref} ya está pagada o no es un crédito pendiente."]);
		}
		if ((int) $f->is_annulled === 1) {
			erp_json(['ok' => false, 'error' => "La factura {$f->ref} tiene Nota Crédito / está anulada y no se puede unir."]);
		}
		if ((int) $f->fk_soc !== $targetSocId) {
			erp_json(['ok' => false, 'error' => 'Solo puedes unir facturas a crédito que pertenezcan al MISMO cliente. Filtra primero por cliente.']);
		}
		$oldRefs[] = $f->ref;
		$sumHt += (float) $f->total_ht;
		$sumTva += (float) $f->total_tva;
		$sumTtc += (float) $f->total_ttc;
		$sumPaid += (float) $f->paid;
	}

	// Leer todas las líneas de detalle preservando costo congelado (buy_price_ht), IVA y unidades
	$resDet = $db->query("SELECT fd.*, f.ref AS src_ref, f.datef AS src_date
		FROM ".MAIN_DB_PREFIX."facturedet fd
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=fd.fk_facture
		WHERE fd.fk_facture IN (".$idsSql.")
		ORDER BY f.datef ASC, f.rowid ASC, fd.rang ASC, fd.rowid ASC");
	$mergedLines = [];
	$groupedIdx = [];
	while ($resDet && ($od = $db->fetch_object($resDet))) {
		$fkProd = (int) $od->fk_product;
		$subp = (float) $od->subprice;
		$tva = (float) $od->tva_tx;
		$rem = (float) $od->remise_percent;
		$unit = (int) $od->fk_unit;
		$qty = (float) $od->qty;
		$ht = (float) $od->total_ht;
		$tvaAmt = (float) $od->total_tva;
		$ttc = (float) $od->total_ttc;
		$buyHt = (float) $od->buy_price_ht;

		$gKey = ($groupSame && $fkProd > 0)
			? ($fkProd.'|'.sprintf('%.4f', $subp).'|'.sprintf('%.2f', $tva).'|'.sprintf('%.2f', $rem).'|'.$unit)
			: null;

		if ($gKey !== null && isset($groupedIdx[$gKey])) {
			$idx = $groupedIdx[$gKey];
			$oldQty = $mergedLines[$idx]['qty'];
			$newQty = $oldQty + $qty;
			// Costo ponderado exacto
			$weightedBuy = (abs($newQty) > 0.0001)
				? (($mergedLines[$idx]['buy_price_ht'] * $oldQty) + ($buyHt * $qty)) / $newQty
				: $buyHt;
			$mergedLines[$idx]['qty'] = round($newQty, 4);
			$mergedLines[$idx]['total_ht'] = round($mergedLines[$idx]['total_ht'] + $ht, 8);
			$mergedLines[$idx]['total_tva'] = round($mergedLines[$idx]['total_tva'] + $tvaAmt, 8);
			$mergedLines[$idx]['total_ttc'] = round($mergedLines[$idx]['total_ttc'] + $ttc, 8);
			$mergedLines[$idx]['buy_price_ht'] = round($weightedBuy, 8);
		} else {
			$idx = count($mergedLines);
			if ($gKey !== null) $groupedIdx[$gKey] = $idx;
			$mergedLines[] = [
				'fk_product' => $fkProd > 0 ? $fkProd : null,
				'label' => $od->label,
				'description' => (string) ($od->description ?? ''),
				'tva_tx' => $tva,
				'qty' => round($qty, 4),
				'remise_percent' => $rem,
				'subprice' => $subp,
				'total_ht' => round($ht, 8),
				'total_tva' => round($tvaAmt, 8),
				'total_ttc' => round($ttc, 8),
				'product_type' => (int) $od->product_type,
				'buy_price_ht' => round($buyHt, 8),
				'fk_unit' => $unit > 0 ? $unit : null,
			];
		}
	}

	if (empty($mergedLines)) {
		erp_json(['ok' => false, 'error' => 'Las facturas seleccionadas no tienen líneas de productos.']);
	}

	$db->begin();
	try {
		// Generar siguiente consecutivo limpio TC1-YYMM-XXXX
		$prefix = 'TC1-'.date('ym').'-';
		$rSeq = $db->query("SELECT MAX(CAST(SUBSTRING_INDEX(ref, '-', -1) AS UNSIGNED)) AS max_n FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND ref LIKE '".$db->escape($prefix)."%'");
		$nextNum = 1;
		if ($rSeq && ($osq = $db->fetch_object($rSeq)) && (int) $osq->max_n > 0) {
			$nextNum = (int) $osq->max_n + 1;
		}
		$newRef = $prefix.str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
		while (true) {
			$rChk = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND ref='".$db->escape($newRef)."' LIMIT 1");
			if (!$rChk || $db->num_rows($rChk) === 0) break;
			$nextNum++;
			$newRef = $prefix.str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
		}

		$nowDt = date('Y-m-d H:i:s');
		$todayDate = date('Y-m-d');
		$sumHtR = round($sumHt, 8);
		$sumTvaR = round($sumTva, 8);
		$sumTtcR = round($sumTtc, 8);
		$newPaye = ($sumPaid >= $sumTtcR - 0.01) ? 1 : 0;
		$newStatut = ($newPaye === 1) ? 2 : 1;
		$noteText = 'Factura unificada de '.count($oldRefs).' créditos: '.implode(', ', $oldRefs);

		// Insertar la factura unificada validada directamente (SIN volver a descontar stock, pues ya salió al vender!)
		$sqlInsF = "INSERT INTO ".MAIN_DB_PREFIX."facture (
			ref, entity, type, fk_soc, datec, datef, date_valid, paye,
			total_ht, total_tva, total_ttc, fk_statut, fk_user_author, fk_user_valid,
			module_source, pos_source, note_private, note_public,
			fk_multicurrency, multicurrency_code, multicurrency_tx,
			multicurrency_total_ht, multicurrency_total_tva, multicurrency_total_ttc
		) VALUES (
			'".$db->escape($newRef)."', ".$entity.", 0, ".$targetSocId.", '".$nowDt."', '".$todayDate."', '".$todayDate."', ".$newPaye.",
			".$sumHtR.", ".$sumTvaR.", ".$sumTtcR.", ".$newStatut.", ".(int) $user->id.", ".(int) $user->id.",
			'takepos', '1', '".$db->escape($noteText)."', '".$db->escape($noteText)."',
			0, 'COP', 1.0,
			".$sumHtR.", ".$sumTvaR.", ".$sumTtcR."
		)";
		if (!$db->query($sqlInsF)) {
			throw new Exception('Error creando factura unificada: '.$db->lasterror());
		}
		$newFacId = (int) $db->last_insert_id(MAIN_DB_PREFIX.'facture');

		$rang = 1;
		foreach ($mergedLines as $ml) {
			$prodSql = $ml['fk_product'] !== null ? (string) ((int) $ml['fk_product']) : 'NULL';
			$lblSql = $ml['label'] !== null ? ("'".$db->escape((string) $ml['label'])."'") : 'NULL';
			$unitSql = $ml['fk_unit'] !== null ? (string) ((int) $ml['fk_unit']) : 'NULL';
			$sqlInsD = "INSERT INTO ".MAIN_DB_PREFIX."facturedet (
				fk_facture, fk_product, label, description, tva_tx, qty, remise_percent,
				subprice, total_ht, total_tva, total_ttc, product_type, buy_price_ht, fk_unit, rang,
				multicurrency_subprice, multicurrency_total_ht, multicurrency_total_tva, multicurrency_total_ttc
			) VALUES (
				".$newFacId.", ".$prodSql.", ".$lblSql.", '".$db->escape($ml['description'])."', ".(float) $ml['tva_tx'].",
				".(float) $ml['qty'].", ".(float) $ml['remise_percent'].", ".(float) $ml['subprice'].",
				".(float) $ml['total_ht'].", ".(float) $ml['total_tva'].", ".(float) $ml['total_ttc'].",
				".(int) $ml['product_type'].", ".(float) $ml['buy_price_ht'].", ".$unitSql.", ".$rang.",
				".(float) $ml['subprice'].", ".(float) $ml['total_ht'].", ".(float) $ml['total_tva'].", ".(float) $ml['total_ttc']."
			)";
			if (!$db->query($sqlInsD)) {
				throw new Exception('Error insertando línea unificada: '.$db->lasterror());
			}
			$rang++;
		}

		// Transferir cualquier abono previo a la factura unificada (sin alterar cierres de días pasados)
		if (!$db->query("UPDATE ".MAIN_DB_PREFIX."paiement_facture SET fk_facture=".$newFacId." WHERE fk_facture IN (".$idsSql.")")) {
			throw new Exception('Error transfiriendo abonos: '.$db->lasterror());
		}

		// Eliminar las facturas originales ya unificadas (el inventario/Kardex queda intacto)
		if (!$db->query("DELETE FROM ".MAIN_DB_PREFIX."facturedet WHERE fk_facture IN (".$idsSql.")")) {
			throw new Exception('Error limpiando líneas originales: '.$db->lasterror());
		}
		if (!$db->query("DELETE FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND rowid IN (".$idsSql.")")) {
			throw new Exception('Error limpiando facturas originales: '.$db->lasterror());
		}

		$db->commit();
		$balance = max(0.0, round($sumTtcR - $sumPaid, 2));
		erp_json([
			'ok' => true,
			'id' => $newFacId,
			'ref' => $newRef,
			'customer_name' => $customerName,
			'merged_count' => count($oldRefs),
			'merged_refs' => $oldRefs,
			'total_ttc' => round($sumTtcR, 2),
			'paid' => round($sumPaid, 2),
			'balance' => $balance,
			'message' => "Se unieron ".count($oldRefs)." facturas en la única factura {$newRef} (".number_format($sumTtcR, 0, ',', '.')." COP). Las originales fueron eliminadas sin duplicar inventario.",
		]);
	} catch (Throwable $e) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => $e->getMessage()]);
	}
}

/* ==================== 5. CONTEO FÍSICO (SGC CONTEO) Y MERMAS ==================== */
if ($action === 'apply_stock_count') {
	$countType = GETPOST('count_type', 'aZ09') === 'MERMA' ? 'MERMA' : 'CONTEO';
	$reason = erp_clean(GETPOST('reason', 'alphanohtml'));
	$lines = json_decode((string) GETPOST('lines_json', 'none'), true);

	if (!is_array($lines) || empty($lines)) {
		erp_json(['ok' => false, 'error' => 'Escanea o agrega al menos un producto para aplicar el ajuste.']);
	}

	$applied = 0;
	$totalDiffVal = 0.0;

	foreach ($lines as $ln) {
		$pid = (int) ($ln['id'] ?? 0);
		$qtyVal = (float) ($ln['qty'] ?? 0);
		if ($pid <= 0) continue;

		$prod = new Product($db);
		if ($prod->fetch($pid) <= 0) continue;

		$rSt = $db->query("SELECT reel FROM ".MAIN_DB_PREFIX."product_stock WHERE fk_product=".$pid." AND fk_entrepot=".$warehouseId);
		$sysQty = ($rSt && ($os = $db->fetch_object($rSt))) ? (float) $os->reel : 0.0;
		$costHt = (float) $prod->cost_price > 0 ? (float) $prod->cost_price : (float) $prod->pmp;
		$costTtc = round($costHt * (1 + (float)$prod->tva_tx / 100), 2);

		if ($countType === 'MERMA') {
			if ($qtyVal <= 0) continue;
			$diff = -abs($qtyVal);
			$counted = round($sysQty + $diff, 4);
			$movLabel = 'Merma / Daño: '.($reason ?: 'Baja de inventario');
			$prod->correct_stock($user, $warehouseId, abs($diff), 1, $movLabel, $costHt);
		} else {
			$counted = max(0.0, $qtyVal);
			$diff = round($counted - $sysQty, 4);
			if (abs($diff) > 0.0001) {
				$movLabel = 'Conteo físico: '.($reason ?: 'Inventario físico');
				$prod->correct_stock($user, $warehouseId, abs($diff), ($diff > 0 ? 0 : 1), $movLabel, $costHt);
			}
		}

		$diffVal = round($diff * $costTtc, 2);
		$totalDiffVal += $diffVal;
		$db->query("INSERT INTO ".MAIN_DB_PREFIX."maxpos_stock_count (entity, date_count, count_type, fk_product, product_ref, product_label, system_qty, counted_qty, diff_qty, cost_unit, diff_value, reason, fk_user) VALUES ("
			.$entity.", NOW(), '".$db->escape($countType)."', ".$pid.", '".$db->escape($prod->ref)."', '".$db->escape($prod->label)."', ".(float)$sysQty.", ".(float)$counted.", ".(float)$diff.", ".(float)$costTtc.", ".(float)$diffVal.", '".$db->escape($reason)."', ".(int)$user->id.")");
		$applied++;
	}

	erp_json([
		'ok' => true,
		'applied' => $applied,
		'diff_value' => round($totalDiffVal, 2),
		'message' => "Se aplicó el ajuste a {$applied} producto(s).",
	]);
}

if ($action === 'list_stock_counts') {
	$res = $db->query("SELECT c.*, u.login FROM ".MAIN_DB_PREFIX."maxpos_stock_count c LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid=c.fk_user WHERE c.entity=".$entity." ORDER BY c.rowid DESC LIMIT 100");
	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$items[] = [
			'id' => (int) $o->rowid,
			'date' => $o->date_count,
			'type' => $o->count_type,
			'ref' => $o->product_ref,
			'label' => $o->product_label,
			'system_qty' => round((float) $o->system_qty, 3),
			'counted_qty' => round((float) $o->counted_qty, 3),
			'diff_qty' => round((float) $o->diff_qty, 3),
			'diff_value' => round((float) $o->diff_value, 2),
			'reason' => (string) ($o->reason ?? ''),
			'user' => (string) ($o->login ?? 'admin'),
		];
	}
	erp_json(['ok' => true, 'items' => $items]);
}

/* ==================== 6. USUARIOS / CAJEROS Y PERMISOS ==================== */
if ($action === 'users_list') {
	$res = $db->query("SELECT rowid, login, firstname, lastname, admin, statut, datelastlogin FROM ".MAIN_DB_PREFIX."user WHERE entity IN (0,".$entity.") ORDER BY admin DESC, login ASC");
	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$items[] = [
			'id' => (int) $o->rowid,
			'login' => $o->login,
			'firstname' => (string) ($o->firstname ?? ''),
			'lastname' => (string) ($o->lastname ?? ''),
			'admin' => (int) $o->admin,
			'active' => (int) $o->statut,
			'last_login' => (string) ($o->datelastlogin ?? 'Nunca'),
		];
	}
	erp_json(['ok' => true, 'items' => $items]);
}

if ($action === 'save_cashier') {
	if (!$user->admin) erp_json(['ok' => false, 'error' => 'Solo el administrador principal puede gestionar usuarios.']);
	$login = preg_replace('/[^a-zA-Z0-9._-]/', '', (string) GETPOST('login', 'alphanohtml'));
	$firstname = erp_clean(GETPOST('firstname', 'alphanohtml'));
	$lastname = erp_clean(GETPOST('lastname', 'alphanohtml'));
	$pass = (string) GETPOST('password', 'none');
	$isAdmin = GETPOSTINT('is_admin') === 1 ? 1 : 0;

	if ($login === '' || $lastname === '') erp_json(['ok' => false, 'error' => 'Usuario (login) y Nombre/Apellido son obligatorios.']);
	if (strlen($pass) < 4) erp_json(['ok' => false, 'error' => 'La contraseña debe tener al menos 4 caracteres.']);

	$nu = new User($db);
	$nu->login = $login;
	$nu->firstname = $firstname;
	$nu->lastname = $lastname;
	$nu->pass = $pass;
	$nu->admin = $isAdmin;
	$nu->entity = $entity;
	$uid = $nu->create($user);
	if ($uid < 0) erp_json(['ok' => false, 'error' => 'Error creando usuario: '.$nu->error.' '.implode('; ', $nu->errors)]);

	$nu->fetch($uid);
	$nu->setPassword($user, $pass, 0, 1);

	if (!$isAdmin) {
		// Grant Cashier-only permissions: TakePOS sell + edit lines + validate/pay POS invoice + read prices/clients + stock move + cash/bank tx
		// Explicitly EXCLUDES produit.creer, read_supplier_prices, admin panel, costs, profits, and backups
		$rights = [
			['takepos', 'run', ''],
			['takepos', 'editlines', ''],
			['takepos', 'editorderedlines', ''],
			['facture', 'lire', ''],
			['facture', 'creer', ''],
			['facture', 'invoice_advance', 'validate'],
			['facture', 'paiement', ''],
			['produit', 'lire', ''],
			['produit', 'product_advance', 'read_prices'],
			['societe', 'lire', ''],
			['societe', 'creer', ''],
			['societe', 'client', 'voir'],
			['stock', 'lire', ''],
			['stock', 'mouvement', 'creer'],
			['banque', 'lire', ''],
			['banque', 'modifier', ''],
		];
		foreach ($rights as $rDef) {
			$sqlR = "SELECT id FROM ".MAIN_DB_PREFIX."rights_def WHERE module='".$db->escape($rDef[0])."' AND perms='".$db->escape($rDef[1])."'";
			if ($rDef[2] !== '') {
				$sqlR .= " AND subperms='".$db->escape($rDef[2])."'";
			} else {
				$sqlR .= " AND (subperms IS NULL OR subperms='')";
			}
			$rId = $db->query($sqlR);
			while ($rId && ($or = $db->fetch_object($rId))) {
				$nu->addrights((int) $or->id);
			}
		}
	}

	erp_json(['ok' => true, 'id' => (int) $uid, 'message' => ($isAdmin ? 'Administrador' : 'Cajero (solo TPV)')." '{$login}' creado correctamente."]);
}

if ($action === 'toggle_user') {
	if (!$user->admin) erp_json(['ok' => false, 'error' => 'Permiso denegado']);
	$uid = GETPOSTINT('id');
	if ($uid <= 1) erp_json(['ok' => false, 'error' => 'No se puede desactivar el administrador principal.']);
	$u = new User($db);
	if ($u->fetch($uid) <= 0) erp_json(['ok' => false, 'error' => 'Usuario no encontrado.']);
	$newStatus = ($u->statut == 1) ? 0 : 1;
	$u->setstatus($newStatus);
	erp_json(['ok' => true, 'active' => $newStatus]);
}

/* ==================== 7. COPIA DE SEGURIDAD (BACKUP SQL) ==================== */
if ($action === 'list_backups') {
	if (!is_dir($backupDir)) @mkdir($backupDir, 0775, true);
	$files = [];
	foreach (glob($backupDir.'/backup_*.sql') ?: [] as $fp) {
		$bn = basename($fp);
		if (!preg_match('/^backup_(dolibarr|auto|pre_import)_[0-9_]+\.sql$/', $bn)) continue;
		$files[] = [
			'name' => $bn,
			'size_kb' => round(filesize($fp) / 1024, 1),
			'date' => date('Y-m-d H:i:s', filemtime($fp)),
			'mtime' => (int) filemtime($fp),
		];
	}
	usort($files, function($a, $b) { return ($b['mtime'] <=> $a['mtime']); });
	erp_json(['ok' => true, 'dir' => $backupDir, 'items' => array_slice($files, 0, 25)]);
}

if ($action === 'run_backup') {
	if (!is_dir($backupDir)) @mkdir($backupDir, 0775, true);
	$fname = 'backup_dolibarr_'.date('Ymd_His').'.sql';
	$target = $backupDir.'/'.$fname;
	$dumpExe = function_exists('maxpos_find_mysqldump') ? maxpos_find_mysqldump() : (is_file('/usr/bin/mariadb-dump') ? '/usr/bin/mariadb-dump' : (is_file('/usr/bin/mysqldump') ? '/usr/bin/mysqldump' : 'C:\\xampp\\mysql\\bin\\mysqldump.exe'));
	if (!$dumpExe || !is_file($dumpExe)) {
		erp_json(['ok' => false, 'error' => 'No se encontró mysqldump / mariadb-dump en el servidor.']);
	}
	$dbHost = !empty($dolibarr_main_db_host) ? $dolibarr_main_db_host : '127.0.0.1';
	$dbPort = !empty($dolibarr_main_db_port) ? (int) $dolibarr_main_db_port : 3306;
	$dbUser = !empty($dolibarr_main_db_user) ? $dolibarr_main_db_user : 'root';
	$dbPass = isset($dolibarr_main_db_pass) ? (string) $dolibarr_main_db_pass : '';
	$dbName = !empty($dolibarr_main_db_name) ? $dolibarr_main_db_name : 'dolibarr';
	$passArg = ($dbPass !== '') ? ' --password='.escapeshellarg($dbPass) : '';
	$cmd = '"'.$dumpExe.'" --host='.escapeshellarg($dbHost).' --port='.$dbPort.' --user='.escapeshellarg($dbUser).$passArg.' --single-transaction --routines --triggers '.escapeshellarg($dbName).' --result-file="'.$target.'" 2>&1';
	$out = [];
	$ret = 0;
	exec($cmd, $out, $ret);
	if ($ret !== 0 || !is_file($target) || filesize($target) < 1024) {
		erp_json(['ok' => false, 'error' => 'Error generando respaldo: '.implode(' ', $out)]);
	}
	erp_json([
		'ok' => true,
		'file' => $fname,
		'size_kb' => round(filesize($target) / 1024, 1),
		'message' => "Copia de seguridad '{$fname}' creada correctamente.",
	]);
}

/* ==================== 8. DEVOLUCIÓN / ANULACIÓN DE FACTURA (NOTA CRÉDITO) ==================== */
if ($action === 'annul_invoice') {
	if (!$user->admin && !$user->hasRight('facture', 'creer')) {
		erp_json(['ok' => false, 'error' => 'Solo administradores pueden anular o devolver facturas.']);
	}
	$facid = GETPOSTINT('facid');
	$reason = erp_clean(GETPOST('reason', 'alphanohtml')) ?: 'Devolución / Anulación en Panel Admin';

	$orig = new Facture($db);
	if ($facid <= 0 || $orig->fetch($facid) <= 0) {
		erp_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	}
	if ((int) $orig->type === Facture::TYPE_CREDIT_NOTE) {
		erp_json(['ok' => false, 'error' => 'No se puede anular una Nota Crédito.']);
	}
	if ((int) $orig->statut === 0) {
		erp_json(['ok' => false, 'error' => 'La factura aún es borrador.']);
	}
	$rDup = $db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND fk_facture_source=".$facid." AND type=2 AND fk_statut>=1 LIMIT 1");
	if ($rDup && ($od = $db->fetch_object($rDup))) {
		erp_json(['ok' => false, 'error' => "Esta factura ya fue anulada con la Nota Crédito {$od->ref}."]);
	}

	$orig->fetch_lines();
	if (empty($orig->lines)) {
		erp_json(['ok' => false, 'error' => 'La factura no tiene líneas para devolver.']);
	}

	// Detect original payment mode (LIQ, CB, VIR) if paid
	$origPayCode = '';
	$origPaidAmt = 0.0;
	$rP = $db->query("SELECT cp.code, COALESCE(SUM(pf.amount),0) AS amt
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE pf.fk_facture=".$facid."
		GROUP BY cp.code ORDER BY amt DESC LIMIT 1");
	if ($rP && ($op = $db->fetch_object($rP))) {
		$origPayCode = (string) $op->code;
		$origPaidAmt = (float) $op->amt;
	}

	$db->begin();
	$cn = new Facture($db);
	$cn->socid = (int) $orig->socid;
	$cn->type = Facture::TYPE_CREDIT_NOTE;
	$cn->fk_facture_source = $facid;
	$cn->date = dol_now();
	$cn->module_source = 'takepos';
	$cn->pos_source = $orig->pos_source ?: '1';
	$cn->note_private = $reason;
	$cn->note_public = 'Anulación / Devolución de factura '.$orig->ref.' — '.$reason;
	$cn->entity = $entity;
	$cnId = $cn->create($user);
	if ($cnId < 0) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error creando Nota Crédito: '.$cn->error.' '.implode('; ', $cn->errors)]);
	}

	$returnedItems = 0;
	foreach ($orig->lines as $ln) {
		$qtyAbs = abs((float) $ln->qty);
		if ($qtyAbs <= 0) continue;
		$unitTtc = round((float) $ln->total_ttc / $qtyAbs, 4);
		$cn->addline(
			$ln->desc ?: $ln->product_label,
			-abs($unitTtc),
			$qtyAbs,
			(float) $ln->tva_tx,
			(float) $ln->localtax1_tx,
			(float) $ln->localtax2_tx,
			(int) $ln->fk_product,
			0,
			'',
			'',
			0,
			0,
			'',
			'TTC',
			-abs($unitTtc),
			(int) $ln->product_type,
			-1,
			0,
			'',
			0,
			0,
			null,
			(float) $ln->pa_ht,
			$ln->label,
			[],
			100,
			'',
			$ln->fk_unit
		);
		// Explicitly return stock to Bodega Principal
		if ((int) $ln->fk_product > 0) {
			$prod = new Product($db);
			if ($prod->fetch((int) $ln->fk_product) > 0) {
				$costHt = (float) $prod->cost_price > 0 ? (float) $prod->cost_price : (float) $prod->pmp;
				$prod->correct_stock($user, $warehouseId, $qtyAbs, 0, 'Devolución / Anulación '.$orig->ref, $costHt);
				$returnedItems++;
			}
		}
	}

	// Validate Credit Note WITHOUT double-moving stock ($idwarehouse = -1)
	$vRes = $cn->validate($user, '', -1);
	if ($vRes < 0) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error validando Nota Crédito: '.$cn->error.' '.implode('; ', $cn->errors)]);
	}
	$cn->fetch($cnId);

	// If original invoice had payments, record refund payment on Credit Note so Caja / Banco squares automatically
	if ($origPaidAmt > 0.01) {
		$payCode = $origPayCode ?: 'LIQ';
		$rPm = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='".$db->escape($payCode)."' AND active=1 LIMIT 1");
		$pmId = ($rPm && ($opm = $db->fetch_object($rPm))) ? (int) $opm->id : 4;
		$bankId = ($payCode === 'LIQ') ? getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CASH1', 2) : getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CB1', 3);

		$refPay = new Paiement($db);
		$refPay->datepaye = dol_now();
		$refPay->amounts = [$cnId => -abs(round($origPaidAmt, 2))];
		$refPay->paiementid = $pmId;
		$refPay->num_payment = 'Devolución '.$orig->ref;
		$refPay->note_private = $reason;
		$pidRef = $refPay->create($user, 1);
		if ($pidRef > 0) {
			$refPay->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankId, '', '');
		}
	}

	$cn->setPaid($user);
	// If original was an unpaid Credit/Fiado invoice, mark it paid/closed so it leaves pending Cartera!
	if ((int) $orig->paye === 0) {
		$orig->setPaid($user, 'creditnote', '');
	}

	$db->commit();
	erp_json([
		'ok' => true,
		'credit_note_id' => (int) $cn->id,
		'credit_note_ref' => $cn->ref,
		'returned_items' => $returnedItems,
		'message' => "Factura {$orig->ref} anulada con Nota Crédito {$cn->ref}. Se reingresaron {$returnedItems} producto(s) al inventario.",
	]);
}

/* ==================== 9. OBTENER DETALLE DE FACTURA PARA EDITAR ==================== */
if ($action === 'get_invoice') {
	if (!$user->admin && !$user->hasRight('facture', 'creer') && !$user->hasRight('produit', 'creer')) {
		erp_json(['ok' => false, 'error' => 'Solo administradores pueden editar facturas.'], 403);
	}
	$facid = GETPOSTINT('facid');
	$inv = new Facture($db);
	if ($facid <= 0 || $inv->fetch($facid) <= 0 || (int) $inv->entity !== $entity) {
		erp_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	}
	if ((int) $inv->type === Facture::TYPE_CREDIT_NOTE) {
		erp_json(['ok' => false, 'error' => 'No se puede editar una Nota Crédito.']);
	}
	if ((int) $inv->statut === 0) {
		erp_json(['ok' => false, 'error' => 'Esta factura es un borrador activo en Caja. Edítala directamente en Caja TPV.']);
	}
	$rAnn = $db->query("SELECT rowid, ref FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND fk_facture_source=".$facid." AND type=2 AND fk_statut>=1 LIMIT 1");
	if ($rAnn && ($oa = $db->fetch_object($rAnn))) {
		erp_json(['ok' => false, 'error' => "Esta factura ya fue anulada ({$oa->ref}) y no se puede editar."]);
	}

	$inv->fetch_lines();

	// Cliente actual y nivel de precio
	$custName = 'Consumidor Final';
	$custLevel = 1;
	$rSoc = $db->query("SELECT nom, COALESCE(price_level, 1) AS pl FROM ".MAIN_DB_PREFIX."societe WHERE rowid=".(int) $inv->socid." LIMIT 1");
	if ($rSoc && ($os = $db->fetch_object($rSoc))) {
		$custName = (string) $os->nom;
		$custLevel = (int) $os->pl;
	}

	// Medio de pago actual y monto abonado
	$payCode = ((int) $inv->paye === 0) ? 'CREDITO' : 'LIQ';
	$paidAmount = 0.0;
	$rPay = $db->query("SELECT cp.code, COALESCE(SUM(pf.amount),0) AS amt
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE pf.fk_facture=".$facid."
		GROUP BY cp.code ORDER BY amt DESC");
	$firstCode = '';
	while ($rPay && ($op = $db->fetch_object($rPay))) {
		$paidAmount += (float) $op->amt;
		if ($firstCode === '' && !empty($op->code)) $firstCode = (string) $op->code;
	}
	if ((int) $inv->paye === 1 && $firstCode !== '') {
		$payCode = $firstCode;
	}

	$linesOut = [];
	foreach ($inv->lines as $ln) {
		$qty = (float) $ln->qty;
		$puTtc = (abs($qty) > 0.0001) ? round((float) $ln->total_ttc / $qty, 2) : round((float) $ln->subprice * (1 + (float) $ln->tva_tx / 100.0), 2);
		$pRef = '';
		$pLabel = (string) ($ln->product_label ?: $ln->label ?: $ln->desc);
		$isKg = 0;
		$detalTtc = $puTtc;
		$mayorTtc = $puTtc;
		if ((int) $ln->fk_product > 0) {
			$rPr = $db->query("SELECT p.ref, p.label, p.fk_unit, p.price_ttc,
				COALESCE((SELECT pp.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp WHERE pp.fk_product=p.rowid AND pp.price_level=2 AND pp.entity=".$entity." ORDER BY pp.rowid DESC LIMIT 1), p.price_ttc) AS may_ttc
				FROM ".MAIN_DB_PREFIX."product p WHERE p.rowid=".(int) $ln->fk_product." LIMIT 1");
			if ($rPr && ($opr = $db->fetch_object($rPr))) {
				$pRef = (string) $opr->ref;
				if ($pLabel === '') $pLabel = (string) $opr->label;
				$isKg = ((int) $opr->fk_unit === 2) ? 1 : 0;
				$detalTtc = round((float) $opr->price_ttc, 2);
				$mayorTtc = round((float) $opr->may_ttc, 2);
			}
		}
		$linesOut[] = [
			'id' => (int) $ln->id,
			'fk_product' => (int) $ln->fk_product,
			'product_ref' => $pRef,
			'label' => $pLabel,
			'qty' => round($qty, 4),
			'is_kg' => $isKg,
			'tva_tx' => round((float) $ln->tva_tx, 2),
			'pu_ttc' => $puTtc,
			'detal_ttc' => $detalTtc,
			'mayorista_ttc' => $mayorTtc,
			'total_ttc' => round((float) $ln->total_ttc, 2),
			'buy_price_ht' => round((float) $ln->pa_ht, 4),
			'fk_unit' => (int) $ln->fk_unit,
		];
	}

	// Lista de clientes disponibles
	$customers = [];
	$rCust = $db->query("SELECT rowid, nom, COALESCE(price_level, 1) AS pl FROM ".MAIN_DB_PREFIX."societe WHERE entity=".$entity." AND client IN (1,3) AND status=1 ORDER BY CASE WHEN rowid IN (2, 59) THEN 0 ELSE 1 END, nom ASC LIMIT 300");
	while ($rCust && ($oc = $db->fetch_object($rCust))) {
		$customers[] = ['id' => (int) $oc->rowid, 'name' => (string) $oc->nom, 'price_level' => (int) $oc->pl];
	}

	erp_json([
		'ok' => true,
		'invoice' => [
			'id' => (int) $inv->id,
			'ref' => (string) $inv->ref,
			'date' => dol_print_date($inv->date, '%Y-%m-%d'),
			'fk_soc' => (int) $inv->socid,
			'customer_name' => $custName,
			'price_level' => $custLevel,
			'pay_code' => $payCode,
			'is_paid' => ((int) $inv->paye === 1) ? 1 : 0,
			'paid_amount' => round($paidAmount, 2),
			'total_ht' => round((float) $inv->total_ht, 2),
			'total_tva' => round((float) $inv->total_tva, 2),
			'total_ttc' => round((float) $inv->total_ttc, 2),
			'note_private' => (string) ($inv->note_private ?? ''),
		],
		'lines' => $linesOut,
		'customers' => $customers,
	]);
}

/* ==================== 10. GUARDAR EDICIÓN DE FACTURA (STOCK + PAGOS + TOTALES ATÓMICO) ==================== */
if ($action === 'update_invoice') {
	if (!$user->admin && !$user->hasRight('facture', 'creer') && !$user->hasRight('produit', 'creer')) {
		erp_json(['ok' => false, 'error' => 'Solo administradores pueden editar facturas.'], 403);
	}
	$facid = GETPOSTINT('facid');
	$dateStr = erp_valid_date(GETPOST('date', 'alpha'));
	$newSocId = GETPOSTINT('fk_soc');
	$payMode = strtoupper(trim((string) GETPOST('pay_mode', 'aZ09')));
	if (!in_array($payMode, ['LIQ', 'CB', 'VIR', 'CREDITO'], true)) $payMode = 'LIQ';
	$notePriv = erp_clean(GETPOST('note_private', 'restricthtml'));
	$linesRaw = json_decode((string) ($_POST['lines'] ?? '[]'), true);

	if ($facid <= 0) erp_json(['ok' => false, 'error' => 'Factura inválida.']);
	if (!is_array($linesRaw) || count($linesRaw) === 0) {
		erp_json(['ok' => false, 'error' => 'La factura debe tener al menos 1 producto. Si deseas cancelarla completa, usa el botón Anular.']);
	}

	$inv = new Facture($db);
	if ($inv->fetch($facid) <= 0 || (int) $inv->entity !== $entity) {
		erp_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	}
	if ((int) $inv->type === Facture::TYPE_CREDIT_NOTE || (int) $inv->statut === 0 || (int) $inv->statut === 3) {
		erp_json(['ok' => false, 'error' => 'Esta factura no es editable en su estado actual.']);
	}
	$rAnn = $db->query("SELECT ref FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND fk_facture_source=".$facid." AND type=2 AND fk_statut>=1 LIMIT 1");
	if ($rAnn && ($oa = $db->fetch_object($rAnn))) {
		erp_json(['ok' => false, 'error' => "Factura anulada con Nota Crédito {$oa->ref}. No se puede editar."]);
	}

	$inv->fetch_lines();
	$origRef = (string) $inv->ref;
	$origWasPaid = ((int) $inv->paye === 1);
	$origTotalTtc = (float) $inv->total_ttc;
	if ($newSocId <= 0) $newSocId = (int) $inv->socid;

	// Validar y normalizar nuevas líneas
	$cleanLines = [];
	$newStockMap = [];
	foreach ($linesRaw as $lr) {
		$qty = round((float) ($lr['qty'] ?? 0), 4);
		$puTtc = round((float) ($lr['pu_ttc'] ?? 0), 2);
		$fkProd = (int) ($lr['fk_product'] ?? 0);
		$lbl = erp_clean((string) ($lr['label'] ?? ''));
		$tva = round((float) ($lr['tva_tx'] ?? 0), 2);
		$buyHt = round((float) ($lr['buy_price_ht'] ?? 0), 4);
		$fkUnit = (int) ($lr['fk_unit'] ?? 0);
		if ($qty <= 0 || $puTtc < 0) continue;

		if ($fkProd > 0) {
			$rP = $db->query("SELECT label, tva_tx, cost_price, pmp, fk_unit FROM ".MAIN_DB_PREFIX."product WHERE rowid=".$fkProd." LIMIT 1");
			if ($rP && ($op = $db->fetch_object($rP))) {
				if ($lbl === '') $lbl = (string) $op->label;
				if (!isset($lr['tva_tx'])) $tva = (float) $op->tva_tx;
				if ($buyHt <= 0) $buyHt = (float) ($op->cost_price > 0 ? $op->cost_price : $op->pmp);
				if ($fkUnit <= 0) $fkUnit = (int) $op->fk_unit;
			}
			$newStockMap[$fkProd] = ($newStockMap[$fkProd] ?? 0.0) + $qty;
		}
		if ($lbl === '') $lbl = 'Producto';
		$cleanLines[] = [
			'fk_product' => $fkProd,
			'label' => $lbl,
			'qty' => $qty,
			'pu_ttc' => $puTtc,
			'tva_tx' => $tva,
			'buy_price_ht' => $buyHt,
			'fk_unit' => $fkUnit,
		];
	}
	if (count($cleanLines) === 0) {
		erp_json(['ok' => false, 'error' => 'Debe quedar al menos 1 producto con cantidad mayor a 0.']);
	}

	// Snapshot de cantidades anteriores por producto para ajustar stock por diferencia exacta
	$oldStockMap = [];
	foreach ($inv->lines as $ol) {
		if ((int) $ol->fk_product > 0) {
			$oldStockMap[(int) $ol->fk_product] = ($oldStockMap[(int) $ol->fk_product] ?? 0.0) + (float) $ol->qty;
		}
	}

	// Leer pagos actuales de esta factura
	$existingPayments = [];
	$existingPaidSum = 0.0;
	$rExP = $db->query("SELECT pf.fk_paiement, pf.amount,
		(SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."paiement_facture pf2 WHERE pf2.fk_paiement=pf.fk_paiement) AS shared_cnt,
		p.fk_bank
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		WHERE pf.fk_facture=".$facid);
	while ($rExP && ($op = $db->fetch_object($rExP))) {
		$existingPayments[] = [
			'pid' => (int) $op->fk_paiement,
			'amount' => (float) $op->amount,
			'shared_cnt' => (int) $op->shared_cnt,
			'fk_bank' => (int) $op->fk_bank,
		];
		$existingPaidSum += (float) $op->amount;
	}

	$db->begin();

	// 1. Abrir temporalmente en borrador dentro de la transacción (conservando ref TC1-...)
	if (!$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET fk_statut=0, paye=0, fk_soc=".$newSocId.", datef='".$db->escape($dateStr)."', note_private='".$db->escape($notePriv)."' WHERE rowid=".$facid)) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error preparando factura para edición: '.$db->lasterror()]);
	}

	// 2. Reemplazar líneas con Facture::addline para recalcular HT, IVA y TTC exactos de Dolibarr
	if (!$db->query("DELETE FROM ".MAIN_DB_PREFIX."facturedet WHERE fk_facture=".$facid)) {
		$db->rollback();
		erp_json(['ok' => false, 'error' => 'Error limpiando líneas anteriores: '.$db->lasterror()]);
	}

	$invEdit = new Facture($db);
	$invEdit->fetch($facid);
	foreach ($cleanLines as $cl) {
		$puHt = round($cl['pu_ttc'] / (1.0 + ($cl['tva_tx'] / 100.0)), 6);
		$resAdd = $invEdit->addline(
			$cl['fk_product'] > 0 ? '' : $cl['label'],
			$puHt,
			$cl['qty'],
			$cl['tva_tx'],
			0,
			0,
			$cl['fk_product'],
			0,
			'',
			'',
			0,
			0,
			'',
			'TTC',
			$cl['pu_ttc'],
			0,
			-1,
			0,
			'',
			0,
			0,
			null,
			$cl['buy_price_ht'],
			$cl['fk_product'] > 0 ? '' : $cl['label'],
			[],
			100,
			'',
			$cl['fk_unit'] > 0 ? $cl['fk_unit'] : null
		);
		if ($resAdd < 0) {
			$db->rollback();
			erp_json(['ok' => false, 'error' => 'Error guardando línea ('.$cl['label'].'): '.$invEdit->error.' '.implode('; ', $invEdit->errors)]);
		}
	}
	$invEdit->update_price(1);
	$invEdit->fetch($facid);
	$newTotalTtc = round((float) $invEdit->total_ttc, 2);

	// Helper para borrar pagos exclusivos de esta factura (limpiando también llx_bank)
	$deleteExclusivePayments = function() use ($db, $existingPayments, $facid) {
		foreach ($existingPayments as $ep) {
			if ($ep['shared_cnt'] === 1) {
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."paiement_facture WHERE fk_paiement=".$ep['pid']." AND fk_facture=".$facid);
				$db->query("DELETE FROM ".MAIN_DB_PREFIX."paiement WHERE rowid=".$ep['pid']);
				if ($ep['fk_bank'] > 0) {
					$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank=".$ep['fk_bank']);
					$db->query("DELETE FROM ".MAIN_DB_PREFIX."bank WHERE rowid=".$ep['fk_bank']);
				}
			}
		}
	};

	// 3. Reconciliar estado y pagos según medio de pago elegido
	$finalStatut = 1;
	$finalPaye = 0;
	$finalPayCode = $payMode;
	$payDateTs = strtotime($dateStr.' '.($dateStr === date('Y-m-d') ? date('H:i:s') : '12:00:00'));

	if ($payMode === 'CREDITO') {
		if ($origWasPaid) {
			// Cambió de Contado a Crédito/Fiado: quitar el pago completo anterior
			$deleteExclusivePayments();
			$finalStatut = 1;
			$finalPaye = 0;
		} else {
			// Ya era Crédito: conservar abonos parciales que ya haya hecho el cliente
			if ($existingPaidSum >= ($newTotalTtc - 0.01) && $newTotalTtc > 0) {
				$finalStatut = 2;
				$finalPaye = 1;
			} else {
				$finalStatut = 1;
				$finalPaye = 0;
			}
		}
	} else {
		// Contado: Efectivo (LIQ), Bold (CB) o Nequi (VIR)
		$deleteExclusivePayments();
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET fk_statut=1, paye=0 WHERE rowid=".$facid);

		$rPm = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='".$db->escape($payMode)."' AND active=1 LIMIT 1");
		$pmId = ($rPm && ($opm = $db->fetch_object($rPm))) ? (int) $opm->id : 4;
		$bankId = ($payMode === 'LIQ')
			? getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CASH1', 2)
			: getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CB1', 3);

		if ($newTotalTtc > 0.01) {
			$pay = new Paiement($db);
			$pay->datepaye = $payDateTs;
			$pay->amounts = [$facid => $newTotalTtc];
			$pay->paiementid = $pmId;
			$pay->num_payment = 'Edicion '.$origRef;
			$pay->note_private = 'Pago actualizado al editar factura '.$origRef;
			$newPid = $pay->create($user, 1);
			if ($newPid <= 0) {
				$db->rollback();
				erp_json(['ok' => false, 'error' => 'Error registrando pago actualizado: '.$pay->error]);
			}
			$pay->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankId, '', '');
		}
		$finalStatut = 2;
		$finalPaye = 1;
	}

	// Asegurar ref, estado y modo de pago final exacto
	$rModeId = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='".$db->escape($payMode === 'CREDITO' ? 'LIQ' : $payMode)."' AND active=1 LIMIT 1");
	$modeRegId = ($rModeId && ($omr = $db->fetch_object($rModeId))) ? (int) $omr->id : 4;
	$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref='".$db->escape($origRef)."', fk_statut=".$finalStatut.", paye=".$finalPaye.", fk_mode_reglement=".$modeRegId." WHERE rowid=".$facid);

	// 4. Ajustar inventario (Kardex) exactamente por la diferencia (newQty - oldQty)
	$allProdIds = array_unique(array_merge(array_keys($oldStockMap), array_keys($newStockMap)));
	$stockChanges = 0;
	foreach ($allProdIds as $pid) {
		$oldQ = (float) ($oldStockMap[$pid] ?? 0.0);
		$newQ = (float) ($newStockMap[$pid] ?? 0.0);
		$delta = round($newQ - $oldQ, 4);
		if (abs($delta) < 0.0001) continue;
		$pr = new Product($db);
		if ($pr->fetch($pid) > 0) {
			$costHt = (float) ($pr->cost_price > 0 ? $pr->cost_price : $pr->pmp);
			if ($delta > 0) {
				// Se vendió más: descontar diferencia
				$pr->correct_stock($user, $warehouseId, $delta, 1, 'Edición Factura '.$origRef.' (+'.$delta.')', $costHt);
			} else {
				// Se redujo o quitó línea: devolver diferencia a Bodega Principal
				$pr->correct_stock($user, $warehouseId, abs($delta), 0, 'Edición Factura '.$origRef.' (-'.abs($delta).')', $costHt);
			}
			$stockChanges++;
		}
	}

	$db->commit();
	erp_json([
		'ok' => true,
		'id' => $facid,
		'ref' => $origRef,
		'total_ht' => round((float) $invEdit->total_ht, 2),
		'total_tva' => round((float) $invEdit->total_tva, 2),
		'total_ttc' => $newTotalTtc,
		'pay_code' => $finalPayCode,
		'stock_changes' => $stockChanges,
		'message' => "Factura {$origRef} actualizada correctamente (Nuevo total: $ ".number_format(round($newTotalTtc), 0, ',', '.')."). Inventario ajustado en {$stockChanges} producto(s).",
	]);
}

erp_json(['ok' => false, 'error' => 'Acción desconocida: '.$action]);
