<?php
// Shared bootstrap and schema initializer for Max Ahorro Mayorista Admin Panel
if (!defined('MAXPOS_BOOTSTRAPPED')) {
	define('MAXPOS_BOOTSTRAPPED', 1);

	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_cash_movement (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		date_mov DATE NOT NULL,
		datetime_mov DATETIME NOT NULL,
		terminal INT NOT NULL DEFAULT 1,
		mov_type VARCHAR(32) NOT NULL,
		amount DOUBLE(24,4) NOT NULL DEFAULT 0,
		pct_applied DOUBLE(10,4) NULL,
		base_type VARCHAR(24) NULL,
		base_amount DOUBLE(24,4) NULL,
		concept VARCHAR(255) NOT NULL DEFAULT '',
		fk_user INT NOT NULL DEFAULT 1,
		tms TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		KEY idx_maxpos_mov_date (entity, date_mov, terminal)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_cash_closure (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		date_closure DATE NOT NULL,
		terminal INT NOT NULL DEFAULT 1,
		opening_amount DOUBLE(24,4) NOT NULL DEFAULT 0,
		sales_cash DOUBLE(24,4) NOT NULL DEFAULT 0,
		sales_card DOUBLE(24,4) NOT NULL DEFAULT 0,
		sales_transfer DOUBLE(24,4) NOT NULL DEFAULT 0,
		sales_other DOUBLE(24,4) NOT NULL DEFAULT 0,
		sales_total DOUBLE(24,4) NOT NULL DEFAULT 0,
		total_ht DOUBLE(24,4) NOT NULL DEFAULT 0,
		total_tva DOUBLE(24,4) NOT NULL DEFAULT 0,
		total_cost DOUBLE(24,4) NOT NULL DEFAULT 0,
		gross_profit DOUBLE(24,4) NOT NULL DEFAULT 0,
		inflows_total DOUBLE(24,4) NOT NULL DEFAULT 0,
		expenses_total DOUBLE(24,4) NOT NULL DEFAULT 0,
		withdraw_pct DOUBLE(10,4) NOT NULL DEFAULT 15,
		withdraw_base VARCHAR(24) NOT NULL DEFAULT 'SALES',
		withdraw_amount DOUBLE(24,4) NOT NULL DEFAULT 0,
		expected_cash DOUBLE(24,4) NOT NULL DEFAULT 0,
		counted_cash DOUBLE(24,4) NOT NULL DEFAULT 0,
		diff_cash DOUBLE(24,4) NOT NULL DEFAULT 0,
		invoices_count INT NOT NULL DEFAULT 0,
		notes TEXT NULL,
		fk_user INT NOT NULL DEFAULT 1,
		date_creation DATETIME NOT NULL,
		KEY idx_maxpos_close_date (entity, date_closure, terminal)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	// Purchases & Accounts Payable (Compras y Cuentas por Pagar)
	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_purchase (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		ref_purchase VARCHAR(64) NOT NULL,
		supplier_invoice VARCHAR(80) NOT NULL DEFAULT '',
		fk_soc INT NOT NULL DEFAULT 0,
		supplier_name VARCHAR(255) NOT NULL DEFAULT '',
		date_purchase DATE NOT NULL,
		date_due DATE NULL,
		pay_mode VARCHAR(32) NOT NULL DEFAULT 'CONTADO_CAJA',
		total_ht DOUBLE(24,4) NOT NULL DEFAULT 0,
		total_tva DOUBLE(24,4) NOT NULL DEFAULT 0,
		total_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		paid_amount DOUBLE(24,4) NOT NULL DEFAULT 0,
		status VARCHAR(20) NOT NULL DEFAULT 'PAGADA',
		notes TEXT NULL,
		fk_user INT NOT NULL DEFAULT 1,
		date_creation DATETIME NOT NULL,
		KEY idx_maxpos_pur_date (entity, date_purchase),
		KEY idx_maxpos_pur_soc (entity, fk_soc, status)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_purchase_line (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		fk_purchase INT NOT NULL,
		fk_product INT NOT NULL,
		product_ref VARCHAR(64) NOT NULL DEFAULT '',
		product_label VARCHAR(255) NOT NULL DEFAULT '',
		qty DOUBLE(24,4) NOT NULL DEFAULT 0,
		old_cost_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		new_cost_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		iva_tx DOUBLE(10,4) NOT NULL DEFAULT 0,
		new_detal_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		new_mayor_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		subtotal_ttc DOUBLE(24,4) NOT NULL DEFAULT 0,
		KEY idx_maxpos_purl_p (fk_purchase)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_purchase_payment (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		fk_purchase INT NOT NULL,
		date_pay DATE NOT NULL,
		amount DOUBLE(24,4) NOT NULL DEFAULT 0,
		pay_mode VARCHAR(32) NOT NULL DEFAULT 'CAJA',
		concept VARCHAR(255) NOT NULL DEFAULT '',
		fk_user INT NOT NULL DEFAULT 1,
		date_creation DATETIME NOT NULL,
		KEY idx_maxpos_purpay (fk_purchase)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	// Physical Stock Count & Shrinkage Log (Conteo Físico y Mermas)
	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_stock_count (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		date_count DATETIME NOT NULL,
		count_type VARCHAR(24) NOT NULL DEFAULT 'CONTEO',
		fk_product INT NOT NULL,
		product_ref VARCHAR(64) NOT NULL DEFAULT '',
		product_label VARCHAR(255) NOT NULL DEFAULT '',
		system_qty DOUBLE(24,4) NOT NULL DEFAULT 0,
		counted_qty DOUBLE(24,4) NOT NULL DEFAULT 0,
		diff_qty DOUBLE(24,4) NOT NULL DEFAULT 0,
		cost_unit DOUBLE(24,4) NOT NULL DEFAULT 0,
		diff_value DOUBLE(24,4) NOT NULL DEFAULT 0,
		reason VARCHAR(255) NOT NULL DEFAULT '',
		fk_user INT NOT NULL DEFAULT 1,
		KEY idx_maxpos_cnt_date (entity, date_count)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	// Cuaderno Contable Mensual (Capital del Negocio + Porcentaje 15% + Bold/Nequi/Efectivo/Base/Compras)
	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_ledger_month (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		ym CHAR(7) NOT NULL,
		initial_business_cash DOUBLE(24,2) NOT NULL DEFAULT 0,
		initial_pct_balance DOUBLE(24,2) NOT NULL DEFAULT 0,
		default_pct DOUBLE(10,4) NOT NULL DEFAULT 15,
		round_step INT NOT NULL DEFAULT 100,
		real_cash_held DOUBLE(24,2) NOT NULL DEFAULT 0,
		real_bold_held DOUBLE(24,2) NOT NULL DEFAULT 0,
		real_nequi_held DOUBLE(24,2) NOT NULL DEFAULT 0,
		real_base_held DOUBLE(24,2) NOT NULL DEFAULT 0,
		notes VARCHAR(255) NOT NULL DEFAULT '',
		tms TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		UNIQUE KEY uk_maxpos_lm (entity, ym)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	$db->query("CREATE TABLE IF NOT EXISTS ".MAIN_DB_PREFIX."maxpos_ledger_day (
		rowid INT AUTO_INCREMENT PRIMARY KEY,
		entity INT NOT NULL DEFAULT 1,
		date_entry DATE NOT NULL,
		base_caja DOUBLE(24,2) NOT NULL DEFAULT 0,
		sales_cash DOUBLE(24,2) NOT NULL DEFAULT 0,
		sales_bold DOUBLE(24,2) NOT NULL DEFAULT 0,
		sales_nequi DOUBLE(24,2) NOT NULL DEFAULT 0,
		sales_other DOUBLE(24,2) NOT NULL DEFAULT 0,
		sales_total DOUBLE(24,2) NOT NULL DEFAULT 0,
		purchases_total DOUBLE(24,2) NOT NULL DEFAULT 0,
		purchases_note VARCHAR(255) NOT NULL DEFAULT '',
		capital_adjust DOUBLE(24,2) NOT NULL DEFAULT 0,
		pct_rate DOUBLE(10,4) NOT NULL DEFAULT 15,
		pct_manual TINYINT(1) NOT NULL DEFAULT 0,
		pct_amount DOUBLE(24,2) NOT NULL DEFAULT 0,
		pct_expense DOUBLE(24,2) NOT NULL DEFAULT 0,
		pct_expense_concept VARCHAR(255) NOT NULL DEFAULT '',
		count_cash_business DOUBLE(24,2) NOT NULL DEFAULT 0,
		count_cash_drawer DOUBLE(24,2) NOT NULL DEFAULT 0,
		count_bold DOUBLE(24,2) NOT NULL DEFAULT 0,
		count_nequi DOUBLE(24,2) NOT NULL DEFAULT 0,
		notes VARCHAR(255) NOT NULL DEFAULT '',
		fk_user INT NOT NULL DEFAULT 1,
		tms TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		UNIQUE KEY uk_maxpos_ld (entity, date_entry),
		KEY idx_maxpos_ld_date (entity, date_entry)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

	// Migración segura para instalaciones previas de llx_maxpos_ledger_day
	$rCols = $db->query("SHOW COLUMNS FROM ".MAIN_DB_PREFIX."maxpos_ledger_day LIKE 'count_cash_business'");
	if ($rCols && $db->num_rows($rCols) === 0) {
		$db->query("ALTER TABLE ".MAIN_DB_PREFIX."maxpos_ledger_day
			ADD COLUMN count_cash_business DOUBLE(24,2) NOT NULL DEFAULT 0 AFTER pct_expense_concept,
			ADD COLUMN count_cash_drawer DOUBLE(24,2) NOT NULL DEFAULT 0 AFTER count_cash_business,
			ADD COLUMN count_bold DOUBLE(24,2) NOT NULL DEFAULT 0 AFTER count_cash_drawer,
			ADD COLUMN count_nequi DOUBLE(24,2) NOT NULL DEFAULT 0 AFTER count_bold");
	}
}

if (!function_exists('maxpos_find_mysqldump')) {
	function maxpos_find_mysqldump() {
		$candidates = (stripos(PHP_OS_FAMILY, 'Win') !== false)
			? ['C:\\xampp\\mysql\\bin\\mysqldump.exe', 'C:\\xampp\\mysql\\bin\\mariadb-dump.exe']
			: ['/usr/bin/mariadb-dump', '/usr/bin/mysqldump', '/usr/local/bin/mysqldump'];
		foreach ($candidates as $c) {
			if (is_file($c)) return $c;
		}
		return '';
	}
}

if (!function_exists('maxpos_ensure_daily_backup')) {
	/**
	 * Garantiza al menos 1 copia SQL automática diaria en documents/maxpos_backups/
	 * Conserva los últimos 14 respaldos automáticos diarios.
	 */
	function maxpos_ensure_daily_backup($force = false) {
		global $dolibarr_main_db_host, $dolibarr_main_db_port, $dolibarr_main_db_user, $dolibarr_main_db_pass, $dolibarr_main_db_name;
		if (!defined('DOL_DATA_ROOT')) return '';
		$bkpDir = DOL_DATA_ROOT.'/maxpos_backups';
		$fname = 'backup_auto_'.date('Ymd').'.sql';
		$target = $bkpDir.'/'.$fname;

		if (!$force && is_file($target) && filesize($target) > 1024) {
			return $fname;
		}
		try {
			if (!is_dir($bkpDir)) @mkdir($bkpDir, 0775, true);
			$dumpExe = maxpos_find_mysqldump();
			if (!$dumpExe || !is_dir($bkpDir)) return '';

			$dbHost = !empty($dolibarr_main_db_host) ? $dolibarr_main_db_host : '127.0.0.1';
			$dbPort = !empty($dolibarr_main_db_port) ? (int) $dolibarr_main_db_port : 3307;
			$dbUser = !empty($dolibarr_main_db_user) ? $dolibarr_main_db_user : 'root';
			$dbPass = isset($dolibarr_main_db_pass) ? (string) $dolibarr_main_db_pass : '';
			$dbName = !empty($dolibarr_main_db_name) ? $dolibarr_main_db_name : 'dolibarr';
			$passArg = ($dbPass !== '') ? ' --password='.escapeshellarg($dbPass) : '';

			$cmd = '"'.$dumpExe.'" --host='.escapeshellarg($dbHost).' --port='.$dbPort.' --user='.escapeshellarg($dbUser).$passArg.' --single-transaction --routines --triggers '.escapeshellarg($dbName).' --result-file="'.$target.'" 2>&1';
			$out = [];
			$ret = 0;
			@exec($cmd, $out, $ret);
			if ($ret === 0 && is_file($target) && filesize($target) > 1024) {
				$autos = glob($bkpDir.'/backup_auto_*.sql');
				if (is_array($autos) && count($autos) > 14) {
					sort($autos);
					$toDel = array_slice($autos, 0, count($autos) - 14);
					foreach ($toDel as $oldF) @unlink($oldF);
				}
				return $fname;
			}
		} catch (Throwable $e) {}
		return '';
	}
}
