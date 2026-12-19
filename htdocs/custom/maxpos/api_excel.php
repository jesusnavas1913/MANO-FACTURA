<?php
/**
 * Motor de Exportación e Importación de Inventario Excel (.xlsx / .xls / .csv)
 * para Max Ahorro Mayorista (Panel Administración).
 *
 * Usa PhpSpreadsheet incluido en Dolibarr 24.0.4 (100% local y offline).
 */

error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
@ini_set('display_errors', '0');

if (!defined('MAXPOS_EXCEL_LIB_ONLY')) {
	if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
	if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
	if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
	if (!defined('NOREQUIREAJAX')) define('NOREQUIREAJAX', '1');
	if (!defined('NOBROWSERNOTIF')) define('NOBROWSERNOTIF', '1');

	require '../../main.inc.php';
	require_once __DIR__.'/init_db.php';
	require_once DOL_DOCUMENT_ROOT.'/product/class/product.class.php';
	require_once DOL_DOCUMENT_ROOT.'/categories/class/categorie.class.php';
}

require_once DOL_DOCUMENT_ROOT.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
require_once DOL_DOCUMENT_ROOT.'/includes/Psr/autoloader.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;

/* ==================== HELPERS ==================== */

function maxpos_xl_json($arr, $httpCode = 200) {
	while (ob_get_level() > 0) @ob_end_clean();
	if ($httpCode !== 200) http_response_code($httpCode);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($arr, JSON_UNESCAPED_UNICODE);
	exit;
}

function maxpos_xl_clean_text($s) {
	$s = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $s);
	$s = preg_replace('/\s+/', ' ', $s);
	return trim($s);
}

function maxpos_xl_norm_header($h) {
	$s = mb_strtolower(trim((string) $h), 'UTF-8');
	$rep = [
		'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
		'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
	];
	$s = strtr($s, $rep);
	$s = preg_replace('/[^a-z0-9]+/', '_', $s);
	return trim($s, '_');
}

function maxpos_xl_parse_num($raw) {
	if ($raw === null) return null;
	if (is_int($raw) || is_float($raw)) return (float) $raw;
	$s = trim((string) $raw);
	if ($s === '') return null;
	$s = preg_replace('/[^0-9.,-]/', '', $s);
	if ($s === '' || $s === '-' || $s === '.' || $s === ',') return null;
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
	return is_numeric($s) ? (float) $s : null;
}

function maxpos_xl_clean_code($raw) {
	if ($raw === null) return '';
	if (is_float($raw)) {
		if (abs($raw - round($raw)) < 0.00001) {
			return sprintf('%.0f', $raw);
		}
		return trim((string) $raw);
	}
	$s = trim((string) $raw);
	if (preg_match('/^\d+(\.\d+)?[eE]\+?\d+$/', $s)) {
		$s = sprintf('%.0f', (float) $s);
	}
	return maxpos_xl_clean_text($s);
}

function maxpos_xl_is_ean13($code) {
	if (!preg_match('/^\d{13}$/', $code)) return false;
	$sum = 0;
	for ($i = 0; $i < 12; $i++) {
		$d = (int) $code[$i];
		$sum += ($i % 2 === 0) ? $d : $d * 3;
	}
	return ((10 - ($sum % 10)) % 10) === (int) $code[12];
}

function maxpos_xl_is_ean8($code) {
	if (!preg_match('/^\d{8}$/', $code)) return false;
	$sum = 0;
	for ($i = 0; $i < 7; $i++) {
		$d = (int) $code[$i];
		$sum += ($i % 2 === 0) ? $d * 3 : $d;
	}
	return ((10 - ($sum % 10)) % 10) === (int) $code[7];
}

function maxpos_xl_barcode_type($code) {
	if (maxpos_xl_is_ean13($code)) return 2;
	if (maxpos_xl_is_ean8($code)) return 1;
	return 6; // Code 128
}

function maxpos_xl_map_codiva($val) {
	$n = maxpos_xl_parse_num($val);
	if ($n === null) return null;
	$i = (int) round($n);
	// Mapeo real de Mayasis verificado contra la BD: 1=>0%, 3=>19%, 4=>0%, 5=>5%
	if ($i === 3) return 19.0;
	if ($i === 5) return 5.0;
	if ($i === 1 || $i === 4 || $i === 0) return 0.0;
	if ($i === 19) return 19.0;
	if ($i === 8) return 8.0;
	return (float) $n;
}

function maxpos_xl_parse_unit_is_kg($raw) {
	if ($raw === null) return null;
	$s = strtoupper(maxpos_xl_clean_text((string) $raw));
	if ($s === '') return null;
	if (in_array($s, ['KG', 'KILO', 'KILOS', 'KILOGRAMO', 'KILOGRAMOS', 'PESO', 'PESABLE', 'GR', 'GRAMO', 'GRAMOS', 'LB', 'LIBRA', 'LIBRAS', '2'], true)) {
		return true;
	}
	if (in_array($s, ['UND', 'UN', 'UNID', 'UNIDAD', 'UNIDADES', 'U', 'PZA', 'PIEZA', 'PAQ', 'CAJA', '28'], true)) {
		return false;
	}
	return null;
}

function maxpos_xl_parse_active($raw) {
	if ($raw === null) return null;
	$s = strtoupper(maxpos_xl_clean_text((string) $raw));
	if ($s === '') return null;
	if (in_array($s, ['0', 'NO', 'INACTIVO', 'INACTIVA', 'DESACTIVADO', 'I', 'FALSE', 'BAJA'], true)) return 0;
	if (in_array($s, ['1', 'SI', 'SÍ', 'ACTIVO', 'ACTIVA', 'A', 'Q', 'TRUE'], true)) return 1;
	return null;
}

/**
 * Mapeo flexible de cabeceras: soporta nuestro formato exportado,
 * Mayasis INVENTARIO_*.xlsx, Mayasis PRECIOS_*.xlsx y tablas Excel genéricas.
 */
function maxpos_xl_detect_columns(array $headerRow) {
	$aliases = [
		'ref' => ['codmer', 'ref', 'referencia', 'codigo', 'cod', 'sku', 'codigo_interno', 'id_producto'],
		'barcode' => ['barras', 'barcode', 'codigo_barras', 'codigo_de_barras', 'cod_barras', 'ean', 'ean13', 'gtin'],
		'label' => ['nommer', 'nombre', 'producto', 'descripcion', 'nombre_producto', 'articulo', 'label', 'nom_producto'],
		'group' => ['grupo', 'nomgrupom', 'departamento', 'linea', 'familia', 'grupo_principal'],
		'subcat' => ['subcategoria', 'nomcategoria', 'categoria', 'subgrupo'],
		'unit' => ['unidad', 'nomdes', 'und', 'medida', 'tipo_unidad', 'um', 'unidad_medida'],
		'iva' => ['iva', 'tva', 'tva_tx', 'impuesto', 'porcentaje_iva', 'tarifa_iva'],
		'codiva' => ['codiva', 'cod_iva'],
		'cost_ht' => ['costo_sin_iva', 'base_iva_unit', 'cost_ht', 'costo_base', 'costo_neto', 'costo_ht'],
		'cost_ttc' => ['costo_con_iva', 'costomer', 'costo_unit', 'costo', 'costo_unitario', 'precio_compra', 'costo_ttc', 'valor_costo'],
		'detal' => ['precio_detal', 'detalmer', 'detal', 'lista_1', 'lista1', 'precio_lista_1', 'precio_venta', 'precio', 'pvp', 'precio_publico', 'valor_detal'],
		'mayorista' => ['precio_mayorista', 'ventamer', 'mayorista', 'lista_2', 'lista2', 'precio_lista_2', 'precio_mayor', 'valor_mayorista'],
		'min_price' => ['precio_minimo', 'minimo_precio', 'minimo', 'precio_min'],
		'stock' => ['stock', 'cant', 'cantidad', 'existencia', 'existencias', 'inventario', 'saldo', 'stock_actual'],
		'active' => ['estado', 'tosell', 'activo', 'disponible', 'venta'],
	];

	$map = [];
	$labels = [];
	foreach ($headerRow as $colIdx => $rawHeader) {
		$norm = maxpos_xl_norm_header($rawHeader);
		if ($norm === '') continue;
		foreach ($aliases as $field => $candidates) {
			if (isset($map[$field])) continue;
			if (in_array($norm, $candidates, true)) {
				$map[$field] = $colIdx;
				$labels[$field] = trim((string) $rawHeader);
				break;
			}
		}
	}
	return ['map' => $map, 'labels' => $labels];
}

/**
 * Lee un archivo .xlsx, .xls o .csv y devuelve filas normalizadas + columnas detectadas.
 */
function maxpos_xl_read_file($filePath, $origExt = '') {
	$ext = strtolower($origExt !== '' ? $origExt : pathinfo($filePath, PATHINFO_EXTENSION));
	if ($ext === 'csv' || $ext === 'txt') {
		$reader = IOFactory::createReader('Csv');
		$sample = @file_get_contents($filePath, false, null, 0, 4096);
		if ($sample !== false) {
			$firstLine = strtok($sample, "\r\n");
			$sc = substr_count((string) $firstLine, ';');
			$cc = substr_count((string) $firstLine, ',');
			$tc = substr_count((string) $firstLine, "\t");
			$delim = ',';
			if ($sc >= $cc && $sc >= $tc && $sc > 0) $delim = ';';
			elseif ($tc > $cc && $tc > $sc) $delim = "\t";
			$reader->setDelimiter($delim);
			if (!mb_check_encoding($sample, 'UTF-8')) {
				$reader->setInputEncoding('CP1252');
			}
		}
	} else {
		$reader = IOFactory::createReaderForFile($filePath);
	}
	if (method_exists($reader, 'setReadDataOnly')) {
		$reader->setReadDataOnly(true);
	}

	$spreadsheet = $reader->load($filePath);
	$sheet = $spreadsheet->getSheet(0);
	$highestRow = (int) $sheet->getHighestRow();
	$highestCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
	$highestCol = min($highestCol, 40);

	// Buscar la fila de cabeceras en las primeras 5 filas
	$headerRowIdx = 1;
	$detected = ['map' => [], 'labels' => []];
	for ($r = 1; $r <= min(5, $highestRow); $r++) {
		$rowVals = [];
		for ($c = 1; $c <= $highestCol; $c++) {
			$rowVals[$c] = $sheet->getCellByColumnAndRow($c, $r)->getValue();
		}
		$cand = maxpos_xl_detect_columns($rowVals);
		if (count($cand['map']) > count($detected['map'])) {
			$detected = $cand;
			$headerRowIdx = $r;
		}
	}

	$map = $detected['map'];
	if (empty($map) || (!isset($map['ref']) && !isset($map['barcode']) && !isset($map['label']))) {
		return [
			'ok' => false,
			'error' => 'No se reconocieron columnas de inventario en el archivo. Usa columnas como: codmer/ref, barras, nommer/nombre, costo_con_iva/costo, precio_detal, precio_mayorista, iva, stock.',
		];
	}

	$rows = [];
	for ($r = $headerRowIdx + 1; $r <= $highestRow; $r++) {
		$get = function ($field) use ($sheet, $map, $r) {
			if (!isset($map[$field])) return null;
			return $sheet->getCellByColumnAndRow($map[$field], $r)->getValue();
		};

		$ref = maxpos_xl_clean_code($get('ref'));
		$barcode = maxpos_xl_clean_code($get('barcode'));
		$label = maxpos_xl_clean_text($get('label'));
		$group = maxpos_xl_clean_text($get('group'));
		$subcat = maxpos_xl_clean_text($get('subcat'));

		// Saltar filas completamente vacías o de resumen final
		if ($ref === '' && $barcode === '' && $label === '') continue;
		$upLabel = strtoupper($label);
		if ($ref === '' && $barcode === '' && (strpos($upLabel, 'TOTAL') === 0 || strpos($upLabel, 'RESUMEN') === 0)) continue;

		$iva = null;
		if (isset($map['iva'])) {
			$ivRaw = maxpos_xl_parse_num($get('iva'));
			if ($ivRaw !== null) $iva = max(0.0, min(100.0, round($ivRaw, 2)));
		} elseif (isset($map['codiva'])) {
			$iva = maxpos_xl_map_codiva($get('codiva'));
		}

		$costHt = isset($map['cost_ht']) ? maxpos_xl_parse_num($get('cost_ht')) : null;
		$costTtc = isset($map['cost_ttc']) ? maxpos_xl_parse_num($get('cost_ttc')) : null;
		$detal = isset($map['detal']) ? maxpos_xl_parse_num($get('detal')) : null;
		$mayorista = isset($map['mayorista']) ? maxpos_xl_parse_num($get('mayorista')) : null;
		$minPrice = isset($map['min_price']) ? maxpos_xl_parse_num($get('min_price')) : null;
		$stock = isset($map['stock']) ? maxpos_xl_parse_num($get('stock')) : null;
		$isKg = isset($map['unit']) ? maxpos_xl_parse_unit_is_kg($get('unit')) : null;
		$active = isset($map['active']) ? maxpos_xl_parse_active($get('active')) : null;

		$rows[] = [
			'excel_row' => $r,
			'ref' => $ref,
			'barcode' => $barcode,
			'label' => $label,
			'group' => $group,
			'subcat' => $subcat,
			'is_kg' => $isKg,
			'iva' => $iva,
			'cost_ht' => $costHt,
			'cost_ttc' => $costTtc,
			'detal' => $detal,
			'mayorista' => $mayorista,
			'min_price' => $minPrice,
			'stock' => $stock,
			'active' => $active,
		];
	}

	$spreadsheet->disconnectWorksheets();
	unset($spreadsheet);

	return [
		'ok' => true,
		'header_row' => $headerRowIdx,
		'map' => $map,
		'labels' => $detected['labels'],
		'rows' => $rows,
	];
}

/**
 * Construye el mapa de productos existentes en BD para buscar rápido por ref o barcode.
 */
function maxpos_xl_load_existing_products($db, $entity, $warehouseId) {
	$byRef = [];
	$byBarcode = [];
	$byId = [];
	$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.tva_tx, p.cost_price, p.pmp, p.price_ttc, p.price_min_ttc, p.fk_unit, p.tosell,
		COALESCE(ps.reel, 0) AS stock,
		(SELECT pp2.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".(int) $entity." ORDER BY pp2.rowid DESC LIMIT 1) AS mayorista_ttc
		FROM ".MAIN_DB_PREFIX."product p
		LEFT JOIN ".MAIN_DB_PREFIX."product_stock ps ON ps.fk_product=p.rowid AND ps.fk_entrepot=".(int) $warehouseId."
		WHERE p.entity=".(int) $entity;
	$res = $db->query($sql);
	while ($res && ($o = $db->fetch_object($res))) {
		$rec = [
			'id' => (int) $o->rowid,
			'ref' => (string) $o->ref,
			'barcode' => (string) ($o->barcode ?? ''),
			'label' => (string) $o->label,
			'iva' => (float) $o->tva_tx,
			'cost_ht' => (float) ($o->cost_price > 0 ? $o->cost_price : $o->pmp),
			'detal_ttc' => (float) $o->price_ttc,
			'mayorista_ttc' => $o->mayorista_ttc !== null ? (float) $o->mayorista_ttc : (float) $o->price_ttc,
			'min_ttc' => (float) $o->price_min_ttc,
			'fk_unit' => (int) $o->fk_unit,
			'tosell' => (int) $o->tosell,
			'stock' => (float) $o->stock,
		];
		$byId[$rec['id']] = $rec;
		if ($rec['ref'] !== '') $byRef[strtoupper($rec['ref'])] = $rec['id'];
		if ($rec['barcode'] !== '') $byBarcode[strtoupper($rec['barcode'])] = $rec['id'];
	}
	return ['by_id' => $byId, 'by_ref' => $byRef, 'by_barcode' => $byBarcode];
}

function maxpos_xl_match_existing(array $row, array $existing) {
	if ($row['ref'] !== '') {
		$k = strtoupper($row['ref']);
		if (isset($existing['by_ref'][$k])) return $existing['by_id'][$existing['by_ref'][$k]];
	}
	if ($row['barcode'] !== '') {
		$k = strtoupper($row['barcode']);
		if (isset($existing['by_barcode'][$k])) return $existing['by_id'][$existing['by_barcode'][$k]];
	}
	return null;
}

/**
 * Construye el Spreadsheet completo para descarga .xlsx (inventario o plantilla).
 */
function maxpos_xl_build_spreadsheet($db, $entity, $warehouseId, array $opts = []) {
	$isTemplate = !empty($opts['template']);
	$spreadsheet = new Spreadsheet();
	$spreadsheet->getProperties()
		->setCreator('Max Ahorro Mayorista')
		->setTitle($isTemplate ? 'Plantilla de Inventario - Max Ahorro' : 'Inventario - Max Ahorro Mayorista');

	$sheet = $spreadsheet->getActiveSheet();
	$sheet->setTitle('Inventario');

	$headers = [
		'codmer',
		'barras',
		'nommer',
		'grupo',
		'subcategoria',
		'unidad',
		'iva',
		'costo_sin_iva',
		'costo_con_iva',
		'precio_detal',
		'precio_mayorista',
		'precio_minimo',
		'stock',
		'valor_inventario',
		'estado',
	];

	foreach ($headers as $idx => $h) {
		$col = $idx + 1;
		$sheet->setCellValueByColumnAndRow($col, 1, $h);
	}

	$lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
	$sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray([
		'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
		'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '111111']],
		'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
	]);
	$sheet->getRowDimension(1)->setRowHeight(24);
	$sheet->freezePane('A2');

	$stats = [
		'total_refs' => 0,
		'active_refs' => 0,
		'kg_refs' => 0,
		'no_cost' => 0,
		'below_cost' => 0,
		'neg_stock' => 0,
		'total_stock_cost' => 0.0,
		'total_stock_detal' => 0.0,
	];

	$rowNum = 2;

	if ($isTemplate) {
		$examples = [
			['9001', '7701234567890', 'ARROZ DIANA 500G (EJEMPLO UNIDAD)', 'GRANOS', 'ARROZ', 'UND', 0, 2100, 2100, 2600, 2400, 2300, 50, 105000, 'ACTIVO'],
			['9002', '9002', 'PAPA PASTUSA X KILO (EJEMPLO PESABLE)', 'FRUVER', 'TUBERCULOS', 'KG', 0, 2200, 2200, 3200, 2800, 2600, 35.5, 78100, 'ACTIVO'],
		];
		foreach ($examples as $ex) {
			$sheet->setCellValueExplicitByColumnAndRow(1, $rowNum, (string) $ex[0], DataType::TYPE_STRING);
			$sheet->setCellValueExplicitByColumnAndRow(2, $rowNum, (string) $ex[1], DataType::TYPE_STRING);
			$sheet->setCellValueByColumnAndRow(3, $rowNum, $ex[2]);
			$sheet->setCellValueByColumnAndRow(4, $rowNum, $ex[3]);
			$sheet->setCellValueByColumnAndRow(5, $rowNum, $ex[4]);
			$sheet->setCellValueByColumnAndRow(6, $rowNum, $ex[5]);
			$sheet->setCellValueByColumnAndRow(7, $rowNum, $ex[6]);
			$sheet->setCellValueByColumnAndRow(8, $rowNum, $ex[7]);
			$sheet->setCellValueByColumnAndRow(9, $rowNum, $ex[8]);
			$sheet->setCellValueByColumnAndRow(10, $rowNum, $ex[9]);
			$sheet->setCellValueByColumnAndRow(11, $rowNum, $ex[10]);
			$sheet->setCellValueByColumnAndRow(12, $rowNum, $ex[11]);
			$sheet->setCellValueByColumnAndRow(13, $rowNum, $ex[12]);
			$sheet->setCellValueByColumnAndRow(14, $rowNum, $ex[13]);
			$sheet->setCellValueByColumnAndRow(15, $rowNum, $ex[14]);
			$rowNum++;
		}
		// Hoja 2: Instrucciones claras
		$guide = $spreadsheet->createSheet();
		$guide->setTitle('Instrucciones');
		$notes = [
			['GUÍA RÁPIDA PARA IMPORTAR INVENTARIO EN EXCEL — MAX AHORRO MAYORISTA'],
			[''],
			['Columna', 'Qué escribir', '¿Es obligatoria?'],
			['codmer', 'Código interno / Referencia del producto. Si lo dejas vacío al crear, el sistema asigna el siguiente número.', 'Recomendada (clave para actualizar)'],
			['barras', 'Código de barras EAN-13 o interno. Se guarda como texto para no perder ceros.', 'Recomendada'],
			['nommer', 'Nombre del producto tal como sale en caja y tirilla.', 'Obligatoria al crear'],
			['grupo', 'Grupo principal (ej: ASEO, GRANOS, CARNES, FRUVER). Si no existe, se crea automáticamente.', 'Opcional'],
			['subcategoria', 'Subcategoría dentro del grupo (ej: ARROZ, BEBIDAS).', 'Opcional'],
			['unidad', 'Escribe UND para unidades normales o KG para productos pesables (papa, cebolla, carnes).', 'Opcional (por defecto UND)'],
			['iva', 'Porcentaje de IVA: 0, 5 o 19.', 'Opcional (por defecto 0)'],
			['costo_sin_iva', 'Costo unitario antes de IVA (si llenas costo_con_iva, este se calcula automático).', 'Opcional'],
			['costo_con_iva', 'Costo unitario final con IVA incluido (COP).', 'Recomendada'],
			['precio_detal', 'Precio Lista 1 (DETAL) con IVA incluido (COP).', 'Obligatoria al crear'],
			['precio_mayorista', 'Precio Lista 2 (MAYORISTA) con IVA incluido (COP). Si queda vacío usa el mismo de Detal.', 'Opcional'],
			['precio_minimo', 'Precio mínimo permitido en caja (opcional).', 'Opcional'],
			['stock', 'Cantidad en bodega (puedes usar decimales como 12.5 para kilos). Al importar eliges si Reemplazar, Sumar o Ignorar stock.', 'Opcional'],
			['estado', 'ACTIVO o INACTIVO.', 'Opcional (por defecto ACTIVO)'],
			[''],
			['CONSEJO: Puedes borrar las 2 filas de ejemplo de la hoja "Inventario" o editarlas. También puedes subir archivos exportados de Mayasis directamente.'],
		];
		foreach ($notes as $i => $nr) {
			foreach ($nr as $j => $v) {
				$guide->setCellValueByColumnAndRow($j + 1, $i + 1, $v);
			}
		}
		$guide->getStyle('A1')->getFont()->setBold(true)->setSize(13);
		$guide->getStyle('A3:C3')->applyFromArray([
			'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
			'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '111111']],
		]);
		$guide->getColumnDimension('A')->setWidth(20);
		$guide->getColumnDimension('B')->setWidth(82);
		$guide->getColumnDimension('C')->setWidth(32);
	} else {
		$where = ["p.entity=".(int) $entity];
		$scope = $opts['scope'] ?? 'all';
		if ($scope === 'filtered') {
			$q = maxpos_xl_clean_text($opts['q'] ?? '');
			$groupId = (int) ($opts['group_id'] ?? 0);
			$onlyWeighed = (int) ($opts['only_weighed'] ?? 0);
			$auditFilter = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($opts['audit'] ?? ''));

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
				$where[] = "p.tosell=1 AND COALESCE(p.cost_price,0)>0 AND (p.price < p.cost_price OR EXISTS (SELECT 1 FROM ".MAIN_DB_PREFIX."product_price pp2 WHERE pp2.fk_product=p.rowid AND pp2.price_level=2 AND pp2.entity=".(int) $entity." AND pp2.rowid=(SELECT MAX(x.rowid) FROM ".MAIN_DB_PREFIX."product_price x WHERE x.fk_product=p.rowid AND x.price_level=2 AND x.entity=".(int) $entity.") AND pp2.price>0 AND pp2.price < p.cost_price))";
			} elseif ($auditFilter === 'no_cost') {
				$where[] = "p.tosell=1 AND COALESCE(p.cost_price,0)<=0";
			} elseif ($auditFilter === 'neg_stock') {
				$where[] = "COALESCE((SELECT ps2.reel FROM ".MAIN_DB_PREFIX."product_stock ps2 WHERE ps2.fk_product=p.rowid AND ps2.fk_entrepot=".(int) $warehouseId." LIMIT 1), 0) < 0";
			}
		}

		// Cargar mapa de categorías en memoria
		$catLookup = [];
		$rCat = $db->query("SELECT c.rowid, c.label, c.fk_parent, p.label AS parent_label FROM ".MAIN_DB_PREFIX."categorie c LEFT JOIN ".MAIN_DB_PREFIX."categorie p ON p.rowid=c.fk_parent WHERE c.type=0 AND c.entity=".(int) $entity);
		while ($rCat && ($oc = $db->fetch_object($rCat))) {
			$catLookup[(int) $oc->rowid] = [
				'label' => (string) $oc->label,
				'parent_id' => (int) $oc->fk_parent,
				'parent_label' => (string) ($oc->parent_label ?? ''),
			];
		}

		// Cargar último precio mayorista (level 2) en memoria de una sola consulta rápida
		$mayorMap = [];
		$rM = $db->query("SELECT pp.fk_product, pp.price_ttc FROM ".MAIN_DB_PREFIX."product_price pp INNER JOIN (SELECT fk_product, MAX(rowid) AS max_id FROM ".MAIN_DB_PREFIX."product_price WHERE price_level=2 AND entity=".(int) $entity." GROUP BY fk_product) m ON m.max_id=pp.rowid");
		while ($rM && ($om = $db->fetch_object($rM))) {
			$mayorMap[(int) $om->fk_product] = (float) $om->price_ttc;
		}

		// Cargar categoría por producto en memoria
		$prodCatMap = [];
		$rPc = $db->query("SELECT fk_product, MIN(fk_categorie) AS fk_categorie FROM ".MAIN_DB_PREFIX."categorie_product GROUP BY fk_product");
		while ($rPc && ($opc = $db->fetch_object($rPc))) {
			$prodCatMap[(int) $opc->fk_product] = (int) $opc->fk_categorie;
		}

		$sql = "SELECT p.rowid, p.ref, p.barcode, p.label, p.tva_tx, p.cost_price, p.pmp, p.price_ttc, p.price_min_ttc, p.fk_unit, p.tosell,
			COALESCE(ps.reel, 0) AS stock
			FROM ".MAIN_DB_PREFIX."product p
			LEFT JOIN ".MAIN_DB_PREFIX."product_stock ps ON ps.fk_product=p.rowid AND ps.fk_entrepot=".(int) $warehouseId."
			WHERE ".implode(' AND ', $where)."
			ORDER BY p.label ASC";
		$res = $db->query($sql);

		while ($res && ($o = $db->fetch_object($res))) {
			$pid = (int) $o->rowid;
			$iva = round((float) $o->tva_tx, 2);
			$costHt = (float) $o->cost_price;
			if ($costHt <= 0) $costHt = (float) $o->pmp;
			$costHt = round($costHt, 2);
			$costTtc = round($costHt * (1 + $iva / 100), 2);
			$detal = round((float) $o->price_ttc, 2);
			$mayor = isset($mayorMap[$pid]) ? round($mayorMap[$pid], 2) : $detal;
			$minp = round((float) $o->price_min_ttc, 2);
			$stock = round((float) $o->stock, 3);
			$isKg = ((int) $o->fk_unit === 2);
			$active = ((int) $o->tosell === 1);
			$invVal = round($stock * $costTtc, 2);

			$grpName = '';
			$subName = '';
			$cid = $prodCatMap[$pid] ?? 0;
			if ($cid > 0 && isset($catLookup[$cid])) {
				if ($catLookup[$cid]['parent_id'] > 0) {
					$grpName = $catLookup[$cid]['parent_label'];
					$subName = $catLookup[$cid]['label'];
				} else {
					$grpName = $catLookup[$cid]['label'];
				}
			}

			$sheet->setCellValueExplicitByColumnAndRow(1, $rowNum, (string) $o->ref, DataType::TYPE_STRING);
			$sheet->setCellValueExplicitByColumnAndRow(2, $rowNum, (string) ($o->barcode ?? ''), DataType::TYPE_STRING);
			$sheet->setCellValueByColumnAndRow(3, $rowNum, (string) $o->label);
			$sheet->setCellValueByColumnAndRow(4, $rowNum, $grpName);
			$sheet->setCellValueByColumnAndRow(5, $rowNum, $subName);
			$sheet->setCellValueByColumnAndRow(6, $rowNum, $isKg ? 'KG' : 'UND');
			$sheet->setCellValueByColumnAndRow(7, $rowNum, $iva);
			$sheet->setCellValueByColumnAndRow(8, $rowNum, $costHt);
			$sheet->setCellValueByColumnAndRow(9, $rowNum, $costTtc);
			$sheet->setCellValueByColumnAndRow(10, $rowNum, $detal);
			$sheet->setCellValueByColumnAndRow(11, $rowNum, $mayor);
			$sheet->setCellValueByColumnAndRow(12, $rowNum, $minp);
			$sheet->setCellValueByColumnAndRow(13, $rowNum, $stock);
			$sheet->setCellValueByColumnAndRow(14, $rowNum, $invVal);
			$sheet->setCellValueByColumnAndRow(15, $rowNum, $active ? 'ACTIVO' : 'INACTIVO');

			$stats['total_refs']++;
			if ($active) $stats['active_refs']++;
			if ($isKg) $stats['kg_refs']++;
			if ($active && $costHt <= 0) $stats['no_cost']++;
			if ($active && $costTtc > 0 && ($detal < $costTtc || ($mayor > 0 && $mayor < $costTtc))) $stats['below_cost']++;
			if ($stock < 0) $stats['neg_stock']++;
			if ($stock > 0) {
				$stats['total_stock_cost'] += $stock * $costTtc;
				$stats['total_stock_detal'] += $stock * $detal;
			}
			$rowNum++;
		}

		// Hoja 2: Resumen contable del inventario
		$sumSheet = $spreadsheet->createSheet();
		$sumSheet->setTitle('Resumen Inventario');
		$sumRows = [
			['RESUMEN DE INVENTARIO — MAX AHORRO MAYORISTA', ''],
			['Fecha exportación', date('d/m/Y h:i A')],
			['Alcance', $scope === 'filtered' ? 'Catálogo filtrado' : 'Catálogo completo'],
			['', ''],
			['Indicador', 'Valor'],
			['Total productos exportados', $stats['total_refs']],
			['Productos activos para venta', $stats['active_refs']],
			['Productos pesables (KG)', $stats['kg_refs']],
			['Valor inventario positivo (al Costo c/IVA)', round($stats['total_stock_cost'], 2)],
			['Valor inventario positivo (a Precio Detal)', round($stats['total_stock_detal'], 2)],
			['Productos sin costo ($ 0)', $stats['no_cost']],
			['Productos con precio menor al costo', $stats['below_cost']],
			['Productos con stock negativo', $stats['neg_stock']],
		];
		foreach ($sumRows as $i => $sr) {
			$sumSheet->setCellValueByColumnAndRow(1, $i + 1, $sr[0]);
			$sumSheet->setCellValueByColumnAndRow(2, $i + 1, $sr[1]);
		}
		$sumSheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
		$sumSheet->getStyle('A5:B5')->applyFromArray([
			'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
			'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '111111']],
		]);
		$sumSheet->getStyle('B9:B10')->getNumberFormat()->setFormatCode('#,##0');
		$sumSheet->getColumnDimension('A')->setWidth(42);
		$sumSheet->getColumnDimension('B')->setWidth(24);
	}

	$lastDataRow = max(2, $rowNum - 1);
	$sheet->setAutoFilter("A1:{$lastColLetter}{$lastDataRow}");
	$sheet->getStyle("H2:L{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0');
	$sheet->getStyle("M2:M{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0.###');
	$sheet->getStyle("N2:N{$lastDataRow}")->getNumberFormat()->setFormatCode('#,##0');
	$sheet->getStyle("F2:G{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
	$sheet->getStyle("O2:O{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

	$widths = [12, 18, 42, 18, 18, 9, 7, 14, 14, 14, 16, 14, 12, 16, 11];
	foreach ($widths as $i => $w) {
		$colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
		$sheet->getColumnDimension($colLetter)->setWidth($w);
	}

	$spreadsheet->setActiveSheetIndex(0);
	return ['spreadsheet' => $spreadsheet, 'count' => $lastDataRow - 1, 'stats' => $stats];
}

/**
 * Crea respaldo SQL de seguridad antes de una importación masiva de Excel.
 */
function maxpos_xl_create_safety_backup() {
	global $dolibarr_main_db_host, $dolibarr_main_db_port, $dolibarr_main_db_user, $dolibarr_main_db_pass, $dolibarr_main_db_name;
	$bkpDir = DOL_DATA_ROOT.'/maxpos_backups';
	if (!is_dir($bkpDir)) @mkdir($bkpDir, 0775, true);
	$dumpExe = function_exists('maxpos_find_mysqldump') ? maxpos_find_mysqldump() : (is_file('/usr/bin/mariadb-dump') ? '/usr/bin/mariadb-dump' : (is_file('/usr/bin/mysqldump') ? '/usr/bin/mysqldump' : 'C:\\xampp\\mysql\\bin\\mysqldump.exe'));
	if (!$dumpExe || !file_exists($dumpExe)) return '';

	$fname = 'backup_pre_import_'.date('Ymd_His').'.sql';
	$target = $bkpDir.'/'.$fname;
	$host = $dolibarr_main_db_host ?: '127.0.0.1';
	$port = $dolibarr_main_db_port ?: '3307';
	$dbUser = $dolibarr_main_db_user ?: 'root';
	$dbPass = (string) ($dolibarr_main_db_pass ?? '');
	$dbName = $dolibarr_main_db_name ?: 'dolibarr';

	$cmd = '"'.$dumpExe.'" --host='.escapeshellarg($host).' --port='.escapeshellarg((string) $port).' --user='.escapeshellarg($dbUser);
	if ($dbPass !== '') $cmd .= ' --password='.escapeshellarg($dbPass);
	$cmd .= ' --single-transaction --routines --triggers --result-file='.escapeshellarg($target).' '.escapeshellarg($dbName).' 2>&1';

	$out = [];
	$ret = 0;
	@exec($cmd, $out, $ret);
	if ($ret === 0 && file_exists($target) && filesize($target) > 1000) {
		// Conservar los últimos 10 backups pre-importación
		$files = glob($bkpDir.'/backup_pre_import_*.sql') ?: [];
		rsort($files);
		if (count($files) > 10) {
			foreach (array_slice($files, 10) as $old) @unlink($old);
		}
		return $fname;
	}
	return '';
}

/**
 * Busca o crea categoría/subcategoría usando caché en memoria para alta velocidad.
 */
function maxpos_xl_resolve_category($db, $user, $entity, $groupName, $subcatName, array &$catCache) {
	$groupName = maxpos_xl_clean_text($groupName);
	$subcatName = maxpos_xl_clean_text($subcatName);
	if ($groupName === '' && $subcatName === '') return 0;

	$findOrCreate = function ($label, $parentId) use ($db, $user, $entity, &$catCache) {
		$key = $parentId.'|'.mb_strtoupper($label, 'UTF-8');
		if (isset($catCache[$key])) return $catCache[$key];
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX."categorie WHERE type=0 AND entity=".(int) $entity." AND fk_parent=".(int) $parentId." AND UPPER(label)='".$db->escape(mb_strtoupper($label, 'UTF-8'))."' LIMIT 1";
		$r = $db->query($sql);
		if ($r && ($o = $db->fetch_object($r))) {
			$catCache[$key] = (int) $o->rowid;
			return (int) $o->rowid;
		}
		$c = new Categorie($db);
		$c->type = Categorie::TYPE_PRODUCT;
		$c->label = $label;
		$c->fk_parent = (int) $parentId;
		$cid = $c->create($user);
		if ($cid > 0) {
			$catCache[$key] = (int) $cid;
			return (int) $cid;
		}
		return 0;
	};

	$parentId = 0;
	if ($groupName !== '') {
		$parentId = $findOrCreate($groupName, 0);
	}
	if ($subcatName !== '') {
		return $findOrCreate($subcatName, $parentId);
	}
	return $parentId;
}

/**
 * Aplica la importación masiva de filas al catálogo Dolibarr.
 */
function maxpos_xl_commit_rows($db, $user, $entity, $warehouseId, array $parsed, array $opts) {
	@set_time_limit(180);
	$createNew = !empty($opts['create_new']);
	$updateExisting = !empty($opts['update_existing']);
	$updatePrices = !empty($opts['update_prices']);
	$updateCosts = !empty($opts['update_costs']);
	$updateCategories = !empty($opts['update_categories']);
	$stockMode = $opts['stock_mode'] ?? 'ignore'; // ignore | set | add
	if (!in_array($stockMode, ['ignore', 'set', 'add'], true)) $stockMode = 'ignore';

	$existing = maxpos_xl_load_existing_products($db, $entity, $warehouseId);
	$catCache = [];

	// Siguiente código numérico para nuevos sin ref
	$nextRefNum = 2700;
	$rMax = $db->query("SELECT MAX(CAST(ref AS UNSIGNED)) AS m FROM ".MAIN_DB_PREFIX."product WHERE entity=".(int) $entity." AND ref REGEXP '^[0-9]+$'");
	if ($rMax && ($om = $db->fetch_object($rMax)) && (int) $om->m > 0) {
		$nextRefNum = (int) $om->m + 1;
	}

	$nowSql = $db->idate(dol_now());
	$created = 0;
	$updated = 0;
	$skipped = 0;
	$stockAdjusted = 0;
	$warnings = [];
	$errors = [];

	foreach ($parsed['rows'] as $row) {
		$ex = maxpos_xl_match_existing($row, $existing);

		if ($ex === null) {
			// ===== CREAR PRODUCTO NUEVO =====
			if (!$createNew) {
				$skipped++;
				continue;
			}
			if ($row['label'] === '') {
				$skipped++;
				if (count($warnings) < 25) $warnings[] = "Fila {$row['excel_row']}: omitida por no tener nombre de producto.";
				continue;
			}

			$ref = $row['ref'];
			if ($ref === '') {
				while (isset($existing['by_ref'][strtoupper((string) $nextRefNum)])) $nextRefNum++;
				$ref = (string) $nextRefNum;
				$nextRefNum++;
			} elseif (isset($existing['by_ref'][strtoupper($ref)])) {
				$skipped++;
				if (count($warnings) < 25) $warnings[] = "Fila {$row['excel_row']}: referencia duplicada '{$ref}'.";
				continue;
			}

			$barcode = $row['barcode'] !== '' ? $row['barcode'] : $ref;
			if (isset($existing['by_barcode'][strtoupper($barcode)])) {
				if (count($warnings) < 25) $warnings[] = "Fila {$row['excel_row']}: código de barras '{$barcode}' ya existía; se usó '{$ref}'.";
				$barcode = $ref;
			}

			$iva = $row['iva'] !== null ? $row['iva'] : 0.0;
			$costHt = 0.0;
			if ($row['cost_ht'] !== null && $row['cost_ht'] >= 0) {
				$costHt = round($row['cost_ht'], 4);
			} elseif ($row['cost_ttc'] !== null && $row['cost_ttc'] >= 0) {
				$costHt = round($row['cost_ttc'] / (1 + $iva / 100), 4);
			}

			$costTtcCalc = round($costHt * (1 + $iva / 100), 2);
			$detalTtc = ($row['detal'] !== null && $row['detal'] > 0) ? round($row['detal'], 2) : 0.0;
			$mayorTtc = ($row['mayorista'] !== null && $row['mayorista'] > 0) ? round($row['mayorista'], 2) : 0.0;
			// Regla estándar del negocio para productos NUEVOS sin precio en Excel: 20% Detal (÷0,80) y 15% Mayorista (÷0,85)
			if ($detalTtc <= 0 && $costTtcCalc > 0) {
				$detalTtc = max(50.0, round(($costTtcCalc / 0.80) / 50.0) * 50.0);
			}
			if ($mayorTtc <= 0 && $costTtcCalc > 0) {
				$mayorTtc = max(50.0, round(($costTtcCalc / 0.85) / 50.0) * 50.0);
			}
			if ($mayorTtc <= 0) $mayorTtc = $detalTtc;
			if ($detalTtc <= 0 && $mayorTtc > 0) $detalTtc = $mayorTtc;
			$minTtc = ($row['min_price'] !== null && $row['min_price'] > 0) ? round($row['min_price'], 2) : min($detalTtc, $mayorTtc);
			$unitId = ($row['is_kg'] === true) ? 2 : 28;
			$tosell = ($row['active'] !== null) ? (int) $row['active'] : 1;
			$bcType = maxpos_xl_barcode_type($barcode);

			$detalHt = round($detalTtc / (1 + $iva / 100), 8);
			$mayorHt = round($mayorTtc / (1 + $iva / 100), 8);
			$minL1Ttc = min($minTtc, $detalTtc);
			$minL2Ttc = min($minTtc, $mayorTtc);
			$minL1Ht = round($minL1Ttc / (1 + $iva / 100), 8);
			$minL2Ht = round($minL2Ttc / (1 + $iva / 100), 8);

			$sqlIns = "INSERT INTO ".MAIN_DB_PREFIX."product ("
				. "ref, entity, datec, label, fk_product_type, tosell, tobuy, "
				. "price, price_ttc, price_min, price_min_ttc, price_base_type, tva_tx, "
				. "cost_price, pmp, barcode, fk_barcode_type, fk_unit, fk_default_warehouse, fk_user_author"
				. ") VALUES ("
				. "'".$db->escape($ref)."', ".(int) $entity.", '".$nowSql."', '".$db->escape($row['label'])."', 0, ".$tosell.", 1, "
				. $detalHt.", ".$detalTtc.", ".$minL1Ht.", ".$minL1Ttc.", 'TTC', ".$iva.", "
				. $costHt.", ".$costHt.", '".$db->escape($barcode)."', ".(int) $bcType.", ".(int) $unitId.", ".(int) $warehouseId.", ".(int) $user->id
				. ")";
			if (!$db->query($sqlIns)) {
				if (count($errors) < 25) $errors[] = "Fila {$row['excel_row']} ({$ref}): ".$db->lasterror();
				continue;
			}
			$newPid = (int) $db->last_insert_id(MAIN_DB_PREFIX.'product');

			// Nivel 1 (Detal) y Nivel 2 (Mayorista) en llx_product_price
			$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_price (entity, fk_product, date_price, price_level, price, price_ttc, price_min, price_min_ttc, price_base_type, tva_tx, fk_user_author, tosell) VALUES (".(int) $entity.", ".$newPid.", '".$nowSql."', 1, ".$detalHt.", ".$detalTtc.", ".$minL1Ht.", ".$minL1Ttc.", 'TTC', ".$iva.", ".(int) $user->id.", ".$tosell.")");
			$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_price (entity, fk_product, date_price, price_level, price, price_ttc, price_min, price_min_ttc, price_base_type, tva_tx, fk_user_author, tosell) VALUES (".(int) $entity.", ".$newPid.", '".$nowSql."', 2, ".$mayorHt.", ".$mayorTtc.", ".$minL2Ht.", ".$minL2Ttc.", 'TTC', ".$iva.", ".(int) $user->id.", ".$tosell.")");

			// Categoría
			if ($updateCategories && ($row['group'] !== '' || $row['subcat'] !== '')) {
				$cid = maxpos_xl_resolve_category($db, $user, $entity, $row['group'], $row['subcat'], $catCache);
				if ($cid > 0) {
					$db->query("INSERT IGNORE INTO ".MAIN_DB_PREFIX."categorie_product (fk_categorie, fk_product) VALUES (".$cid.", ".$newPid.")");
				}
			}

			// Stock inicial
			if ($stockMode !== 'ignore' && $row['stock'] !== null && abs($row['stock']) > 0.0001) {
				$qty = round($row['stock'], 4);
				$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_stock (fk_product, fk_entrepot, reel) VALUES (".$newPid.", ".(int) $warehouseId.", ".$qty.") ON DUPLICATE KEY UPDATE reel=".$qty);
				$db->query("UPDATE ".MAIN_DB_PREFIX."product SET stock=".$qty." WHERE rowid=".$newPid);
				$db->query("INSERT INTO ".MAIN_DB_PREFIX."stock_mouvement (datem, fk_product, fk_entrepot, value, price, type_mouvement, fk_user_author, label) VALUES ('".$nowSql."', ".$newPid.", ".(int) $warehouseId.", ".$qty.", ".$costHt.", ".($qty >= 0 ? 3 : 2).", ".(int) $user->id.", 'Stock inicial Importación Excel')");
				$stockAdjusted++;
			}

			// Registrar en lookup para evitar duplicados dentro del mismo Excel
			$newRec = [
				'id' => $newPid, 'ref' => $ref, 'barcode' => $barcode, 'label' => $row['label'],
				'iva' => $iva, 'cost_ht' => $costHt, 'detal_ttc' => $detalTtc, 'mayorista_ttc' => $mayorTtc,
				'min_ttc' => $minTtc, 'fk_unit' => $unitId, 'tosell' => $tosell,
				'stock' => ($stockMode !== 'ignore' && $row['stock'] !== null) ? round($row['stock'], 4) : 0.0,
			];
			$existing['by_id'][$newPid] = $newRec;
			$existing['by_ref'][strtoupper($ref)] = $newPid;
			$existing['by_barcode'][strtoupper($barcode)] = $newPid;
			$created++;
		} else {
			// ===== ACTUALIZAR PRODUCTO EXISTENTE =====
			if (!$updateExisting) {
				$skipped++;
				continue;
			}
			$pid = (int) $ex['id'];
			$sets = [];

			if ($row['label'] !== '' && $row['label'] !== $ex['label']) {
				$sets[] = "label='".$db->escape($row['label'])."'";
				$ex['label'] = $row['label'];
			}
			if ($row['barcode'] !== '' && strtoupper($row['barcode']) !== strtoupper($ex['barcode'])) {
				$bk = strtoupper($row['barcode']);
				if (!isset($existing['by_barcode'][$bk]) || $existing['by_barcode'][$bk] === $pid) {
					$sets[] = "barcode='".$db->escape($row['barcode'])."'";
					$sets[] = "fk_barcode_type=".(int) maxpos_xl_barcode_type($row['barcode']);
					unset($existing['by_barcode'][strtoupper($ex['barcode'])]);
					$ex['barcode'] = $row['barcode'];
					$existing['by_barcode'][$bk] = $pid;
				} elseif (count($warnings) < 25) {
					$warnings[] = "Fila {$row['excel_row']} ({$ex['ref']}): código de barras '{$row['barcode']}' pertenece a otro producto, se conservó el actual.";
				}
			}
			if ($row['is_kg'] !== null) {
				$newUnit = $row['is_kg'] ? 2 : 28;
				if ($newUnit !== $ex['fk_unit']) {
					$sets[] = "fk_unit=".$newUnit;
					$ex['fk_unit'] = $newUnit;
				}
			}
			if ($row['active'] !== null && $row['active'] !== $ex['tosell']) {
				$sets[] = "tosell=".(int) $row['active'];
				$ex['tosell'] = (int) $row['active'];
			}

			$effectiveIva = $ex['iva'];
			$ivaChanged = false;
			if ($updateCosts && $row['iva'] !== null && abs($row['iva'] - $ex['iva']) > 0.001) {
				$effectiveIva = $row['iva'];
				$sets[] = "tva_tx=".$effectiveIva;
				$ex['iva'] = $effectiveIva;
				$ivaChanged = true;
			}

			$effectiveCostHt = $ex['cost_ht'];
			if ($updateCosts) {
				$newCostHt = null;
				if ($row['cost_ht'] !== null && $row['cost_ht'] >= 0) {
					$newCostHt = round($row['cost_ht'], 4);
				} elseif ($row['cost_ttc'] !== null && $row['cost_ttc'] >= 0) {
					$newCostHt = round($row['cost_ttc'] / (1 + $effectiveIva / 100), 4);
				}
				if ($newCostHt !== null && abs($newCostHt - $ex['cost_ht']) > 0.001) {
					$effectiveCostHt = $newCostHt;
					$sets[] = "cost_price=".$effectiveCostHt;
					$sets[] = "pmp=".$effectiveCostHt;
					$ex['cost_ht'] = $effectiveCostHt;
				}
			}

			$priceUpdated = false;
			$newDetal = $ex['detal_ttc'];
			$newMayor = $ex['mayorista_ttc'];
			$newMin = $ex['min_ttc'];
			if ($updatePrices) {
				if ($row['detal'] !== null && $row['detal'] > 0 && (abs($row['detal'] - $ex['detal_ttc']) > 0.01 || $ivaChanged)) {
					$newDetal = round($row['detal'], 2);
					$priceUpdated = true;
				}
				if ($row['mayorista'] !== null && $row['mayorista'] > 0 && (abs($row['mayorista'] - $ex['mayorista_ttc']) > 0.01 || $ivaChanged)) {
					$newMayor = round($row['mayorista'], 2);
					$priceUpdated = true;
				}
				if ($row['min_price'] !== null && $row['min_price'] > 0 && abs($row['min_price'] - $ex['min_ttc']) > 0.01) {
					$newMin = round($row['min_price'], 2);
					$priceUpdated = true;
				}
				if ($ivaChanged && !$priceUpdated) {
					$priceUpdated = true;
				}
			}

			if ($priceUpdated) {
				$minL1Ttc = ($newMin > 0) ? min($newMin, $newDetal) : $newDetal;
				$minL2Ttc = ($newMin > 0) ? min($newMin, $newMayor) : $newMayor;
				$detalHt = round($newDetal / (1 + $effectiveIva / 100), 8);
				$mayorHt = round($newMayor / (1 + $effectiveIva / 100), 8);
				$minL1Ht = round($minL1Ttc / (1 + $effectiveIva / 100), 8);
				$minL2Ht = round($minL2Ttc / (1 + $effectiveIva / 100), 8);

				$sets[] = "price=".$detalHt;
				$sets[] = "price_ttc=".$newDetal;
				$sets[] = "price_min=".$minL1Ht;
				$sets[] = "price_min_ttc=".$minL1Ttc;
				$sets[] = "price_base_type='TTC'";

				$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_price (entity, fk_product, date_price, price_level, price, price_ttc, price_min, price_min_ttc, price_base_type, tva_tx, fk_user_author, tosell) VALUES (".(int) $entity.", ".$pid.", '".$nowSql."', 1, ".$detalHt.", ".$newDetal.", ".$minL1Ht.", ".$minL1Ttc.", 'TTC', ".$effectiveIva.", ".(int) $user->id.", ".(int) $ex['tosell'].")");
				$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_price (entity, fk_product, date_price, price_level, price, price_ttc, price_min, price_min_ttc, price_base_type, tva_tx, fk_user_author, tosell) VALUES (".(int) $entity.", ".$pid.", '".$nowSql."', 2, ".$mayorHt.", ".$newMayor.", ".$minL2Ht.", ".$minL2Ttc.", 'TTC', ".$effectiveIva.", ".(int) $user->id.", ".(int) $ex['tosell'].")");

				$ex['detal_ttc'] = $newDetal;
				$ex['mayorista_ttc'] = $newMayor;
				$ex['min_ttc'] = $newMin;
			}

			$didChange = false;
			if (!empty($sets)) {
				$sqlUp = "UPDATE ".MAIN_DB_PREFIX."product SET ".implode(', ', $sets)." WHERE rowid=".$pid;
				if (!$db->query($sqlUp)) {
					if (count($errors) < 25) $errors[] = "Fila {$row['excel_row']} ({$ex['ref']}): ".$db->lasterror();
					continue;
				}
				$didChange = true;
			}

			if ($updateCategories && ($row['group'] !== '' || $row['subcat'] !== '')) {
				$cid = maxpos_xl_resolve_category($db, $user, $entity, $row['group'], $row['subcat'], $catCache);
				if ($cid > 0) {
					$db->query("DELETE FROM ".MAIN_DB_PREFIX."categorie_product WHERE fk_product=".$pid);
					$db->query("INSERT IGNORE INTO ".MAIN_DB_PREFIX."categorie_product (fk_categorie, fk_product) VALUES (".$cid.", ".$pid.")");
					$didChange = true;
				}
			}

			if ($stockMode !== 'ignore' && $row['stock'] !== null) {
				$curStock = (float) $ex['stock'];
				$targetStock = ($stockMode === 'add') ? round($curStock + $row['stock'], 4) : round($row['stock'], 4);
				$diff = round($targetStock - $curStock, 4);
				if (abs($diff) > 0.0001) {
					$db->query("INSERT INTO ".MAIN_DB_PREFIX."product_stock (fk_product, fk_entrepot, reel) VALUES (".$pid.", ".(int) $warehouseId.", ".$targetStock.") ON DUPLICATE KEY UPDATE reel=".$targetStock);
					$db->query("UPDATE ".MAIN_DB_PREFIX."product SET stock=".$targetStock." WHERE rowid=".$pid);
					$mvtLabel = ($stockMode === 'add') ? 'Entrada stock Importación Excel' : 'Ajuste inventario Importación Excel';
					$db->query("INSERT INTO ".MAIN_DB_PREFIX."stock_mouvement (datem, fk_product, fk_entrepot, value, price, type_mouvement, fk_user_author, label) VALUES ('".$nowSql."', ".$pid.", ".(int) $warehouseId.", ".$diff.", ".$effectiveCostHt.", ".($diff >= 0 ? 3 : 2).", ".(int) $user->id.", '".$db->escape($mvtLabel)."')");
					$ex['stock'] = $targetStock;
					$stockAdjusted++;
					$didChange = true;
				}
			}

			$existing['by_id'][$pid] = $ex;
			if ($didChange) $updated++;
			else $skipped++;
		}
	}

	return [
		'ok' => true,
		'created' => $created,
		'updated' => $updated,
		'skipped' => $skipped,
		'stock_adjusted' => $stockAdjusted,
		'warnings' => $warnings,
		'errors' => $errors,
	];
}

/* ==================== HTTP CONTROLLER ==================== */
if (!defined('MAXPOS_EXCEL_LIB_ONLY')) {
	if (!$user->admin && !$user->hasRight('produit', 'creer')) {
		maxpos_xl_json(['ok' => false, 'error' => 'Acceso restringido a Administradores.'], 403);
	}

	$action = GETPOST('action', 'aZ09');
	$entity = (int) $conf->entity;
	$warehouseId = getDolGlobalInt('CASHDESK_ID_WAREHOUSE1', 1);
	$tmpDir = DOL_DATA_ROOT.'/maxpos_tmp';

	/* ---------- 1. EXPORTAR A EXCEL (.xlsx) ---------- */
	if ($action === 'export_xlsx') {
		$isTemplate = GETPOSTINT('template') === 1;
		$opts = [
			'template' => $isTemplate,
			'scope' => GETPOST('scope', 'aZ09') ?: 'all',
			'q' => GETPOST('q', 'alphanohtml'),
			'group_id' => GETPOSTINT('group_id'),
			'only_weighed' => GETPOSTINT('only_weighed'),
			'audit' => GETPOST('audit', 'aZ09'),
		];

		$built = maxpos_xl_build_spreadsheet($db, $entity, $warehouseId, $opts);
		$fname = $isTemplate
			? 'PLANTILLA_INVENTARIO_MAX_AHORRO.xlsx'
			: 'INVENTARIO_MAX_AHORRO_'.date('Ymd_Hi').'.xlsx';

		while (ob_get_level() > 0) @ob_end_clean();
		header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
		header('Content-Disposition: attachment; filename="'.$fname.'"');
		header('Cache-Control: max-age=0');
		$writer = new Xlsx($built['spreadsheet']);
		$writer->save('php://output');
		$built['spreadsheet']->disconnectWorksheets();
		exit;
	}

	/* ---------- 2. VISTA PREVIA DE IMPORTACIÓN (.xlsx / .xls / .csv) ---------- */
	if ($action === 'preview_import') {
		if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
			maxpos_xl_json(['ok' => false, 'error' => 'No se recibió ningún archivo Excel o CSV.']);
		}
		$origName = (string) ($_FILES['file']['name'] ?? 'archivo.xlsx');
		$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
		if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
			maxpos_xl_json(['ok' => false, 'error' => 'Formato no permitido. Sube un archivo .xlsx, .xls o .csv.']);
		}
		if ((int) $_FILES['file']['size'] > 25 * 1024 * 1024) {
			maxpos_xl_json(['ok' => false, 'error' => 'El archivo supera el máximo permitido (25 MB).']);
		}

		if (!is_dir($tmpDir)) @mkdir($tmpDir, 0775, true);
		// Limpiar temporales viejos (> 2 horas)
		foreach (glob($tmpDir.'/imp_*') ?: [] as $old) {
			if (@filemtime($old) < time() - 7200) @unlink($old);
		}

		$token = bin2hex(random_bytes(10));
		$savedPath = $tmpDir.'/imp_'.$token.'.'.$ext;
		if (!@move_uploaded_file($_FILES['file']['tmp_name'], $savedPath)) {
			maxpos_xl_json(['ok' => false, 'error' => 'No se pudo guardar el archivo temporal en el servidor.']);
		}

		try {
			$parsed = maxpos_xl_read_file($savedPath, $ext);
		} catch (\Throwable $e) {
			@unlink($savedPath);
			maxpos_xl_json(['ok' => false, 'error' => 'No se pudo leer el archivo Excel: '.$e->getMessage()]);
		}

		if (empty($parsed['ok'])) {
			@unlink($savedPath);
			maxpos_xl_json($parsed);
		}

		$existing = maxpos_xl_load_existing_products($db, $entity, $warehouseId);
		$toCreate = 0;
		$toUpdate = 0;
		$missingName = 0;
		$belowCost = 0;
		$warnings = [];
		$sample = [];
		$seenRefs = [];

		foreach ($parsed['rows'] as $row) {
			if ($row['ref'] !== '') {
				$rk = strtoupper($row['ref']);
				if (isset($seenRefs[$rk]) && count($warnings) < 15) {
					$warnings[] = "Fila {$row['excel_row']}: código '{$row['ref']}' repetido en el archivo (se aplicará la última aparición).";
				}
				$seenRefs[$rk] = true;
			}

			$ex = maxpos_xl_match_existing($row, $existing);
			$actType = $ex ? 'ACTUALIZAR' : 'CREAR';
			if ($ex) {
				$toUpdate++;
			} else {
				if ($row['label'] === '') {
					$missingName++;
					$actType = 'OMITIR';
				} else {
					$toCreate++;
				}
			}

			$ivaShow = $row['iva'] !== null ? $row['iva'] : ($ex ? $ex['iva'] : 0.0);
			$costTtcShow = null;
			if ($row['cost_ttc'] !== null) $costTtcShow = round($row['cost_ttc'], 2);
			elseif ($row['cost_ht'] !== null) $costTtcShow = round($row['cost_ht'] * (1 + $ivaShow / 100), 2);
			elseif ($ex) $costTtcShow = round($ex['cost_ht'] * (1 + $ivaShow / 100), 2);

			$detalShow = $row['detal'] !== null ? round($row['detal'], 2) : ($ex ? round($ex['detal_ttc'], 2) : 0);
			$mayorShow = $row['mayorista'] !== null ? round($row['mayorista'], 2) : ($ex ? round($ex['mayorista_ttc'], 2) : $detalShow);

			if ($costTtcShow !== null && $costTtcShow > 0 && $detalShow > 0 && $detalShow < $costTtcShow) {
				$belowCost++;
			}

			if (count($sample) < 15) {
				$sample[] = [
					'row' => $row['excel_row'],
					'action' => $actType,
					'ref' => $row['ref'] !== '' ? $row['ref'] : ($ex ? $ex['ref'] : '(auto)'),
					'barcode' => $row['barcode'] !== '' ? $row['barcode'] : ($ex ? $ex['barcode'] : ''),
					'label' => $row['label'] !== '' ? $row['label'] : ($ex ? $ex['label'] : '(sin nombre)'),
					'unit' => ($row['is_kg'] !== null) ? ($row['is_kg'] ? 'KG' : 'UND') : ($ex && $ex['fk_unit'] === 2 ? 'KG' : 'UND'),
					'iva' => $ivaShow,
					'cost_ttc' => $costTtcShow,
					'detal' => $detalShow,
					'mayorista' => $mayorShow,
					'stock' => $row['stock'],
					'category' => trim($row['group'].($row['subcat'] !== '' ? ' / '.$row['subcat'] : ''), ' /'),
				];
			}
		}

		$friendlyMap = [
			'ref' => 'Código', 'barcode' => 'Barras', 'label' => 'Nombre', 'group' => 'Grupo',
			'subcat' => 'Subcategoría', 'unit' => 'Unidad', 'iva' => 'IVA', 'codiva' => 'Cód. IVA',
			'cost_ht' => 'Costo sin IVA', 'cost_ttc' => 'Costo c/IVA', 'detal' => 'Precio Detal',
			'mayorista' => 'Precio Mayorista', 'min_price' => 'Precio Mínimo', 'stock' => 'Stock', 'active' => 'Estado',
		];
		$detectedList = [];
		foreach ($parsed['labels'] as $k => $origHeader) {
			$detectedList[] = ($friendlyMap[$k] ?? $k).' ('.$origHeader.')';
		}

		maxpos_xl_json([
			'ok' => true,
			'import_token' => $token.'.'.$ext,
			'filename' => $origName,
			'detected_columns' => $detectedList,
			'capabilities' => [
				'has_prices' => isset($parsed['map']['detal']) || isset($parsed['map']['mayorista']) || isset($parsed['map']['min_price']),
				'has_costs' => isset($parsed['map']['cost_ht']) || isset($parsed['map']['cost_ttc']) || isset($parsed['map']['iva']) || isset($parsed['map']['codiva']),
				'has_stock' => isset($parsed['map']['stock']),
				'has_categories' => isset($parsed['map']['group']) || isset($parsed['map']['subcat']),
			],
			'stats' => [
				'total_rows' => count($parsed['rows']),
				'to_create' => $toCreate,
				'to_update' => $toUpdate,
				'missing_name' => $missingName,
				'below_cost' => $belowCost,
			],
			'warnings' => $warnings,
			'sample' => $sample,
		]);
	}

	/* ---------- 3. CONFIRMAR E IMPORTAR A LA BASE DE DATOS ---------- */
	if ($action === 'commit_import') {
		$impToken = (string) GETPOST('import_token', 'alphanohtml');
		if (!preg_match('/^[a-f0-9]{20}\.(xlsx|xls|csv)$/', $impToken, $m)) {
			maxpos_xl_json(['ok' => false, 'error' => 'Sesión de importación inválida o expirada. Vuelve a cargar el archivo.']);
		}
		$savedPath = $tmpDir.'/imp_'.$impToken;
		if (!file_exists($savedPath)) {
			maxpos_xl_json(['ok' => false, 'error' => 'El archivo temporal ya expiró. Vuelve a subir el Excel.']);
		}

		try {
			$parsed = maxpos_xl_read_file($savedPath, $m[1]);
		} catch (\Throwable $e) {
			@unlink($savedPath);
			maxpos_xl_json(['ok' => false, 'error' => 'Error leyendo archivo temporal: '.$e->getMessage()]);
		}
		if (empty($parsed['ok'])) {
			@unlink($savedPath);
			maxpos_xl_json($parsed);
		}

		// Respaldo de seguridad automático antes de aplicar cambios masivos
		$backupFile = maxpos_xl_create_safety_backup();

		$opts = [
			'create_new' => GETPOSTINT('create_new') === 1,
			'update_existing' => GETPOSTINT('update_existing') === 1,
			'update_prices' => GETPOSTINT('update_prices') === 1,
			'update_costs' => GETPOSTINT('update_costs') === 1,
			'update_categories' => GETPOSTINT('update_categories') === 1,
			'stock_mode' => GETPOST('stock_mode', 'aZ09') ?: 'ignore',
		];

		$res = maxpos_xl_commit_rows($db, $user, $entity, $warehouseId, $parsed, $opts);
		@unlink($savedPath);
		$res['backup_file'] = $backupFile;
		maxpos_xl_json($res);
	}

	maxpos_xl_json(['ok' => false, 'error' => 'Acción Excel no válida.'], 400);
}
