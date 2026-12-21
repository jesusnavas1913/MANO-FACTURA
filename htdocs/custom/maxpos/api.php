<?php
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
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}

require '../../main.inc.php';
require_once __DIR__.'/init_db.php';
require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.product.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
require_once DOL_DOCUMENT_ROOT.'/compta/paiement/class/paiement.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';

if (!$user->hasRight('takepos', 'run') && !$user->admin) {
	http_response_code(403);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['ok' => false, 'error' => 'Permiso denegado']);
	exit;
}

header('Content-Type: application/json; charset=utf-8');

$action = GETPOST('action', 'aZ09');
$entity = (int) $conf->entity;
$warehouseId = getDolGlobalInt('CASHDESK_ID_WAREHOUSE1', 1);

$posAllowedActions = ['ping', 'last_invoice', 'set_invoice_date', 'pos_scan', 'pos_search_both', 'switch_price_list', 'list_parked_tickets', 'mixed_checkout', 'pos_customers', 'pos_set_credit_customer', 'pos_set_invoice_name'];
if (!in_array($action, $posAllowedActions, true) && !$user->admin && !$user->hasRight('produit', 'creer')) {
	http_response_code(403);
	echo json_encode(['ok' => false, 'error' => 'Acceso solo para Administradores'], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($action === 'ping') {
	echo json_encode(['ok' => true, 'time' => date('H:i:s'), 'user' => (string) $user->login], JSON_UNESCAPED_UNICODE);
	exit;
}

if ($action === 'last_invoice') {
	$rLast = $db->query("SELECT f.rowid, f.ref, f.total_ttc, f.datef, f.paye, f.fk_statut, COALESCE(s.nom, 'Consumidor Final') AS customer_name
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.type=0 AND f.fk_statut IN (1,2)
		ORDER BY f.rowid DESC LIMIT 1");
	if ($rLast && ($o = $db->fetch_object($rLast))) {
		echo json_encode([
			'ok' => true,
			'id' => (int) $o->rowid,
			'ref' => (string) $o->ref,
			'total_ttc' => round((float) $o->total_ttc, 2),
			'datef' => (string) $o->datef,
			'customer' => (string) $o->customer_name,
			'is_credit' => ((int) $o->fk_statut === 1 && (int) $o->paye === 0) ? 1 : 0,
		], JSON_UNESCAPED_UNICODE);
		exit;
	}
	echo json_encode(['ok' => false, 'error' => 'Aún no hay facturas emitidas para reimprimir.'], JSON_UNESCAPED_UNICODE);
	exit;
}

function maxpos_json($arr) {
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit;
}

function maxpos_clean($s) {
	$s = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $s);
	$s = preg_replace('/\s+/', ' ', $s);
	return trim($s);
}

function maxpos_is_ean13($code) {
	if (!preg_match('/^\d{13}$/', $code)) return false;
	$sum = 0;
	for ($i = 0; $i < 12; $i++) {
		$d = (int) $code[$i];
		$sum += ($i % 2 === 0) ? $d : $d * 3;
	}
	return ((10 - ($sum % 10)) % 10) === (int) $code[12];
}

function maxpos_is_ean8($code) {
	if (!preg_match('/^\d{8}$/', $code)) return false;
	$sum = 0;
	for ($i = 0; $i < 7; $i++) {
		$d = (int) $code[$i];
		$sum += ($i % 2 === 0) ? $d * 3 : $d;
	}
	return ((10 - ($sum % 10)) % 10) === (int) $code[7];
}

function maxpos_barcode_type($code) {
	if (maxpos_is_ean13($code)) return 2;
	if (maxpos_is_ean8($code)) return 1;
	return 6; // Code 128
}

function maxpos_generate_ean13($refNum) {
	$base = '200' . str_pad(preg_replace('/\D/', '', (string) $refNum), 9, '0', STR_PAD_LEFT);
	$base = substr($base, 0, 12);
	$sum = 0;
	for ($i = 0; $i < 12; $i++) {
		$d = (int) $base[$i];
		$sum += ($i % 2 === 0) ? $d : $d * 3;
	}
	$check = (10 - ($sum % 10)) % 10;
	return $base . $check;
}

function maxpos_valid_date($d) {
	return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d) ? $d : date('Y-m-d');
}

function maxpos_parse_cop($raw) {
	$s = preg_replace('/[^0-9.,-]/', '', (string) $raw);
	if ($s === '') return 0.0;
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
	return (float) $s;
}

/* ==================== 1. METADATA ==================== */
if ($action === 'meta') {
	$nextCode = 2700;
	$rMax = $db->query("SELECT MAX(CAST(ref AS UNSIGNED)) AS m FROM ".MAIN_DB_PREFIX."product WHERE entity=".$entity." AND ref REGEXP '^[0-9]+$'");
	if ($rMax && ($om = $db->fetch_object($rMax)) && (int) $om->m > 0) {
		$nextCode = (int) $om->m + 1;
	}

	$groups = [];
	$rG = $db->query("SELECT rowid, label FROM ".MAIN_DB_PREFIX."categorie WHERE type=0 AND fk_parent=0 AND entity=".$entity." ORDER BY label ASC");
	while ($rG && ($o = $db->fetch_object($rG))) {
		$groups[] = ['id' => (int) $o->rowid, 'label' => $o->label];
	}

	$subcats = [];
	$rS = $db->query("SELECT rowid, fk_parent, label FROM ".MAIN_DB_PREFIX."categorie WHERE type=0 AND fk_parent>0 AND entity=".$entity." ORDER BY label ASC");
	while ($rS && ($o = $db->fetch_object($rS))) {
		$subcats[] = ['id' => (int) $o->rowid, 'parent_id' => (int) $o->fk_parent, 'label' => $o->label];
	}

	$suppliers = [];
	$rSup = $db->query("SELECT rowid, nom, code_fournisseur FROM ".MAIN_DB_PREFIX."societe WHERE fournisseur=1 AND entity=".$entity." ORDER BY nom ASC");
	while ($rSup && ($o = $db->fetch_object($rSup))) {
		$suppliers[] = ['id' => (int) $o->rowid, 'name' => $o->nom, 'code' => $o->code_fournisseur];
	}

	$todayBackup = function_exists('maxpos_ensure_daily_backup') ? maxpos_ensure_daily_backup(false) : '';

	$auditCounts = ['loss' => 0, 'no_cost' => 0, 'neg_stock' => 0, 'fiado_count' => 0, 'fiado_total' => 0.0, 'today_backup' => $todayBackup];
	$rAud = $db->query("SELECT
		SUM(CASE WHEN COALESCE(p.cost_price,0) > 0 AND (p.price < p.cost_price OR EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." AND pp2.rowid=(SELECT MAX(x.rowid) FROM ".MAIN_DB_PREFIX."product_price x WHERE x.fk_product=p.rowid AND x.price_level=2 AND x.entity=".$entity.") AND pp2.price>0 AND pp2.price < p.cost_price)) THEN 1 ELSE 0 END) AS c_loss,
		SUM(CASE WHEN COALESCE(p.cost_price,0) <= 0 THEN 1 ELSE 0 END) AS c_nocost,
		SUM(CASE WHEN p.stock < 0 THEN 1 ELSE 0 END) AS c_neg
		FROM ".MAIN_DB_PREFIX."product p WHERE p.entity=".$entity." AND p.tosell=1");
	if ($rAud && ($oa = $db->fetch_object($rAud))) {
		$auditCounts['loss'] = (int) $oa->c_loss;
		$auditCounts['no_cost'] = (int) $oa->c_nocost;
		$auditCounts['neg_stock'] = (int) $oa->c_neg;
	}
	$rFi = $db->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(f.total_ttc - COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture=f.rowid), 0)), 0) AS owed
		FROM ".MAIN_DB_PREFIX."facture f WHERE f.entity=".$entity." AND f.type=0 AND f.fk_statut=1 AND f.paye=0");
	if ($rFi && ($ofi = $db->fetch_object($rFi))) {
		$auditCounts['fiado_count'] = (int) $ofi->cnt;
		$auditCounts['fiado_total'] = max(0.0, round((float) $ofi->owed, 2));
	}

	maxpos_json([
		'ok' => true,
		'today' => date('Y-m-d'),
		'next_code' => (string) $nextCode,
		'suggested_ean13' => maxpos_generate_ean13($nextCode),
		'groups' => $groups,
		'subcats' => $subcats,
		'suppliers' => $suppliers,
		'audit' => $auditCounts,
	]);
}

/* ==================== 2. SEARCH PRODUCTS ==================== */
if ($action === 'search_products') {
	$q = maxpos_clean(GETPOST('q', 'alphanohtml'));
	$groupId = GETPOSTINT('group_id');
	$onlyWeighed = GETPOSTINT('only_weighed');
	$auditFilter = GETPOST('audit', 'aZ09');
	$page = max(1, GETPOSTINT('page'));
	$limit = 50;
	$offset = ($page - 1) * $limit;

	$where = ["p.entity=".$entity];
	if ($q !== '') {
		$esc = $db->escape($q);
		$where[] = "(p.ref LIKE '%".$esc."%' OR p.barcode LIKE '%".$esc."%' OR p.label LIKE '%".$esc."%')";
	}
	if ($groupId > 0) {
		$where[] = "EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."categorie_product cp LEFT JOIN ".MAIN_DB_PREFIX."categorie c ON c.rowid=cp.fk_categorie WHERE cp.fk_product=p.rowid AND (c.rowid=".$groupId." OR c.fk_parent=".$groupId."))";
	}
	if ($onlyWeighed === 1) {
		$where[] = "p.fk_unit=2";
	}
	if ($auditFilter === 'loss') {
		$where[] = "p.tosell=1 AND COALESCE(p.cost_price,0)>0 AND (p.price < p.cost_price OR EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." AND pp2.rowid=(SELECT MAX(x.rowid) FROM ".MAIN_DB_PREFIX."product_price x WHERE x.fk_product=p.rowid AND x.price_level=2 AND x.entity=".$entity.") AND pp2.price>0 AND pp2.price < p.cost_price))";
	} elseif ($auditFilter === 'no_cost') {
		$where[] = "p.tosell=1 AND COALESCE(p.cost_price,0)<=0";
	} elseif ($auditFilter === 'neg_stock') {
		$where[] = "COALESCE((SELECT ps2.reel FROM ".MAIN_DB_PREFIX."product_stock ps2 WHERE ps2.fk_product=p.rowid AND ps2.fk_entrepot=".$warehouseId." LIMIT 1), 0) < 0";
	}
	$whereSql = implode(' AND ', $where);

	$total = 0;
	$rCnt = $db->query("SELECT COUNT(*) AS n FROM ".MAIN_DB_PREFIX."product p WHERE ".$whereSql);
	if ($rCnt && ($oc = $db->fetch_object($rCnt))) $total = (int) $oc->n;

	$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.tva_tx, p.cost_price, p.pmp, p.price_ttc AS detal_ttc, p.price_min_ttc, p.fk_unit, p.tosell, p.tobuy,
		COALESCE(ps.reel, 0) AS stock,
		(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayorista_ttc,
		(SELECT cp.fk_categorie FROM ".MAIN_DB_PREFIX."categorie_product cp WHERE cp.fk_product=p.rowid LIMIT 1) AS cat_id,
		(SELECT pfp.fk_soc FROM ".MAIN_DB_PREFIX."product_fournisseur_price pfp WHERE pfp.fk_product=p.rowid ORDER BY pfp.rowid DESC LIMIT 1) AS supplier_id
		FROM ".MAIN_DB_PREFIX."product p
		LEFT JOIN ".MAIN_DB_PREFIX."product_stock ps ON ps.fk_product=p.rowid AND ps.fk_entrepot=".$warehouseId."
		WHERE ".$whereSql."
		ORDER BY CASE WHEN p.barcode='".$db->escape($q)."' OR p.ref='".$db->escape($q)."' THEN 0 ELSE 1 END, p.label ASC
		LIMIT ".$limit." OFFSET ".$offset;

	$res = $db->query($sql);
	$catLookup = [];
	$rCat = $db->query("SELECT c.rowid, c.label, c.fk_parent, p.label AS parent_label FROM ".MAIN_DB_PREFIX."categorie c LEFT JOIN ".MAIN_DB_PREFIX."categorie p ON p.rowid=c.fk_parent WHERE c.type=0 AND c.entity=".$entity);
	while ($rCat && ($oc = $db->fetch_object($rCat))) {
		$catLookup[(int) $oc->rowid] = [
			'label' => $oc->label,
			'parent_id' => (int) $oc->fk_parent,
			'parent_label' => $oc->parent_label,
		];
	}

	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$iva = (float) $o->tva_tx;
		$costHt = (float) $o->cost_price;
		if ($costHt <= 0) $costHt = (float) $o->pmp;
		$costTtc = round($costHt * (1 + $iva / 100), 2);
		$detal = round((float) $o->detal_ttc, 2);
		$mayor = $o->mayorista_ttc !== null ? round((float) $o->mayorista_ttc, 2) : $detal;
		$minp = round((float) $o->price_min_ttc, 2);
		$catId = (int) $o->cat_id;
		$catInfo = $catLookup[$catId] ?? null;
		$groupIdRow = 0;
		$subcatIdRow = 0;
		$catDisplay = 'Sin categoría';
		if ($catInfo) {
			if ($catInfo['parent_id'] > 0) {
				$groupIdRow = $catInfo['parent_id'];
				$subcatIdRow = $catId;
				$catDisplay = $catInfo['parent_label'] . ' / ' . $catInfo['label'];
			} else {
				$groupIdRow = $catId;
				$catDisplay = $catInfo['label'];
			}
		}

		$items[] = [
			'id' => (int) $o->rowid,
			'ref' => $o->ref,
			'barcode' => (string) ($o->barcode ?? ''),
			'label' => $o->label,
			'iva' => $iva,
			'cost_ht' => round($costHt, 2),
			'cost_ttc' => $costTtc,
			'detal_ttc' => $detal,
			'mayorista_ttc' => $mayor,
			'min_ttc' => $minp,
			'fk_unit' => (int) $o->fk_unit,
			'is_kg' => ((int) $o->fk_unit === 2),
			'stock' => round((float) $o->stock, 3),
			'group_id' => $groupIdRow,
			'subcat_id' => $subcatIdRow,
			'cat_display' => $catDisplay,
			'supplier_id' => (int) $o->supplier_id,
			'tosell' => (int) $o->tosell,
		];
	}

	maxpos_json([
		'ok' => true,
		'total' => $total,
		'page' => $page,
		'pages' => max(1, (int) ceil($total / $limit)),
		'items' => $items,
	]);
}

/* ==================== 3. CREATE OR UPDATE PRODUCT ==================== */
if ($action === 'create_product' || $action === 'update_product') {
	if (!$user->hasRight('produit', 'creer') && !$user->admin) {
		maxpos_json(['ok' => false, 'error' => 'No tienes permiso para crear o editar productos.']);
	}

	$pid         = GETPOSTINT('id');
	$ref         = maxpos_clean(GETPOST('ref', 'alphanohtml'));
	$barcode     = maxpos_clean(GETPOST('barcode', 'alphanohtml'));
	$label       = maxpos_clean(GETPOST('label', 'alphanohtml'));
	$iva         = (float) GETPOST('iva', 'alpha');
	$costHtIn    = maxpos_parse_cop(GETPOST('cost_ht', 'alphanohtml'));
	$costTtc     = maxpos_parse_cop(GETPOST('cost_ttc', 'alphanohtml'));
	$detalTtc    = round(maxpos_parse_cop(GETPOST('detal_ttc', 'alphanohtml')), 2);
	$mayorTtc    = round(maxpos_parse_cop(GETPOST('mayorista_ttc', 'alphanohtml')), 2);
	$minTtc      = round(maxpos_parse_cop(GETPOST('min_ttc', 'alphanohtml')), 2);
	$isKg        = GETPOSTINT('is_kg') === 1;
	$groupId     = GETPOSTINT('group_id');
	$subcatId    = GETPOSTINT('subcat_id');
	$newSubcat   = maxpos_clean(GETPOST('new_subcat', 'alphanohtml'));
	$supplierId  = GETPOSTINT('supplier_id');
	$tosell      = GETPOSTISSET('tosell') ? GETPOSTINT('tosell') : 1;
	$stockMode   = GETPOST('stock_mode', 'aZ09'); // 'none', 'set', 'add', 'sub'
	$stockVal    = (float) str_replace(',', '.', preg_replace('/[^0-9.,-]/', '', (string) GETPOST('stock_val', 'alphanohtml')));

	if ($label === '') {
		maxpos_json(['ok' => false, 'error' => 'El nombre del producto es obligatorio.']);
	}
	if ($detalTtc <= 0) {
		maxpos_json(['ok' => false, 'error' => 'El precio Detal debe ser mayor a 0.']);
	}
	if ($mayorTtc <= 0) {
		$mayorTtc = $detalTtc;
	}
	if ($minTtc <= 0) {
		$minTtc = min($detalTtc, $mayorTtc);
	}

	$minL1 = min($minTtc, $detalTtc);
	$minL2 = min($minTtc, $mayorTtc);
	$costHt = ($costHtIn > 0) ? round($costHtIn, 2) : (($costTtc > 0) ? round($costTtc / (1 + $iva / 100), 2) : 0.0);
	$unitId = $isKg ? 2 : 28;

	// Auto-generate ref if creating without ref
	if ($action === 'create_product' && $ref === '') {
		$rMax = $db->query("SELECT MAX(CAST(ref AS UNSIGNED)) AS m FROM ".MAIN_DB_PREFIX."product WHERE entity=".$entity." AND ref REGEXP '^[0-9]+$'");
		$om = $rMax ? $db->fetch_object($rMax) : null;
		$ref = (string) ((int) ($om->m ?? 2699) + 1);
	}
	if ($barcode === '') {
		$barcode = $ref;
	}

	// Duplicate checks
	$dupRefSql = "SELECT rowid, label FROM ".MAIN_DB_PREFIX."product WHERE entity=".$entity." AND ref='".$db->escape($ref)."'".($pid > 0 ? " AND rowid<>".$pid : "")." LIMIT 1";
	$rDupRef = $db->query($dupRefSql);
	if ($rDupRef && ($od = $db->fetch_object($rDupRef))) {
		maxpos_json(['ok' => false, 'error' => "Ya existe otro producto con la referencia '{$ref}': {$od->label}"]);
	}
	$dupBarSql = "SELECT rowid, ref, label FROM ".MAIN_DB_PREFIX."product WHERE entity=".$entity." AND barcode='".$db->escape($barcode)."'".($pid > 0 ? " AND rowid<>".$pid : "")." LIMIT 1";
	$rDupBar = $db->query($dupBarSql);
	if ($rDupBar && ($ob = $db->fetch_object($rDupBar))) {
		maxpos_json(['ok' => false, 'error' => "El código de barras '{$barcode}' ya pertenece a [{$ob->ref}] {$ob->label}"]);
	}

	$barcodeType = maxpos_barcode_type($barcode);
	$prod = new Product($db);

	if ($action === 'create_product') {
		$prod->ref = $ref;
		$prod->label = $label;
		$prod->type = Product::TYPE_PRODUCT;
		$prod->status = $tosell ? 1 : 0;
		$prod->status_buy = 1;
		$prod->price_base_type = 'TTC';
		$prod->price_ttc = $detalTtc;
		$prod->tva_tx = $iva;
		$prod->cost_price = $costHt;
		$prod->barcode = $barcode;
		$prod->barcode_type = $barcodeType;
		$prod->fk_unit = $unitId;
		$prod->fk_default_warehouse = $warehouseId;
		$newId = $prod->create($user);
		if ($newId < 0 && $barcodeType !== 6) {
			$prod->barcode_type = 6;
			$newId = $prod->create($user);
		}
		if ($newId < 0) {
			maxpos_json(['ok' => false, 'error' => 'Error creando producto: '.$prod->error.' '.implode('; ', $prod->errors)]);
		}
		$pid = (int) $newId;
		$prod->fetch($pid);
	} else {
		if ($pid <= 0 || $prod->fetch($pid) <= 0) {
			maxpos_json(['ok' => false, 'error' => 'Producto no encontrado.']);
		}
		$sqlUp = "UPDATE ".MAIN_DB_PREFIX."product SET "
			. "ref='".$db->escape($ref)."', "
			. "label='".$db->escape($label)."', "
			. "barcode='".$db->escape($barcode)."', "
			. "fk_barcode_type=".(int) $barcodeType.", "
			. "tosell=".($tosell ? 1 : 0).", "
			. "fk_unit=".(int) $unitId.", "
			. "tva_tx=".(float) $iva.", "
			. "cost_price=".(float) $costHt.", "
			. "pmp=".(float) $costHt." "
			. "WHERE rowid=".$pid;
		if (!$db->query($sqlUp)) {
			maxpos_json(['ok' => false, 'error' => 'Error actualizando datos: '.$db->lasterror()]);
		}
		$prod->fetch($pid);
	}

	$db->query("UPDATE ".MAIN_DB_PREFIX."product SET pmp=".(float) $costHt.", cost_price=".(float) $costHt." WHERE rowid=".$pid);

	// Set Multiprices: Level 1 Detal, Level 2 Mayorista
	$r1 = $prod->updatePrice($detalTtc, 'TTC', $user, $iva, $minL1, 1);
	if ($r1 < 0) {
		maxpos_json(['ok' => false, 'error' => 'Error guardando precio Detal: '.$prod->error]);
	}
	$r2 = $prod->updatePrice($mayorTtc, 'TTC', $user, $iva, $minL2, 2);
	if ($r2 < 0) {
		maxpos_json(['ok' => false, 'error' => 'Error guardando precio Mayorista: '.$prod->error]);
	}

	// Category handling (supports optional new subcat or root group creation)
	$targetCatId = 0;
	if ($newSubcat !== '') {
		$parentCat = max(0, $groupId);
		$rEx = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."categorie WHERE type=0 AND fk_parent=".$parentCat." AND label='".$db->escape($newSubcat)."' AND entity=".$entity." LIMIT 1");
		if ($rEx && ($oe = $db->fetch_object($rEx))) {
			$targetCatId = (int) $oe->rowid;
		} else {
			$cs = new Categorie($db);
			$cs->type = Categorie::TYPE_PRODUCT;
			$cs->label = $newSubcat;
			$cs->fk_parent = $parentCat;
			$cid = $cs->create($user);
			if ($cid > 0) $targetCatId = (int) $cid;
		}
	} elseif ($subcatId > 0) {
		$targetCatId = $subcatId;
	} elseif ($groupId > 0) {
		$targetCatId = $groupId;
	}

	if ($targetCatId > 0) {
		$db->query("DELETE FROM ".MAIN_DB_PREFIX."categorie_product WHERE fk_product=".$pid);
		$db->query("INSERT IGNORE INTO ".MAIN_DB_PREFIX."categorie_product (fk_categorie, fk_product) VALUES (".$targetCatId.", ".$pid.")");
	}

	// Supplier buy price
	if ($supplierId > 0 && $costHt > 0) {
		$sup = new Societe($db);
		if ($sup->fetch($supplierId) > 0) {
			$pf = new ProductFournisseur($db);
			$pf->id = $pid;
			$pf->ref = $ref;
			$pf->update_buyprice(1, $costHt, $user, 'HT', $sup, 0, $ref, $iva);
		}
	}

	// Stock handling
	if ($action === 'create_product' && $stockVal > 0) {
		$prod->correct_stock($user, $warehouseId, $stockVal, 0, 'Stock inicial Panel Admin Max Ahorro', $costHt);
	} elseif ($action === 'update_product' && $stockMode !== 'none' && $stockMode !== '') {
		$curStock = 0.0;
		$rSt = $db->query("SELECT reel FROM ".MAIN_DB_PREFIX."product_stock WHERE fk_product=".$pid." AND fk_entrepot=".$warehouseId);
		if ($rSt && ($os = $db->fetch_object($rSt))) $curStock = (float) $os->reel;

		if ($stockMode === 'add' && $stockVal > 0) {
			$prod->correct_stock($user, $warehouseId, $stockVal, 0, 'Entrada inventario Panel Admin', $costHt);
		} elseif ($stockMode === 'sub' && $stockVal > 0) {
			$prod->correct_stock($user, $warehouseId, $stockVal, 1, 'Salida inventario Panel Admin', $costHt);
		} elseif ($stockMode === 'set') {
			$diff = round($stockVal - $curStock, 4);
			if (abs($diff) > 0.0001) {
				$prod->correct_stock($user, $warehouseId, abs($diff), ($diff > 0 ? 0 : 1), 'Ajuste conteo físico Panel Admin', $costHt);
			}
		}
	}

	maxpos_json([
		'ok' => true,
		'id' => $pid,
		'ref' => $ref,
		'barcode' => $barcode,
		'message' => ($action === 'create_product' ? 'Producto creado correctamente.' : 'Producto actualizado correctamente.'),
	]);
}

/* ==================== 4. BULK PRICE ADJUSTMENT ==================== */
if ($action === 'bulk_price_adjust') {
	if (!$user->hasRight('produit', 'creer') && !$user->admin) {
		maxpos_json(['ok' => false, 'error' => 'Permiso denegado']);
	}
	$groupId = GETPOSTINT('group_id');
	$pct = (float) str_replace(',', '.', (string) GETPOST('pct', 'alpha'));
	$targetLevel = GETPOST('level', 'aZ09'); // 'both', 'detal', 'mayorista'
	$roundTo = max(0, GETPOSTINT('round_to')); // 0, 50, 100

	if ($groupId <= 0) {
		maxpos_json(['ok' => false, 'error' => 'Selecciona un grupo/categoría para el ajuste masivo.']);
	}
	if ($pct == 0 || abs($pct) > 100) {
		maxpos_json(['ok' => false, 'error' => 'Ingresa un porcentaje válido entre -100% y +100% (distinto de 0).']);
	}

	$sql = "SELECT p.rowid, p.tva_tx, p.price_ttc, p.price_min_ttc,
		(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayor_ttc
		FROM ".MAIN_DB_PREFIX."product p
		WHERE p.entity=".$entity." AND p.tosell=1 AND EXISTS (
			SELECT 1 FROM ".MAIN_DB_PREFIX."categorie_product cp
			LEFT JOIN ".MAIN_DB_PREFIX."categorie c ON c.rowid=cp.fk_categorie
			WHERE cp.fk_product=p.rowid AND (c.rowid=".$groupId." OR c.fk_parent=".$groupId.")
		)";
	$res = $db->query($sql);
	$count = 0;
	$factor = 1 + ($pct / 100.0);

	while ($res && ($o = $db->fetch_object($res))) {
		$prod = new Product($db);
		if ($prod->fetch((int) $o->rowid) <= 0) continue;
		$iva = (float) $o->tva_tx;
		$curDetal = (float) $o->price_ttc;
		$curMayor = $o->mayor_ttc !== null ? (float) $o->mayor_ttc : $curDetal;
		$curMin = (float) $o->price_min_ttc;

		$newDetal = $curDetal;
		$newMayor = $curMayor;
		if ($targetLevel === 'both' || $targetLevel === 'detal') {
			$newDetal = $curDetal * $factor;
			$newDetal = ($roundTo > 0) ? max($roundTo, round($newDetal / $roundTo) * $roundTo) : round($newDetal, 2);
		}
		if ($targetLevel === 'both' || $targetLevel === 'mayorista') {
			$newMayor = $curMayor * $factor;
			$newMayor = ($roundTo > 0) ? max($roundTo, round($newMayor / $roundTo) * $roundTo) : round($newMayor, 2);
		}
		$newMin = ($curMin > 0) ? min($curMin * ($pct > 0 ? 1 : $factor), $newDetal, $newMayor) : min($newDetal, $newMayor);
		$newMin = ($roundTo > 0 && $newMin > 0) ? round($newMin / $roundTo) * $roundTo : round($newMin, 2);
		$minL1 = min($newMin, $newDetal);
		$minL2 = min($newMin, $newMayor);

		if ($targetLevel === 'both' || $targetLevel === 'detal') {
			$prod->updatePrice($newDetal, 'TTC', $user, $iva, $minL1, 1);
		}
		if ($targetLevel === 'both' || $targetLevel === 'mayorista') {
			$prod->updatePrice($newMayor, 'TTC', $user, $iva, $minL2, 2);
		}
		$count++;
	}

	maxpos_json(['ok' => true, 'updated' => $count, 'message' => "Se actualizaron {$count} productos correctamente."]);
}

/* ==================== 5. SET INVOICE DATE FROM TPV ==================== */
if ($action === 'set_invoice_date') {
	$facid = GETPOSTINT('facid');
	$newDate = GETPOST('date', 'alpha');
	if ($facid <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate)) {
		maxpos_json(['ok' => false, 'error' => 'Parámetros de fecha inválidos.']);
	}
	$timePart = date('H:i:s');
	$newDateTime = $newDate . ' ' . $timePart;

	$db->begin();
	$ok1 = $db->query("UPDATE ".MAIN_DB_PREFIX."facture SET datef='".$db->escape($newDate)."', date_valid='".$db->escape($newDate)."' WHERE rowid=".$facid." AND entity=".$entity);
	$ok2 = $db->query("UPDATE ".MAIN_DB_PREFIX."paiement p JOIN ".MAIN_DB_PREFIX."paiement_facture pf ON pf.fk_paiement=p.rowid SET p.datep='".$db->escape($newDateTime)."' WHERE pf.fk_facture=".$facid);
	$ok3 = $db->query("UPDATE ".MAIN_DB_PREFIX."bank b JOIN ".MAIN_DB_PREFIX."paiement p ON p.fk_bank=b.rowid JOIN ".MAIN_DB_PREFIX."paiement_facture pf ON pf.fk_paiement=p.rowid SET b.dateo='".$db->escape($newDate)."', b.datev='".$db->escape($newDate)."' WHERE pf.fk_facture=".$facid);

	if ($ok1 && $ok2 && $ok3) {
		$db->commit();
		maxpos_json(['ok' => true, 'facid' => $facid, 'date' => $newDate]);
	} else {
		$db->rollback();
		maxpos_json(['ok' => false, 'error' => 'Error actualizando fecha: '.$db->lasterror()]);
	}
}

/* ==================== 6. DAILY SUMMARY & CASH CLOSURE (100% BASE CAJA / DINERO REAL COBRADO) ==================== */
if ($action === 'daily_summary') {
	$date = maxpos_valid_date(GETPOST('date', 'alpha'));
	$escDate = $db->escape($date);

	// 1. Invoices emitted on $date (for listing & tracking Fiado emitted today that has NOT been paid yet)
	$invCount = 0; $creditNotes = 0; $creditIssuedToday = 0.0; $creditInvoicesCount = 0;
	$invoices = [];
	$sqlInv = "SELECT f.rowid, f.ref, f.datef, f.tms, f.type, f.total_ht, f.total_tva, f.total_ttc, f.paye, f.fk_statut,
		s.nom AS customer_name,
		(SELECT cp.code FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement WHERE pf.fk_facture=f.rowid ORDER BY p.rowid DESC LIMIT 1) AS pay_code,
		(SELECT COALESCE(SUM(pf.amount),0) FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement WHERE pf.fk_facture=f.rowid AND DATE(p.datep)='".$escDate."') AS paid_on_date,
		(SELECT COALESCE(SUM(pf.amount),0) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture=f.rowid) AS paid_total,
		(SELECT COALESCE(SUM(p.pos_change),0) FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement WHERE pf.fk_facture=f.rowid) AS pos_change,
		EXISTS(SELECT 1 FROM ".MAIN_DB_PREFIX."facture cn WHERE cn.fk_facture_source=f.rowid AND cn.type=2 AND cn.fk_statut>=1) AS is_annulled
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND f.datef='".$escDate."'
		ORDER BY f.rowid DESC";
	$rInv = $db->query($sqlInv);
	while ($rInv && ($o = $db->fetch_object($rInv))) {
		$paidOnDate = round((float) $o->paid_on_date, 2);
		$paidTotal = round((float) $o->paid_total, 2);
		$ttc = round((float) $o->total_ttc, 2);
		$pendingToday = ((int) $o->type === 0) ? max(0.0, round($ttc - $paidOnDate, 2)) : 0.0;
		$isCreditPending = ((int) $o->type === 0 && $pendingToday > 0.01);

		if ((int) $o->type === 2) {
			$creditNotes++;
		} elseif ($isCreditPending && $paidOnDate <= 0.01) {
			$creditInvoicesCount++;
			$creditIssuedToday += $pendingToday;
		} else {
			$invCount++;
			if ($isCreditPending) {
				$creditIssuedToday += $pendingToday;
			}
		}

		$invoices[] = [
			'id' => (int) $o->rowid,
			'ref' => $o->ref,
			'type' => (int) $o->type,
			'is_annulled' => ((int) $o->is_annulled === 1),
			'date' => $o->datef,
			'time' => substr((string) $o->tms, 11, 8),
			'customer' => $o->customer_name ?: 'Consumidor Final',
			'total_ht' => round((float) $o->total_ht, 2),
			'total_tva' => round((float) $o->total_tva, 2),
			'total_ttc' => $ttc,
			'paid_on_date' => $paidOnDate,
			'pending_balance' => max(0.0, round($ttc - $paidTotal, 2)),
			'is_credit_unpaid' => ($isCreditPending && $paidOnDate <= 0.01),
			'pay_code' => ($paidOnDate <= 0.01 && (int) $o->type === 0) ? 'CREDITO' : ($o->pay_code ?: 'OTRO'),
			'pos_change' => round((float) $o->pos_change, 2),
			'paye' => (int) $o->paye,
		];
	}

	// 2. REAL MONEY COLLECTED ON $date (Contado del día + Cobros / Abonos de Fiado pagados en $date - Devoluciones)
	$salesCash = 0.0; $salesCard = 0.0; $salesTransfer = 0.0; $salesOther = 0.0;
	$salesSameDay = 0.0; $creditCollectedToday = 0.0;
	$totalHt = 0.0; $totalTva = 0.0; $totalCostHt = 0.0;
	$creditCollections = [];
	$collectedInvRatios = []; // facid => sum(pf.amount collected on $date) / f.total_ttc

	$sqlPay = "SELECT pf.fk_facture, pf.amount AS amt, p.datep, cp.code,
		f.ref, f.datef, f.type, f.total_ht, f.total_tva, f.total_ttc,
		s.nom AS customer_name,
		(SELECT COALESCE(SUM(fd.qty * COALESCE(NULLIF(fd.buy_price_ht,0), pr.cost_price, pr.pmp, 0)), 0)
			FROM ".MAIN_DB_PREFIX."facturedet fd LEFT JOIN ".MAIN_DB_PREFIX."product pr ON pr.rowid=fd.fk_product
			WHERE fd.fk_facture=f.rowid) AS inv_cost_ht
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=pf.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND DATE(p.datep)='".$escDate."'
		ORDER BY p.datep DESC, p.rowid DESC";
	$rPay = $db->query($sqlPay);
	while ($rPay && ($op = $db->fetch_object($rPay))) {
		$amt = (float) $op->amt;
		if ($op->code === 'LIQ') $salesCash += $amt;
		elseif ($op->code === 'CB') $salesCard += $amt;
		elseif ($op->code === 'VIR') $salesTransfer += $amt;
		else $salesOther += $amt;

		$facTtc = (float) $op->total_ttc;
		$ratio = (abs($facTtc) > 0.01) ? ($amt / $facTtc) : 0.0;
		$totalHt += ((float) $op->total_ht) * $ratio;
		$totalTva += ((float) $op->total_tva) * $ratio;
		$totalCostHt += ((float) $op->inv_cost_ht) * $ratio;

		$fid = (int) $op->fk_facture;
		if (!isset($collectedInvRatios[$fid])) $collectedInvRatios[$fid] = 0.0;
		$collectedInvRatios[$fid] += $ratio;

		if ((string) $op->datef !== $date && (int) $op->type === 0 && $amt > 0) {
			$creditCollectedToday += $amt;
			$creditCollections[] = [
				'facid' => $fid,
				'ref' => $op->ref,
				'invoice_date' => $op->datef,
				'time' => substr((string) $op->datep, 11, 8),
				'customer' => $op->customer_name ?: 'Cliente',
				'pay_code' => $op->code ?: 'LIQ',
				'amount' => round($amt, 2),
			];
		} else {
			$salesSameDay += $amt;
		}
	}

	$salesTotal = $salesCash + $salesCard + $salesTransfer + $salesOther;

	// 3. VAT breakdown scaled strictly to collected money on $date
	$vatBreakdown = [];
	if (!empty($collectedInvRatios)) {
		$idsList = implode(',', array_map('intval', array_keys($collectedInvRatios)));
		$vatMap = [];
		$sqlDet = "SELECT fd.fk_facture, fd.tva_tx, COALESCE(SUM(fd.total_ht),0) AS base_ht, COALESCE(SUM(fd.total_tva),0) AS iva_amt, COALESCE(SUM(fd.total_ttc),0) AS tot_ttc
			FROM ".MAIN_DB_PREFIX."facturedet fd
			WHERE fd.fk_facture IN (".$idsList.")
			GROUP BY fd.fk_facture, fd.tva_tx";
		$rDet = $db->query($sqlDet);
		while ($rDet && ($od = $db->fetch_object($rDet))) {
			$r = $collectedInvRatios[(int) $od->fk_facture] ?? 0.0;
			$k = sprintf('%06.2f', (float) $od->tva_tx);
			if (!isset($vatMap[$k])) $vatMap[$k] = ['rate' => (float) $od->tva_tx, 'base_ht' => 0.0, 'iva' => 0.0, 'total_ttc' => 0.0];
			$vatMap[$k]['base_ht'] += ((float) $od->base_ht) * $r;
			$vatMap[$k]['iva'] += ((float) $od->iva_amt) * $r;
			$vatMap[$k]['total_ttc'] += ((float) $od->tot_ttc) * $r;
		}
		ksort($vatMap);
		foreach ($vatMap as $vm) {
			$vatBreakdown[] = [
				'rate' => $vm['rate'],
				'base_ht' => round($vm['base_ht'], 2),
				'iva' => round($vm['iva'], 2),
				'total_ttc' => round($vm['total_ttc'], 2),
			];
		}
	}
	$grossProfit = $totalHt - $totalCostHt;
	$marginPct = ($totalHt > 0) ? round(($grossProfit / $totalHt) * 100, 2) : 0.0;

	// Cash movements of the day (opening, expenses, withdrawals, inflows)
	$opening = 0.0; $expenses = 0.0; $withdrawals = 0.0; $inflows = 0.0;
	$movements = [];
	$rMov = $db->query("SELECT rowid, date_mov, datetime_mov, mov_type, amount, pct_applied, base_type, base_amount, concept FROM ".MAIN_DB_PREFIX."maxpos_cash_movement WHERE entity=".$entity." AND date_mov='".$escDate."' ORDER BY rowid DESC");
	while ($rMov && ($om = $db->fetch_object($rMov))) {
		$amt = (float) $om->amount;
		if ($om->mov_type === 'OPENING') $opening += $amt;
		elseif ($om->mov_type === 'EXPENSE') $expenses += $amt;
		elseif ($om->mov_type === 'WITHDRAWAL_PCT') $withdrawals += $amt;
		elseif ($om->mov_type === 'INFLOW') $inflows += $amt;
		$movements[] = [
			'id' => (int) $om->rowid,
			'time' => substr((string) $om->datetime_mov, 11, 8),
			'type' => $om->mov_type,
			'amount' => round($amt, 2),
			'pct' => $om->pct_applied !== null ? (float) $om->pct_applied : null,
			'base_type' => $om->base_type,
			'base_amount' => $om->base_amount !== null ? round((float) $om->base_amount, 2) : null,
			'concept' => $om->concept,
		];
	}

	$expectedCash = $opening + $salesCash + $inflows - $expenses - $withdrawals;

	// Saved closures for that date
	$closures = [];
	$rCl = $db->query("SELECT * FROM ".MAIN_DB_PREFIX."maxpos_cash_closure WHERE entity=".$entity." AND date_closure='".$escDate."' ORDER BY rowid DESC");
	while ($rCl && ($ocl = $db->fetch_object($rCl))) {
		$closures[] = [
			'id' => (int) $ocl->rowid,
			'date_closure' => $ocl->date_closure,
			'date_creation' => $ocl->date_creation,
			'sales_total' => round((float) $ocl->sales_total, 2),
			'sales_cash' => round((float) $ocl->sales_cash, 2),
			'withdraw_pct' => (float) $ocl->withdraw_pct,
			'withdraw_amount' => round((float) $ocl->withdraw_amount, 2),
			'expected_cash' => round((float) $ocl->expected_cash, 2),
			'counted_cash' => round((float) $ocl->counted_cash, 2),
			'diff_cash' => round((float) $ocl->diff_cash, 2),
			'notes' => (string) ($ocl->notes ?? ''),
		];
	}

	maxpos_json([
		'ok' => true,
		'date' => $date,
		'summary' => [
			'invoices_count' => $invCount,
			'credit_notes' => $creditNotes,
			'credit_invoices_count' => $creditInvoicesCount,
			'sales_total' => round($salesTotal, 2),
			'sales_same_day' => round($salesSameDay, 2),
			'credit_collected_today' => round($creditCollectedToday, 2),
			'credit_issued_today' => round($creditIssuedToday, 2),
			'total_ht' => round($totalHt, 2),
			'total_tva' => round($totalTva, 2),
			'sales_cash' => round($salesCash, 2),
			'sales_card' => round($salesCard, 2),
			'sales_transfer' => round($salesTransfer, 2),
			'sales_other' => round($salesOther, 2),
			'total_cost_ht' => round($totalCostHt, 2),
			'gross_profit' => round($grossProfit, 2),
			'margin_pct' => $marginPct,
			'opening' => round($opening, 2),
			'inflows' => round($inflows, 2),
			'expenses' => round($expenses, 2),
			'withdrawals' => round($withdrawals, 2),
			'expected_cash' => round($expectedCash, 2),
		],
		'vat_breakdown' => $vatBreakdown,
		'credit_collections' => $creditCollections,
		'movements' => $movements,
		'closures' => $closures,
		'invoices' => $invoices,
	]);
}

/* ==================== 7. CASH MOVEMENTS (OPENING / EXPENSE / % WITHDRAWAL) ==================== */
if ($action === 'add_cash_movement') {
	$date = maxpos_valid_date(GETPOST('date', 'alpha'));
	$movType = GETPOST('mov_type', 'aZ09');
	$amount = round((float) str_replace(',', '.', (string) GETPOST('amount', 'alpha')), 2);
	$concept = maxpos_clean(GETPOST('concept', 'alphanohtml'));
	$pct = GETPOSTISSET('pct_applied') && GETPOST('pct_applied', 'alpha') !== '' ? (float) str_replace(',', '.', (string) GETPOST('pct_applied', 'alpha')) : null;
	$baseType = GETPOST('base_type', 'aZ09');
	$baseAmount = GETPOSTISSET('base_amount') && GETPOST('base_amount', 'alpha') !== '' ? (float) str_replace(',', '.', (string) GETPOST('base_amount', 'alpha')) : null;

	if (!in_array($movType, ['OPENING', 'EXPENSE', 'WITHDRAWAL_PCT', 'INFLOW'], true)) {
		maxpos_json(['ok' => false, 'error' => 'Tipo de movimiento inválido.']);
	}
	if ($amount <= 0) {
		maxpos_json(['ok' => false, 'error' => 'El valor debe ser mayor que 0.']);
	}
	if ($concept === '') {
		$defaults = [
			'OPENING' => 'Base inicial de caja',
			'EXPENSE' => 'Gasto de caja',
			'WITHDRAWAL_PCT' => 'Retiro porcentaje del día',
			'INFLOW' => 'Ingreso adicional a caja',
		];
		$concept = $defaults[$movType];
	}

	$sql = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_cash_movement (entity, date_mov, datetime_mov, terminal, mov_type, amount, pct_applied, base_type, base_amount, concept, fk_user) VALUES ("
		. $entity . ", "
		. "'" . $db->escape($date) . "', "
		. "'" . $db->escape($date . ' ' . date('H:i:s')) . "', "
		. "1, "
		. "'" . $db->escape($movType) . "', "
		. (float) $amount . ", "
		. ($pct !== null ? (float) $pct : "NULL") . ", "
		. ($baseType !== '' ? "'" . $db->escape($baseType) . "'" : "NULL") . ", "
		. ($baseAmount !== null ? (float) $baseAmount : "NULL") . ", "
		. "'" . $db->escape($concept) . "', "
		. (int) $user->id . ")";

	if (!$db->query($sql)) {
		maxpos_json(['ok' => false, 'error' => 'Error guardando movimiento: '.$db->lasterror()]);
	}
	maxpos_json(['ok' => true, 'id' => (int) $db->last_insert_id(MAIN_DB_PREFIX.'maxpos_cash_movement')]);
}

if ($action === 'delete_cash_movement') {
	$mid = GETPOSTINT('id');
	if ($mid <= 0) maxpos_json(['ok' => false, 'error' => 'ID inválido']);
	$db->query("DELETE FROM ".MAIN_DB_PREFIX."maxpos_cash_movement WHERE rowid=".$mid." AND entity=".$entity);
	maxpos_json(['ok' => true]);
}

/* ==================== 8. SAVE OFFICIAL CASH CLOSURE (Z) ==================== */
if ($action === 'save_closure') {
	$date = maxpos_valid_date(GETPOST('date', 'alpha'));
	$escDate = $db->escape($date);
	$countedCash = round((float) str_replace(',', '.', (string) GETPOST('counted_cash', 'alpha')), 2);
	$withdrawPct = (float) str_replace(',', '.', (string) GETPOST('withdraw_pct', 'alpha'));
	$withdrawBase = GETPOST('withdraw_base', 'aZ09') ?: 'SALES';
	$withdrawAmount = round((float) str_replace(',', '.', (string) GETPOST('withdraw_amount', 'alpha')), 2);
	$notes = maxpos_clean(GETPOST('notes', 'alphanohtml'));

	// Recompute authoritative cash-basis numbers from real payments collected on $date
	$salesCash = 0.0; $salesCard = 0.0; $salesTransfer = 0.0; $salesOther = 0.0;
	$totalHt = 0.0; $totalTva = 0.0; $totalCostHt = 0.0;
	$paidFacIds = [];
	$rPay = $db->query("SELECT pf.fk_facture, pf.amount AS amt, cp.code, f.total_ht, f.total_tva, f.total_ttc,
		(SELECT COALESCE(SUM(fd.qty * COALESCE(NULLIF(fd.buy_price_ht,0), pr.cost_price, pr.pmp, 0)), 0)
			FROM ".MAIN_DB_PREFIX."facturedet fd LEFT JOIN ".MAIN_DB_PREFIX."product pr ON pr.rowid=fd.fk_product
			WHERE fd.fk_facture=f.rowid) AS inv_cost_ht
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=pf.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND DATE(p.datep)='".$escDate."'");
	while ($rPay && ($op = $db->fetch_object($rPay))) {
		$amt = (float) $op->amt;
		if ($op->code === 'LIQ') $salesCash += $amt;
		elseif ($op->code === 'CB') $salesCard += $amt;
		elseif ($op->code === 'VIR') $salesTransfer += $amt;
		else $salesOther += $amt;

		$facTtc = (float) $op->total_ttc;
		$ratio = (abs($facTtc) > 0.01) ? ($amt / $facTtc) : 0.0;
		$totalHt += ((float) $op->total_ht) * $ratio;
		$totalTva += ((float) $op->total_tva) * $ratio;
		$totalCostHt += ((float) $op->inv_cost_ht) * $ratio;
		$paidFacIds[(int) $op->fk_facture] = true;
	}
	$invCnt = count($paidFacIds);
	$salesTotal = $salesCash + $salesCard + $salesTransfer + $salesOther;
	$totalCost = $totalCostHt;
	$grossProfit = $totalHt - $totalCost;

	$opening = 0.0; $inflows = 0.0; $expenses = 0.0; $withdrawalsMov = 0.0;
	$rMov = $db->query("SELECT mov_type, COALESCE(SUM(amount),0) AS amt FROM ".MAIN_DB_PREFIX."maxpos_cash_movement WHERE entity=".$entity." AND date_mov='".$escDate."' GROUP BY mov_type");
	while ($rMov && ($om = $db->fetch_object($rMov))) {
		if ($om->mov_type === 'OPENING') $opening = (float) $om->amt;
		elseif ($om->mov_type === 'INFLOW') $inflows = (float) $om->amt;
		elseif ($om->mov_type === 'EXPENSE') $expenses = (float) $om->amt;
		elseif ($om->mov_type === 'WITHDRAWAL_PCT') $withdrawalsMov = (float) $om->amt;
	}

	$effectiveWithdraw = ($withdrawalsMov > 0) ? $withdrawalsMov : $withdrawAmount;
	$expectedCash = $opening + $salesCash + $inflows - $expenses - $withdrawalsMov;
	$diffCash = round($countedCash - $expectedCash, 2);

	$sql = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_cash_closure
		(entity, date_closure, terminal, opening_amount, sales_cash, sales_card, sales_transfer, sales_other, sales_total, total_ht, total_tva, total_cost, gross_profit, inflows_total, expenses_total, withdraw_pct, withdraw_base, withdraw_amount, expected_cash, counted_cash, diff_cash, invoices_count, notes, fk_user, date_creation)
		VALUES ("
		.$entity.", '".$escDate."', 1, ".(float)$opening.", ".(float)$salesCash.", ".(float)$salesCard.", ".(float)$salesTransfer.", ".(float)$salesOther.", ".(float)$salesTotal.", ".(float)$totalHt.", ".(float)$totalTva.", ".(float)$totalCost.", ".(float)$grossProfit.", ".(float)$inflows.", ".(float)$expenses.", ".(float)$withdrawPct.", '".$db->escape($withdrawBase)."', ".(float)$effectiveWithdraw.", ".(float)$expectedCash.", ".(float)$countedCash.", ".(float)$diffCash.", ".(int)$invCnt.", '".$db->escape($notes)."', ".(int)$user->id.", NOW())";

	if (!$db->query($sql)) {
		maxpos_json(['ok' => false, 'error' => 'Error guardando cierre: '.$db->lasterror()]);
	}
	$cid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'maxpos_cash_closure');

	// Sincronizar automáticamente este día cerrado al Cuaderno Contable (Efectivo Negocio + Porcentaje 15%)
	$ledgerSynced = false;
	try {
		$ymCl = substr($date, 0, 7);
		$defPct = 15.0;
		$roundStep = 100;
		$rLcfg = $db->query("SELECT default_pct, round_step FROM ".MAIN_DB_PREFIX."maxpos_ledger_month WHERE entity=".$entity." AND ym='".$db->escape($ymCl)."' LIMIT 1");
		if ($rLcfg && ($olc = $db->fetch_object($rLcfg))) {
			$defPct = (float) $olc->default_pct;
			$roundStep = max(1, (int) $olc->round_step);
		}
		// Compras pagadas del día (contado / abonos a proveedores)
		$purToday = 0.0;
		$purNotes = [];
		$rP = $db->query("SELECT pp.amount, p.supplier_name, pp.concept FROM ".MAIN_DB_PREFIX."maxpos_purchase_payment pp LEFT JOIN ".MAIN_DB_PREFIX."maxpos_purchase p ON p.rowid=pp.fk_purchase WHERE pp.entity=".$entity." AND pp.date_pay='".$escDate."'");
		while ($rP && ($op2 = $db->fetch_object($rP))) {
			$purToday += (float) $op2->amount;
			$lbl = trim((string) ($op2->supplier_name ?: $op2->concept));
			if ($lbl !== '' && count($purNotes) < 4) $purNotes[] = $lbl;
		}
		// Gastos de caja del día excluyendo pagos de compras ya contados arriba
		$expToday = 0.0;
		$expNotes = [];
		$rEx = $db->query("SELECT amount, concept FROM ".MAIN_DB_PREFIX."maxpos_cash_movement WHERE entity=".$entity." AND date_mov='".$escDate."' AND mov_type='EXPENSE'");
		while ($rEx && ($oe2 = $db->fetch_object($rEx))) {
			$cLow = mb_strtolower((string) $oe2->concept, 'UTF-8');
			if (strpos($cLow, 'compra ') === 0 || strpos($cLow, 'abono compra') === 0) continue;
			$expToday += (float) $oe2->amount;
			$lbl = trim((string) $oe2->concept);
			if ($lbl !== '' && count($expNotes) < 4) $expNotes[] = $lbl;
		}
		$pctVal = ($roundStep <= 1) ? round($salesTotal * ($defPct / 100.0), 2) : (round(($salesTotal * ($defPct / 100.0)) / $roundStep) * $roundStep);
		$nequiAll = round($salesTransfer + $salesOther, 2);
		$purNoteStr = implode(', ', array_unique($purNotes));
		$expNoteStr = implode(', ', array_unique($expNotes));

		$sqlLg = "INSERT INTO ".MAIN_DB_PREFIX."maxpos_ledger_day
			(entity, date_entry, base_caja, sales_cash, sales_bold, sales_nequi, sales_other, sales_total, purchases_total, purchases_note, capital_adjust, pct_rate, pct_manual, pct_amount, pct_expense, pct_expense_concept, notes, fk_user)
			VALUES (".$entity.", '".$escDate."', ".round($opening, 2).", ".round($salesCash, 2).", ".round($salesCard, 2).", ".$nequiAll.", 0, ".round($salesTotal, 2).", ".round($purToday, 2).", '".$db->escape($purNoteStr)."', 0, ".$defPct.", 0, ".round($pctVal, 2).", ".round($expToday, 2).", '".$db->escape($expNoteStr)."', 'Sincronizado desde Cierre de Caja', ".(int) $user->id.")
			ON DUPLICATE KEY UPDATE
				base_caja=IF(VALUES(base_caja)>0, VALUES(base_caja), base_caja),
				sales_cash=VALUES(sales_cash),
				sales_bold=VALUES(sales_bold),
				sales_nequi=VALUES(sales_nequi),
				sales_other=0,
				sales_total=VALUES(sales_total),
				purchases_total=GREATEST(purchases_total, VALUES(purchases_total)),
				purchases_note=IF(purchases_note='', VALUES(purchases_note), purchases_note),
				pct_amount=IF(pct_manual=1, pct_amount, VALUES(pct_amount)),
				pct_expense=GREATEST(pct_expense, VALUES(pct_expense)),
				pct_expense_concept=IF(pct_expense_concept='', VALUES(pct_expense_concept), pct_expense_concept)";
		$ledgerSynced = (bool) $db->query($sqlLg);
	} catch (Throwable $e) {}

	// Automatic daily SQL backup on Cash Closure (refreshes today's snapshot and keeps last 14)
	$autoBackupFile = function_exists('maxpos_ensure_daily_backup') ? maxpos_ensure_daily_backup(true) : '';

	maxpos_json(['ok' => true, 'closure_id' => $cid, 'auto_backup' => $autoBackupFile, 'ledger_synced' => $ledgerSynced]);
}

/* ==================== 9. MONTHLY / DATE RANGE REPORT ==================== */
if ($action === 'monthly_report') {
	$from = maxpos_valid_date(GETPOST('from', 'alpha') ?: date('Y-m-01'));
	$to   = maxpos_valid_date(GETPOST('to', 'alpha') ?: date('Y-m-t'));
	if ($from > $to) {
		$tmp = $from; $from = $to; $to = $tmp;
	}
	$escFrom = $db->escape($from);
	$escTo   = $db->escape($to);

	// Totals & day-by-day map (100% cash-basis by actual payment date DATE(p.datep))
	$days = [];
	$dayFacSeen = [];
	$rPayD = $db->query("SELECT DATE(p.datep) AS d, pf.fk_facture, pf.amount AS amt, cp.code, f.total_ht, f.total_tva, f.total_ttc,
		(SELECT COALESCE(SUM(fd.qty * COALESCE(NULLIF(fd.buy_price_ht,0), pr.cost_price, pr.pmp, 0)), 0)
			FROM ".MAIN_DB_PREFIX."facturedet fd LEFT JOIN ".MAIN_DB_PREFIX."product pr ON pr.rowid=fd.fk_product
			WHERE fd.fk_facture=f.rowid) AS inv_cost_ht
		FROM ".MAIN_DB_PREFIX."paiement_facture pf
		JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=pf.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND DATE(p.datep) BETWEEN '".$escFrom."' AND '".$escTo."'
		ORDER BY DATE(p.datep) DESC");
	while ($rPayD && ($op = $db->fetch_object($rPayD))) {
		$d = (string) $op->d;
		if (!isset($days[$d])) {
			$days[$d] = [
				'date' => $d, 'invoices' => 0, 'ht' => 0.0, 'tva' => 0.0, 'total' => 0.0,
				'cash' => 0.0, 'card' => 0.0, 'transfer' => 0.0, 'cost' => 0.0, 'profit' => 0.0,
				'expenses' => 0.0, 'withdrawals' => 0.0, 'closed' => false,
			];
			$dayFacSeen[$d] = [];
		}
		$amt = (float) $op->amt;
		$days[$d]['total'] += $amt;
		if ($op->code === 'LIQ') $days[$d]['cash'] += $amt;
		elseif ($op->code === 'CB') $days[$d]['card'] += $amt;
		elseif ($op->code === 'VIR') $days[$d]['transfer'] += $amt;

		$facTtc = (float) $op->total_ttc;
		$ratio = (abs($facTtc) > 0.01) ? ($amt / $facTtc) : 0.0;
		$days[$d]['ht'] += ((float) $op->total_ht) * $ratio;
		$days[$d]['tva'] += ((float) $op->total_tva) * $ratio;
		$days[$d]['cost'] += ((float) $op->inv_cost_ht) * $ratio;
		$fid = (int) $op->fk_facture;
		if (!isset($dayFacSeen[$d][$fid])) {
			$dayFacSeen[$d][$fid] = true;
			$days[$d]['invoices']++;
		}
	}
	foreach ($days as $dk => &$dv) {
		$dv['ht'] = round($dv['ht'], 2);
		$dv['tva'] = round($dv['tva'], 2);
		$dv['total'] = round($dv['total'], 2);
		$dv['cash'] = round($dv['cash'], 2);
		$dv['card'] = round($dv['card'], 2);
		$dv['transfer'] = round($dv['transfer'], 2);
		$dv['cost'] = round($dv['cost'], 2);
		$dv['profit'] = round($dv['ht'] - $dv['cost'], 2);
	}
	unset($dv);

	// Cash movements by day
	$rMovD = $db->query("SELECT date_mov AS d, mov_type, COALESCE(SUM(amount),0) AS amt
		FROM ".MAIN_DB_PREFIX."maxpos_cash_movement
		WHERE entity=".$entity." AND date_mov BETWEEN '".$escFrom."' AND '".$escTo."'
		GROUP BY date_mov, mov_type");
	while ($rMovD && ($om = $db->fetch_object($rMovD))) {
		if (!isset($days[$om->d])) {
			$days[$om->d] = ['date'=>$om->d,'invoices'=>0,'ht'=>0,'tva'=>0,'total'=>0,'cash'=>0,'card'=>0,'transfer'=>0,'cost'=>0,'profit'=>0,'expenses'=>0,'withdrawals'=>0,'closed'=>false];
		}
		if ($om->mov_type === 'EXPENSE') $days[$om->d]['expenses'] += round((float) $om->amt, 2);
		elseif ($om->mov_type === 'WITHDRAWAL_PCT') $days[$om->d]['withdrawals'] += round((float) $om->amt, 2);
	}

	// Closures presence
	$rClD = $db->query("SELECT DISTINCT date_closure AS d FROM ".MAIN_DB_PREFIX."maxpos_cash_closure WHERE entity=".$entity." AND date_closure BETWEEN '".$escFrom."' AND '".$escTo."'");
	while ($rClD && ($ocl = $db->fetch_object($rClD))) {
		if (isset($days[$ocl->d])) $days[$ocl->d]['closed'] = true;
	}

	krsort($days);

	$totals = ['invoices'=>0,'ht'=>0,'tva'=>0,'total'=>0,'cash'=>0,'card'=>0,'transfer'=>0,'cost'=>0,'profit'=>0,'expenses'=>0,'withdrawals'=>0,'margin_pct'=>0];
	foreach ($days as $drow) {
		$totals['invoices'] += $drow['invoices'];
		$totals['ht'] += $drow['ht'];
		$totals['tva'] += $drow['tva'];
		$totals['total'] += $drow['total'];
		$totals['cash'] += $drow['cash'];
		$totals['card'] += $drow['card'];
		$totals['transfer'] += $drow['transfer'];
		$totals['cost'] += $drow['cost'];
		$totals['profit'] += $drow['profit'];
		$totals['expenses'] += $drow['expenses'];
		$totals['withdrawals'] += $drow['withdrawals'];
	}
	$totals['margin_pct'] = ($totals['ht'] > 0) ? round(($totals['profit'] / $totals['ht']) * 100, 2) : 0.0;

	// Top 20 products
	$topProducts = [];
	$rTop = $db->query("SELECT p.ref, COALESCE(p.label, fd.description) AS label,
		ROUND(SUM(fd.qty), 3) AS qty_sold,
		ROUND(SUM(fd.total_ttc), 2) AS sales_ttc,
		ROUND(SUM(fd.total_ht) - SUM(fd.qty * COALESCE(NULLIF(fd.buy_price_ht,0), p.cost_price, p.pmp, 0)), 2) AS profit_ht
		FROM ".MAIN_DB_PREFIX."facturedet fd
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=fd.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."product p ON p.rowid=fd.fk_product
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND f.datef BETWEEN '".$escFrom."' AND '".$escTo."'
		GROUP BY fd.fk_product, p.ref, label
		ORDER BY sales_ttc DESC LIMIT 20");
	while ($rTop && ($ot = $db->fetch_object($rTop))) {
		$topProducts[] = [
			'ref' => $ot->ref ?: '-',
			'label' => $ot->label,
			'qty' => (float) $ot->qty_sold,
			'sales_ttc' => (float) $ot->sales_ttc,
			'profit_ht' => (float) $ot->profit_ht,
		];
	}

	// Sales by Group
	$byGroup = [];
	$rGrp = $db->query("SELECT COALESCE(gp.label, c.label, 'Sin Grupo') AS grp_name,
		ROUND(SUM(fd.total_ttc), 2) AS sales_ttc,
		ROUND(SUM(fd.total_ht) - SUM(fd.qty * COALESCE(NULLIF(fd.buy_price_ht,0), p.cost_price, p.pmp, 0)), 2) AS profit_ht
		FROM ".MAIN_DB_PREFIX."facturedet fd
		JOIN ".MAIN_DB_PREFIX."facture f ON f.rowid=fd.fk_facture
		LEFT JOIN ".MAIN_DB_PREFIX."product p ON p.rowid=fd.fk_product
		LEFT JOIN ".MAIN_DB_PREFIX."categorie_product cp ON cp.fk_product=p.rowid
		LEFT JOIN ".MAIN_DB_PREFIX."categorie c ON c.rowid=cp.fk_categorie
		LEFT JOIN ".MAIN_DB_PREFIX."categorie gp ON gp.rowid=c.fk_parent
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND f.datef BETWEEN '".$escFrom."' AND '".$escTo."'
		GROUP BY grp_name ORDER BY sales_ttc DESC");
	while ($rGrp && ($og = $db->fetch_object($rGrp))) {
		$byGroup[] = [
			'group' => $og->grp_name,
			'sales_ttc' => (float) $og->sales_ttc,
			'profit_ht' => (float) $og->profit_ht,
		];
	}

	// Invoices in period
	$invList = [];
	$rInvL = $db->query("SELECT f.rowid, f.ref, f.type, f.datef, f.tms, f.date_valid, f.total_ht, f.total_tva, f.total_ttc, f.paye, s.nom AS customer_name,
		(SELECT cp.code FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement WHERE pf.fk_facture=f.rowid ORDER BY p.rowid DESC LIMIT 1) AS pay_code,
		EXISTS(SELECT 1 FROM ".MAIN_DB_PREFIX."facture cn WHERE cn.fk_facture_source=f.rowid AND cn.type=2 AND cn.fk_statut>=1) AS is_annulled
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.fk_statut IN (1,2) AND f.datef BETWEEN '".$escFrom."' AND '".$escTo."'
		ORDER BY f.datef DESC, f.rowid DESC LIMIT 300");
	while ($rInvL && ($oi = $db->fetch_object($rInvL))) {
		$tsVal = !empty($oi->date_valid) && strlen((string)$oi->date_valid) >= 19 ? (string)$oi->date_valid : (string)$oi->tms;
		$invList[] = [
			'id' => (int) $oi->rowid,
			'ref' => $oi->ref,
			'type' => (int) $oi->type,
			'is_annulled' => ((int) $oi->is_annulled === 1),
			'date' => $oi->datef,
			'time' => substr($tsVal, 11, 8),
			'customer' => $oi->customer_name ?: 'Consumidor Final',
			'total_ht' => round((float) $oi->total_ht, 2),
			'total_tva' => round((float) $oi->total_tva, 2),
			'total_ttc' => round((float) $oi->total_ttc, 2),
			'pay_code' => $oi->pay_code ?: (((int) $oi->paye === 0 && (int) $oi->type === 0) ? 'CREDITO' : 'OTRO'),
		];
	}

	maxpos_json([
		'ok' => true,
		'from' => $from,
		'to' => $to,
		'totals' => $totals,
		'days' => array_values($days),
		'top_products' => $topProducts,
		'by_group' => $byGroup,
		'invoices' => $invList,
	]);
}

/* ==================== 9b. LIST INVOICES (FILTRO POR DÍA, MES, AÑO, PAGO Y BÚSQUEDA) ==================== */
if ($action === 'list_invoices') {
	$day   = trim((string) GETPOST('day', 'alphanohtml'));
	$month = GETPOSTINT('month'); // 0 = todos, 1..12
	$year  = GETPOSTINT('year');  // 0 = todos, ej. 2026
	$pay   = GETPOST('pay', 'aZ09'); // '', LIQ, CB, VIR, CREDITO, ANULADA
	$q     = maxpos_clean(GETPOST('q', 'alphanohtml'));
	$page  = max(1, GETPOSTINT('page'));
	$limit = 100;
	$offset = ($page - 1) * $limit;

	// Años disponibles en base de datos + año actual
	$years = [(int) date('Y')];
	$rY = $db->query("SELECT DISTINCT YEAR(datef) AS y FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND fk_statut IN (1,2) AND datef IS NOT NULL ORDER BY y DESC");
	while ($rY && ($oy = $db->fetch_object($rY))) {
		$yi = (int) $oy->y;
		if ($yi >= 2000 && !in_array($yi, $years, true)) $years[] = $yi;
	}
	rsort($years);

	$where = ["f.entity=".$entity, "f.fk_statut IN (1,2)"];
	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
		$where[] = "f.datef='".$db->escape($day)."'";
	} else {
		if ($year >= 2000 && $year <= 2100) {
			$where[] = "YEAR(f.datef)=".$year;
		}
		if ($month >= 1 && $month <= 12) {
			$where[] = "MONTH(f.datef)=".$month;
		}
	}
	if ($q !== '') {
		$escQ = $db->escape($q);
		$where[] = "(f.ref LIKE '%".$escQ."%' OR COALESCE(s.nom,'') LIKE '%".$escQ."%' OR COALESCE(s.siren,'') LIKE '%".$escQ."%' OR COALESCE(f.note_public,'') LIKE '%".$escQ."%' OR f.datef LIKE '%".$escQ."%')";
	}

	$payCodeExpr = "COALESCE((SELECT cp.code FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."paiement p ON p.rowid=pf.fk_paiement LEFT JOIN ".MAIN_DB_PREFIX."c_paiement cp ON cp.id=p.fk_paiement WHERE pf.fk_facture=f.rowid ORDER BY p.rowid DESC LIMIT 1), IF(f.paye=0 AND f.type=0, 'CREDITO', 'OTRO'))";
	$annulExpr = "EXISTS(SELECT 1 FROM ".MAIN_DB_PREFIX."facture cn WHERE cn.fk_facture_source=f.rowid AND cn.type=2 AND cn.fk_statut>=1)";

	if ($pay === 'LIQ' || $pay === 'CB' || $pay === 'VIR' || $pay === 'CREDITO') {
		$where[] = "(".$payCodeExpr.")='".$db->escape($pay)."'";
	} elseif ($pay === 'ANULADA') {
		$where[] = "(f.type=2 OR ".$annulExpr.")";
	}

	$whereSql = implode(' AND ', $where);

	// Resumen total de TODAS las facturas que cumplen el filtro
	$summary = ['count' => 0, 'total_ht' => 0.0, 'total_tva' => 0.0, 'total_ttc' => 0.0, 'cash' => 0.0, 'card' => 0.0, 'transfer' => 0.0, 'credit' => 0.0];
	$sqlSum = "SELECT COUNT(*) AS cnt,
		COALESCE(SUM(f.total_ht),0) AS sht,
		COALESCE(SUM(f.total_tva),0) AS stva,
		COALESCE(SUM(f.total_ttc),0) AS sttc,
		COALESCE(SUM(CASE WHEN (".$payCodeExpr.")='LIQ' THEN f.total_ttc ELSE 0 END),0) AS scash,
		COALESCE(SUM(CASE WHEN (".$payCodeExpr.")='CB' THEN f.total_ttc ELSE 0 END),0) AS scard,
		COALESCE(SUM(CASE WHEN (".$payCodeExpr.")='VIR' THEN f.total_ttc ELSE 0 END),0) AS strans,
		COALESCE(SUM(CASE WHEN (".$payCodeExpr.")='CREDITO' THEN f.total_ttc ELSE 0 END),0) AS scred
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE ".$whereSql;
	$rSum = $db->query($sqlSum);
	if ($rSum && ($os = $db->fetch_object($rSum))) {
		$summary = [
			'count' => (int) $os->cnt,
			'total_ht' => round((float) $os->sht, 2),
			'total_tva' => round((float) $os->stva, 2),
			'total_ttc' => round((float) $os->sttc, 2),
			'cash' => round((float) $os->scash, 2),
			'card' => round((float) $os->scard, 2),
			'transfer' => round((float) $os->strans, 2),
			'credit' => round((float) $os->scred, 2),
		];
	}

	$invList = [];
	$sqlList = "SELECT f.rowid, f.ref, f.type, f.datef, f.tms, f.date_valid, f.total_ht, f.total_tva, f.total_ttc, f.paye, f.note_public,
		s.nom AS customer_name,
		".$payCodeExpr." AS pay_code,
		".$annulExpr." AS is_annulled
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE ".$whereSql."
		ORDER BY f.datef DESC, f.rowid DESC
		LIMIT ".$limit." OFFSET ".$offset;
	$rInvL = $db->query($sqlList);
	while ($rInvL && ($oi = $db->fetch_object($rInvL))) {
		$tsVal = !empty($oi->date_valid) && strlen((string) $oi->date_valid) >= 19 ? (string) $oi->date_valid : (string) $oi->tms;
		$custBase = $oi->customer_name ?: 'Consumidor Final';
		$invAlias = trim((string) ($oi->note_public ?? ''));
		$custDisplay = ($invAlias !== '') ? (($custBase === 'Consumidor Final') ? $invAlias : ($custBase.' · '.$invAlias)) : $custBase;
		$invList[] = [
			'id' => (int) $oi->rowid,
			'ref' => $oi->ref,
			'type' => (int) $oi->type,
			'is_annulled' => ((int) $oi->is_annulled === 1),
			'date' => $oi->datef,
			'time' => substr($tsVal, 11, 8),
			'customer' => $custDisplay,
			'invoice_name' => $invAlias,
			'total_ht' => round((float) $oi->total_ht, 2),
			'total_tva' => round((float) $oi->total_tva, 2),
			'total_ttc' => round((float) $oi->total_ttc, 2),
			'pay_code' => $oi->pay_code ?: 'OTRO',
		];
	}

	maxpos_json([
		'ok' => true,
		'years' => $years,
		'total' => $summary['count'],
		'page' => $page,
		'pages' => max(1, (int) ceil($summary['count'] / $limit)),
		'summary' => $summary,
		'invoices' => $invList,
	]);
}

/* ==================== 9. POS EXACT BARCODE SCAN (WITH N* MULTIPLIER) ==================== */
if ($action === 'pos_scan') {
	$raw = trim((string) GETPOST('code', 'alphanohtml'));
	$level = max(1, min(2, GETPOSTINT('level') ?: 1));
	if ($raw === '') {
		maxpos_json(['ok' => false, 'error' => 'Código vacío']);
	}

	$qty = 1.0;
	$code = $raw;
	if (preg_match('/^(\d+(?:[.,]\d+)?)\s*[*xX]\s*(.+)$/', $raw, $m)) {
		$qty = (float) str_replace(',', '.', $m[1]);
		if ($qty <= 0) $qty = 1.0;
		$code = trim($m[2]);
	}

	$esc = $db->escape($code);
	$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.price_ttc AS detal_ttc, p.fk_unit,
		(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayorista_ttc
		FROM ".MAIN_DB_PREFIX."product p
		WHERE p.entity=".$entity." AND p.tosell=1 AND (p.barcode='".$esc."' OR p.ref='".$esc."')
		ORDER BY CASE WHEN p.barcode='".$esc."' THEN 0 ELSE 1 END
		LIMIT 1";
	$res = $db->query($sql);
	$o = $res ? $db->fetch_object($res) : null;

	// Optional support for 13-digit scale weight barcode (prefix 20/21/22 + 5-digit PLU + 5-digit grams + check digit) if exact match wasn't found
	if (!$o && preg_match('/^(2[0-9])(\d{5})(\d{5})\d$/', $code, $sm)) {
		$pluInt = (string) ((int) $sm[2]);
		$pluRaw = $sm[2];
		$grams = (int) $sm[3];
		$escPlu = $db->escape($pluInt);
		$escPluRaw = $db->escape($pluRaw);
		$res2 = $db->query("SELECT p.rowid, p.ref, p.barcode, p.label, p.price_ttc AS detal_ttc, p.fk_unit,
			(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayorista_ttc
			FROM ".MAIN_DB_PREFIX."product p
			WHERE p.entity=".$entity." AND p.tosell=1 AND (p.ref='".$escPlu."' OR p.ref='".$escPluRaw."' OR p.barcode='".$escPlu."' OR p.barcode='".$escPluRaw."')
			LIMIT 1");
		if ($res2 && ($o2 = $db->fetch_object($res2)) && $grams > 0) {
			$o = $o2;
			$qty = round($grams / 1000.0, 3);
		}
	}

	if (!$o) {
		maxpos_json(['ok' => false, 'not_found' => true, 'code' => $code, 'error' => "Producto no encontrado: {$code}"]);
	}

	$detal = round((float) $o->detal_ttc, 2);
	$mayor = ($o->mayorista_ttc !== null && (float) $o->mayorista_ttc > 0) ? round((float) $o->mayorista_ttc, 2) : $detal;
	maxpos_json([
		'ok' => true,
		'product' => [
			'rowid' => (int) $o->rowid,
			'ref' => $o->ref,
			'barcode' => (string) ($o->barcode ?? ''),
			'label' => $o->label,
			'detal_ttc' => $detal,
			'mayorista_ttc' => $mayor,
			'active_price' => ($level === 2 ? $mayor : $detal),
			'is_kg' => ((int) $o->fk_unit === 2),
			'qty' => $qty,
		],
	]);
}

/* ==================== 10. POS F12 SEARCH SHOWING BOTH LISTA 1 & LISTA 2 ==================== */
if ($action === 'pos_search_both') {
	$q = maxpos_clean(GETPOST('q', 'alphanohtml'));
	$where = ["p.entity=".$entity, "p.tosell=1"];
	if ($q !== '' && $q !== '%') {
		$esc = $db->escape($q);
		$where[] = "(p.ref LIKE '%".$esc."%' OR p.barcode LIKE '%".$esc."%' OR p.label LIKE '%".$esc."%')";
	}
	$escExact = $db->escape($q);
	$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.price_ttc AS detal_ttc, p.fk_unit,
		COALESCE(ps.reel, 0) AS stock,
		(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayorista_ttc
		FROM ".MAIN_DB_PREFIX."product p
		LEFT JOIN ".MAIN_DB_PREFIX."product_stock ps ON ps.fk_product=p.rowid AND ps.fk_entrepot=".$warehouseId."
		WHERE ".implode(' AND ', $where)."
		ORDER BY CASE WHEN p.barcode='".$escExact."' OR p.ref='".$escExact."' THEN 0 ELSE 1 END, p.label ASC
		LIMIT 35";
	$res = $db->query($sql);
	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$detal = round((float) $o->detal_ttc, 2);
		$mayor = ($o->mayorista_ttc !== null && (float) $o->mayorista_ttc > 0) ? round((float) $o->mayorista_ttc, 2) : $detal;
		$items[] = [
			'rowid' => (int) $o->rowid,
			'ref' => $o->ref,
			'barcode' => (string) ($o->barcode ?? ''),
			'label' => $o->label,
			'detal_ttc' => $detal,
			'mayorista_ttc' => $mayor,
			'is_kg' => ((int) $o->fk_unit === 2),
			'stock' => round((float) $o->stock, 3),
		];
	}
	maxpos_json(['ok' => true, 'items' => $items]);
}

/* ==================== 11. SWITCH PRICE LIST (LISTA 1 DETAL <-> LISTA 2 MAYORISTA) ==================== */
if ($action === 'switch_price_list') {
	$level = (GETPOSTINT('level') === 2) ? 2 : 1;
	$place = GETPOST('place', 'aZ09');
	if ($place === '') $place = '0';
	$invoiceid = GETPOSTINT('invoiceid');
	$terminal = !empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1;

	$detalSocId = getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal, 2);
	$mayorSocId = 0;
	$rM = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."societe WHERE entity=".$entity." AND client IN (1,3) AND price_level=2 ORDER BY CASE WHEN nom LIKE '%Mayorista%' THEN 0 ELSE 1 END, rowid ASC LIMIT 1");
	if ($rM && ($om = $db->fetch_object($rM))) {
		$mayorSocId = (int) $om->rowid;
	}
	if ($mayorSocId <= 0) {
		// Create Cliente Mayorista automatically if missing on a fresh PC
		$cm = new Societe($db);
		$cm->name = 'Cliente Mayorista';
		$cm->client = 1;
		$cm->code_client = 'auto';
		$cm->country_id = 70;
		$cm->tva_assuj = 1;
		$nid = $cm->create($user);
		if ($nid > 0) {
			$cm->fetch($nid);
			$cm->setPriceLevel(2, $user);
			$mayorSocId = (int) $nid;
		}
	}

	$targetSocId = ($level === 2 && $mayorSocId > 0) ? $mayorSocId : $detalSocId;
	$targetSocName = ($level === 2) ? 'Cliente Mayorista' : 'Consumidor Final';

	$inv = new Facture($db);
	$found = false;
	if ($invoiceid > 0 && $inv->fetch($invoiceid) > 0 && (int) $inv->statut === 0) {
		$found = true;
	} elseif ($inv->fetch(0, '(PROV-POS'.$terminal.'-'.$place.')') > 0 && (int) $inv->statut === 0) {
		$found = true;
	}

	$updatedLines = 0;
	if ($found) {
		$curSocId = (int) $inv->socid;
		// Swap walk-in customer between Consumidor Final (L1) and Cliente Mayorista (L2); keep custom named customers intact
		if ($curSocId === $detalSocId || $curSocId === $mayorSocId || $curSocId <= 1) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET fk_soc=".$targetSocId." WHERE rowid=".(int) $inv->id);
			$inv->socid = $targetSocId;
		} else {
			$sCur = new Societe($db);
			if ($sCur->fetch($curSocId) > 0) {
				$targetSocId = $curSocId;
				$targetSocName = $sCur->name;
			}
		}

		// Recalculate all existing product lines on this open ticket to the chosen price level (Lista 1 or Lista 2)
		$inv->fetch_lines();
		foreach ($inv->lines as $line) {
			if ((int) $line->fk_product <= 0) continue;
			$pid = (int) $line->fk_product;
			$rPr = $db->query("SELECT p.tva_tx, p.price_ttc AS detal_ttc,
				(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".$entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayor_ttc
				FROM ".MAIN_DB_PREFIX."product p WHERE p.rowid=".$pid." LIMIT 1");
			$op = $rPr ? $db->fetch_object($rPr) : null;
			if (!$op) continue;
			$newTtc = ($level === 2 && $op->mayor_ttc !== null && (float) $op->mayor_ttc > 0) ? (float) $op->mayor_ttc : (float) $op->detal_ttc;
			if ($newTtc <= 0) continue;
			$inv->updateline(
				(int) $line->id,
				$line->desc,
				$newTtc,
				(float) $line->qty,
				(float) $line->remise_percent,
				$line->date_start,
				$line->date_end,
				(float) $line->tva_tx,
				(float) $line->localtax1_tx,
				(float) $line->localtax2_tx,
				'TTC',
				$line->info_bits,
				$line->product_type,
				0,
				0,
				null,
				(float) $line->pa_ht,
				$line->label,
				(int) $line->special_code,
				[],
				100,
				$line->fk_unit
			);
			$updatedLines++;
		}
		$inv->update_price(1);
	} else {
		// Create empty draft ticket on this place with the selected price-list customer so next scanned product uses Lista 1/2
		$inv->socid = $targetSocId;
		$inv->date = dol_now();
		$inv->module_source = 'takepos';
		$inv->pos_source = (string) $terminal;
		$inv->entity = $entity;
		$nid = $inv->create($user);
		if ($nid > 0) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref='(PROV-POS".$terminal."-".$db->escape($place).")' WHERE rowid=".(int) $nid);
		}
	}

	maxpos_json([
		'ok' => true,
		'level' => $level,
		'level_name' => ($level === 2 ? 'Lista 2: MAYORISTA' : 'Lista 1: DETAL'),
		'socid' => $targetSocId,
		'soc_name' => $targetSocName,
		'invoiceid' => (int) $inv->id,
		'updated_lines' => $updatedLines,
	]);
}

/* ==================== 12. LIST PARKED / HOLD TICKETS ==================== */
if ($action === 'list_parked_tickets') {
	$terminal = !empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1;
	$prefix = '(PROV-POS'.$terminal.'-';
	$sql = "SELECT f.rowid, f.ref, f.total_ttc, f.tms, f.note_public, s.nom AS customer_name, COALESCE(s.price_level, 1) AS price_level,
		(SELECT COUNT(*) FROM ".MAIN_DB_PREFIX."facturedet fd WHERE fd.fk_facture=f.rowid) AS lines_count
		FROM ".MAIN_DB_PREFIX."facture f
		LEFT JOIN ".MAIN_DB_PREFIX."societe s ON s.rowid=f.fk_soc
		WHERE f.entity=".$entity." AND f.fk_statut=0 AND f.ref LIKE '".$db->escape($prefix)."%'
		ORDER BY f.rowid ASC";
	$res = $db->query($sql);
	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$invName = trim((string) ($o->note_public ?? ''));
		if ((int) $o->lines_count <= 0 && $invName === '') continue;
		$pl = '';
		if (preg_match('/\(PROV-POS\d+-([^)]+)\)/', $o->ref, $m)) {
			$pl = $m[1];
		}
		$items[] = [
			'id' => (int) $o->rowid,
			'place' => $pl,
			'ref' => $o->ref,
			'customer' => $o->customer_name ?: 'Consumidor Final',
			'invoice_name' => $invName,
			'price_level' => (int) $o->price_level,
			'lines' => (int) $o->lines_count,
			'total_ttc' => round((float) $o->total_ttc, 2),
			'time' => substr((string) $o->tms, 11, 5),
		];
	}
	maxpos_json(['ok' => true, 'items' => $items]);
}

/* ==================== 12b. SET INVOICE NAME / ALIAS IN POS (F6) ==================== */
if ($action === 'pos_set_invoice_name') {
	$terminal = !empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1;
	$pl = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) GETPOST('place', 'alphanohtml'));
	if ($pl === '') $pl = '0';
	$facid = GETPOSTINT('invoiceid');
	$rawName = trim(preg_replace('/\s+/', ' ', strip_tags((string) GETPOST('name', 'alphanohtml'))));
	if (function_exists('mb_substr')) $rawName = mb_substr($rawName, 0, 80, 'UTF-8');
	else $rawName = substr($rawName, 0, 80);

	$targetRef = '(PROV-POS'.$terminal.'-'.$pl.')';
	$inv = new Facture($db);
	$foundId = 0;

	if ($facid > 0 && $inv->fetch($facid) > 0 && (int) $inv->entity === $entity) {
		$foundId = (int) $inv->id;
	} else {
		$rFind = $db->query("SELECT rowid FROM ".MAIN_DB_PREFIX."facture WHERE entity=".$entity." AND ref='".$db->escape($targetRef)."' AND fk_statut=0 ORDER BY rowid DESC LIMIT 1");
		if ($rFind && ($of = $db->fetch_object($rFind))) {
			$foundId = (int) $of->rowid;
		}
	}

	// Si la caja estaba vacía (sin borrador aún) y pusieron un nombre, creamos el borrador vacío para guardarlo ya
	if ($foundId <= 0 && $rawName !== '') {
		$socid = (int) getDolGlobalInt('CASHDESK_ID_THIRDPARTY'.$terminal, getDolGlobalInt('CASHDESK_ID_THIRDPARTY1', 1));
		if ($socid <= 0) $socid = 1;
		$invNew = new Facture($db);
		$invNew->socid = $socid;
		$invNew->type = Facture::TYPE_STANDARD;
		$invNew->date = dol_now();
		$invNew->module_source = 'takepos';
		$invNew->pos_source = (string) $terminal;
		$invNew->note_public = $rawName;
		$newId = $invNew->create($user);
		if ($newId > 0) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET ref='".$db->escape($targetRef)."', module_source='takepos', pos_source='".$db->escape((string) $terminal)."', note_public='".$db->escape($rawName)."' WHERE rowid=".(int) $newId);
			$foundId = (int) $newId;
		}
	} elseif ($foundId > 0) {
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET note_public='".$db->escape($rawName)."' WHERE rowid=".(int) $foundId);
	}

	maxpos_json([
		'ok' => true,
		'id' => $foundId,
		'place' => $pl,
		'name' => $rawName,
		'message' => $rawName !== '' ? ('Nombre guardado: '.$rawName) : 'Nombre eliminado de la factura',
	]);
}

/* ==================== 13. MIXED PAYMENT CHECKOUT (EFECTIVO + TARJETA/NEQUI) ==================== */
if ($action === 'mixed_checkout') {
	$facid = GETPOSTINT('invoiceid');
	$cashAmt = round(maxpos_parse_cop(GETPOST('cash_amount', 'alphanohtml')), 2);
	$otherAmt = round(maxpos_parse_cop(GETPOST('other_amount', 'alphanohtml')), 2);
	$otherCode = GETPOST('other_code', 'aZ09') === 'CB' ? 'CB' : 'VIR';
	$chosenDate = maxpos_valid_date(GETPOST('date', 'alpha'));
	$terminal = !empty($_SESSION['takeposterminal']) ? (int) $_SESSION['takeposterminal'] : 1;

	$inv = new Facture($db);
	if ($facid <= 0 || $inv->fetch($facid) <= 0) {
		maxpos_json(['ok' => false, 'error' => 'Factura no encontrada.']);
	}
	$total = round((float) $inv->total_ttc, 2);
	if ($cashAmt <= 0 || $otherAmt <= 0) {
		maxpos_json(['ok' => false, 'error' => 'En pago mixto ambos montos (Efectivo y Tarjeta/Nequi) deben ser mayores a 0.']);
	}
	$sumPay = round($cashAmt + $otherAmt, 2);
	if ($sumPay + 0.5 < $total) {
		maxpos_json(['ok' => false, 'error' => 'La suma del pago mixto es menor al total de la factura.']);
	}
	$excess = max(0.0, round($sumPay - $total, 2));
	$cashApplied = max(0.0, round($cashAmt - $excess, 2));
	$otherApplied = round($total - $cashApplied, 2);

	$db->begin();
	if ((int) $inv->statut === 0) {
		$vRes = $inv->validate($user, '', $warehouseId);
		if ($vRes < 0) {
			$db->rollback();
			maxpos_json(['ok' => false, 'error' => 'Error validando factura: '.$inv->error.' '.implode('; ', $inv->errors)]);
		}
		$db->query("UPDATE ".MAIN_DB_PREFIX."facturedet fd JOIN ".MAIN_DB_PREFIX."product p ON p.rowid=fd.fk_product SET fd.buy_price_ht = COALESCE(NULLIF(p.cost_price,0), NULLIF(p.pmp,0), 0) WHERE fd.fk_facture=".(int) $facid." AND COALESCE(fd.buy_price_ht,0)=0");
		$inv->fetch($facid);
	}

	$rPmCash = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='LIQ' AND active=1 LIMIT 1");
	$pmCashId = ($rPmCash && ($oc = $db->fetch_object($rPmCash))) ? (int) $oc->id : 4;
	$rPmOth = $db->query("SELECT id FROM ".MAIN_DB_PREFIX."c_paiement WHERE code='".$db->escape($otherCode)."' AND active=1 LIMIT 1");
	$pmOthId = ($rPmOth && ($oo = $db->fetch_object($rPmOth))) ? (int) $oo->id : 6;

	$bankCash = getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CASH'.$terminal, 2);
	$bankOther = getDolGlobalInt('CASHDESK_ID_BANKACCOUNT_CB'.$terminal, 3);
	$payTs = strtotime($chosenDate.' '.date('H:i:s'));

	// Payment 1: Cash
	if ($cashApplied > 0) {
		$p1 = new Paiement($db);
		$p1->datepaye = $payTs;
		$p1->amounts = [$facid => $cashApplied];
		$p1->paiementid = $pmCashId;
		$p1->num_payment = 'Pago Mixto Efectivo';
		$p1->pos_change = $excess;
		$pid1 = $p1->create($user, 0);
		if ($pid1 < 0 || $p1->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankCash, '', '') < 0) {
			$db->rollback();
			maxpos_json(['ok' => false, 'error' => 'Error registrando parte en efectivo: '.$p1->error]);
		}
		if ($excess > 0) {
			$db->query("UPDATE ".MAIN_DB_PREFIX."paiement SET pos_change=".(float) $excess." WHERE rowid=".(int) $pid1);
		}
	}

	// Payment 2: Card / Transfer-Nequi
	if ($otherApplied > 0) {
		$p2 = new Paiement($db);
		$p2->datepaye = $payTs;
		$p2->amounts = [$facid => $otherApplied];
		$p2->paiementid = $pmOthId;
		$p2->num_payment = ($otherCode === 'CB' ? 'Pago Mixto Tarjeta' : 'Pago Mixto Nequi/Transf');
		$pid2 = $p2->create($user, 1);
		if ($pid2 < 0 || $p2->addPaymentToBank($user, 'payment', '(CustomerInvoicePayment)', $bankOther, '', '') < 0) {
			$db->rollback();
			maxpos_json(['ok' => false, 'error' => 'Error registrando parte electrónica: '.$p2->error]);
		}
	}

	$inv->setPaid($user);
	if ($chosenDate !== date('Y-m-d')) {
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET datef='".$db->escape($chosenDate)."', date_valid='".$db->escape($chosenDate)."' WHERE rowid=".$facid);
	}
	$db->commit();

	maxpos_json([
		'ok' => true,
		'id' => (int) $inv->id,
		'ref' => $inv->ref,
		'total' => $total,
		'cash' => $cashAmt,
		'other' => $otherAmt,
		'change' => $excess,
		'other_label' => ($otherCode === 'CB' ? 'Tarjeta' : 'Transf. / Nequi'),
	]);
}

/* ==================== 14. STORE LEGAL DATA (FOR RECEIPT & LETTER INVOICE) ==================== */
if ($action === 'get_store_info') {
	maxpos_json([
		'ok' => true,
		'store' => [
			'name' => getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista'),
			'nit' => getDolGlobalString('MAIN_INFO_SIREN', ''),
			'address' => getDolGlobalString('MAIN_INFO_SOCIETE_ADDRESS', ''),
			'town' => getDolGlobalString('MAIN_INFO_SOCIETE_TOWN', ''),
			'phone' => getDolGlobalString('MAIN_INFO_SOCIETE_TEL', ''),
			'email' => getDolGlobalString('MAIN_INFO_SOCIETE_MAIL', ''),
			'regime' => getDolGlobalString('MAXPOS_STORE_REGIME', 'Régimen Común / Responsable de IVA'),
			'footer' => getDolGlobalString('TAKEPOS_FOOTER1', 'Gracias por su compra en Max Ahorro Mayorista'),
			'qr_note' => getDolGlobalString('MAXPOS_PAYMENT_NOTE', ''),
		],
	]);
}

if ($action === 'save_store_info') {
	if (!$user->admin) {
		maxpos_json(['ok' => false, 'error' => 'Solo el administrador puede editar los datos del negocio.']);
	}
	$map = [
		'MAIN_INFO_SOCIETE_NOM' => maxpos_clean(GETPOST('name', 'alphanohtml')),
		'MAIN_INFO_SIREN' => maxpos_clean(GETPOST('nit', 'alphanohtml')),
		'MAIN_INFO_SOCIETE_ADDRESS' => maxpos_clean(GETPOST('address', 'alphanohtml')),
		'MAIN_INFO_SOCIETE_TOWN' => maxpos_clean(GETPOST('town', 'alphanohtml')),
		'MAIN_INFO_SOCIETE_TEL' => maxpos_clean(GETPOST('phone', 'alphanohtml')),
		'MAIN_INFO_SOCIETE_MAIL' => maxpos_clean(GETPOST('email', 'alphanohtml')),
		'MAXPOS_STORE_REGIME' => maxpos_clean(GETPOST('regime', 'alphanohtml')),
		'TAKEPOS_FOOTER1' => maxpos_clean(GETPOST('footer', 'alphanohtml')),
		'MAXPOS_PAYMENT_NOTE' => maxpos_clean(GETPOST('qr_note', 'alphanohtml')),
	];
	foreach ($map as $k => $v) {
		if ($k === 'MAIN_INFO_SOCIETE_NOM' && $v === '') continue;
		dolibarr_set_const($db, $k, $v, 'chaine', 0, '', $entity);
	}
	// Clear redundant TAKEPOS_HEADER1 so receipt doesn't print company name twice
	dolibarr_set_const($db, 'TAKEPOS_HEADER1', '', 'chaine', 0, '', $entity);
	maxpos_json(['ok' => true, 'message' => 'Datos del negocio guardados. Se reflejan de inmediato en la tirilla y factura carta.']);
}

/* ==================== 15. FULL CASH CLOSURES HISTORY (DAY / MONTH / YEAR / TIME) ==================== */
if ($action === 'closures_history') {
	$from = GETPOST('from', 'alpha');
	$to   = GETPOST('to', 'alpha');
	$year = GETPOSTINT('year');
	$month = GETPOSTINT('month');

	$where = ["c.entity=".$entity];
	if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $to)) {
		$where[] = "c.date_closure BETWEEN '".$db->escape($from)."' AND '".$db->escape($to)."'";
	} else {
		if ($year >= 2000 && $year <= 2100) {
			$where[] = "YEAR(c.date_closure)=".$year;
		}
		if ($month >= 1 && $month <= 12) {
			$where[] = "MONTH(c.date_closure)=".$month;
		}
	}

	$sql = "SELECT c.*, u.login AS user_login
		FROM ".MAIN_DB_PREFIX."maxpos_cash_closure c
		LEFT JOIN ".MAIN_DB_PREFIX."user u ON u.rowid=c.fk_user
		WHERE ".implode(' AND ', $where)."
		ORDER BY c.date_closure DESC, c.date_creation DESC, c.rowid DESC
		LIMIT 500";
	$res = $db->query($sql);

	$items = [];
	$totals = [
		'count' => 0,
		'invoices' => 0,
		'sales_total' => 0.0,
		'sales_cash' => 0.0,
		'sales_bank' => 0.0,
		'gross_profit' => 0.0,
		'withdraw_amount' => 0.0,
		'expenses_total' => 0.0,
		'counted_cash' => 0.0,
		'diff_cash' => 0.0,
	];

	while ($res && ($o = $db->fetch_object($res))) {
		$dc = (string) $o->date_closure;
		$dtCr = (string) $o->date_creation;
		$salesBank = (float) $o->sales_card + (float) $o->sales_transfer + (float) $o->sales_other;

		$totals['count']++;
		$totals['invoices'] += (int) $o->invoices_count;
		$totals['sales_total'] += (float) $o->sales_total;
		$totals['sales_cash'] += (float) $o->sales_cash;
		$totals['sales_bank'] += $salesBank;
		$totals['gross_profit'] += (float) $o->gross_profit;
		$totals['withdraw_amount'] += (float) $o->withdraw_amount;
		$totals['expenses_total'] += (float) $o->expenses_total;
		$totals['counted_cash'] += (float) $o->counted_cash;
		$totals['diff_cash'] += (float) $o->diff_cash;

		$items[] = [
			'id' => (int) $o->rowid,
			'date_closure' => $dc,
			'year' => substr($dc, 0, 4),
			'month' => substr($dc, 5, 2),
			'day' => substr($dc, 8, 2),
			'time' => strlen($dtCr) >= 19 ? substr($dtCr, 11, 8) : '',
			'date_creation' => $dtCr,
			'terminal' => (int) $o->terminal,
			'user' => (string) ($o->user_login ?: 'admin'),
			'invoices_count' => (int) $o->invoices_count,
			'opening_amount' => round((float) $o->opening_amount, 2),
			'sales_cash' => round((float) $o->sales_cash, 2),
			'sales_card' => round((float) $o->sales_card, 2),
			'sales_transfer' => round((float) $o->sales_transfer, 2),
			'sales_bank' => round($salesBank, 2),
			'sales_total' => round((float) $o->sales_total, 2),
			'total_cost' => round((float) $o->total_cost, 2),
			'gross_profit' => round((float) $o->gross_profit, 2),
			'expenses_total' => round((float) $o->expenses_total, 2),
			'withdraw_pct' => (float) $o->withdraw_pct,
			'withdraw_amount' => round((float) $o->withdraw_amount, 2),
			'expected_cash' => round((float) $o->expected_cash, 2),
			'counted_cash' => round((float) $o->counted_cash, 2),
			'diff_cash' => round((float) $o->diff_cash, 2),
			'notes' => (string) ($o->notes ?? ''),
		];
	}

	foreach ($totals as $k => $v) {
		if (is_float($v)) $totals[$k] = round($v, 2);
	}

	$years = [];
	$rY = $db->query("SELECT DISTINCT YEAR(date_closure) AS y FROM ".MAIN_DB_PREFIX."maxpos_cash_closure WHERE entity=".$entity." ORDER BY y DESC");
	while ($rY && ($oy = $db->fetch_object($rY))) {
		if ((int) $oy->y > 0) $years[] = (int) $oy->y;
	}
	$curY = (int) date('Y');
	if (!in_array($curY, $years, true)) array_unshift($years, $curY);

	maxpos_json([
		'ok' => true,
		'totals' => $totals,
		'years' => $years,
		'items' => $items,
	]);
}

/* ==================== 15. POS QUICK CREDIT CUSTOMERS ==================== */
if ($action === 'pos_customers') {
	$defaultSocId = (int) getDolGlobalInt('CASHDESK_ID_THIRDPARTY1', 2);
	$mayorSocId = (int) getDolGlobalInt('MAXPOS_WHOLESALE_SOCID', 0);
	$excludeIds = [1, $defaultSocId];
	if ($mayorSocId > 0) $excludeIds[] = $mayorSocId;

	$sql = "SELECT s.rowid, s.nom, s.phone, s.siren, COALESCE(s.price_level,1) AS price_level,
		COALESCE((SELECT SUM(f.total_ttc) FROM ".MAIN_DB_PREFIX."facture f WHERE f.entity=".$entity." AND f.fk_soc=s.rowid AND f.fk_statut=1 AND f.paye=0 AND f.type=0),0)
		- COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf JOIN ".MAIN_DB_PREFIX."facture f2 ON f2.rowid=pf.fk_facture WHERE f2.entity=".$entity." AND f2.fk_soc=s.rowid AND f2.fk_statut=1 AND f2.paye=0 AND f2.type=0),0) AS debt
		FROM ".MAIN_DB_PREFIX."societe s
		WHERE s.entity=".$entity." AND s.client IN (1,3) AND s.status=1
		AND s.rowid NOT IN (".implode(',', array_map('intval', $excludeIds)).")
		AND LOWER(TRIM(s.nom)) NOT IN ('consumidor final', 'cliente mayorista', 'cliente genérico de takepos', 'cliente generico de takepos')
		ORDER BY s.nom ASC LIMIT 200";
	$res = $db->query($sql);
	$items = [];
	while ($res && ($o = $db->fetch_object($res))) {
		$items[] = [
			'id' => (int) $o->rowid,
			'name' => (string) $o->nom,
			'phone' => (string) ($o->phone ?? ''),
			'nit' => (string) ($o->siren ?? ''),
			'price_level' => (int) $o->price_level,
			'debt' => max(0.0, round((float) $o->debt, 2)),
		];
	}
	maxpos_json(['ok' => true, 'items' => $items]);
}

if ($action === 'pos_set_credit_customer') {
	$facid = GETPOSTINT('invoiceid');
	$socid = GETPOSTINT('socid');
	$newName = maxpos_clean(GETPOST('new_name', 'alphanohtml'));
	$newPhone = maxpos_clean(GETPOST('new_phone', 'alphanohtml'));
	$priceLevel = (GETPOSTINT('price_level') === 2) ? 2 : 1;

	if ($socid <= 0 && $newName !== '') {
		// Check if customer already exists by exact name
		$rEx = $db->query("SELECT rowid, nom, phone FROM ".MAIN_DB_PREFIX."societe WHERE entity=".$entity." AND LOWER(TRIM(nom))=LOWER('".$db->escape($newName)."') LIMIT 1");
		if ($rEx && ($oe = $db->fetch_object($rEx))) {
			$socid = (int) $oe->rowid;
		} else {
			$soc = new Societe($db);
			$soc->name = $newName;
			$soc->client = 1;
			$soc->code_client = 'CLI-'.date('ymdHis').rand(10, 99);
			$soc->phone = $newPhone;
			$soc->country_id = 70; // Colombia
			$soc->price_level = $priceLevel;
			$newId = $soc->create($user);
			if ($newId <= 0) {
				maxpos_json(['ok' => false, 'error' => 'No se pudo crear el cliente: '.$soc->error.' '.implode('; ', $soc->errors)]);
			}
			$socid = (int) $newId;
		}
	}

	if ($socid <= 0) {
		maxpos_json(['ok' => false, 'error' => 'Selecciona un cliente o escribe su nombre para facturar a crédito.']);
	}

	$socObj = new Societe($db);
	if ($socObj->fetch($socid) <= 0) {
		maxpos_json(['ok' => false, 'error' => 'Cliente no encontrado.']);
	}

	if ($facid > 0) {
		$db->query("UPDATE ".MAIN_DB_PREFIX."facture SET fk_soc=".(int) $socid." WHERE rowid=".(int) $facid." AND entity=".$entity." AND fk_statut=0");
	}

	maxpos_json([
		'ok' => true,
		'socid' => (int) $socid,
		'name' => (string) $socObj->name,
		'phone' => (string) ($socObj->phone ?? ''),
	]);
}

maxpos_json(['ok' => false, 'error' => 'Acción desconocida: '.$action]);
