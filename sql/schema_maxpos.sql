-- ============================================================================
-- MANO-FACTURA — Esquema SQL para Panel Admin & ERP (Max Ahorro Mayorista)
-- Compatible con Dolibarr 24.0+ (MariaDB / MySQL, prefijo por defecto: llx_)
-- ============================================================================

-- 1. Movimientos de Caja (Base inicial, Gastos, Ingresos, Retiros %)
CREATE TABLE IF NOT EXISTS llx_maxpos_cash_movement (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Cierres Oficiales de Caja (Cierre Z diario con utilidad bruta real y retiro %)
CREATE TABLE IF NOT EXISTS llx_maxpos_cash_closure (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Compras a Proveedores y Cuentas por Pagar (CxP)
CREATE TABLE IF NOT EXISTS llx_maxpos_purchase (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Detalle de Líneas de Compra (comparación costo anterior vs nuevo costo)
CREATE TABLE IF NOT EXISTS llx_maxpos_purchase_line (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Pagos y Abonos a Proveedores (CxP)
CREATE TABLE IF NOT EXISTS llx_maxpos_purchase_payment (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Conteo Físico de Inventario y Mermas
CREATE TABLE IF NOT EXISTS llx_maxpos_stock_count (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- Constantes recomendadas de Dolibarr para Autoservicio / Supermercado Colombia
-- (Multiprecios Detal/Mayorista + Permitir facturar sin stock / stock negativo)
-- ============================================================================
INSERT INTO llx_const (name, entity, value, type, visible) VALUES
('PRODUIT_MULTIPRICES', 1, '1', 'chaine', 0),
('PRODUIT_MULTIPRICES_LIMIT', 1, '2', 'chaine', 0),
('PRODUIT_MULTIPRICES_LABEL1', 1, 'Detal', 'chaine', 0),
('PRODUIT_MULTIPRICES_LABEL2', 1, 'Mayorista', 'chaine', 0),
('PRODUCT_PRICE_BASE_TYPE', 1, 'TTC', 'chaine', 0),
('STOCK_DISALLOW_NEGATIVE_TRANSFER', 1, '0', 'chaine', 0),
('STOCK_MUST_BE_ENOUGH_FOR_INVOICE', 1, '0', 'chaine', 0),
('TAKEPOS_PRODUCT_IN_STOCK', 1, '0', 'chaine', 0)
ON DUPLICATE KEY UPDATE value = VALUES(value);
