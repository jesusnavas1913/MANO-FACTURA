<?php
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', '1');
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', '1');
}

require '../../main.inc.php';
require_once __DIR__.'/init_db.php';

if (!$user->admin && !$user->hasRight('produit', 'creer')) {
	print '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Acceso restringido</title></head><body style="font-family:Arial,sans-serif;text-align:center;padding:60px;background:#f1f5f9;"><h2>🔒 Acceso solo para Administradores</h2><p>Tu usuario tiene perfil de <b>Cajero (solo TPV)</b>.</p><a href="'.DOL_URL_ROOT.'/takepos/index.php" style="display:inline-block;padding:10px 18px;background:#15803d;color:#fff;text-decoration:none;border-radius:7px;font-weight:700;">🛒 Volver al TPV (Caja)</a></body></html>';
	exit;
}

$token = newToken();
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$companyName = getDolGlobalString('MAIN_INFO_SOCIETE_NOM', 'Max Ahorro Mayorista');
$lanIps = [];
$hostIps = @gethostbynamel(gethostname());
if (is_array($hostIps)) {
	foreach ($hostIps as $ip) {
		if (preg_match('/^\d+\.\d+\.\d+\.\d+$/', $ip) && strpos($ip, '127.') !== 0 && strpos($ip, '169.254.') !== 0) {
			$lanIps[] = $ip;
		}
	}
}
$primaryLanIp = !empty($lanIps) ? $lanIps[0] : '';
$lanPosUrl = $primaryLanIp ? ('http://'.$primaryLanIp.DOL_URL_ROOT.'/takepos/index.php') : '';
$lanAdminUrl = $primaryLanIp ? ('http://'.$primaryLanIp.DOL_URL_ROOT.'/custom/maxpos/index.php') : '';
?><!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%23111111'/%3E%3Ctext x='50%25' y='54%25' dominant-baseline='middle' text-anchor='middle' fill='%23ffffff' font-family='Arial,sans-serif' font-weight='800' font-size='34'%3EM%3C/text%3E%3C/svg%3E">
<title>Administración y Caja — <?php echo dol_escape_htmltag($companyName); ?></title>
<style>
:root {
	--ink: #111111;
	--ink-soft: #27272a;
	--navy: #111111;
	--navy2: #18181b;
	--blue: #111111;
	--green: #111111;
	--green-soft: #f4f4f5;
	--amber: #52525b;
	--amber-soft: #f4f4f5;
	--red: #b91c1c;
	--red-soft: #fef2f2;
	--bg: #f5f5f7;
	--card: #ffffff;
	--border: #e4e4e7;
	--text: #111111;
	--muted: #71717a;
}
* { box-sizing: border-box; }
body {
	margin: 0;
	font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Arial, sans-serif;
	background: var(--bg);
	color: var(--text);
	font-size: 14px;
}

/* ==================== APP SHELL: SIDEBAR ORGANIZADO + ÁREA PRINCIPAL ==================== */
.app-shell {
	display: flex;
	min-height: 100vh;
}
.sidebar {
	width: 248px;
	flex-shrink: 0;
	background: #ffffff;
	border-right: 1px solid var(--border);
	display: flex;
	flex-direction: column;
	position: sticky;
	top: 0;
	height: 100vh;
	overflow-y: auto;
	z-index: 50;
}
.sb-brand {
	padding: 18px 18px 14px;
	border-bottom: 1px solid var(--border);
}
.sb-brand-name {
	font-size: 16px;
	font-weight: 900;
	letter-spacing: -0.2px;
	color: #111111;
}
.sb-brand-sub {
	font-size: 11.5px;
	color: var(--muted);
	margin-top: 2px;
	font-weight: 600;
}
.sb-nav {
	padding: 12px 10px;
	flex: 1 1 auto;
}
.sb-group-lbl {
	font-size: 10px;
	font-weight: 800;
	text-transform: uppercase;
	letter-spacing: 0.9px;
	color: #a1a1aa;
	padding: 10px 10px 5px;
}
.nav-tab {
	width: 100%;
	text-align: left;
	display: flex;
	align-items: center;
	justify-content: space-between;
	padding: 9px 11px;
	margin-bottom: 2px;
	font-size: 13.5px;
	font-weight: 600;
	color: #3f3f46;
	border: none;
	border-radius: 8px;
	background: transparent;
	cursor: pointer;
	transition: background 0.12s, color 0.12s;
}
.nav-tab:hover {
	background: #f4f4f5;
	color: #111111;
}
.nav-tab.active {
	background: #111111;
	color: #ffffff;
	font-weight: 700;
}
.sb-foot {
	padding: 12px;
	border-top: 1px solid var(--border);
	display: flex;
	flex-direction: column;
	gap: 6px;
}
.sb-pos-btn {
	display: block;
	text-align: center;
	background: #111111;
	color: #ffffff;
	text-decoration: none;
	padding: 10px 12px;
	border-radius: 8px;
	font-size: 13px;
	font-weight: 700;
	transition: background 0.12s;
}
.sb-pos-btn:hover { background: #27272a; }
.sb-erp-link {
	display: block;
	text-align: center;
	color: #71717a;
	text-decoration: none;
	font-size: 12px;
	font-weight: 600;
	padding: 5px;
	border-radius: 6px;
}
.sb-erp-link:hover { color: #111111; background: #f4f4f5; }

.main-area {
	flex: 1 1 auto;
	min-width: 0;
	display: flex;
	flex-direction: column;
}
.topbar {
	background: #ffffff;
	color: #111111;
	border-bottom: 1px solid var(--border);
	padding: 12px 24px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 10px;
	position: sticky;
	top: 0;
	z-index: 40;
}
.brand-title {
	font-size: 17px;
	font-weight: 800;
	letter-spacing: -0.2px;
	color: #111111;
}
.brand-sub {
	font-size: 12px;
	color: var(--muted);
}
.top-actions {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	align-items: center;
}

@media (max-width: 920px) {
	.app-shell { flex-direction: column; }
	.sidebar { width: 100%; height: auto; position: static; border-right: none; border-bottom: 1px solid var(--border); }
	.sb-nav { display: flex; flex-wrap: wrap; gap: 4px; padding: 8px; }
	.sb-group-lbl { display: none; }
	.nav-tab { width: auto; padding: 7px 10px; font-size: 12.5px; }
	.sb-foot { flex-direction: row; }
}

/* ==================== BOTONES MONOCROMÁTICOS LIMPIOS ==================== */
.btn {
	border: 1px solid transparent;
	border-radius: 7px;
	padding: 8px 14px;
	font-size: 13px;
	font-weight: 700;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	text-decoration: none;
	transition: background 0.12s, border-color 0.12s, color 0.12s, transform 0.08s;
}
.btn:active { transform: translateY(1px); }
.btn-primary,
.btn-green,
.btn-navy {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
.btn-primary:hover,
.btn-green:hover,
.btn-navy:hover {
	background: #27272a;
	border-color: #27272a;
}
.btn-light,
.btn-amber {
	background: #ffffff;
	color: #18181b;
	border: 1px solid #d4d4d8;
}
.btn-light:hover,
.btn-amber:hover {
	background: #f4f4f5;
	border-color: #111111;
}
.btn-red {
	background: #ffffff;
	color: #b91c1c;
	border: 1px solid #fecaca;
}
.btn-red:hover {
	background: #b91c1c;
	color: #ffffff;
	border-color: #b91c1c;
}
.btn-outline {
	background: #ffffff;
	border: 1px solid #d4d4d8;
	color: #18181b;
}
.btn-outline:hover { background: #f4f4f5; border-color: #111111; }
.btn-sm { padding: 5px 10px; font-size: 12px; border-radius: 6px; }

.container {
	max-width: 1360px;
	width: 100%;
	margin: 0 auto;
	padding: 20px 24px 44px;
}
.tab-pane { display: none; }
.tab-pane.active { display: block; }

.card {
	background: var(--card);
	border: 1px solid var(--border);
	border-radius: 10px;
	padding: 18px;
	margin-bottom: 16px;
	box-shadow: 0 1px 2px rgba(0,0,0,0.03);
}
.card-title {
	font-size: 15px;
	font-weight: 800;
	color: #111111;
	margin: 0 0 14px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 8px;
}

.kpi-grid {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(195px, 1fr));
	gap: 12px;
	margin-bottom: 16px;
}
.kpi,
.kpi.green,
.kpi.blue,
.kpi.amber,
.kpi.red {
	background: #ffffff;
	border: 1px solid var(--border);
	border-top: 3px solid #111111;
	border-radius: 9px;
	padding: 14px 15px;
}
.kpi.red { border-top-color: #b91c1c; }
.kpi-label {
	font-size: 11px;
	color: var(--muted);
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.4px;
}
.kpi-val {
	font-size: 24px;
	font-weight: 800;
	margin-top: 5px;
	color: #111111;
	font-variant-numeric: tabular-nums;
}
.kpi-sub {
	font-size: 12px;
	color: var(--muted);
	margin-top: 4px;
}

.night-steps {
	background: #ffffff;
	border: 1px solid #d4d4d8;
	border-left: 4px solid #111111;
	border-radius: 8px;
	padding: 11px 15px;
	margin-bottom: 14px;
	font-size: 13px;
	color: #27272a;
	display: flex;
	justify-content: space-between;
	align-items: center;
	flex-wrap: wrap;
	gap: 8px;
}

.toolbar {
	display: flex;
	gap: 8px;
	flex-wrap: wrap;
	align-items: center;
	margin-bottom: 12px;
}
input[type="text"], input[type="number"], input[type="date"], select, textarea {
	padding: 8px 10px;
	border: 1px solid #d4d4d8;
	border-radius: 7px;
	font-size: 13.5px;
	font-family: inherit;
	outline: none;
	background: #ffffff;
	color: #111111;
}
input:focus, select:focus, textarea:focus {
	border-color: #111111;
	box-shadow: 0 0 0 3px rgba(17,17,17,0.08);
}
.table-wrap {
	overflow-x: auto;
	border: 1px solid var(--border);
	border-radius: 8px;
}
table {
	width: 100%;
	border-collapse: collapse;
	font-size: 13px;
}
th {
	background: #fafafa;
	color: #52525b;
	text-align: left;
	padding: 10px 10px;
	border-bottom: 1px solid var(--border);
	font-size: 11.5px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.3px;
	white-space: nowrap;
}
td {
	padding: 9px 10px;
	border-bottom: 1px solid #f4f4f5;
	vertical-align: middle;
	color: #18181b;
}
tr:hover td { background: #fafafa; }
.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
.badge {
	display: inline-block;
	padding: 2px 8px;
	border-radius: 6px;
	font-size: 11px;
	font-weight: 700;
	border: 1px solid #e4e4e7;
}
.badge-green,
.badge-blue,
.badge-amber,
.badge-gray {
	background: #f4f4f5;
	color: #18181b;
	border-color: #e4e4e7;
}
.badge-red {
	background: #fef2f2;
	color: #991b1b;
	border-color: #fecaca;
}

.two-col {
	display: grid;
	grid-template-columns: 1.15fr 1fr;
	gap: 16px;
}
@media (max-width: 980px) {
	.two-col { grid-template-columns: 1fr; }
}

.pct-hero {
	background: #111111;
	color: #ffffff;
	border-radius: 10px;
	padding: 18px;
	margin-bottom: 16px;
	border: 1px solid #27272a;
}
.pct-hero-grid {
	display: grid;
	grid-template-columns: 1.2fr 1fr 1fr;
	gap: 12px;
	align-items: center;
	margin-top: 12px;
}
@media (max-width: 820px) {
	.pct-hero-grid { grid-template-columns: 1fr; }
}
.pct-box {
	background: #18181b;
	border: 1px solid #27272a;
	border-radius: 8px;
	padding: 12px;
	text-align: center;
}
.pct-box-big {
	font-size: 28px;
	font-weight: 900;
	margin-top: 4px;
	color: #ffffff;
	font-variant-numeric: tabular-nums;
}
.base-pills {
	display: flex;
	gap: 6px;
	flex-wrap: wrap;
	margin-top: 9px;
}
.base-pill {
	background: transparent;
	border: 1px solid #3f3f46;
	color: #d4d4d8;
	padding: 5px 10px;
	border-radius: 6px;
	font-size: 12px;
	font-weight: 700;
	cursor: pointer;
}
.base-pill:hover { border-color: #ffffff; color: #ffffff; }
.base-pill.active {
	background: #ffffff;
	color: #111111;
	border-color: #ffffff;
}
.pct-hero .btn-amber {
	background: #ffffff;
	color: #111111;
	border-color: #ffffff;
}
.pct-hero .btn-amber:hover {
	background: #e4e4e7;
}

.denom-grid {
	display: grid;
	grid-template-columns: repeat(4, 1fr);
	gap: 8px;
	margin-bottom: 10px;
}
@media (max-width: 640px) {
	.denom-grid { grid-template-columns: repeat(2, 1fr); }
}
.denom-item {
	background: #fafafa;
	border: 1px solid var(--border);
	border-radius: 7px;
	padding: 6px 8px;
}
.denom-item label {
	display: block;
	font-size: 11px;
	font-weight: 700;
	color: var(--muted);
	margin-bottom: 3px;
}
.denom-item input {
	width: 100%;
	padding: 5px 6px;
	font-size: 14px;
	font-weight: 700;
}

.modal-bg {
	display: none;
	position: fixed;
	inset: 0;
	background: rgba(9,9,11,0.58);
	backdrop-filter: blur(2px);
	z-index: 2000;
	align-items: center;
	justify-content: center;
	padding: 14px;
}
.modal-bg.open { display: flex; }
.modal-box {
	background: #ffffff;
	border: 1px solid #e4e4e7;
	border-radius: 12px;
	width: 100%;
	max-width: 820px;
	max-height: 94vh;
	display: flex;
	flex-direction: column;
	overflow: hidden;
	box-shadow: 0 20px 48px rgba(0,0,0,0.28);
	position: relative;
	z-index: 2001;
}
.modal-box.sm { max-width: 500px; }
.modal-head {
	background: #111111;
	color: #ffffff;
	padding: 13px 18px;
	display: flex;
	justify-content: space-between;
	align-items: center;
	font-size: 15px;
	font-weight: 700;
	flex-shrink: 0;
}
.modal-close {
	background: transparent;
	border: none;
	color: #ffffff;
	font-size: 22px;
	cursor: pointer;
	line-height: 1;
	opacity: 0.8;
}
.modal-close:hover { opacity: 1; }
.modal-body {
	padding: 16px 18px;
	overflow-y: auto;
	flex: 1 1 auto;
	min-height: 0;
}
.modal-body input, .modal-body select, .modal-body textarea {
	background: #ffffff !important;
	color: #111111 !important;
	pointer-events: auto !important;
	user-select: text !important;
	-webkit-user-select: text !important;
	opacity: 1 !important;
}
.modal-foot {
	padding: 12px 18px;
	border-top: 1px solid var(--border);
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	background: #fafafa;
	flex-shrink: 0;
}
.pm-err {
	display: none;
	background: #fef2f2;
	border: 1px solid #fecaca;
	color: #991b1b;
	border-radius: 7px;
	padding: 9px 12px;
	font-weight: 700;
	font-size: 13px;
	margin-bottom: 12px;
}
.pm-err.open { display: block; }
.form-grid {
	display: grid;
	grid-template-columns: repeat(2, 1fr);
	gap: 12px;
}
.form-grid-3 {
	display: grid;
	grid-template-columns: repeat(3, 1fr);
	gap: 12px;
}
@media (max-width: 640px) {
	.form-grid, .form-grid-3 { grid-template-columns: 1fr; }
}
.field label {
	display: block;
	font-size: 12px;
	font-weight: 700;
	color: #3f3f46;
	margin-bottom: 4px;
}
.field input, .field select { width: 100%; }
.field-row {
	display: flex;
	gap: 6px;
}
.field-row input { flex: 1; }
.price-panel {
	background: #fafafa;
	border: 1px solid #d4d4d8;
	border-radius: 8px;
	padding: 12px;
	margin-top: 12px;
}
.margin-tag {
	font-size: 11px;
	font-weight: 700;
	color: #52525b;
	margin-top: 3px;
}
#toast {
	position: fixed;
	bottom: 18px;
	right: 18px;
	z-index: 3000;
	background: #111111;
	color: #ffffff;
	padding: 11px 16px;
	border-radius: 8px;
	font-weight: 700;
	box-shadow: 0 10px 26px rgba(0,0,0,0.28);
	display: none;
	max-width: 420px;
}
#toast.err { background: #b91c1c; }
#toast.ok { background: #111111; }
.pagination {
	display: flex;
	justify-content: space-between;
	align-items: center;
	margin-top: 10px;
	flex-wrap: wrap;
	gap: 8px;
}
@media print {
	.sidebar, .topbar, .no-print { display: none !important; }
	body { background: #fff; }
	.card { box-shadow: none; border: 1px solid #ccc; }
	.xl-wrap { max-height: none !important; overflow: visible !important; }
}

/* ==================== CUADRÍCULA TIPO EXCEL (CUADERNO CONTABLE) ==================== */
.xl-wrap {
	border: 1px solid #a1a1aa;
	border-radius: 8px;
	overflow: auto;
	max-height: 68vh;
	background: #ffffff;
}
table.xl-grid {
	width: 100%;
	border-collapse: collapse;
	font-size: 12.5px;
	background: #ffffff;
}
table.xl-grid th,
table.xl-grid td {
	border: 1px solid #d4d4d8;
	padding: 0;
	white-space: nowrap;
}
table.xl-grid thead th {
	position: sticky;
	top: 0;
	z-index: 6;
	background: #111111;
	color: #ffffff;
	padding: 6px 7px;
	font-size: 11px;
	font-weight: 700;
	text-transform: uppercase;
	letter-spacing: 0.25px;
	text-align: center;
}
table.xl-grid thead tr.xl-grp-row th {
	top: 0;
	background: #27272a;
	font-size: 10.5px;
	padding: 4px 6px;
	border-bottom: 1px solid #52525b;
}
table.xl-grid thead tr.xl-col-row th {
	top: 24px;
}
table.xl-grid tr.xl-init-row td {
	background: #f4f4f5;
	font-weight: 700;
}
table.xl-grid tr.xl-weekend td {
	background: #fafafa;
}
table.xl-grid tr.xl-today td.xl-day-cell {
	background: #111111;
	color: #ffffff;
}
table.xl-grid tr.xl-today td.xl-day-cell .xl-dow { color: #d4d4d8; }
table.xl-grid tr.xl-today td.xl-day-cell .xl-tpv-mini {
	background: #ffffff;
	color: #111111;
	border-color: #ffffff;
}
table.xl-grid tr:hover td {
	background-color: #f8fafc;
}
table.xl-grid tr.xl-tot-row td {
	position: sticky;
	bottom: 0;
	z-index: 5;
	background: #111111 !important;
	color: #ffffff !important;
	font-weight: 800;
	padding: 7px 7px;
	border-color: #27272a;
}
td.xl-day-cell {
	padding: 2px 6px !important;
	background: #f4f4f5;
	font-weight: 700;
	color: #111111;
	min-width: 92px;
}
.xl-day-inner {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 4px;
}
.xl-dow {
	font-size: 10.5px;
	font-weight: 600;
	color: #71717a;
}
.xl-tpv-mini {
	border: 1px solid #d4d4d8;
	background: #ffffff;
	color: #111111;
	font-size: 9.5px;
	font-weight: 800;
	padding: 1px 5px;
	border-radius: 4px;
	cursor: pointer;
	line-height: 1.3;
}
.xl-tpv-mini:hover {
	background: #111111;
	color: #ffffff;
	border-color: #111111;
}
input.xl-in {
	width: 100%;
	min-width: 74px;
	height: 30px;
	border: none;
	background: transparent;
	padding: 3px 6px;
	font-family: inherit;
	font-size: 12.5px;
	color: #111111;
	text-align: right;
	outline: none;
	box-sizing: border-box;
}
input.xl-in.xl-txt {
	text-align: left;
	min-width: 125px;
}
input.xl-in.xl-pct-manual {
	color: #1d4ed8;
	font-weight: 700;
}
input.xl-in:focus {
	background: #ffffff;
	box-shadow: inset 0 0 0 2px #111111;
}
td.xl-calc {
	padding: 4px 7px !important;
	text-align: right;
	background: #f4f4f5;
	font-weight: 700;
	color: #111111;
	min-width: 96px;
}
td.xl-bal {
	padding: 4px 8px !important;
	text-align: right;
	background: #ececef;
	font-weight: 900;
	color: #111111;
	min-width: 108px;
}
td.xl-bal.xl-dim, td.xl-calc.xl-dim {
	color: #a1a1aa;
	font-weight: 400;
}
td.xl-bal.xl-neg { color: #b91c1c; }
.xl-save-pill {
	font-size: 11.5px;
	font-weight: 700;
	padding: 3px 9px;
	border-radius: 99px;
	background: #f4f4f5;
	color: #52525b;
	border: 1px solid #d4d4d8;
}
.xl-save-pill.ok { background: #111111; color: #ffffff; border-color: #111111; }
</style>
</head>
<body>

<div class="app-shell">
	<aside class="sidebar">
		<div class="sb-brand">
			<div class="sb-brand-name"><?php echo dol_escape_htmltag($companyName); ?></div>
			<div class="sb-brand-sub">Administración &amp; Control</div>
		</div>
		<nav class="sb-nav">
			<div class="sb-group-lbl">Caja y Ventas</div>
			<button class="nav-tab" data-tab="tab-closure" data-title="Cierre de Caja (Noche)" onclick="switchTab('tab-closure')">Cierre de Caja</button>
			<button class="nav-tab" data-tab="tab-ledger" data-title="Cuaderno Contable (Capital y Porcentaje)" onclick="switchTab('tab-ledger')">Cuaderno Contable</button>
			<button class="nav-tab" data-tab="tab-invoices" data-title="Facturas Emitidas" onclick="switchTab('tab-invoices')">Facturas</button>
			<button class="nav-tab" data-tab="tab-monthly" data-title="Reporte por Fechas y Mes" onclick="switchTab('tab-monthly')">Reportes</button>
			<button class="nav-tab" data-tab="tab-customers" data-title="Clientes y Cartera (Fiado)" onclick="switchTab('tab-customers')">Clientes y Fiado</button>

			<div class="sb-group-lbl">Inventario</div>
			<button class="nav-tab active" data-tab="tab-products" data-title="Productos, Costos y Precios" onclick="switchTab('tab-products')">Productos y Precios</button>
			<button class="nav-tab" data-tab="tab-purchases" data-title="Compras y Proveedores" onclick="switchTab('tab-purchases')">Compras y CxP</button>
			<button class="nav-tab" data-tab="tab-inventory" data-title="Conteo Físico y Kardex" onclick="switchTab('tab-inventory')">Conteo y Kardex</button>

			<div class="sb-group-lbl">Sistema</div>
			<button class="nav-tab" data-tab="tab-bot" data-title="Bot WhatsApp IA (Cotizador en Vivo)" onclick="switchTab('tab-bot')" style="display:flex;align-items:center;justify-content:space-between;"><span>Bot WhatsApp IA</span><span id="sb-bot-dot" style="width:8px;height:8px;border-radius:50%;background:#a1a1aa;display:inline-block;"></span></button>
			<button class="nav-tab" data-tab="tab-security" data-title="Negocio, Impresora y Backups" onclick="switchTab('tab-security')">Negocio e Impresora</button>
		</nav>
		<div class="sb-foot">
			<div id="sb-backup-status" style="font-size:11px;font-weight:700;color:#52525b;text-align:center;padding:3px 6px;border-radius:6px;background:#f4f4f5;cursor:pointer;" onclick="switchTab('tab-security')" title="Copia de seguridad automática diaria">Backup: revisando...</div>
			<a class="sb-pos-btn" href="<?php echo DOL_URL_ROOT; ?>/takepos/index.php">← Volver a Caja</a>
			<a class="sb-erp-link" href="<?php echo DOL_URL_ROOT; ?>/index.php">Dolibarr ERP</a>
		</div>
	</aside>

	<div class="main-area">
		<header class="topbar">
			<div>
				<div class="brand-title" id="page-section-title">Productos, Costos y Precios</div>
				<div class="brand-sub"><?php echo dol_escape_htmltag($companyName); ?> · Hoy <?php echo dol_escape_htmltag($today); ?></div>
			</div>
			<div class="top-actions">
				<button type="button" class="btn btn-light btn-sm" onclick="switchTab('tab-closure')">Cierre Nocturno</button>
				<button type="button" class="btn btn-light btn-sm" onclick="switchTab('tab-ledger')">Cuaderno</button>
				<button type="button" class="btn btn-light btn-sm" onclick="switchTab('tab-invoices')">Facturas Hoy</button>
				<a class="btn btn-primary btn-sm" href="<?php echo DOL_URL_ROOT; ?>/takepos/index.php">Ir a Caja</a>
			</div>
		</header>

		<div class="container">

	<!-- ==================== TAB 1: PRODUCTOS Y PRECIOS ==================== -->
	<div id="tab-products" class="tab-pane active">
		<div class="card">
			<div class="card-title">
				<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
					<span>Catálogo de Productos</span>
					<span class="badge badge-blue" style="font-size:12px;padding:4px 9px;">🏷️ Lista 1: DETAL</span>
					<span class="badge badge-green" style="font-size:12px;padding:4px 9px;">⭐ Lista 2: MAYORISTA</span>
				</div>
				<div style="display:flex;gap:8px;flex-wrap:wrap;">
					<button type="button" class="btn btn-light" onclick="openMarginCalcModal()" title="Indicador y calculadora de porcentajes estilo tienda (÷ 0,80 · ÷ 0,85)">Calculadora % (÷0,80)</button>
					<button type="button" class="btn btn-light" onclick="openExcelModal('export')">Exportar Excel</button>
					<button type="button" class="btn btn-light" onclick="openExcelModal('import')">Importar Excel</button>
					<button type="button" class="btn btn-light" onclick="openLabelsForCurrentFilter()">Habladores</button>
					<button type="button" class="btn btn-light" onclick="openBulkModal()">Ajuste Masivo %</button>
					<button type="button" class="btn btn-primary" onclick="this.blur(); openProductModal(null);">+ Nuevo Producto</button>
				</div>
			</div>
			<div id="prod-audit-strip" style="display:none;margin-bottom:10px;padding:8px 12px;background:#fafafa;border:1px solid #e4e4e7;border-radius:8px;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;font-size:12px;">
				<div id="prod-audit-pills" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;"></div>
				<span style="color:#71717a;font-size:11.5px;">Clic en una alerta para filtrar al instante</span>
			</div>
			<div class="toolbar">
				<input type="text" id="prod-q" style="flex:1;min-width:220px;" placeholder="Escanea código de barras o escribe nombre / código...">
				<select id="prod-group-filter" style="min-width:185px;">
					<option value="0">Todos los grupos</option>
				</select>
				<select id="prod-audit-filter" style="min-width:190px;" onchange="loadProducts(1)">
					<option value="">Filtro contable: Todos</option>
					<option value="loss">Con pérdida (Precio &lt; Costo)</option>
					<option value="no_cost">Sin costo ($ 0)</option>
					<option value="neg_stock">Stock negativo</option>
				</select>
				<label style="display:inline-flex;align-items:center;gap:5px;font-weight:700;font-size:13px;cursor:pointer;">
					<input type="checkbox" id="prod-only-kg"> Solo pesables (kg)
				</label>
				<button class="btn btn-primary" onclick="loadProducts(1)">Buscar</button>
			</div>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Ref</th>
							<th>Código Barras</th>
							<th>Producto</th>
							<th>Categoría</th>
							<th class="num">Costo</th>
							<th class="num" style="background:#f4f4f5;color:#111111;">Lista 1 (Detal)</th>
							<th class="num" style="background:#18181b;color:#ffffff;">Lista 2 (Mayorista)</th>
							<th class="num">Mínimo</th>
							<th class="num">IVA</th>
							<th>Und</th>
							<th class="num">Stock</th>
							<th>Acción</th>
						</tr>
					</thead>
					<tbody id="prod-tbody">
						<tr><td colspan="12" style="text-align:center;padding:24px;color:#64748b;">Cargando productos...</td></tr>
					</tbody>
				</table>
			</div>
			<div class="pagination">
				<span id="prod-count-info" style="font-weight:700;color:#475569;"></span>
				<div style="display:flex;gap:6px;">
					<button class="btn btn-light btn-sm" id="prod-prev" onclick="changeProdPage(-1)">◀ Anterior</button>
					<span id="prod-page-info" style="padding:5px 8px;font-weight:700;"></span>
					<button class="btn btn-light btn-sm" id="prod-next" onclick="changeProdPage(1)">Siguiente ▶</button>
				</div>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: COMPRAS, COSTOS, PROVEEDORES Y CxP ==================== -->
	<div id="tab-purchases" class="tab-pane">
		<div class="card">
			<div class="card-title">
				<span>🚚 Ingreso de Factura de Compra (Actualiza Costos, Precios y Stock)</span>
				<button class="btn btn-primary btn-sm" onclick="openSupplierModal(null)">➕ Nuevo Proveedor</button>
			</div>
			<div class="form-grid-3" style="margin-bottom:10px;">
				<div class="field">
					<label>Proveedor</label>
					<select id="pur-supplier"></select>
				</div>
				<div class="field">
					<label>N° Factura del Proveedor</label>
					<input type="text" id="pur-sup-inv" placeholder="Ej: FE-12345">
				</div>
				<div class="field">
					<label>Fecha de Compra</label>
					<input type="date" id="pur-date" value="<?php echo $today; ?>">
				</div>
			</div>
			<div class="form-grid-3" style="margin-bottom:10px;">
				<div class="field">
					<label>Forma de Pago</label>
					<select id="pur-pay-mode" onchange="togglePurCreditFields()">
						<option value="CONTADO_CAJA">💵 Contado (Sale de Caja de hoy)</option>
						<option value="CONTADO_BANCO">🏦 Contado (Banco / Transferencia)</option>
						<option value="CREDITO">📝 Crédito (Cuenta por Pagar CxP)</option>
					</select>
				</div>
				<div class="field">
					<label>Observaciones</label>
					<input type="text" id="pur-notes" placeholder="Opcional...">
				</div>
				<div class="field" style="display:flex;align-items:flex-end;justify-content:flex-end;">
					<div style="text-align:right;">
						<div style="font-size:11px;font-weight:700;color:#64748b;">TOTAL COMPRA</div>
						<div id="pur-total-display" style="font-size:24px;font-weight:900;color:var(--navy);">$ 0</div>
					</div>
				</div>
			</div>
			<div id="pur-credit-wrap" class="form-grid" style="display:none;margin-bottom:10px;background:#fff7ed;padding:10px;border-radius:8px;border:1px solid #fed7aa;">
				<div class="field">
					<label>Fecha de Vencimiento (Crédito)</label>
					<input type="date" id="pur-due" value="<?php echo date('Y-m-d', strtotime('+15 days')); ?>">
				</div>
				<div class="field">
					<label>Abono inicial (COP, 0 si queda todo a crédito)</label>
					<input type="number" id="pur-initial-paid" value="0" min="0" step="100">
				</div>
			</div>

			<div style="position:relative;margin-bottom:10px;">
				<input type="text" id="pur-prod-q" style="width:100%;" placeholder="🔍 Escanea código de barras o escribe nombre/código del producto comprado y pulsa Enter..." oninput="searchPurchaseProduct(false)" onkeydown="if(event.key==='Enter'){event.preventDefault();searchPurchaseProduct(true);}">
				<div id="pur-prod-results" style="position:absolute;left:0;right:0;z-index:50;box-shadow:0 6px 18px rgba(0,0,0,0.18);border-radius:6px;overflow:hidden;"></div>
			</div>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Ref</th>
							<th>Producto</th>
							<th>Cant.</th>
							<th class="num">Costo Ant.</th>
							<th>Costo Nuevo (c/IVA)</th>
							<th>Nuevo Detal</th>
							<th>Nuevo Mayor.</th>
							<th class="num">Subtotal</th>
							<th>Acción</th>
						</tr>
					</thead>
					<tbody id="pur-cart-tbody">
						<tr><td colspan="9" style="text-align:center;color:#64748b;padding:18px;">Escanea o busca productos arriba para ingresar una compra y actualizar costos/stock.</td></tr>
					</tbody>
				</table>
			</div>
			<div style="margin-top:12px;display:flex;justify-content:flex-end;">
				<button class="btn btn-green" onclick="submitPurchase()">💾 Guardar Compra, Sumar Stock y Actualizar Costos</button>
			</div>
		</div>

		<div class="two-col">
			<div class="card">
				<div class="card-title">
					<span>📑 Historial de Compras &amp; Cuentas por Pagar (Deuda: <span id="cxp-total-debt" style="color:#dc2626;">$ 0</span>)</span>
					<select id="pur-filter-status" onchange="loadPurchasesList()">
						<option value="">Todas</option>
						<option value="PENDIENTE">Solo Pendientes (CxP)</option>
						<option value="PAGADA">Solo Pagadas</option>
					</select>
				</div>
				<div class="table-wrap">
					<table>
						<thead>
							<tr>
								<th>Ref</th>
								<th>Fecha</th>
								<th>Proveedor</th>
								<th>Pago</th>
								<th class="num">Total</th>
								<th class="num">Pagado</th>
								<th class="num">Saldo</th>
								<th>Estado</th>
								<th>Acción</th>
							</tr>
						</thead>
						<tbody id="pur-history-tbody"></tbody>
					</table>
				</div>
			</div>

			<div class="card">
				<div class="card-title">
					<span>🏭 Proveedores</span>
					<input type="text" id="sup-q" placeholder="Buscar proveedor..." oninput="loadSuppliersList()">
				</div>
				<div class="table-wrap" style="max-height:420px;overflow-y:auto;">
					<table>
						<thead>
							<tr>
								<th>Proveedor</th>
								<th>NIT</th>
								<th>Teléfono</th>
								<th class="num">Por Pagar</th>
								<th></th>
							</tr>
						</thead>
						<tbody id="sup-tbody"></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: CLIENTES Y CARTERA (FIADO) ==================== -->
	<div id="tab-customers" class="tab-pane">
		<div class="kpi-grid">
			<div class="kpi red">
				<div class="kpi-label">Total Cartera por Cobrar (Fiado)</div>
				<div class="kpi-val" id="cxc-total-owed">$ 0</div>
				<div class="kpi-sub">Facturas a crédito pendientes de pago</div>
			</div>
			<div class="kpi blue">
				<div class="kpi-label">Cómo vender a Crédito en el TPV</div>
				<div class="kpi-val" style="font-size:15px;margin-top:6px;">Selecciona el Cliente → Cobrar → 📝 Crédito / Fiado</div>
				<div class="kpi-sub">El cliente aparece automáticamente aquí para cobrar abonos</div>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>Cartera Pendiente (Cuentas por Cobrar / Unir Créditos)</span>
				<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<select id="cxc-cust-filter" onchange="renderReceivablesTable()" style="min-width:210px;">
						<option value="0">Todos los clientes</option>
					</select>
					<button type="button" class="btn btn-light btn-sm" onclick="loadReceivablesList()">Actualizar</button>
				</div>
			</div>

			<div id="cxc-merge-bar" style="display:none;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 12px;background:#f4f4f5;border:1.5px solid #111111;border-radius:8px;margin-bottom:10px;font-size:12.5px;">
				<div id="cxc-merge-info"></div>
				<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
					<label style="display:inline-flex;align-items:center;gap:5px;font-weight:700;cursor:pointer;">
						<input type="checkbox" id="cxc-merge-group" checked> Agrupar productos iguales
					</label>
					<button type="button" id="cxc-merge-btn" class="btn btn-primary btn-sm" onclick="mergeSelectedCreditInvoices()">Unir en 1 sola factura</button>
				</div>
			</div>

			<div id="cxc-merged-result" style="display:none;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 12px;background:#f0fdf4;border:1px solid #15803d;color:#14532d;border-radius:8px;margin-bottom:10px;font-size:13px;"></div>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th style="width:36px;text-align:center;"><input type="checkbox" id="cxc-select-all" onchange="toggleCxcSelectAll(this.checked)" title="Seleccionar facturas del cliente"></th>
							<th>Factura</th>
							<th>Fecha / Mora</th>
							<th>Cliente</th>
							<th class="num">Total</th>
							<th class="num">Abonado</th>
							<th class="num">Saldo Pendiente</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody id="cxc-tbody"></tbody>
				</table>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>👥 Directorio de Clientes (Detal / Mayorista / Cupo Crédito)</span>
				<div style="display:flex;gap:8px;">
					<input type="text" id="cust-q" placeholder="Buscar cliente o NIT..." oninput="loadCustomersList()">
					<button class="btn btn-green btn-sm" onclick="openCustomerModal(null)">➕ Nuevo Cliente</button>
				</div>
			</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Cliente</th>
							<th>NIT / Cédula</th>
							<th>Teléfono</th>
							<th>Lista Precios</th>
							<th class="num">Cupo Crédito</th>
							<th class="num">Debe Hoy</th>
							<th>Acción</th>
						</tr>
					</thead>
					<tbody id="cust-tbody"></tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: CONTEO FÍSICO, MERMAS Y KARDEX ==================== -->
	<div id="tab-inventory" class="tab-pane">
		<div class="card">
			<div class="card-title">📱 Conteo Físico de Inventario (Estilo SGC Conteo) y Registro de Mermas</div>
			<div class="form-grid-3" style="margin-bottom:10px;">
				<div class="field">
					<label>Modo de Operación</label>
					<select id="cnt-type" onchange="renderCountCart()">
						<option value="CONTEO">📋 Conteo Físico (fija existencia real contada)</option>
						<option value="MERMA">⚠️ Merma / Daño / Vencido (descuenta unidades)</option>
					</select>
				</div>
				<div class="field">
					<label>Motivo / Zona</label>
					<input type="text" id="cnt-reason" placeholder="Ej: Conteo pasillo abarrotes / producto vencido">
				</div>
				<div class="field">
					<label>Escanear Código de Barras / Ref (Enter agrega)</label>
					<div class="field-row">
						<input type="text" id="cnt-scan-q" placeholder="Escanea con pistola o escribe..." onkeydown="if(event.key==='Enter'){event.preventDefault();scanForStockCount();}">
						<button class="btn btn-primary btn-sm" onclick="scanForStockCount()">Agregar</button>
					</div>
				</div>
			</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Ref</th>
							<th>Producto</th>
							<th class="num">Stock Sistema</th>
							<th>Cant. Contada / Merma</th>
							<th class="num">Diferencia</th>
							<th class="num">Impacto Costo</th>
							<th></th>
						</tr>
					</thead>
					<tbody id="cnt-cart-tbody">
						<tr><td colspan="7" style="text-align:center;color:#64748b;padding:16px;">Escanea productos con la pistola o escribe el código arriba para iniciar conteo o merma.</td></tr>
					</tbody>
				</table>
			</div>
			<div style="margin-top:10px;display:flex;justify-content:flex-end;">
				<button class="btn btn-green" onclick="submitStockCount()">✅ Aplicar Ajuste al Inventario</button>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>🔎 Kardex por Producto (Historial de Entradas, Ventas y Ajustes)</span>
				<div style="display:flex;gap:6px;">
					<input type="text" id="kdx-q" placeholder="Código barras, ref o nombre..." onkeydown="if(event.key==='Enter'){event.preventDefault();loadKardex(0);}">
					<button class="btn btn-primary btn-sm" onclick="loadKardex(0)">Ver Kardex</button>
				</div>
			</div>
			<div id="kdx-header" style="margin-bottom:10px;padding:8px 10px;background:#f8fafc;border-radius:6px;border:1px solid #dbe2ea;font-size:13px;">Busca un producto arriba o haz clic en <b>Kardex</b> en la pestaña Productos.</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Fecha y Hora</th>
							<th>Tipo</th>
							<th class="num">Cantidad</th>
							<th class="num">Costo Base</th>
							<th>Concepto / Documento</th>
							<th>Usuario</th>
						</tr>
					</thead>
					<tbody id="kdx-tbody"></tbody>
				</table>
			</div>
		</div>

		<div class="card">
			<div class="card-title">📜 Historial de Conteos Físicos y Mermas</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Fecha</th>
							<th>Tipo</th>
							<th>Producto</th>
							<th class="num">Sistema</th>
							<th class="num">Contado</th>
							<th class="num">Diferencia</th>
							<th class="num">Valor</th>
							<th>Motivo</th>
						</tr>
					</thead>
					<tbody id="cnt-history-tbody"></tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: NEGOCIO, CAJEROS Y COPIAS DE SEGURIDAD ==================== -->
	<div id="tab-security" class="tab-pane">
		<div class="card">
			<div class="card-title">
				<span>🏪 Datos del Negocio (se imprimen en Tirilla 80mm y Factura Normal Tamaño Carta)</span>
				<button type="button" class="btn btn-green btn-sm" onclick="saveStoreInfo()">💾 Guardar Datos del Negocio</button>
			</div>
			<div class="form-grid-3" style="margin-bottom:10px;">
				<div class="field"><label>Nombre Comercial *</label><input type="text" id="st-name" placeholder="Ej: Max Ahorro Mayorista"></div>
				<div class="field"><label>NIT / Cédula</label><input type="text" id="st-nit" placeholder="Ej: 901.234.567-8"></div>
				<div class="field"><label>Teléfono / WhatsApp</label><input type="text" id="st-phone" placeholder="Ej: 310 555 1234"></div>
			</div>
			<div class="form-grid-3" style="margin-bottom:10px;">
				<div class="field"><label>Dirección</label><input type="text" id="st-address" placeholder="Ej: Calle 10 # 20-30"></div>
				<div class="field"><label>Ciudad / Municipio</label><input type="text" id="st-town" placeholder="Ej: Bogotá / Medellín / Cali"></div>
				<div class="field"><label>Correo electrónico</label><input type="text" id="st-email" placeholder="Ej: ventas@maxahorro.com"></div>
			</div>
			<div class="form-grid-3">
				<div class="field"><label>Régimen Tributario</label><input type="text" id="st-regime" placeholder="Ej: Responsable de IVA / No Responsable de IVA"></div>
				<div class="field"><label>Mensaje Pie de Tirilla / Factura</label><input type="text" id="st-footer" placeholder="Ej: Gracias por su compra en Max Ahorro Mayorista"></div>
				<div class="field"><label>Datos de Pago (Nequi / Bancolombia / Daviplata)</label><input type="text" id="st-qrnote" placeholder="Ej: Nequi 310-555-1234 · Ahorros Bancolombia 123-456789"></div>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>🖨️ Impresora Térmica Directa (ESC/POS — Sin ventana, Corte Automático, Cero desperdicio de rollo)</span>
				<div style="display:flex;gap:8px;flex-wrap:wrap;">
					<button type="button" class="btn btn-light btn-sm" onclick="loadThermalPrinterConfig()">🔄 Detectar Impresoras</button>
					<button type="button" class="btn btn-primary btn-sm" onclick="testThermalPrinter()">🧪 Probar Impresión Corta</button>
					<button type="button" class="btn btn-green btn-sm" onclick="saveThermalPrinterConfig()">💾 Guardar Impresora</button>
				</div>
			</div>
			<div class="form-grid-3" style="margin-bottom:8px;">
				<div class="field">
					<label>Impresora Térmica Instalada en Windows</label>
					<select id="pr-name"></select>
				</div>
				<div class="field">
					<label>Ancho del Rollo de Papel</label>
					<select id="pr-cols">
						<option value="48">80 mm (48 columnas — Estándar POS-80C)</option>
						<option value="42">80 mm compacto (42 columnas)</option>
						<option value="32">58 mm (32 columnas — Mini térmica)</option>
					</select>
				</div>
				<div class="field">
					<label>Modo de Impresión en Caja (Av Pág)</label>
					<select id="pr-enabled">
						<option value="1">⚡ Impresión Directa ESC/POS (Recomendado — Instantánea)</option>
						<option value="0">🖨️ Ventana de impresión del navegador</option>
					</select>
				</div>
			</div>
			<div style="display:flex;gap:20px;flex-wrap:wrap;align-items:center;font-size:13px;">
				<label style="display:flex;align-items:center;gap:6px;font-weight:700;cursor:pointer;">
					<input type="checkbox" id="pr-cut" checked> ✂️ Corte automático de papel al terminar el ticket
				</label>
				<label style="display:flex;align-items:center;gap:6px;font-weight:700;cursor:pointer;">
					<input type="checkbox" id="pr-drawer"> 💵 Abrir cajón monedero al imprimir (RJ11)
				</label>
				<span id="pr-status" style="color:#475569;font-size:12px;"></span>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>Servidor Local y Red del Negocio (100% Gratis · Funciona Sin Internet)</span>
				<span class="badge badge-green">Activo en este PC</span>
			</div>
			<div class="form-grid-3" style="margin-bottom:8px;">
				<div class="field">
					<label>Modo de Operación y Base de Datos</label>
					<input type="text" readonly value="Local Offline · Apache + MariaDB (Puerto 3307) · $ 0/mes">
				</div>
				<div class="field">
					<label>Dirección en este PC Principal</label>
					<input type="text" readonly value="http://localhost<?php echo dol_escape_htmltag(DOL_URL_ROOT); ?>/takepos/index.php">
				</div>
				<div class="field">
					<label>Dirección Wi-Fi / Red Local (otras cajas o celular)</label>
					<div class="field-row">
						<input type="text" id="lan-pos-url" readonly value="<?php echo dol_escape_htmltag($lanPosUrl ?: 'Conecta el PC a un Wi-Fi o cable de red'); ?>">
						<?php if ($lanPosUrl): ?>
						<button type="button" class="btn btn-light btn-sm" onclick="copyLanUrl()">Copiar</button>
						<?php endif; ?>
					</div>
				</div>
			</div>
			<div style="font-size:12.5px;color:#52525b;line-height:1.55;">
				<b>Ventajas:</b> Nunca se detiene si se cae el internet, la impresora <b>POS-80C</b> y la báscula funcionan al instante y no pagas servidores mensuales.
				Para que arranque solo al encender el PC ejecuta <code>ACTIVAR_ARRANQUE_AUTOMATICO.bat</code> en tu carpeta <code>mano factura</code>.
				<?php if ($lanAdminUrl): ?>
				· Panel Admin en red local: <code><?php echo dol_escape_htmltag($lanAdminUrl); ?></code>
				<?php endif; ?>
			</div>
		</div>

		<div class="two-col">
			<div class="card">
				<div class="card-title">👤 Crear Usuario Cajero (Solo TPV) o Administrador</div>
				<div class="form-grid" style="margin-bottom:10px;">
					<div class="field">
						<label>Usuario (login) *</label>
						<input type="text" id="u-login" placeholder="Ej: caja1 o maria">
					</div>
					<div class="field">
						<label>Contraseña *</label>
						<input type="text" id="u-pass" placeholder="Mínimo 4 caracteres">
					</div>
					<div class="field">
						<label>Nombre</label>
						<input type="text" id="u-first" placeholder="Ej: María">
					</div>
					<div class="field">
						<label>Apellido *</label>
						<input type="text" id="u-last" placeholder="Ej: Pérez">
					</div>
				</div>
				<div class="field" style="margin-bottom:10px;">
					<label>Rol / Nivel de Acceso</label>
					<select id="u-role">
						<option value="0" selected>🔒 Cajero (Solo puede vender en TPV — NO ve costos, utilidades ni administración)</option>
						<option value="1">👑 Administrador (Acceso total a TPV, Costos, Cierres y ERP)</option>
					</select>
				</div>
				<button class="btn btn-green" onclick="createCashierUser()">➕ Crear Usuario</button>

				<div class="table-wrap" style="margin-top:14px;">
					<table>
						<thead>
							<tr>
								<th>Usuario</th>
								<th>Nombre</th>
								<th>Rol</th>
								<th>Estado</th>
								<th>Último acceso</th>
								<th></th>
							</tr>
						</thead>
						<tbody id="usr-tbody"></tbody>
					</table>
				</div>
			</div>

			<div class="card">
				<div class="card-title">
					<span>💾 Copias de Seguridad (Respaldo Completo Base de Datos)</span>
					<button class="btn btn-green btn-sm" id="bkp-run-btn" onclick="runBackupNow()">💾 Crear Respaldo Ahora</button>
				</div>
				<p style="font-size:13px;color:#475569;margin-top:0;">Guarda una copia completa de todos tus 2.570 productos, precios, facturas, clientes, cartera y cierres de caja en <code>C:\xampp\htdocs\dolibarr\documents\maxpos_backups</code>. Puedes descargarla a una USB cuando quieras.</p>
				<div class="table-wrap">
					<table>
						<thead>
							<tr>
								<th>Archivo</th>
								<th>Fecha</th>
								<th class="num">Tamaño</th>
								<th>Descargar</th>
							</tr>
						</thead>
						<tbody id="bkp-tbody"></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<!-- ==================== TAB 2: CIERRE DE CAJA DIARIO & RETIRO % ==================== -->
	<div id="tab-closure" class="tab-pane">
		<div class="night-steps">
			<div><b>Cierre de caja nocturno en 3 pasos:</b> 1) Verifica ventas y gastos del día · 2) Escribe el <b>Efectivo contado</b> · 3) Pulsa <b>Guardar e Imprimir Tirilla Z (POS-80C)</b> (también crea respaldo automático).</div>
		</div>
		<div class="card">
			<div class="toolbar" style="margin-bottom:0;justify-content:space-between;">
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<span style="font-weight:800;font-size:15px;color:var(--navy);">📅 Fecha de Cierre:</span>
					<button class="btn btn-light btn-sm" onclick="shiftClosureDate(-1)">◀ Ayer</button>
					<input type="date" id="closure-date" value="<?php echo $today; ?>" onchange="loadDailySummary()">
					<button class="btn btn-light btn-sm" onclick="shiftClosureDate(1)">Siguiente ▶</button>
					<button class="btn btn-primary btn-sm" onclick="setClosureToday()">Hoy</button>
				</div>
				<button class="btn btn-navy btn-sm" onclick="loadDailySummary()">🔄 Recalcular Caja</button>
			</div>
		</div>

		<div class="kpi-grid">
			<div class="kpi blue">
				<div class="kpi-label">Ventas Cobradas del Día</div>
				<div class="kpi-val" id="d-sales-total">$ 0</div>
				<div class="kpi-sub" id="d-inv-count">0 ventas · IVA: $ 0</div>
			</div>
			<div class="kpi green">
				<div class="kpi-label">Recibido en Efectivo</div>
				<div class="kpi-val" id="d-sales-cash">$ 0</div>
				<div class="kpi-sub" id="d-opening-sub">Base inicial: $ 0 · Ingresos: $ 0</div>
			</div>
			<div class="kpi">
				<div class="kpi-label">Tarjeta + Transferencia</div>
				<div class="kpi-val" id="d-sales-bank">$ 0</div>
				<div class="kpi-sub" id="d-bank-detail">Tarjeta: $ 0 · Transf: $ 0</div>
			</div>
			<div class="kpi amber">
				<div class="kpi-label">Fiado Emitido Hoy (Pendiente)</div>
				<div class="kpi-val" id="d-credit-issued">$ 0</div>
				<div class="kpi-sub" id="d-credit-sub">No suma a ventas ni al 15% hasta que paguen</div>
			</div>
			<div class="kpi green">
				<div class="kpi-label">Efectivo Esperado en Caja</div>
				<div class="kpi-val" id="d-expected-cash">$ 0</div>
				<div class="kpi-sub" id="d-out-sub">Gastos: $ 0 · Retiros %: $ 0</div>
			</div>
		</div>

		<!-- CALCULADORA DE RETIRO % DEL DÍA (15% o el % que elija) -->
		<div class="pct-hero">
			<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
				<div style="font-size:16px;font-weight:800;">💸 Retiro / Porcentaje del Día (Ej. sacar el 15% de la caja)</div>
				<div style="display:flex;gap:5px;flex-wrap:wrap;">
					<button class="base-pill" onclick="setQuickPct(10)">10%</button>
					<button class="base-pill active" onclick="setQuickPct(15)">15%</button>
					<button class="base-pill" onclick="setQuickPct(20)">20%</button>
					<button class="base-pill" onclick="setQuickPct(25)">25%</button>
					<button class="base-pill" onclick="setQuickPct(30)">30%</button>
				</div>
			</div>
			<div class="base-pills">
				<span style="font-size:12px;opacity:0.9;align-self:center;">Calcular sobre:</span>
				<button class="base-pill active" data-base="SALES" onclick="setWithdrawBase('SALES')">Ventas Totales del Día</button>
				<button class="base-pill" data-base="CASH" onclick="setWithdrawBase('CASH')">Efectivo en Caja</button>
				<button class="base-pill" data-base="PROFIT" onclick="setWithdrawBase('PROFIT')">Utilidad Bruta Real</button>
			</div>
			<div class="pct-hero-grid">
				<div>
					<label style="font-size:12px;font-weight:700;display:block;margin-bottom:4px;">Porcentaje (%) a sacar hoy:</label>
					<div style="display:flex;gap:8px;align-items:center;">
						<input type="number" id="withdraw-pct" value="15" min="0" max="100" step="0.5" style="width:105px;font-size:20px;font-weight:800;color:#0f172a;" oninput="recalcWithdrawal()">
						<input type="text" id="withdraw-concept" value="Retiro 15% del día" style="flex:1;color:#0f172a;" placeholder="Concepto del retiro...">
					</div>
					<div style="margin-top:8px;">
						<button class="btn btn-amber" onclick="registerPctWithdrawal()">💸 Registrar este Retiro en la Caja del Día</button>
					</div>
				</div>
				<div class="pct-box">
					<div style="font-size:12px;text-transform:uppercase;opacity:0.9;">Valor a Sacar Hoy (<span id="pct-lbl">15</span>%)</div>
					<div class="pct-box-big" id="pct-amount-out">$ 0</div>
					<div style="font-size:11px;opacity:0.85;" id="pct-base-info">Base: $ 0</div>
				</div>
				<div class="pct-box">
					<div style="font-size:12px;text-transform:uppercase;opacity:0.9;">Queda para Surtir / Caja</div>
					<div class="pct-box-big" id="pct-amount-remain">$ 0</div>
					<div style="font-size:11px;opacity:0.85;">Saldo restante después de sacar el %</div>
				</div>
			</div>
			<div id="pct-capital-strip" style="margin-top:12px;padding-top:10px;border-top:1px solid #27272a;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;font-size:12px;color:#d4d4d8;">
				<span>Contado Hoy: <b id="cap-same-day" style="color:#fff;">$ 0</b></span>
				<span>Cobros de Fiado Hoy: <b id="cap-credit-in" style="color:#fff;">$ 0</b></span>
				<span>Fiado Guardado Hoy (No suma): <b id="cap-credit-out" style="color:#fff;">$ 0</b></span>
				<span>IVA Cobrado: <b id="cap-iva" style="color:#fff;">$ 0</b></span>
				<span style="display:none;" id="d-profit"></span><span style="display:none;" id="d-margin"></span>
			</div>
		</div>

		<div class="two-col">
			<!-- Columna Izquierda: Base, Gastos y Movimientos -->
			<div>
				<div class="card">
					<div class="card-title">📥 Base de Caja, Gastos y Retiros del Día</div>
					<div class="form-grid-3" style="margin-bottom:10px;">
						<div class="field">
							<label>Tipo de movimiento</label>
							<select id="mov-type">
								<option value="OPENING">🟢 Base inicial de caja</option>
								<option value="EXPENSE" selected>🔴 Gasto / Salida de caja</option>
								<option value="INFLOW">🔵 Ingreso extra a caja</option>
								<option value="WITHDRAWAL_PCT">🟠 Retiro de efectivo</option>
							</select>
						</div>
						<div class="field">
							<label>Valor (COP)</label>
							<input type="number" id="mov-amount" placeholder="Ej: 50000" min="1" step="100">
						</div>
						<div class="field">
							<label>Concepto</label>
							<input type="text" id="mov-concept" placeholder="Ej: Pago domiciliario / bolsas">
						</div>
					</div>
					<button class="btn btn-primary btn-sm" onclick="addCashMovement()">➕ Registrar Movimiento</button>

					<div class="table-wrap" style="margin-top:12px;">
						<table>
							<thead>
								<tr>
									<th>Hora</th>
									<th>Tipo</th>
									<th>Concepto</th>
									<th class="num">Valor</th>
									<th></th>
								</tr>
							</thead>
							<tbody id="mov-tbody">
								<tr><td colspan="5" style="text-align:center;color:#64748b;">Sin movimientos registrados hoy.</td></tr>
							</tbody>
						</table>
					</div>
				</div>

				<div class="card">
					<div class="card-title">📊 Desglose de IVA del Día</div>
					<div class="table-wrap">
						<table>
							<thead>
								<tr>
									<th>Tarifa IVA</th>
									<th class="num">Base Gravable</th>
									<th class="num">Valor IVA</th>
									<th class="num">Total Venta</th>
								</tr>
							</thead>
							<tbody id="vat-tbody"></tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- Columna Derecha: Arqueo Físico y Guardar Cierre Z -->
			<div>
				<div class="card">
					<div class="card-title">🧮 Arqueo Físico (Conteo de Billetes COP)</div>
					<div class="denom-grid">
						<div class="denom-item"><label>$ 100.000</label><input type="number" min="0" value="0" class="denom-in" data-val="100000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 50.000</label><input type="number" min="0" value="0" class="denom-in" data-val="50000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 20.000</label><input type="number" min="0" value="0" class="denom-in" data-val="20000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 10.000</label><input type="number" min="0" value="0" class="denom-in" data-val="10000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 5.000</label><input type="number" min="0" value="0" class="denom-in" data-val="5000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 2.000</label><input type="number" min="0" value="0" class="denom-in" data-val="2000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>$ 1.000</label><input type="number" min="0" value="0" class="denom-in" data-val="1000" oninput="calcDenoms()"></div>
						<div class="denom-item"><label>Monedas (COP)</label><input type="number" min="0" value="0" step="50" class="denom-in" data-val="1" oninput="calcDenoms()"></div>
					</div>
					<div class="form-grid" style="margin-bottom:10px;">
						<div class="field">
							<label>Efectivo Contado Físicamente (COP)</label>
							<input type="number" id="counted-cash" value="0" step="100" style="font-size:18px;font-weight:800;" oninput="recalcDiff()">
						</div>
						<div class="field">
							<label>Resultado del Cuadre</label>
							<div id="diff-box" style="padding:9px 10px;border-radius:6px;font-weight:800;font-size:16px;text-align:center;background:#e2e8f0;">$ 0</div>
						</div>
					</div>
					<div class="field" style="margin-bottom:10px;">
						<label>Observaciones del cierre</label>
						<input type="text" id="closure-notes" placeholder="Ej: Turno mañana / cierre sin novedad">
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;">
						<button class="btn btn-light" onclick="saveClosure(false)">Guardar Cierre</button>
						<button class="btn btn-primary" onclick="saveClosure(true)">Guardar e Imprimir Tirilla Z (POS-80C)</button>
					</div>
				</div>

				<div class="card">
					<div class="card-title">📋 Cierres Guardados de esta Fecha</div>
					<div class="table-wrap">
						<table>
							<thead>
								<tr>
									<th>Hora</th>
									<th class="num">Ventas</th>
									<th class="num">Retiro %</th>
									<th class="num">Contado</th>
									<th class="num">Dif.</th>
									<th>Tirilla</th>
								</tr>
							</thead>
							<tbody id="closures-tbody">
								<tr><td colspan="6" style="text-align:center;color:#64748b;">Aún no hay cierres guardados para esta fecha.</td></tr>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		</div>

		<div class="card" id="credit-collections-card" style="display:none;">
			<div class="card-title">Pagos / Abonos de Fiado Cobrados Hoy (Ya sumados a Ventas del Día y al 15%)</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Hora</th>
							<th>Factura Original</th>
							<th>Fecha Factura</th>
							<th>Cliente</th>
							<th>Medio de Pago</th>
							<th class="num">Valor Pagado Hoy</th>
						</tr>
					</thead>
					<tbody id="credit-col-tbody"></tbody>
				</table>
			</div>
		</div>

		<div class="card">
			<div class="card-title">Facturas Emitidas en esta Fecha</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Factura</th>
							<th>Hora</th>
							<th>Cliente</th>
							<th>Pago</th>
							<th class="num">Subtotal</th>
							<th class="num">IVA</th>
							<th class="num">Total</th>
							<th class="num">Vuelto</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody id="day-inv-tbody"></tbody>
				</table>
			</div>
		</div>

		<div class="card">
			<div class="card-title">
				<span>📜 Historial General de Cierres de Caja (Día, Mes, Año y Hora Exacta)</span>
				<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
					<select id="ch-year" onchange="loadClosuresHistory('ym')">
						<option value="0">Todos los años</option>
						<option value="<?php echo date('Y'); ?>" selected><?php echo date('Y'); ?></option>
					</select>
					<select id="ch-month" onchange="loadClosuresHistory('ym')">
						<option value="0">Todos los meses</option>
						<option value="1">01 - Enero</option>
						<option value="2">02 - Febrero</option>
						<option value="3">03 - Marzo</option>
						<option value="4">04 - Abril</option>
						<option value="5">05 - Mayo</option>
						<option value="6">06 - Junio</option>
						<option value="7">07 - Julio</option>
						<option value="8">08 - Agosto</option>
						<option value="9">09 - Septiembre</option>
						<option value="10">10 - Octubre</option>
						<option value="11">11 - Noviembre</option>
						<option value="12">12 - Diciembre</option>
					</select>
					<button type="button" class="btn btn-light btn-sm" onclick="setClosuresPreset('today')">Hoy</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setClosuresPreset('month')">Este Mes</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setClosuresPreset('year')">Este Año</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setClosuresPreset('all')">Todos</button>
					<button type="button" class="btn btn-green btn-sm" onclick="exportClosuresCsv()">📥 Excel (CSV)</button>
				</div>
			</div>
			<div class="kpi-grid" style="margin-bottom:12px;">
				<div class="kpi blue">
					<div class="kpi-label">Cierres Registrados</div>
					<div class="kpi-val" id="ch-kpi-count">0</div>
					<div class="kpi-sub" id="ch-kpi-invs">0 facturas cerradas</div>
				</div>
				<div class="kpi green">
					<div class="kpi-label">Ventas Acumuladas</div>
					<div class="kpi-val" id="ch-kpi-sales">$ 0</div>
					<div class="kpi-sub" id="ch-kpi-split">Efectivo: $ 0 · Banco: $ 0</div>
				</div>
				<div class="kpi amber">
					<div class="kpi-label">Utilidad Bruta Real</div>
					<div class="kpi-val" id="ch-kpi-profit">$ 0</div>
					<div class="kpi-sub" id="ch-kpi-withdraw">Retiros %: $ 0 · Gastos: $ 0</div>
				</div>
				<div class="kpi">
					<div class="kpi-label">Diferencia Acumulada</div>
					<div class="kpi-val" id="ch-kpi-diff">$ 0</div>
					<div class="kpi-sub" id="ch-kpi-counted">Total contado: $ 0</div>
				</div>
			</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Fecha (Año-Mes-Día)</th>
							<th>Hora Cierre</th>
							<th>Usuario</th>
							<th class="num">Fact.</th>
							<th class="num">Efectivo</th>
							<th class="num">Banco/Transf.</th>
							<th class="num">Total Ventas</th>
							<th class="num">Utilidad</th>
							<th class="num">Retiro %</th>
							<th class="num">Esperado</th>
							<th class="num">Contado</th>
							<th class="num">Diferencia</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody id="ch-tbody">
						<tr><td colspan="13" style="text-align:center;color:#64748b;padding:18px;">Aún no hay cierres de caja guardados en este período.</td></tr>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<!-- ==================== TAB 3: REPORTE MENSUAL Y POR FECHAS ==================== -->
	<div id="tab-monthly" class="tab-pane">
		<div class="card">
			<div class="toolbar" style="margin-bottom:0;justify-content:space-between;">
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<span style="font-weight:800;color:var(--navy);">📆 Período:</span>
					<input type="date" id="rep-from" value="<?php echo $monthStart; ?>">
					<span>hasta</span>
					<input type="date" id="rep-to" value="<?php echo $monthEnd; ?>">
					<button class="btn btn-primary btn-sm" onclick="loadMonthlyReport()">Consultar</button>
					<button class="btn btn-light btn-sm" onclick="setRange('month')">Este Mes</button>
					<button class="btn btn-light btn-sm" onclick="setRange('prevmonth')">Mes Anterior</button>
					<button class="btn btn-light btn-sm" onclick="setRange('week')">Últimos 7 días</button>
					<button class="btn btn-light btn-sm" onclick="setRange('today')">Hoy</button>
					<button class="btn btn-light btn-sm" onclick="setRange('year')">Este Año</button>
				</div>
				<div style="display:flex;gap:6px;" class="no-print">
					<button class="btn btn-green btn-sm" onclick="exportMonthlyCsv()">📥 Exportar Excel (CSV)</button>
					<button class="btn btn-navy btn-sm" onclick="window.print()">🖨️ Imprimir</button>
				</div>
			</div>
		</div>

		<div class="kpi-grid">
			<div class="kpi blue">
				<div class="kpi-label">Total Ventas del Período</div>
				<div class="kpi-val" id="m-total">$ 0</div>
				<div class="kpi-sub" id="m-inv-sub">0 facturas · IVA: $ 0</div>
			</div>
			<div class="kpi green">
				<div class="kpi-label">Efectivo vs Banco</div>
				<div class="kpi-val" id="m-cash">$ 0</div>
				<div class="kpi-sub" id="m-bank-sub">Tarjeta: $ 0 · Transf: $ 0</div>
			</div>
			<div class="kpi amber">
				<div class="kpi-label">Utilidad Bruta Real</div>
				<div class="kpi-val" id="m-profit">$ 0</div>
				<div class="kpi-sub" id="m-cost-sub">Costo: $ 0 · Margen: 0%</div>
			</div>
			<div class="kpi red">
				<div class="kpi-label">Gastos y Retiros % del Período</div>
				<div class="kpi-val" id="m-withdraws">$ 0</div>
				<div class="kpi-sub" id="m-exp-sub">Gastos: $ 0 · Retiros %: $ 0</div>
			</div>
		</div>

		<div class="card">
			<div class="card-title">📅 Ventas y Utilidad Día por Día (clic en una fecha para abrir su cierre)</div>
			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Fecha</th>
							<th class="num">Facturas</th>
							<th class="num">Efectivo</th>
							<th class="num">Tarjeta</th>
							<th class="num">Transf.</th>
							<th class="num">Total Ventas</th>
							<th class="num">Costo</th>
							<th class="num">Utilidad</th>
							<th class="num">Gastos</th>
							<th class="num">Retiros %</th>
							<th>Cierre</th>
						</tr>
					</thead>
					<tbody id="m-days-tbody"></tbody>
				</table>
			</div>
		</div>

		<div class="two-col">
			<div class="card">
				<div class="card-title">🏆 Top 20 Productos Más Vendidos</div>
				<div class="table-wrap">
					<table>
						<thead>
							<tr>
								<th>Ref</th>
								<th>Producto</th>
								<th class="num">Cant.</th>
								<th class="num">Total Venta</th>
								<th class="num">Utilidad</th>
							</tr>
						</thead>
						<tbody id="m-top-tbody"></tbody>
					</table>
				</div>
			</div>
			<div class="card">
				<div class="card-title">📂 Ventas por Grupo / Departamento</div>
				<div class="table-wrap">
					<table>
						<thead>
							<tr>
								<th>Grupo</th>
								<th class="num">Total Ventas</th>
								<th class="num">Utilidad</th>
							</tr>
						</thead>
						<tbody id="m-grp-tbody"></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>

	<!-- ==================== TAB 4: FACTURAS EMITIDAS (FILTRO POR DÍA, MES Y AÑO) ==================== -->
	<div id="tab-invoices" class="tab-pane">
		<div class="card">
			<div class="card-title" style="margin-bottom:10px;">
				<span>Historial de Facturas Guardadas (Día, Mes y Año)</span>
				<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;">
					<button type="button" class="btn btn-light btn-sm" onclick="setInvFilterPreset('today')">Hoy</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setInvFilterPreset('yesterday')">Ayer</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setInvFilterPreset('month')">Este Mes</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setInvFilterPreset('year')">Este Año</button>
					<button type="button" class="btn btn-light btn-sm" onclick="setInvFilterPreset('all')">Todas</button>
					<button type="button" class="btn btn-primary btn-sm" onclick="exportFilteredInvoicesCsv()">Exportar CSV</button>
				</div>
			</div>

			<div class="toolbar" style="margin-bottom:10px;">
				<div style="display:inline-flex;align-items:center;gap:4px;">
					<label style="font-size:12px;font-weight:700;color:#52525b;">Día:</label>
					<button type="button" class="btn btn-light btn-sm" onclick="shiftInvDay(-1)" title="Día anterior">◀</button>
					<input type="date" id="inv-f-day" value="<?php echo $today; ?>" onchange="onInvDayChange()">
					<button type="button" class="btn btn-light btn-sm" onclick="shiftInvDay(1)" title="Día siguiente">▶</button>
				</div>
				<div style="display:inline-flex;align-items:center;gap:4px;">
					<label style="font-size:12px;font-weight:700;color:#52525b;">Mes:</label>
					<select id="inv-f-month" onchange="onInvMonthYearChange()">
						<option value="0">Todos los meses</option>
						<option value="1">Enero</option>
						<option value="2">Febrero</option>
						<option value="3">Marzo</option>
						<option value="4">Abril</option>
						<option value="5">Mayo</option>
						<option value="6">Junio</option>
						<option value="7">Julio</option>
						<option value="8">Agosto</option>
						<option value="9">Septiembre</option>
						<option value="10">Octubre</option>
						<option value="11">Noviembre</option>
						<option value="12">Diciembre</option>
					</select>
				</div>
				<div style="display:inline-flex;align-items:center;gap:4px;">
					<label style="font-size:12px;font-weight:700;color:#52525b;">Año:</label>
					<select id="inv-f-year" onchange="onInvMonthYearChange()">
						<option value="0">Todos los años</option>
						<option value="<?php echo (int) date('Y'); ?>" selected><?php echo (int) date('Y'); ?></option>
					</select>
				</div>
				<select id="inv-f-pay" onchange="loadInvoicesList(1)" style="min-width:145px;">
					<option value="">Medio: Todos</option>
					<option value="LIQ">Efectivo</option>
					<option value="CB">Bold / Tarjeta</option>
					<option value="VIR">Nequi / Transf.</option>
					<option value="CREDITO">Crédito / Fiado</option>
					<option value="ANULADA">Anuladas / NC</option>
				</select>
				<input type="text" id="inv-filter-q" style="flex:1;min-width:190px;" placeholder="Buscar factura, cliente o NIT..." oninput="debounceInvSearch()">
				<button type="button" class="btn btn-primary btn-sm" onclick="loadInvoicesList(1)">Filtrar</button>
			</div>

			<div id="inv-summary-strip" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding:9px 12px;background:#f4f4f5;border:1px solid #e4e4e7;border-radius:8px;margin-bottom:10px;font-size:12.5px;">
				<div><b id="inv-sum-label">Facturas</b>: <b id="inv-sum-count">0</b> · Subtotal: <b id="inv-sum-ht">$ 0</b> · IVA: <b id="inv-sum-tva">$ 0</b> · Total: <b id="inv-sum-ttc" style="font-size:14px;">$ 0</b></div>
				<div style="color:#52525b;" id="inv-sum-split">Efectivo: $ 0 · Bold: $ 0 · Nequi: $ 0 · Fiado: $ 0</div>
			</div>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Factura</th>
							<th>Fecha y Hora</th>
							<th>Cliente</th>
							<th>Medio de Pago</th>
							<th class="num">Subtotal</th>
							<th class="num">IVA</th>
							<th class="num">Total</th>
							<th>Acciones</th>
						</tr>
					</thead>
					<tbody id="all-inv-tbody"></tbody>
				</table>
			</div>
			<div class="pagination">
				<span id="inv-count-info" style="font-weight:700;color:#52525b;"></span>
				<div style="display:flex;gap:6px;">
					<button type="button" class="btn btn-light btn-sm" id="inv-prev" onclick="changeInvPage(-1)">◀ Anterior</button>
					<span id="inv-page-info" style="padding:5px 8px;font-weight:700;"></span>
					<button type="button" class="btn btn-light btn-sm" id="inv-next" onclick="changeInvPage(1)">Siguiente ▶</button>
				</div>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: CUADERNO CONTABLE MENSUAL (CUADRÍCULA EDITABLE TIPO EXCEL) ==================== -->
	<div id="tab-ledger" class="tab-pane">
		<!-- Barra compacta de Mes, Regla % y Acciones -->
		<div class="card" style="padding:12px 16px;">
			<div class="toolbar" style="margin-bottom:0;justify-content:space-between;gap:10px;">
				<div style="display:flex;gap:7px;align-items:center;flex-wrap:wrap;">
					<button type="button" class="btn btn-light btn-sm" onclick="lgMonthShift(-1)">◀</button>
					<input type="month" id="lg-month" value="<?php echo date('Y-m'); ?>" onchange="loadLedgerMonth()" style="font-weight:800;">
					<button type="button" class="btn btn-light btn-sm" onclick="lgMonthShift(1)">▶</button>
					<button type="button" class="btn btn-light btn-sm" onclick="lgSetCurrentMonth()">Hoy</button>
					<span id="lg-month-title" style="font-weight:800;font-size:15px;margin-left:4px;"></span>
					<span id="lg-save-status" class="xl-save-pill no-print">Listo</span>
				</div>
				<div style="display:flex;gap:7px;align-items:center;flex-wrap:wrap;" class="no-print">
					<label style="font-size:12px;font-weight:700;display:inline-flex;align-items:center;gap:4px;">
						% Diario:
						<input type="number" id="lg-def-pct" value="15" min="0" max="100" step="0.5" style="width:58px;padding:4px 6px;font-weight:800;" onchange="saveLedgerMonthConfig(false)">
					</label>
					<select id="lg-round-step" style="padding:5px 7px;font-size:12px;" onchange="saveLedgerMonthConfig(false)">
						<option value="100" selected>Redondeo $ 100</option>
						<option value="50">Redondeo $ 50</option>
						<option value="1">Exacto</option>
					</select>
					<button type="button" id="lg-carry-prev-btn" class="btn btn-light btn-sm" style="display:none;" onclick="carryPrevMonthBalances()">Traer mes anterior</button>
					<button type="button" class="btn btn-primary btn-sm" onclick="pullTpvTodayIntoGrid()">Traer Hoy del TPV</button>
					<button type="button" class="btn btn-light btn-sm" onclick="exportLedgerExcel()">Exportar Excel (.xlsx)</button>
					<button type="button" class="btn btn-light btn-sm" onclick="window.print()">Imprimir</button>
				</div>
			</div>
		</div>

		<!-- KPIs Resumen del Mes (Suma automática en vivo) -->
		<div class="kpi-grid" style="margin-bottom:12px;">
			<div class="kpi">
				<div class="kpi-label">Ventas del Mes</div>
				<div class="kpi-val" id="lg-k-sales">$ 0</div>
				<div class="kpi-sub" id="lg-k-sales-sub">Promedio/día: $ 0 · 0 días</div>
			</div>
			<div class="kpi">
				<div class="kpi-label">Compras de Surtido del Mes</div>
				<div class="kpi-val" id="lg-k-purchases">$ 0</div>
				<div class="kpi-sub" id="lg-k-purchases-sub">0% sobre ventas</div>
			</div>
			<div class="kpi" style="border-left:4px solid #111111;">
				<div class="kpi-label">Efectivo del Negocio (Queda Actual)</div>
				<div class="kpi-val" id="lg-k-business">$ 0</div>
				<div class="kpi-sub" id="lg-k-business-sub">Plata Global − 15% (Inicial + Ventas − Compras − %)</div>
			</div>
			<div class="kpi" style="background:#111111;color:#ffffff;border-color:#111111;">
				<div class="kpi-label" style="color:#d4d4d8;">Saldo Porcentaje (Ganancia Libre)</div>
				<div class="kpi-val" id="lg-k-pct" style="color:#ffffff;">$ 0</div>
				<div class="kpi-sub" id="lg-k-pct-sub" style="color:#a1a1aa;">Ganado 15%: $ 0 · Gastos: $ 0</div>
			</div>
		</div>

		<!-- ÚNICA CUADRÍCULA TIPO EXCEL (TUS 6 CASILLAS GLOBALES + CÁLCULO AUTOMÁTICO DE VENTA, 15%, QUEDA Y SALDO %) -->
		<div class="card" style="padding:12px 14px;">
			<div class="card-title" style="margin-bottom:8px;">
				<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
					<span>Cuadrícula Mensual Global (escribe directo en las casillas como Excel)</span>
					<span style="font-size:11.5px;font-weight:600;color:#71717a;">Tab avanza · Enter baja · Calcula y guarda solo</span>
				</div>
				<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;" class="no-print">
					<label style="font-size:12px;font-weight:700;display:inline-flex;align-items:center;gap:4px;cursor:pointer;margin-right:4px;">
						<input type="checkbox" id="lg-only-active" onchange="renderLedgerGrid()"> Solo días con datos
					</label>
					<button type="button" id="lg-vbtn-full" class="btn btn-primary btn-sm" onclick="setLedgerView('full')">Cuadrícula Global</button>
					<button type="button" id="lg-vbtn-capital" class="btn btn-light btn-sm" onclick="setLedgerView('capital')">Hoja Capital (Foto 2)</button>
					<button type="button" id="lg-vbtn-pct" class="btn btn-light btn-sm" onclick="setLedgerView('pct')">Hoja Porcentaje (Foto 1)</button>
				</div>
			</div>

			<datalist id="lg-exp-presets">
				<option value="sueldo trabajo">
				<option value="empleado">
				<option value="internet">
				<option value="luz">
				<option value="agua">
				<option value="prestamo">
				<option value="arriendo">
				<option value="bolsas">
			</datalist>

			<div class="xl-wrap">
				<table class="xl-grid">
					<thead id="lg-thead"></thead>
					<tbody id="lg-tbody"></tbody>
				</table>
			</div>

			<div style="margin-top:9px;padding:9px 12px;background:#f4f4f5;border:1px solid #e4e4e7;border-radius:8px;font-size:12px;color:#27272a;line-height:1.55;">
				<b>Lógica automática en cada fila:</b>
				(1) Llenas tus casillas de la noche: <b>Ef. Negocio + Ef. Caja + Base + Bold + Nequi = Plata Global</b> ·
				(2) <b>Venta Día</b> = <code>(Plata Global + Compras) − Queda de ayer</code> ·
				(3) <b>15%</b> = <code>Venta Día × 15%</code> → se suma a <b>Saldo %</b> (menos <b>Gasto %</b>) ·
				(4) <b>Queda Negocio</b> = <code>Plata Global − 15%</code> (listo para mañana).
				<span style="color:#71717a;">(En días antiguos sin conteo global como del 1 al 17 puedes editar <b>Venta Día</b> directo; doble clic en <b>%</b> lo vuelve a automático).</span>
			</div>

			<div style="margin-top:8px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:10px;font-size:12.5px;color:#52525b;padding-top:6px;">
				<span>Fiado por Cobrar (Clientes CxC): <b id="lg-health-cxc" style="color:#111111;">$ 0</b></span>
				<span>Deuda a Proveedores (CxP): <b id="lg-health-cxp" style="color:#b91c1c;">$ 0</b></span>
				<span>Total Patrimonio Líquido (Queda Negocio + Saldo % + Fiado − Proveedores): <b id="lg-health-net" style="color:#111111;">$ 0</b></span>
			</div>
		</div>
	</div>

	<!-- ==================== TAB: BOT WHATSAPP IA ==================== -->
	<div id="tab-bot" class="tab-pane">
		<div id="bot-offline-box" style="display:none;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;margin-bottom:14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;">
			<div>
				<b>El motor del Bot WhatsApp está apagado.</b>
				<div style="font-size:12.5px;margin-top:2px;">Enciéndelo aquí mismo (o con <code>INICIAR_BOT_WHATSAPP.bat</code>) para conectar tu WhatsApp Business y probar cotizaciones.</div>
			</div>
			<button type="button" id="bot-start-srv-btn" class="btn btn-primary" onclick="botStartService()">Iniciar Motor del Bot</button>
		</div>

		<div id="bot-main-wrap">
			<!-- Fila superior: Estado WhatsApp + QR | Simulador de Chat en Vivo -->
			<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(340px, 1fr));gap:14px;margin-bottom:14px;">
				<div class="card" style="margin:0;">
					<div class="card-head">
						<span>Conexión WhatsApp Normal o Business (QR)</span>
						<span id="bot-wa-badge" class="badge badge-red">Desconectado</span>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px;">
						<button type="button" id="bot-toggle-btn" class="btn btn-primary" onclick="botToggleEnabled()">BOT PAUSADO — Clic para Encender</button>
						<button type="button" id="bot-btn-connect" class="btn btn-light" onclick="botConnectWA()">Mostrar QR WhatsApp</button>
						<button type="button" id="bot-btn-disconnect" class="btn btn-light" style="display:none;" onclick="botDisconnectWA(false)">Desconectar</button>
						<button type="button" id="bot-btn-logout" class="btn btn-red btn-sm" style="display:none;" onclick="botDisconnectWA(true)">Cerrar Sesión WA</button>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px;">
						<span id="bot-mode-chip" class="badge badge-amber">Modo Prueba</span>
						<span id="bot-cat-chip" class="badge badge-light">0 productos en vivo</span>
					</div>
					<div id="bot-last-err" style="display:none;margin-bottom:10px;padding:8px 10px;border-radius:7px;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;font-size:12px;font-weight:600;"></div>

					<div id="bot-qr-wrap" style="display:none;flex-direction:column;align-items:center;padding:14px;background:#fafafa;border:1.5px dashed #111111;border-radius:10px;margin-bottom:10px;">
						<div id="bot-qr-loading" style="display:none;padding:24px 10px;font-size:13px;font-weight:700;color:#27272a;text-align:center;">Generando código QR...</div>
						<img id="bot-qr-img" src="" alt="Código QR WhatsApp" style="width:240px;height:240px;border-radius:8px;background:#ffffff;padding:6px;border:1px solid #e4e4e7;">
						<div style="font-size:12.5px;color:#27272a;text-align:center;margin-top:8px;">
							En tu celular abre <b>WhatsApp (normal o Business) → ⋮ Dispositivos vinculados → Vincular un dispositivo</b> y escanea este QR.
						</div>
						<a href="http://127.0.0.1:3850/qr" target="_blank" style="margin-top:8px;font-size:12px;font-weight:700;color:#111111;text-decoration:underline;">Abrir QR en pantalla grande ↗</a>
					</div>

					<div style="font-size:12px;color:#52525b;line-height:1.55;background:#f4f4f5;padding:10px 12px;border-radius:8px;">
						<b>Protección inteligente activa:</b>
						<br>• Sigues usando tu WhatsApp normal en el celular y tu <b>WhatsApp Web</b> al mismo tiempo.
						<br>• Apenas <b>tú respondes</b> desde tu celular o WhatsApp Web, el bot se pausa solo en ese cliente.
						<br>• Ignora grupos y estados. Nunca inventa precios (consulta tu Dolibarr en vivo).
						<br>• <b>Tarifas:</b> Lista 1 Detal por defecto; si piden por paca/caja o dicen mayorista, da Mayorista/Paca.
					</div>
				</div>

				<!-- Simulador en Vivo -->
				<div class="card" style="margin:0;display:flex;flex-direction:column;">
					<div class="card-head">
						<span>Simulador de Chat (Prueba antes de activar)</span>
						<button type="button" class="btn btn-light btn-sm" onclick="botResetSim()">Reiniciar</button>
					</div>
					<div id="bot-sim-chat" style="flex:1;min-height:230px;max-height:310px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding:10px;background:#fafafa;border:1px solid #e4e4e7;border-radius:8px;margin-bottom:8px;">
						<div style="align-self:flex-start;background:#f4f4f5;color:#52525b;padding:8px 12px;border-radius:10px;font-size:12.5px;">
							Escribe aquí como si fueras un cliente para probar cómo cotiza con tus precios reales (ej: <i>"Hola, a cómo el arroz Diana y cuánto me salen 2 pacas de Big Cola 1.75?"</i>).
						</div>
					</div>
					<div style="display:flex;gap:6px;">
						<input type="text" id="bot-sim-input" style="flex:1;padding:9px 11px;border:1.5px solid #111111;border-radius:8px;font-size:13px;" placeholder="Escribe un mensaje de cliente + Enter..." onkeydown="if(event.key==='Enter'){event.preventDefault();botSendSim();}">
						<button type="button" id="bot-sim-btn" class="btn btn-primary" onclick="botSendSim()">Probar</button>
					</div>
				</div>
			</div>

			<!-- Configuración de IA + Personalidad del Negocio -->
			<div class="card">
				<div class="card-head">
					<span>Configuración de IA Gratis (Groq / Gemini / OpenRouter / Ollama) y Personalidad</span>
					<span id="bot-key-status"></span>
				</div>
				<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(220px, 1fr));gap:12px;margin-bottom:12px;">
					<div class="field" style="margin:0;">
						<label>Proveedor de IA (Gratis, sin DeepSeek)</label>
						<select id="bot-provider" onchange="botOnProviderChange('')">
							<option value="groq">Groq — GRATIS, sin tarjeta, ultra rápida (Recomendada)</option>
							<option value="gemini">Google Gemini — GRATIS, sin tarjeta (Gmail)</option>
							<option value="openrouter">OpenRouter — Modelos open-source (:free)</option>
							<option value="ollama">Ollama Local — 100% código abierto en tu PC</option>
						</select>
					</div>
					<div class="field" style="margin:0;">
						<label id="bot-key-label">Clave API (GROQ) — <a href="https://console.groq.com/keys" target="_blank" style="color:#111111;text-decoration:underline;font-weight:800;">Sacar clave GRATIS en Groq</a></label>
						<input type="password" id="bot-api-key" autocomplete="off" oninput="botAutoDetectKeyProvider()" placeholder="Pega tu clave gsk_... o AIzaSy... (auto-detecta proveedor)">
					</div>
					<div class="field" style="margin:0;">
						<label>Modelo de IA</label>
						<select id="bot-model">
							<option value="openai/gpt-oss-120b">GPT-OSS 120B Open-Source (Recomendado — rápido y preciso)</option>
							<option value="openai/gpt-oss-20b">GPT-OSS 20B Open-Source (Ultra rápido)</option>
							<option value="qwen/qwen3.8-27b">Qwen 3.8 27B (Alibaba Cloud)</option>
						</select>
					</div>
					<div class="field" style="margin:0;">
						<label>Pausa cuando respondes tú (minutos)</label>
						<input type="number" id="bot-pause-min" min="1" max="240" value="30">
					</div>
				</div>

				<div style="padding:10px 12px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;margin-bottom:12px;display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
					<label style="display:inline-flex;align-items:center;gap:6px;font-weight:800;font-size:13px;color:#92400e;cursor:pointer;margin:0;">
						<input type="checkbox" id="bot-test-mode" checked>
						Modo Prueba (responder SOLO a los números de prueba)
					</label>
					<input type="text" id="bot-test-nums" style="flex:1;min-width:240px;padding:7px 10px;border:1px solid #d4d4d8;border-radius:6px;font-size:13px;" placeholder="Ej: 573001234567, 573109876543 (separa con comas)">
				</div>

				<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));gap:12px;margin-bottom:12px;">
					<div class="field" style="margin:0;">
						<label>Nombre del Negocio</label>
						<input type="text" id="bot-store-name">
					</div>
					<div class="field" style="margin:0;">
						<label>Dirección / Ubicación</label>
						<input type="text" id="bot-store-addr">
					</div>
					<div class="field" style="margin:0;">
						<label>Horario de Atención</label>
						<input type="text" id="bot-store-hours">
					</div>
					<div class="field" style="margin:0;">
						<label>Medios de Pago (Nequi, Efectivo, Bold...)</label>
						<input type="text" id="bot-payments">
					</div>
				</div>

				<div class="field">
					<label>Política de Domicilios</label>
					<input type="text" id="bot-delivery">
				</div>
				<div class="field">
					<label>Cómo debe hablar el Bot ("tu forma de responder")</label>
					<textarea id="bot-tone" rows="2" style="width:100%;padding:8px 10px;border:1px solid #d4d4d8;border-radius:7px;font-size:13px;font-family:inherit;"></textarea>
				</div>
				<div class="field">
					<label>Respuestas fijas / Preguntas frecuentes extras (opcional: ej. número de Nequi, compras mínimas de domicilio, promos del día)</label>
					<textarea id="bot-faq" rows="3" style="width:100%;padding:8px 10px;border:1px solid #d4d4d8;border-radius:7px;font-size:13px;font-family:inherit;" placeholder="Ej: Nuestro Nequi es 300-XXX-XXXX a nombre de... / Domicilio gratis por compras mayores a $50.000..."></textarea>
				</div>
				<div style="display:flex;justify-content:flex-end;">
					<button type="button" class="btn btn-primary" onclick="saveBotConfig()">Guardar Configuración del Bot</button>
				</div>
			</div>

			<!-- Clientes en pausa + Actividad en vivo -->
			<div style="display:grid;grid-template-columns:1fr 2fr;gap:14px;">
				<div class="card" style="margin:0;">
					<div class="card-head"><span>Chats en Pausa (Atendidos por ti)</span></div>
					<div id="bot-paused-list"></div>
				</div>
				<div class="card" style="margin:0;">
					<div class="card-head">
						<span>Actividad Reciente de WhatsApp</span>
						<button type="button" class="btn btn-light btn-sm" onclick="refreshBotStatus(false)">Actualizar</button>
					</div>
					<div class="table-wrap">
						<table>
							<thead>
								<tr>
									<th style="width:70px;">Hora</th>
									<th style="width:170px;">Quién</th>
									<th>Mensaje</th>
									<th style="width:80px;"></th>
								</tr>
							</thead>
							<tbody id="bot-logs-tbody"></tbody>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>

		</div><!-- /.container -->
	</div><!-- /.main-area -->
</div><!-- /.app-shell -->

<!-- ==================== MODAL CREAR / EDITAR PRODUCTO ==================== -->
<div id="prod-modal" class="modal-bg">
	<div class="modal-box">
		<div class="modal-head">
			<span id="pm-title">➕ Nuevo Producto</span>
			<button type="button" class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<div id="pm-error-box" class="pm-err"></div>
			<input type="hidden" id="pm-id" value="0">
			<div class="form-grid">
				<div class="field">
					<label>Código interno (codmer)</label>
					<input type="text" id="pm-ref" autocomplete="off" placeholder="Automático si lo dejas vacío" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-barcode').focus();}">
				</div>
				<div class="field">
					<label>Código de Barras (pistola o autogenerar)</label>
					<div class="field-row">
						<input type="text" id="pm-barcode" autocomplete="off" placeholder="Escanea o escribe el código de barras..." onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-label').focus();}">
						<button type="button" class="btn btn-light btn-sm" onclick="genBarcode()">Generar</button>
					</div>
				</div>
			</div>

			<div class="field" style="margin-top:10px;">
				<label>Nombre completo del producto *</label>
				<input type="text" id="pm-label" autocomplete="off" placeholder="Ej: ARROZ DIANA 1 KG" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-cost').focus();}">
			</div>

			<div class="form-grid-3" style="margin-top:10px;">
				<div class="field">
					<label>IVA (%)</label>
					<select id="pm-iva" onchange="onProdIvaChange()">
						<option value="0">0% (Exento / Excluido)</option>
						<option value="5">5% (Canasta básica)</option>
						<option value="19" selected>19% (General)</option>
					</select>
				</div>
				<div class="field">
					<label>Tipo de venta (Unidad / Peso)</label>
					<select id="pm-unit">
						<option value="0">Por Unidad (und)</option>
						<option value="1">Por Peso / Báscula (kg)</option>
					</select>
				</div>
				<div class="field">
					<label>Estado en TPV</label>
					<select id="pm-tosell">
						<option value="1">Activo para venta</option>
						<option value="0">Oculto (solo compra)</option>
					</select>
				</div>
			</div>

			<div class="form-grid-3" style="margin-top:10px;">
				<div class="field">
					<label>Grupo / Departamento</label>
					<select id="pm-group" onchange="populateSubcats()"></select>
				</div>
				<div class="field">
					<label>Subcategoría</label>
					<select id="pm-subcat"></select>
				</div>
				<div class="field">
					<label>Proveedor</label>
					<select id="pm-supplier"></select>
				</div>
			</div>

			<div class="field" style="margin-top:8px;">
				<label>O crear nueva subcategoría / grupo (opcional)</label>
				<input type="text" id="pm-new-subcat" autocomplete="off" placeholder="Déjalo vacío para usar el grupo/subcategoría seleccionado arriba">
			</div>

			<!-- COSTOS, IVA Y PRECIOS DETAL / MAYORISTA — FÓRMULA TIENDA DE BARRIO (COSTO ÷ 0,80 = 20%, ÷ 0,85 = 15%) -->
			<div class="price-panel">
				<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px;">
					<span style="font-weight:800;color:#111111;">Costos y Precios · Fórmula Tienda (Costo ÷ Factor: 20% = ÷0,80 · 15% = ÷0,85)</span>
					<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:12px;">
						<label style="display:inline-flex;align-items:center;gap:4px;font-weight:700;cursor:pointer;">
							<input type="checkbox" id="pm-auto-recalc"> Recalcular precios al cambiar Costo/IVA
						</label>
						<select id="pm-round-step" style="padding:4px 7px;font-size:12px;" onchange="onRoundStepChange()">
							<option value="50" selected>Redondear a $ 50</option>
							<option value="100">Redondear a $ 100</option>
							<option value="1">Exacto (sin redondeo)</option>
						</select>
					</div>
				</div>
				<div class="form-grid" style="margin-bottom:10px;">
					<div class="field">
						<label>Costo de compra SIN IVA (Base COP)</label>
						<input type="text" inputmode="decimal" id="pm-cost-ht" autocomplete="off" placeholder="Ej: 10000" oninput="syncCostFromHt()" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-detal-pct').focus();}">
						<div class="margin-tag" id="pm-cost-ht-info">Base sin IVA: $ 0</div>
					</div>
					<div class="field">
						<label>Costo de compra CON IVA (Total COP)</label>
						<input type="text" inputmode="decimal" id="pm-cost" autocomplete="off" placeholder="Ej: 10000" oninput="syncCostFromTtc()" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-detal-pct').focus();}">
						<div class="margin-tag" id="pm-cost-ttc-info">Costo con IVA: $ 0</div>
					</div>
				</div>
				<div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center;margin-bottom:8px;">
					<span style="font-size:12px;font-weight:700;color:#52525b;">Márgenes rápidos (÷ Factor):</span>
					<button type="button" class="btn btn-primary btn-sm" onclick="suggestPrices(20, 15)" title="Estándar del negocio para productos nuevos">Estándar: Detal 20% (÷0,80) / May 15% (÷0,85)</button>
					<button type="button" class="btn btn-light btn-sm" onclick="suggestPrices(15, 10)">15% / May 10%</button>
					<button type="button" class="btn btn-light btn-sm" onclick="suggestPrices(25, 15)">25% / May 15%</button>
					<button type="button" class="btn btn-light btn-sm" onclick="suggestPrices(30, 18)">30% / May 18%</button>
				</div>
				<!-- Indicador en vivo de precios según factor (clic aplica directo a Detal) -->
				<div id="pm-factor-strip" style="display:none;grid-template-columns:repeat(5,1fr);gap:6px;margin-bottom:10px;padding:7px;background:#ffffff;border:1px solid #e4e4e7;border-radius:8px;"></div>
				<div class="form-grid-3">
					<div class="field">
						<label>Lista 1: DETAL (% Margen ÷ Factor ⇄ Precio) *</label>
						<div style="display:grid;grid-template-columns:82px 1fr;gap:5px;">
							<input type="text" inputmode="decimal" id="pm-detal-pct" autocomplete="off" placeholder="% Ej: 20" title="Escribe el % sobre venta (ej: 20 divide por 0,80; 15 divide por 0,85)" style="font-weight:800;text-align:center;" oninput="applyManualMarginPct('detal')" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-mayor-pct').focus();}">
							<input type="text" inputmode="decimal" id="pm-detal" autocomplete="off" placeholder="Precio COP" style="font-size:16px;font-weight:800;" oninput="recalcProdMargins()" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-mayor').focus();}">
						</div>
						<div class="margin-tag" id="pm-detal-margin">Margen: —</div>
					</div>
					<div class="field">
						<label>Lista 2: MAYORISTA (% Margen ÷ Factor ⇄ Precio) *</label>
						<div style="display:grid;grid-template-columns:82px 1fr;gap:5px;">
							<input type="text" inputmode="decimal" id="pm-mayor-pct" autocomplete="off" placeholder="% Ej: 12" title="Escribe el % sobre venta para Mayorista (ej: 12 divide por 0,88)" style="font-weight:800;text-align:center;" oninput="applyManualMarginPct('mayor')" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-min').focus();}">
							<input type="text" inputmode="decimal" id="pm-mayor" autocomplete="off" placeholder="Precio COP" style="font-size:16px;font-weight:800;" oninput="recalcProdMargins()" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-min').focus();}">
						</div>
						<div class="margin-tag" id="pm-mayor-margin">Margen: —</div>
					</div>
					<div class="field">
						<label>Precio MÍNIMO (Límite F7)</label>
						<input type="text" inputmode="decimal" id="pm-min" autocomplete="off" placeholder="Opcional" style="font-size:17px;font-weight:800;" onkeydown="if(event.key==='Enter'){event.preventDefault();document.getElementById('pm-stock-val').focus();}">
						<div class="margin-tag" style="color:#475569;">Protege descuentos en caja</div>
					</div>
				</div>
			</div>

			<!-- STOCK -->
			<div class="form-grid" id="pm-stock-grid" style="margin-top:12px;">
				<div class="field" id="pm-stock-mode-wrap">
					<label id="pm-stock-mode-lbl">Movimiento de Inventario (Bodega Principal)</label>
					<select id="pm-stock-mode">
						<option value="none">No modificar stock actual</option>
						<option value="add">➕ Sumar entrada de mercancía</option>
						<option value="sub">➖ Restar salida / merma</option>
						<option value="set">📌 Fijar conteo físico exacto</option>
					</select>
				</div>
				<div class="field">
					<label id="pm-stock-val-lbl">Stock Inicial en Bodega Principal (opcional)</label>
					<input type="text" inputmode="decimal" id="pm-stock-val" autocomplete="off" value="0" placeholder="Ej: 10 o 2.5">
				</div>
			</div>
		</div>
		<div class="modal-foot">
			<button type="button" class="btn btn-light" onclick="closeModals()">Cancelar</button>
			<button type="button" class="btn btn-primary" id="pm-save-new-btn" onclick="saveProduct(true)">➕ Guardar y Crear Otro</button>
			<button type="button" class="btn btn-green" id="pm-save-btn" onclick="saveProduct(false)">💾 Guardar Producto</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL AJUSTE MASIVO DE PRECIOS ==================== -->
<div id="bulk-modal" class="modal-bg">
	<div class="modal-box sm">
		<div class="modal-head">
			<span>⚡ Ajuste Masivo de Precios por Grupo</span>
			<button class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<div class="field" style="margin-bottom:10px;">
				<label>Grupo / Departamento a modificar</label>
				<select id="bulk-group"></select>
			</div>
			<div class="field" style="margin-bottom:10px;">
				<label>Lista de precios</label>
				<select id="bulk-level">
					<option value="both">Detal y Mayorista</option>
					<option value="detal">Solo Precio Detal</option>
					<option value="mayorista">Solo Precio Mayorista</option>
				</select>
			</div>
			<div class="form-grid">
				<div class="field">
					<label>Porcentaje (%) (+ subir / - bajar)</label>
					<input type="number" id="bulk-pct" step="0.5" placeholder="Ej: 5 o -5">
				</div>
				<div class="field">
					<label>Redondear a</label>
					<select id="bulk-round">
						<option value="100" selected>Múltiplos de 100 COP</option>
						<option value="50">Múltiplos de 50 COP</option>
						<option value="0">Sin redondeo</option>
					</select>
				</div>
			</div>
		</div>
		<div class="modal-foot">
			<button class="btn btn-light" onclick="closeModals()">Cancelar</button>
			<button class="btn btn-amber" onclick="runBulkAdjust()">Aplicar Ajuste Masivo</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL CREAR / EDITAR PROVEEDOR ==================== -->
<div id="sup-modal" class="modal-bg">
	<div class="modal-box sm">
		<div class="modal-head">
			<span id="supm-title">➕ Nuevo Proveedor</span>
			<button class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<input type="hidden" id="supm-id" value="0">
			<div class="field" style="margin-bottom:10px;"><label>Nombre / Razón Social *</label><input type="text" id="supm-name"></div>
			<div class="form-grid" style="margin-bottom:10px;">
				<div class="field"><label>NIT</label><input type="text" id="supm-nit"></div>
				<div class="field"><label>Teléfono</label><input type="text" id="supm-phone"></div>
			</div>
			<div class="field" style="margin-bottom:10px;"><label>Correo</label><input type="text" id="supm-email"></div>
			<div class="field"><label>Dirección</label><input type="text" id="supm-address"></div>
		</div>
		<div class="modal-foot">
			<button class="btn btn-light" onclick="closeModals()">Cancelar</button>
			<button class="btn btn-green" onclick="saveSupplier()">💾 Guardar Proveedor</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL CREAR / EDITAR CLIENTE ==================== -->
<div id="cust-modal" class="modal-bg">
	<div class="modal-box sm">
		<div class="modal-head">
			<span id="custm-title">➕ Nuevo Cliente</span>
			<button class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<input type="hidden" id="custm-id" value="0">
			<div class="field" style="margin-bottom:10px;"><label>Nombre completo / Tienda *</label><input type="text" id="custm-name"></div>
			<div class="form-grid" style="margin-bottom:10px;">
				<div class="field"><label>NIT / Cédula</label><input type="text" id="custm-nit"></div>
				<div class="field"><label>Teléfono / WhatsApp</label><input type="text" id="custm-phone"></div>
			</div>
			<div class="field" style="margin-bottom:10px;"><label>Dirección</label><input type="text" id="custm-address"></div>
			<div class="form-grid">
				<div class="field">
					<label>Tarifa asignada en TPV</label>
					<select id="custm-level">
						<option value="1">Nivel 1 — Detal</option>
						<option value="2">Nivel 2 — Mayorista</option>
					</select>
				</div>
				<div class="field">
					<label>Cupo de Crédito / Fiado (COP)</label>
					<input type="number" id="custm-limit" value="0" min="0" step="10000">
				</div>
			</div>
		</div>
		<div class="modal-foot">
			<button class="btn btn-light" onclick="closeModals()">Cancelar</button>
			<button class="btn btn-green" onclick="saveCustomer()">💾 Guardar Cliente</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL CALCULADORA / INDICADOR DE PORCENTAJES (FÓRMULA TIENDA ÷ 0,80 / ÷ 0,85) ==================== -->
<div id="margin-calc-modal" class="modal-bg">
	<div class="modal-box" style="max-width:760px;">
		<div class="modal-head">
			<span>Indicador y Calculadora de Porcentajes (Fórmula Tienda: Costo ÷ Factor)</span>
			<button type="button" class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<p style="margin-top:0;font-size:12.5px;color:#52525b;line-height:1.5;">
				Calcula precios de venta dividiendo el costo por el complemento del porcentaje (<b>20% = Costo ÷ 0,80</b> · <b>15% = Costo ÷ 0,85</b> · <b>25% = Costo ÷ 0,75</b>). Así, al sacar tu <b>15%</b> diario de la venta total, te queda exacto el capital para volver a surtir.
			</p>
			<div style="display:grid;grid-template-columns:1.2fr 1fr 0.9fr 0.9fr;gap:10px;margin-bottom:12px;">
				<div class="field">
					<label>Costo del Producto (COP)</label>
					<input type="text" inputmode="numeric" id="mc-cost" value="10000" style="font-size:17px;font-weight:800;" oninput="renderMarginCalcTable()">
				</div>
				<div class="field">
					<label>Precio que quieres revisar (opcional)</label>
					<input type="text" inputmode="numeric" id="mc-check-price" placeholder="Ej: 12500" style="font-size:16px;font-weight:700;" oninput="renderMarginCalcTable()">
				</div>
				<div class="field">
					<label>% Personalizado</label>
					<input type="number" id="mc-custom-pct" value="22" min="1" max="90" step="0.5" style="font-weight:800;" oninput="renderMarginCalcTable()">
				</div>
				<div class="field">
					<label>Redondeo COP</label>
					<select id="mc-round" onchange="renderMarginCalcTable()">
						<option value="50" selected>$ 50</option>
						<option value="100">$ 100</option>
						<option value="1">Exacto</option>
					</select>
				</div>
			</div>

			<!-- Indicador visual cuando el usuario escribe un precio a revisar -->
			<div id="mc-reverse-box" style="display:none;margin-bottom:12px;padding:11px 14px;border-radius:9px;border:1px solid #d4d4d8;background:#fafafa;"></div>

			<div class="table-wrap">
				<table>
					<thead>
						<tr>
							<th>Margen (%)</th>
							<th>Fórmula (Divisor)</th>
							<th class="num">Precio Exacto</th>
							<th class="num" style="background:#111111;color:#ffffff;">Precio Sugerido</th>
							<th class="num">Ganancia / Und</th>
							<th>Indicador (vs 15% diario)</th>
						</tr>
					</thead>
					<tbody id="mc-tbody"></tbody>
				</table>
			</div>
		</div>
		<div class="modal-foot">
			<button type="button" class="btn btn-light" onclick="closeModals()">Cerrar</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL EXCEL: EXPORTAR E IMPORTAR INVENTARIO ==================== -->
<div id="excel-modal" class="modal-bg">
	<div class="modal-box" style="max-width:860px;">
		<div class="modal-head">
			<span>Inventario en Excel (.xlsx / .csv)</span>
			<button type="button" class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body">
			<div style="display:flex;gap:8px;margin-bottom:14px;border-bottom:1px solid #e4e4e7;padding-bottom:10px;">
				<button type="button" id="xl-tab-export" class="btn btn-primary btn-sm" onclick="switchExcelTab('export')">Exportar a Excel (.xlsx)</button>
				<button type="button" id="xl-tab-import" class="btn btn-light btn-sm" onclick="switchExcelTab('import')">Importar desde Excel / CSV</button>
			</div>

			<!-- SUB-PESTAÑA EXPORTAR -->
			<div id="xl-pane-export">
				<p style="margin-top:0;font-size:13px;color:#52525b;line-height:1.5;">
					Descarga tu catálogo real en formato <b>Excel (.xlsx)</b> con códigos de barras protegidos como texto (sin perder ceros), costos sin/con IVA, <b>Lista 1 Detal</b>, <b>Lista 2 Mayorista</b>, stock y una hoja adicional de <b>Resumen Inventario</b>. El mismo archivo se puede editar y volver a importar.
				</p>
				<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-top:12px;">
					<div style="border:1px solid #e4e4e7;border-radius:10px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
						<div>
							<div style="font-weight:800;font-size:14px;margin-bottom:4px;">Catálogo Completo</div>
							<div style="font-size:12px;color:#52525b;">Exporta todos los productos de la base de datos con precios, costos, IVA y stock actual.</div>
						</div>
						<button type="button" class="btn btn-primary" onclick="downloadInventoryExcel('all')">Descargar Todo (.xlsx)</button>
					</div>
					<div style="border:1px solid #e4e4e7;border-radius:10px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
						<div>
							<div style="font-weight:800;font-size:14px;margin-bottom:4px;">Solo Filtro Actual</div>
							<div style="font-size:12px;color:#52525b;">Exporta solo lo que tienes filtrado (ej: un grupo, pesables kg, sin costo o con pérdida).</div>
						</div>
						<button type="button" class="btn btn-light" onclick="downloadInventoryExcel('filtered')">Descargar Filtrado (.xlsx)</button>
					</div>
					<div style="border:1px solid #e4e4e7;border-radius:10px;padding:14px;display:flex;flex-direction:column;justify-content:space-between;gap:10px;">
						<div>
							<div style="font-weight:800;font-size:14px;margin-bottom:4px;">Plantilla de Ejemplo</div>
							<div style="font-size:12px;color:#52525b;">Archivo limpio con 2 ejemplos (unidad y kilo) + hoja de instrucciones para llenar nuevos productos.</div>
						</div>
						<button type="button" class="btn btn-light" onclick="downloadInventoryExcel('template')">Descargar Plantilla (.xlsx)</button>
					</div>
				</div>
			</div>

			<!-- SUB-PESTAÑA IMPORTAR -->
			<div id="xl-pane-import" style="display:none;">
				<p style="margin-top:0;font-size:13px;color:#52525b;line-height:1.5;">
					Sube un archivo <b>.xlsx, .xls o .csv</b> (nuestra plantilla exportada o archivos de <b>Mayasis</b> de Inventario/Precios). Primero verás una <b>vista previa sin modificar nada</b> y antes de guardar se crea un <b>respaldo SQL automático</b>.
				</p>

				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:12px;background:#f4f4f5;border:1px dashed #a1a1aa;border-radius:10px;">
					<input type="file" id="xl-file-input" accept=".xlsx,.xls,.csv" style="flex:1;min-width:220px;background:#fff;padding:6px;border-radius:6px;border:1px solid #d4d4d8;">
					<button type="button" class="btn btn-primary" id="xl-analyze-btn" onclick="previewExcelImport()">1. Analizar Archivo</button>
				</div>

				<div id="xl-error" class="pm-err" style="margin-top:10px;"></div>

				<div id="xl-preview-wrap" style="display:none;margin-top:14px;">
					<div style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:10px;">
						<div style="border:1px solid #e4e4e7;border-radius:8px;padding:9px 11px;">
							<div style="font-size:11px;color:#71717a;font-weight:700;text-transform:uppercase;">Filas leídas</div>
							<div id="xl-st-total" style="font-size:20px;font-weight:800;">0</div>
						</div>
						<div style="border:1px solid #e4e4e7;border-radius:8px;padding:9px 11px;">
							<div style="font-size:11px;color:#71717a;font-weight:700;text-transform:uppercase;">Nuevos a crear</div>
							<div id="xl-st-create" style="font-size:20px;font-weight:800;">0</div>
						</div>
						<div style="border:1px solid #e4e4e7;border-radius:8px;padding:9px 11px;">
							<div style="font-size:11px;color:#71717a;font-weight:700;text-transform:uppercase;">Existentes a actualizar</div>
							<div id="xl-st-update" style="font-size:20px;font-weight:800;">0</div>
						</div>
						<div style="border:1px solid #e4e4e7;border-radius:8px;padding:9px 11px;">
							<div style="font-size:11px;color:#71717a;font-weight:700;text-transform:uppercase;">Precio &lt; Costo</div>
							<div id="xl-st-loss" style="font-size:20px;font-weight:800;color:#b91c1c;">0</div>
						</div>
					</div>

					<div style="font-size:12px;color:#52525b;margin-bottom:10px;">
						<b>Columnas detectadas:</b> <span id="xl-detected-cols"></span>
					</div>

					<div id="xl-warnings-box" style="display:none;background:#fef2f2;border:1px solid #fecaca;color:#991b1b;padding:8px 10px;border-radius:8px;font-size:12px;margin-bottom:10px;"></div>

					<div style="background:#fafafa;border:1px solid #e4e4e7;border-radius:9px;padding:11px;margin-bottom:10px;">
						<div style="font-size:12.5px;font-weight:800;margin-bottom:8px;">¿Qué deseas actualizar al confirmar?</div>
						<div style="display:flex;gap:14px;flex-wrap:wrap;font-size:12.5px;margin-bottom:8px;">
							<label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" id="xl-opt-create" checked> Crear productos nuevos</label>
							<label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" id="xl-opt-update" checked> Actualizar existentes</label>
							<label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" id="xl-opt-prices" checked> Precios (Detal / Mayorista)</label>
							<label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" id="xl-opt-costs" checked> Costos e IVA</label>
							<label style="display:inline-flex;align-items:center;gap:5px;cursor:pointer;"><input type="checkbox" id="xl-opt-cats" checked> Categorías / Grupos</label>
						</div>
						<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:12.5px;">
							<label for="xl-opt-stock" style="font-weight:700;">Cantidades de Stock:</label>
							<select id="xl-opt-stock" style="padding:5px 8px;border:1px solid #d4d4d8;border-radius:6px;font-size:12.5px;">
								<option value="ignore">No modificar el stock actual (más seguro)</option>
								<option value="set">Reemplazar stock al valor del Excel</option>
								<option value="add">Sumar cantidades del Excel al stock actual</option>
							</select>
						</div>
					</div>

					<div class="table-wrap" style="max-height:230px;overflow-y:auto;">
						<table>
							<thead>
								<tr>
									<th>Fila</th>
									<th>Acción</th>
									<th>Ref</th>
									<th>Barras</th>
									<th>Producto</th>
									<th>Und</th>
									<th class="num">IVA</th>
									<th class="num">Costo c/IVA</th>
									<th class="num">Detal</th>
									<th class="num">Mayorista</th>
									<th class="num">Stock</th>
								</tr>
							</thead>
							<tbody id="xl-sample-tbody"></tbody>
						</table>
					</div>

					<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;margin-top:12px;flex-wrap:wrap;">
						<span style="font-size:12px;color:#52525b;">Se guardará un respaldo SQL automático antes de importar.</span>
						<button type="button" class="btn btn-primary" id="xl-commit-btn" onclick="commitExcelImport()">2. Confirmar e Importar Inventario</button>
					</div>
				</div>

				<div id="xl-result-box" style="display:none;margin-top:12px;padding:12px 14px;border-radius:9px;background:#f4f4f5;border:1px solid #111111;font-size:13px;line-height:1.55;"></div>
			</div>
		</div>
		<div class="modal-foot">
			<button type="button" class="btn btn-light" onclick="closeModals()">Cerrar</button>
		</div>
	</div>
</div>

<!-- ==================== MODAL EDITAR FACTURA GUARDADA ==================== -->
<div id="edit-inv-modal" class="modal-bg">
	<div class="modal-box" style="max-width:860px;">
		<div class="modal-head">
			<span id="ei-title">Editar Factura</span>
			<button type="button" class="modal-close" onclick="closeModals()">&times;</button>
		</div>
		<div class="modal-body" style="max-height:76vh;overflow-y:auto;">
			<input type="hidden" id="ei-facid" value="0">
			<div id="ei-error-box" class="pm-err"></div>
			<div id="ei-paid-banner" style="display:none;margin-bottom:10px;padding:8px 12px;border-radius:8px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:12.5px;font-weight:600;"></div>

			<div style="display:grid;grid-template-columns:150px 1fr 200px;gap:10px;margin-bottom:12px;">
				<div class="field" style="margin:0;">
					<label>Fecha</label>
					<input type="date" id="ei-date">
				</div>
				<div class="field" style="margin:0;">
					<label>Cliente</label>
					<select id="ei-soc"></select>
				</div>
				<div class="field" style="margin:0;">
					<label>Medio de Pago / Estado</label>
					<select id="ei-pay">
						<option value="LIQ">Efectivo (Contado)</option>
						<option value="CB">Bold / Tarjeta</option>
						<option value="VIR">Nequi / Transferencia</option>
						<option value="CREDITO">Crédito / Fiado</option>
					</select>
				</div>
			</div>

			<div style="position:relative;margin-bottom:8px;">
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<input type="text" id="ei-add-q" autocomplete="off" style="flex:1;min-width:260px;padding:9px 12px;border:1.5px solid #111111;border-radius:8px;font-size:13.5px;font-weight:600;" placeholder="F12 Escanea código de barras, escribe 5*código o busca nombre (↑↓ + Enter)..." oninput="debounceEditInvSearch()" onkeydown="onEditInvSearchKey(event)">
					<div style="display:inline-flex;border:1px solid #d4d4d8;border-radius:8px;overflow:hidden;">
						<button type="button" id="ei-lvl-1" class="btn btn-primary btn-sm" style="border-radius:0;border:none;" onclick="eiSwitchPriceList(1)" title="Cambiar toda la factura a Lista 1 DETAL (F2)">L1 Detal</button>
						<button type="button" id="ei-lvl-2" class="btn btn-light btn-sm" style="border-radius:0;border:none;" onclick="eiSwitchPriceList(2)" title="Cambiar toda la factura a Lista 2 MAYORISTA (F2)">L2 Mayorista</button>
					</div>
					<button type="button" class="btn btn-light btn-sm" onclick="addFreeLineToEditInv()" title="Agregar un renglón libre sin código">+ Libre</button>
				</div>
				<div id="ei-search-results" style="display:none;position:absolute;left:0;right:0;top:100%;z-index:50;background:#ffffff;border:1.5px solid #111111;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,0.16);max-height:240px;overflow-y:auto;margin-top:3px;"></div>
			</div>

			<!-- Barra de atajos completa estilo Caja TPV -->
			<div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;margin-bottom:8px;padding:6px 8px;background:#f4f4f5;border:1px solid #e4e4e7;border-radius:8px;">
				<button type="button" class="btn btn-light btn-sm" onclick="eiFocusSearch()" title="Buscar o escanear código de barras (F12)"><b>F12</b> Buscar</button>
				<button type="button" class="btn btn-light btn-sm" onclick="eiSwitchPriceList(editInvPriceLevel === 2 ? 1 : 2)" title="Alternar Lista 1 Detal / Lista 2 Mayorista (F2)"><b>F2</b> Tarifa</button>
				<button type="button" id="ei-f4-btn" class="btn btn-light btn-sm" onclick="eiToggleRowMode()" title="Elegir otra línea sin mouse con ↑/↓ (F4)"><b>F4</b> Filas (↑↓)</button>
				<button type="button" class="btn btn-primary btn-sm" onclick="eiOpenQuickPrompt('qty')" title="Cambiar cantidad o peso en gramos (F5 o *)"><b>F5</b> Cant / Peso</button>
				<button type="button" class="btn btn-light btn-sm" onclick="eiOpenQuickPrompt('scale')" title="Leer peso directo de la báscula electrónica COM/USB (F8)"><b>F8</b> Báscula</button>
				<button type="button" class="btn btn-primary btn-sm" onclick="eiOpenQuickPrompt('price')" title="Cambiar precio unitario o total de la línea (F7)"><b>F7</b> Precio</button>
				<button type="button" class="btn btn-light btn-sm" onclick="eiStepQtySelected(-1)" title="Restar 1 (−)">−1</button>
				<button type="button" class="btn btn-light btn-sm" onclick="eiStepQtySelected(1)" title="Sumar 1 (+)">+1</button>
				<button type="button" class="btn btn-red btn-sm" onclick="eiDeleteSelected()" title="Quitar producto seleccionado (Supr)"><b>Supr</b> Quitar</button>
				<span id="ei-active-lbl" style="margin-left:auto;font-size:11.5px;font-weight:700;color:#27272a;max-width:210px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
			</div>

			<!-- Banner F4 Modo Filas (sin mouse, igual que Caja) -->
			<div id="ei-edit-banner" style="display:none;margin-bottom:8px;padding:7px 11px;background:#18181b;color:#ffffff;border-radius:8px;font-size:12px;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;">
				<span id="ei-edit-banner-text"><b>MODO FILAS (F4):</b> ↑ / ↓ elegir línea · Enter/F5 cant/peso · F8 báscula · F7 precio · + / − · Supr quitar · Esc volver al lector</span>
				<button type="button" class="btn btn-sm" style="background:#ffffff;color:#111111;border:none;font-weight:800;padding:4px 10px;" onclick="eiToggleRowMode(false)">Esc · Volver al lector</button>
			</div>

			<!-- Sub-barra rápida F5 (Cantidad/Gramos), F7 (Precio Unit/Total) y F8 (Báscula Electrónica) -->
			<div id="ei-quick-box" style="display:none;margin-bottom:9px;padding:10px 12px;background:#111111;color:#ffffff;border-radius:8px;">
				<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
					<span id="ei-q-title" style="font-weight:800;font-size:13px;">F5 Cantidad / Peso</span>
					<div id="ei-q-mode-wrap" style="display:none;gap:4px;">
						<button type="button" id="ei-qm-a" class="btn btn-sm" style="background:#ffffff;color:#111111;border:none;font-weight:800;" onclick="eiSetQuickSubMode('a')">Opción A</button>
						<button type="button" id="ei-qm-b" class="btn btn-sm" style="background:#27272a;color:#d4d4d8;border:1px solid #52525b;" onclick="eiSetQuickSubMode('b')">Opción B</button>
					</div>
					<div id="ei-scale-controls" style="display:none;gap:6px;align-items:center;flex-wrap:wrap;">
						<select id="ei-scale-baud" style="padding:4px 6px;border-radius:5px;border:1px solid #52525b;background:#27272a;color:#ffffff;font-size:12px;" onchange="localStorage.setItem('maxpos_scale_baud', this.value)">
							<option value="9600">9600 bps</option>
							<option value="4800">4800 bps</option>
							<option value="19200">19200 bps</option>
							<option value="115200">115200 bps</option>
						</select>
						<button type="button" class="btn btn-sm" style="background:#ffffff;color:#111111;border:none;font-weight:800;" onclick="eiConnectScale()">Conectar COM/USB</button>
						<button type="button" class="btn btn-sm" style="background:#27272a;color:#ffffff;border:1px solid #52525b;" onclick="eiRequestScaleReading()">Leer Peso</button>
					</div>
				</div>
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<input type="text" id="ei-q-input" inputmode="decimal" autocomplete="off" style="flex:1;min-width:150px;padding:8px 10px;border:1.5px solid #ffffff;border-radius:6px;font-size:16px;font-weight:800;text-align:right;background:#ffffff;color:#111111;" oninput="eiUpdateQuickPreview()" onkeydown="eiQuickKey(event)">
					<span id="ei-q-preview" style="font-size:12.5px;font-weight:700;color:#4ade80;min-width:160px;"></span>
					<button type="button" id="ei-q-scale-shortcut" class="btn btn-sm" style="display:none;background:#27272a;color:#ffffff;border:1px solid #52525b;padding:8px 10px;" onclick="eiOpenQuickPrompt('scale')">F8 Báscula</button>
					<button type="button" class="btn btn-sm" style="background:#ffffff;color:#111111;border:none;font-weight:800;padding:8px 14px;" onclick="eiApplyQuickPrompt()">Aplicar (Enter)</button>
					<button type="button" class="btn btn-sm" style="background:#27272a;color:#ffffff;border:1px solid #52525b;padding:8px 10px;" onclick="eiCloseQuickPrompt()">Esc</button>
				</div>
				<div id="ei-q-hint" style="margin-top:5px;font-size:11.5px;color:#a1a1aa;"></div>
			</div>

			<div class="table-wrap" style="border:1px solid #e4e4e7;border-radius:8px;">
				<table>
					<thead>
						<tr>
							<th>Producto</th>
							<th class="num" style="width:105px;">Cant. / Peso</th>
							<th class="num" style="width:130px;">P. Unit. (c/IVA)</th>
							<th class="num" style="width:115px;">Subtotal</th>
							<th style="width:52px;text-align:center;">Quitar</th>
						</tr>
					</thead>
					<tbody id="ei-lines-tbody"></tbody>
				</table>
			</div>

			<div style="margin-top:12px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 14px;background:#f4f4f5;border:1px solid #e4e4e7;border-radius:8px;">
				<div style="font-size:12.5px;color:#52525b;">
					Líneas: <b id="ei-sum-lines" style="color:#111111;">0</b> ·
					Base: <b id="ei-sum-ht" style="color:#111111;">$ 0</b> ·
					IVA: <b id="ei-sum-tva" style="color:#111111;">$ 0</b>
				</div>
				<div style="font-size:18px;font-weight:900;color:#111111;">
					TOTAL: <span id="ei-sum-ttc">$ 0</span>
				</div>
			</div>

			<div class="field" style="margin-top:10px;margin-bottom:0;">
				<label>Nota / motivo de edición (opcional)</label>
				<input type="text" id="ei-note" placeholder="Ej. Se corrigió cantidad o se agregó producto...">
			</div>
		</div>
		<div class="modal-foot" style="justify-content:space-between;flex-wrap:wrap;gap:8px;">
			<span style="font-size:11.5px;color:#71717a;">Ajusta inventario (Kardex), pagos y totales automáticamente · Escanea barras directo o usa F2/F4/F5/F7/F8/F9/F10/F12.</span>
			<div style="display:flex;gap:8px;">
				<button type="button" class="btn btn-light" onclick="closeModals()">Cancelar</button>
				<button type="button" class="btn btn-light" id="ei-save-btn" onclick="saveEditedInvoice(false)">Guardar Cambios (F9)</button>
				<button type="button" class="btn btn-primary" id="ei-save-print-btn" onclick="saveEditedInvoice(true)">Guardar e Imprimir POS-80C (Av Pág / F10)</button>
			</div>
		</div>
	</div>
</div>

<div id="toast"></div>

<script>
const TOKEN = <?php echo json_encode($token); ?>;
const API = 'api.php';
const DOL_ROOT = <?php echo json_encode(DOL_URL_ROOT); ?>;

let META = { groups: [], subcats: [], suppliers: [], next_code: '2700', suggested_ean13: '' };
let prodPage = 1;
let prodPages = 1;
let prodCache = [];
let dailyData = null;
let withdrawBase = 'SALES';
let monthlyData = null;
let searchTimer = null;

function cop(v) {
	const n = Math.round(parseFloat(v) || 0);
	const sign = n < 0 ? '-' : '';
	return sign + '$ ' + Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

// Smart Colombian peso/number parser: accepts "15000", "15.000", "$ 15.000", "1.250.000", "15000,50"
function parseCopInput(raw) {
	let s = String(raw == null ? '' : raw).replace(/[^0-9.,-]/g, '').trim();
	if (!s) return 0;
	// If multiple dots (e.g. 1.250.000) or dot followed by exactly 3 digits (e.g. 15.000), dots are thousands separators
	if (/^-?\d+(\.\d{3})+(,\d+)?$/.test(s)) {
		s = s.replace(/\./g, '').replace(',', '.');
	} else if (/^-?\d+(,\d{3})+(\.\d+)?$/.test(s)) {
		s = s.replace(/,/g, '');
	} else if ((s.match(/\./g) || []).length > 1) {
		s = s.replace(/\./g, '');
	} else {
		s = s.replace(',', '.');
	}
	const n = parseFloat(s);
	return isNaN(n) ? 0 : n;
}

function parseQtyInput(raw) {
	const s = String(raw == null ? '' : raw).replace(/[^0-9.,-]/g, '').replace(',', '.').trim();
	const n = parseFloat(s);
	return isNaN(n) ? 0 : n;
}

function esc(s) {
	return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function showToast(msg, type) {
	const el = document.getElementById('toast');
	el.className = type || '';
	el.textContent = msg;
	el.style.display = 'block';
	clearTimeout(window._tTimer);
	window._tTimer = setTimeout(() => { el.style.display = 'none'; }, 3500);
}

async function apiGet(params) {
	const qs = new URLSearchParams({ ...params, token: TOKEN }).toString();
	const r = await fetch(API + '?' + qs);
	return r.json();
}

async function apiPost(params) {
	const body = new URLSearchParams({ ...params, token: TOKEN });
	const r = await fetch(API, { method: 'POST', body });
	return r.json();
}

function switchTab(id) {
	document.querySelectorAll('.nav-tab').forEach(b => {
		const isAct = (b.dataset.tab === id);
		b.classList.toggle('active', isAct);
		if (isAct && b.dataset.title) {
			const ttl = document.getElementById('page-section-title');
			if (ttl) ttl.textContent = b.dataset.title;
		}
	});
	document.querySelectorAll('.tab-pane').forEach(p => p.classList.toggle('active', p.id === id));
	if (id === 'tab-purchases' && typeof loadPurchasesTab === 'function') loadPurchasesTab();
	if (id === 'tab-customers' && typeof loadCustomersAndReceivables === 'function') loadCustomersAndReceivables();
	if (id === 'tab-inventory' && typeof loadInventoryTab === 'function') loadInventoryTab();
	if (id === 'tab-closure') {
		loadDailySummary();
		if (typeof loadClosuresHistory === 'function') loadClosuresHistory();
	}
	if (id === 'tab-monthly') loadMonthlyReport();
	if (id === 'tab-invoices') loadInvoicesList(1);
	if (id === 'tab-ledger' && typeof loadLedgerMonth === 'function') loadLedgerMonth();
	if (id === 'tab-bot' && typeof loadBotTab === 'function') loadBotTab();
	if (id === 'tab-security' && typeof loadSecurityTab === 'function') loadSecurityTab();
}

async function printInvoiceDirectPos(facid, ref) {
	try {
		const fd = new URLSearchParams();
		fd.append('action', 'print_receipt');
		fd.append('token', TOKEN);
		fd.append('facid', String(facid));
		const r = await fetch('api_print.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const res = await r.json();
		if (res && res.ok) {
			showToast('Tirilla ' + (ref || '') + ' enviada a ' + (res.printer || 'POS-80C') + ' (corte automático).', 'ok');
		} else {
			showToast((res && res.error) ? res.error : 'No se pudo imprimir directo.', 'err');
		}
	} catch (e) {
		showToast('Error conectando con la impresora térmica.', 'err');
	}
}

function closeModals() {
	document.querySelectorAll('.modal-bg').forEach(m => m.classList.remove('open'));
}

/* ==================== METADATA & PRODUCTS ==================== */
async function loadMeta() {
	try {
		const res = await apiGet({ action: 'meta' });
		if (!res || !res.ok) return false;
		META = res;

		const prevFilter = document.getElementById('prod-group-filter').value || '0';
		const grpOpts = '<option value="0">Todos los grupos</option>' +
			META.groups.map(g => `<option value="${g.id}">${esc(g.label)}</option>`).join('');
		document.getElementById('prod-group-filter').innerHTML = grpOpts;
		document.getElementById('prod-group-filter').value = prevFilter;

		const prevPmGrp = document.getElementById('pm-group').value || '0';
		const prevSup = document.getElementById('pm-supplier').value || '0';
		const grpModalOpts = '<option value="0">— Seleccionar grupo —</option>' +
			META.groups.map(g => `<option value="${g.id}">${esc(g.label)}</option>`).join('');
		document.getElementById('pm-group').innerHTML = grpModalOpts;
		document.getElementById('pm-group').value = prevPmGrp;
		document.getElementById('bulk-group').innerHTML = grpModalOpts;

		document.getElementById('pm-supplier').innerHTML = '<option value="0">— Sin proveedor —</option>' +
			META.suppliers.map(s => `<option value="${s.id}">${esc(s.name)}</option>`).join('');
		document.getElementById('pm-supplier').value = prevSup;
		renderAuditAlertStrip(META.audit || null);
		return true;
	} catch (e) {
		console.error('loadMeta error:', e);
		return false;
	}
}

function applyQuickAuditFilter(mode) {
	const sel = document.getElementById('prod-audit-filter');
	if (!sel) return;
	sel.value = (sel.value === mode) ? '' : mode;
	loadProducts(1);
}

function renderAuditAlertStrip(aud) {
	const bkpEl = document.getElementById('sb-backup-status');
	if (bkpEl && aud) {
		if (aud.today_backup) {
			bkpEl.textContent = 'Backup hoy ✓';
			bkpEl.style.color = '#111111';
			bkpEl.title = 'Respaldo automático al día: ' + aud.today_backup;
		} else {
			bkpEl.textContent = 'Sin backup hoy';
			bkpEl.style.color = '#b91c1c';
		}
	}
	const strip = document.getElementById('prod-audit-strip');
	const pills = document.getElementById('prod-audit-pills');
	if (!strip || !pills || !aud) return;
	const chips = [];
	if (aud.loss > 0) {
		chips.push(`<button type="button" class="btn btn-sm" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;" onclick="applyQuickAuditFilter('loss')">⚠ ${aud.loss} con Costo &gt; Precio</button>`);
	}
	if (aud.no_cost > 0) {
		chips.push(`<button type="button" class="btn btn-sm" style="background:#fffbeb;color:#92400e;border:1px solid #fde68a;" onclick="applyQuickAuditFilter('no_cost')">⚠ ${aud.no_cost} sin costo ($ 0)</button>`);
	}
	if (aud.neg_stock > 0) {
		chips.push(`<button type="button" class="btn btn-light btn-sm" onclick="applyQuickAuditFilter('neg_stock')">${aud.neg_stock} stock negativo</button>`);
	}
	if (aud.fiado_count > 0) {
		chips.push(`<button type="button" class="btn btn-light btn-sm" onclick="switchTab('tab-customers')">Fiado pendiente: ${aud.fiado_count} (${cop(aud.fiado_total)})</button>`);
	}
	if (chips.length > 0) {
		pills.innerHTML = '<b style="color:#111111;margin-right:2px;">Revisión rápida:</b>' + chips.join('');
		strip.style.display = 'flex';
	} else {
		strip.style.display = 'none';
	}
}

function populateSubcats(selectedSubId) {
	const gid = parseInt(document.getElementById('pm-group').value, 10) || 0;
	const list = META.subcats.filter(c => c.parent_id === gid);
	document.getElementById('pm-subcat').innerHTML = '<option value="0">— Directo en el grupo —</option>' +
		list.map(c => `<option value="${c.id}" ${c.id === selectedSubId ? 'selected' : ''}>${esc(c.label)}</option>`).join('');
}

async function loadProducts(page) {
	prodPage = page || 1;
	const q = document.getElementById('prod-q').value.trim();
	const group_id = document.getElementById('prod-group-filter').value;
	const only_weighed = document.getElementById('prod-only-kg').checked ? 1 : 0;
	const audit = (document.getElementById('prod-audit-filter')?.value || '').trim();

	const res = await apiGet({ action: 'search_products', q, group_id, only_weighed, audit, page: prodPage });
	if (!res.ok) { showToast(res.error || 'Error cargando productos', 'err'); return; }

	prodCache = res.items || [];
	prodPages = res.pages || 1;
	document.getElementById('prod-count-info').textContent = `Mostrando ${prodCache.length} de ${res.total} productos`;
	document.getElementById('prod-page-info').textContent = `Página ${res.page} / ${prodPages}`;
	document.getElementById('prod-prev').disabled = (prodPage <= 1);
	document.getElementById('prod-next').disabled = (prodPage >= prodPages);

	const tb = document.getElementById('prod-tbody');
	if (!prodCache.length) {
		tb.innerHTML = '<tr><td colspan="12" style="text-align:center;padding:24px;color:#71717a;">No se encontraron productos con este filtro.</td></tr>';
		return;
	}
	const fmtPctTag = (sale, cost) => {
		if (!cost || cost <= 0) return '<div style="font-size:10.5px;color:#b91c1c;font-weight:700;">Sin costo</div>';
		if (!sale || sale <= 0) return '<div style="font-size:10.5px;color:#71717a;">—</div>';
		// Margen real sobre venta (fórmula tienda de barrio: 1 - costo/precio)
		const pct = ((sale - cost) / sale) * 100;
		const factor = (cost / sale).toFixed(2).replace('.', ',');
		if (pct < -0.05) {
			return `<div style="font-size:10.5px;font-weight:800;color:#b91c1c;">PÉRDIDA ${pct.toFixed(1)}%</div>`;
		}
		if (pct < 14.95) {
			return `<div style="font-size:10.5px;font-weight:700;color:#b45309;" title="Margen sobre venta menor al 15% diario (${cost}/${sale} = ${factor})">${pct.toFixed(1)}% (÷${factor})</div>`;
		}
		const clr = pct >= 20 ? '#15803d' : '#111111';
		return `<div style="font-size:10.5px;font-weight:700;color:${clr};" title="Margen real sobre venta (÷${factor})">${pct.toFixed(1)}% (÷${factor})</div>`;
	};
	tb.innerHTML = prodCache.map((p, idx) => `
		<tr>
			<td><b>${esc(p.ref)}</b></td>
			<td style="font-family:monospace;">${esc(p.barcode)}</td>
			<td><b>${esc(p.label)}</b> ${p.tosell ? '' : '<span class="badge badge-gray">Oculto</span>'}</td>
			<td style="font-size:12px;color:#71717a;">${esc(p.cat_display)}</td>
			<td class="num">${cop(p.cost_ttc)}</td>
			<td class="num" style="font-weight:800;color:#111111;">${cop(p.detal_ttc)}${fmtPctTag(p.detal_ttc, p.cost_ttc)}</td>
			<td class="num" style="font-weight:800;color:#111111;">${cop(p.mayorista_ttc)}${fmtPctTag(p.mayorista_ttc, p.cost_ttc)}</td>
			<td class="num" style="color:#71717a;">${cop(p.min_ttc)}</td>
			<td class="num">${p.iva}%</td>
			<td>${p.is_kg ? '<span class="badge badge-gray">kg</span>' : '<span class="badge badge-gray">und</span>'}</td>
			<td class="num" style="color:${p.stock < 0 ? '#b91c1c' : '#18181b'};font-weight:${p.stock < 0 ? '800' : '500'};">${p.stock}</td>
			<td style="white-space:nowrap;">
				<button class="btn btn-primary btn-sm" onclick="openProductModal(${idx})" title="Editar producto, costos, IVA y % margen">Editar</button>
				<button class="btn btn-light btn-sm" onclick="openKardexFromProduct(${p.id})" title="Ver Kardex">Kardex</button>
				<button class="btn btn-light btn-sm" onclick="openProductLabel(${p.id})" title="Imprimir hablador">Etiqueta</button>
			</td>
		</tr>
	`).join('');
}

function changeProdPage(delta) {
	const next = prodPage + delta;
	if (next >= 1 && next <= prodPages) loadProducts(next);
}

function setProdModalError(msg) {
	const box = document.getElementById('pm-error-box');
	if (!msg) {
		box.textContent = '';
		box.classList.remove('open');
	} else {
		box.textContent = '⚠️ ' + msg;
		box.classList.add('open');
	}
}

function openProductModal(cacheIdx) {
	if (document.activeElement && typeof document.activeElement.blur === 'function') {
		document.activeElement.blur();
	}
	setProdModalError('');

	const isEdit = (cacheIdx !== null && cacheIdx !== undefined && prodCache[cacheIdx]);
	const p = isEdit ? prodCache[cacheIdx] : null;
	const suggestedRef = META.next_code || '';

	document.getElementById('pm-id').value = p ? p.id : 0;
	document.getElementById('pm-title').textContent = p ? `✏️ Editar Producto [${p.ref}] ${p.label}` : '➕ Crear Nuevo Producto';
	document.getElementById('pm-ref').value = p ? p.ref : suggestedRef;
	document.getElementById('pm-barcode').value = p ? p.barcode : '';
	document.getElementById('pm-label').value = p ? p.label : '';
	document.getElementById('pm-iva').value = p ? String(Math.round(p.iva)) : '19';
	document.getElementById('pm-unit').value = p && p.is_kg ? '1' : '0';
	document.getElementById('pm-tosell').value = p ? String(p.tosell) : '1';
	document.getElementById('pm-group').value = p ? String(p.group_id || 0) : '0';
	populateSubcats(p ? p.subcat_id : 0);
	document.getElementById('pm-new-subcat').value = '';
	document.getElementById('pm-supplier').value = p ? String(p.supplier_id || 0) : '0';
	document.getElementById('pm-cost-ht').value = p && p.cost_ht > 0 ? Math.round(p.cost_ht) : '';
	document.getElementById('pm-cost').value = p && p.cost_ttc > 0 ? Math.round(p.cost_ttc) : '';
	document.getElementById('pm-detal').value = p && p.detal_ttc > 0 ? Math.round(p.detal_ttc) : '';
	document.getElementById('pm-mayor').value = p && p.mayorista_ttc > 0 ? Math.round(p.mayorista_ttc) : '';
	document.getElementById('pm-min').value = p && p.min_ttc > 0 ? Math.round(p.min_ttc) : '';

	const modeWrap = document.getElementById('pm-stock-mode-wrap');
	const saveNewBtn = document.getElementById('pm-save-new-btn');
	const autoRecalcEl = document.getElementById('pm-auto-recalc');
	if (p) {
		// Producto existente: deja sus precios quietos y solo muestra el % real que se está ganando
		modeWrap.style.display = 'block';
		saveNewBtn.style.display = 'none';
		if (autoRecalcEl) autoRecalcEl.checked = false;
		document.getElementById('pm-stock-mode').value = 'none';
		document.getElementById('pm-stock-mode-lbl').textContent = 'Ajustar Inventario (Bodega Principal)';
		document.getElementById('pm-stock-val-lbl').textContent = `Cantidad (Stock actual: ${p.stock})`;
		document.getElementById('pm-stock-val').value = '0';
		recalcProdMargins(false);
	} else {
		// Producto NUEVO: aplica regla fija del negocio 20% Detal (÷0,80) y 15% Mayorista (÷0,85) automático al digitar el costo
		modeWrap.style.display = 'none';
		saveNewBtn.style.display = 'inline-flex';
		if (autoRecalcEl) autoRecalcEl.checked = true;
		document.getElementById('pm-detal-pct').value = '20';
		document.getElementById('pm-mayor-pct').value = '15';
		document.getElementById('pm-stock-val-lbl').textContent = 'Stock Inicial en Bodega Principal (opcional)';
		document.getElementById('pm-stock-val').value = '0';
		recalcProdMargins(true);
	}

	document.getElementById('prod-modal').classList.add('open');
	setTimeout(() => {
		const target = document.getElementById(p ? 'pm-detal' : 'pm-barcode');
		if (target) target.focus();
	}, 40);

	// Refresh next_code/lists in background without blocking modal or overwriting user edits
	loadMeta().then(ok => {
		if (!ok || p) return;
		const refInp = document.getElementById('pm-ref');
		if (refInp && (refInp.value === '' || refInp.value === suggestedRef)) {
			refInp.value = META.next_code;
		}
	});
}

function genBarcode() {
	const ref = document.getElementById('pm-ref').value.trim() || META.next_code;
	const digits = ref.replace(/\D/g, '').padStart(9, '0').slice(-9);
	const base = '200' + digits;
	let sum = 0;
	for (let i = 0; i < 12; i++) sum += parseInt(base[i], 10) * (i % 2 === 0 ? 1 : 3);
	const check = (10 - (sum % 10)) % 10;
	document.getElementById('pm-barcode').value = base + check;
	document.getElementById('pm-label').focus();
}

function roundPriceCop(val) {
	const step = parseInt(document.getElementById('pm-round-step')?.value || '50', 10) || 1;
	if (step <= 1) return Math.round(val);
	return Math.max(step, Math.round(val / step) * step);
}

function syncCostFromHt() {
	const ht = parseCopInput(document.getElementById('pm-cost-ht').value);
	const iva = parseFloat(document.getElementById('pm-iva').value) || 0;
	if (ht > 0) {
		document.getElementById('pm-cost').value = Math.round(ht * (1 + iva / 100));
	} else {
		document.getElementById('pm-cost').value = '';
	}
	const auto = !!document.getElementById('pm-auto-recalc')?.checked;
	if (auto) {
		applyManualMarginPct('detal', true);
		applyManualMarginPct('mayor', true);
	}
	recalcProdMargins(auto);
}

function syncCostFromTtc() {
	const ttc = parseCopInput(document.getElementById('pm-cost').value);
	const iva = parseFloat(document.getElementById('pm-iva').value) || 0;
	if (ttc > 0) {
		document.getElementById('pm-cost-ht').value = Math.round(ttc / (1 + iva / 100));
	} else {
		document.getElementById('pm-cost-ht').value = '';
	}
	const auto = !!document.getElementById('pm-auto-recalc')?.checked;
	if (auto) {
		applyManualMarginPct('detal', true);
		applyManualMarginPct('mayor', true);
	}
	recalcProdMargins(auto);
}

function onProdIvaChange() {
	// Keep base cost HT fixed and recalculate cost with new IVA
	const ht = parseCopInput(document.getElementById('pm-cost-ht').value);
	const iva = parseFloat(document.getElementById('pm-iva').value) || 0;
	if (ht > 0) {
		document.getElementById('pm-cost').value = Math.round(ht * (1 + iva / 100));
	}
	const auto = !!document.getElementById('pm-auto-recalc')?.checked;
	if (auto) {
		applyManualMarginPct('detal', true);
		applyManualMarginPct('mayor', true);
	}
	recalcProdMargins(auto);
}

function onRoundStepChange() {
	if (parseCopInput(document.getElementById('pm-cost').value) > 0) {
		if (document.getElementById('pm-detal-pct')?.value !== '') applyManualMarginPct('detal', true);
		if (document.getElementById('pm-mayor-pct')?.value !== '') applyManualMarginPct('mayor', true);
	}
}

function storePriceFromMargin(cost, pct) {
	if (cost <= 0) return 0;
	const safePct = Math.min(95, Math.max(-95, pct));
	const divisor = 1 - (safePct / 100);
	if (divisor <= 0.01) return cost;
	return cost / divisor;
}

function storeMarginPct(sale, cost) {
	if (!sale || sale <= 0 || !cost || cost <= 0) return 0;
	return ((sale - cost) / sale) * 100;
}

function storeMarginBadge(pct) {
	if (pct < -0.05) return { txt: 'PÉRDIDA', color: '#b91c1c', bg: '#fef2f2' };
	if (pct < 14.95) return { txt: 'BAJO (<15%)', color: '#b45309', bg: '#fffbeb' };
	if (pct < 19.95) return { txt: 'CUBRE 15%', color: '#111111', bg: '#f4f4f5' };
	return { txt: 'ÓPTIMO ≥20%', color: '#15803d', bg: '#f0fdf4' };
}

function applyManualMarginPct(which, silent) {
	const cost = parseCopInput(document.getElementById('pm-cost').value);
	const pctEl = document.getElementById(which === 'detal' ? 'pm-detal-pct' : 'pm-mayor-pct');
	const priceEl = document.getElementById(which === 'detal' ? 'pm-detal' : 'pm-mayor');
	const raw = String(pctEl ? pctEl.value : '').replace(',', '.').replace(/[^0-9.-]/g, '').trim();
	if (raw === '' || isNaN(parseFloat(raw))) return;
	const pct = parseFloat(raw);
	if (pct >= 95) {
		if (!silent) setProdModalError('El porcentaje sobre venta debe ser menor al 95% (ej: 20 divide por 0,80).');
		return;
	}
	if (cost <= 0) {
		if (!silent) setProdModalError('Escribe primero el Costo (sin IVA o con IVA) para calcular desde % de margen.');
		return;
	}
	if (!silent) setProdModalError('');
	const calcPrice = roundPriceCop(storePriceFromMargin(cost, pct));
	priceEl.value = calcPrice;
	if (which === 'mayor' && (!parseCopInput(document.getElementById('pm-min').value) || document.getElementById('pm-id').value === '0')) {
		document.getElementById('pm-min').value = calcPrice;
	}
	recalcProdMargins(true);
}

function applyQuickSingleDetalPct(pct) {
	document.getElementById('pm-detal-pct').value = pct;
	applyManualMarginPct('detal', false);
}

function suggestPrices(pctDetal, pctMayor) {
	const cost = parseCopInput(document.getElementById('pm-cost').value);
	if (cost <= 0) { setProdModalError('Escribe primero el costo (sin IVA o con IVA).'); return; }
	setProdModalError('');
	document.getElementById('pm-detal-pct').value = pctDetal;
	document.getElementById('pm-mayor-pct').value = pctMayor;
	const d = roundPriceCop(storePriceFromMargin(cost, pctDetal));
	const m = roundPriceCop(storePriceFromMargin(cost, pctMayor));
	document.getElementById('pm-detal').value = d;
	document.getElementById('pm-mayor').value = m;
	document.getElementById('pm-min').value = m;
	recalcProdMargins(true);
}

function recalcProdMargins(skipPctSync) {
	const cost = parseCopInput(document.getElementById('pm-cost').value);
	const iva = parseFloat(document.getElementById('pm-iva').value) || 0;
	const detal = parseCopInput(document.getElementById('pm-detal').value);
	const mayor = parseCopInput(document.getElementById('pm-mayor').value);
	const costHt = parseCopInput(document.getElementById('pm-cost-ht').value) || (cost > 0 ? cost / (1 + iva / 100) : 0);

	document.getElementById('pm-cost-ht-info').textContent = `Base sin IVA: ${cop(costHt)}`;
	document.getElementById('pm-cost-ttc-info').textContent = `Costo con IVA (${iva}%): ${cop(cost)}`;

	// Indicador rápido de factores (÷0,90 · ÷0,85 · ÷0,80 · ÷0,75 · ÷0,70)
	const strip = document.getElementById('pm-factor-strip');
	if (strip) {
		if (cost > 0) {
			const presets = [10, 15, 20, 25, 30];
			strip.style.display = 'grid';
			strip.innerHTML = presets.map(p => {
				const fac = (1 - p / 100).toFixed(2).replace('.', ',');
				const pr = roundPriceCop(storePriceFromMargin(cost, p));
				const gan = pr - cost;
				const hi = (p === 15 || p === 20) ? 'border:1.5px solid #111111;background:#f4f4f5;' : 'border:1px solid #e4e4e7;background:#ffffff;';
				return `<button type="button" onclick="applyQuickSingleDetalPct(${p})" title="Clic para aplicar ${p}% (÷${fac}) a Lista Detal" style="${hi}border-radius:6px;padding:5px 4px;cursor:pointer;text-align:center;">
					<div style="font-size:10.5px;font-weight:800;color:#111111;">${p}% <span style="color:#71717a;">(÷${fac})</span></div>
					<div style="font-size:12.5px;font-weight:900;color:#111111;">${cop(pr)}</div>
					<div style="font-size:10px;color:#15803d;font-weight:700;">+${cop(gan)}</div>
				</button>`;
			}).join('');
		} else {
			strip.style.display = 'none';
		}
	}

	const dTag = document.getElementById('pm-detal-margin');
	const mTag = document.getElementById('pm-mayor-margin');
	const dPctEl = document.getElementById('pm-detal-pct');
	const mPctEl = document.getElementById('pm-mayor-pct');

	const renderTag = (price, tagEl, pctEl) => {
		if (cost > 0 && price > 0) {
			const g = price - cost;
			const pct = storeMarginPct(price, cost);
			const factor = (cost / price).toFixed(2).replace('.', ',');
			if (!skipPctSync && pctEl && document.activeElement !== pctEl) pctEl.value = pct.toFixed(1);
			const b = storeMarginBadge(pct);
			tagEl.style.color = b.color;
			tagEl.innerHTML = pct < -0.05
				? `<b>PÉRDIDA:</b> ${cop(g)} (${pct.toFixed(1)}%) — menor al costo`
				: `<span style="display:inline-block;padding:1px 5px;border-radius:4px;background:${b.bg};color:${b.color};font-weight:800;font-size:10.5px;">${b.txt}</span> <b>${pct.toFixed(1)}%</b> (÷${factor}) · Ganas <b>${cop(g)}</b>`;
		} else if (price > 0) {
			if (!skipPctSync && pctEl && document.activeElement !== pctEl) pctEl.value = '';
			tagEl.style.color = '#71717a';
			tagEl.textContent = `Precio: ${cop(price)} (sin costo)`;
		} else {
			if (!skipPctSync && pctEl && document.activeElement !== pctEl) pctEl.value = '';
			tagEl.style.color = '#71717a';
			tagEl.textContent = 'Margen: —';
		}
	};

	renderTag(detal, dTag, dPctEl);
	renderTag(mayor, mTag, mPctEl);
}

function openMarginCalcModal() {
	document.getElementById('margin-calc-modal').classList.add('open');
	renderMarginCalcTable();
	setTimeout(() => {
		const c = document.getElementById('mc-cost');
		if (c) { c.focus(); c.select(); }
	}, 40);
}

function renderMarginCalcTable() {
	const cost = parseCopInput(document.getElementById('mc-cost').value);
	const checkPrice = parseCopInput(document.getElementById('mc-check-price').value);
	const customPct = Math.min(94, Math.max(1, parseFloat(document.getElementById('mc-custom-pct').value) || 22));
	const step = parseInt(document.getElementById('mc-round').value, 10) || 50;
	const roundWithStep = (v) => step <= 1 ? Math.round(v) : Math.round(v / step) * step;

	const revBox = document.getElementById('mc-reverse-box');
	if (cost > 0 && checkPrice > 0) {
		const pct = storeMarginPct(checkPrice, cost);
		const gan = checkPrice - cost;
		const fac = (cost / checkPrice).toFixed(2).replace('.', ',');
		const b = storeMarginBadge(pct);
		const barW = Math.min(100, Math.max(0, Math.round(pct * 2.5)));
		revBox.style.display = 'block';
		revBox.innerHTML = `
			<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:6px;">
				<div><b>Análisis de tu precio (${cop(checkPrice)}):</b> Margen real = <b style="font-size:16px;color:${b.color};">${pct.toFixed(1)}%</b> (Factor <b>÷ ${fac}</b>) · Ganancia: <b>${cop(gan)}</b></div>
				<span style="padding:3px 9px;border-radius:6px;background:${b.bg};color:${b.color};font-weight:800;font-size:12px;border:1px solid ${b.color};">${b.txt}</span>
			</div>
			<div style="height:8px;background:#e4e4e7;border-radius:99px;overflow:hidden;">
				<div style="height:100%;width:${barW}%;background:${b.color};transition:width 0.15s;"></div>
			</div>
			<div style="font-size:11.5px;color:#52525b;margin-top:5px;">Si vendes a ${cop(checkPrice)} y sacas el 15% diario (${cop(Math.round(checkPrice * 0.15))}), te quedan <b>${cop(Math.round(checkPrice * 0.85))}</b> para reponer tu costo de <b>${cop(cost)}</b> (${(checkPrice * 0.85 - cost) >= 0 ? 'sobran ' + cop(Math.round(checkPrice * 0.85 - cost)) : 'faltan ' + cop(Math.round(cost - checkPrice * 0.85))}).</div>
		`;
	} else {
		revBox.style.display = 'none';
	}

	const list = [5, 8, 10, 12, 15, 18, 20, customPct, 25, 30, 35, 40]
		.filter((v, i, a) => a.indexOf(v) === i)
		.sort((a, b) => a - b);

	const tb = document.getElementById('mc-tbody');
	if (cost <= 0) {
		tb.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#71717a;padding:16px;">Escribe un costo mayor a 0 arriba.</td></tr>';
		return;
	}

	tb.innerHTML = list.map(p => {
		const fac = (1 - p / 100).toFixed(2).replace('.', ',');
		const exact = storePriceFromMargin(cost, p);
		const rounded = roundWithStep(exact);
		const gan = rounded - cost;
		const b = storeMarginBadge(p);
		const isKey = (p === 15 || p === 20 || p === customPct);
		const roleLbl = p === 20 ? ' <span class="badge badge-green" style="font-size:10px;">Detal</span>' : (p === 15 ? ' <span class="badge badge-gray" style="font-size:10px;">Mayorista</span>' : (p === customPct ? ' <small>(tuyo)</small>' : ''));
		return `<tr style="${isKey ? 'background:#f4f4f5;font-weight:700;' : ''}">
			<td><b>${p}%</b>${roleLbl}</td>
			<td style="font-family:monospace;">Costo ÷ <b>${fac}</b></td>
			<td class="num" style="color:#52525b;">${cop(Math.round(exact))}</td>
			<td class="num" style="font-weight:900;font-size:14px;">${cop(rounded)}</td>
			<td class="num" style="color:#15803d;font-weight:700;">+${cop(gan)}</td>
			<td><span style="display:inline-block;padding:2px 7px;border-radius:5px;background:${b.bg};color:${b.color};font-weight:800;font-size:11px;">${b.txt}</span></td>
		</tr>`;
	}).join('');
}

async function saveProduct(keepOpenForNext) {
	setProdModalError('');
	const id = parseInt(document.getElementById('pm-id').value, 10) || 0;
	const label = document.getElementById('pm-label').value.trim();
	const detal = parseCopInput(document.getElementById('pm-detal').value);
	if (!label) {
		setProdModalError('Escribe el nombre completo del producto.');
		document.getElementById('pm-label').focus();
		return;
	}
	if (detal <= 0) {
		setProdModalError('Escribe el Precio DETAL (debe ser mayor a 0).');
		document.getElementById('pm-detal').focus();
		return;
	}

	const btn = document.getElementById('pm-save-btn');
	const btn2 = document.getElementById('pm-save-new-btn');
	btn.disabled = true;
	btn2.disabled = true;
	try {
		const res = await apiPost({
			action: id > 0 ? 'update_product' : 'create_product',
			id,
			ref: document.getElementById('pm-ref').value.trim(),
			barcode: document.getElementById('pm-barcode').value.trim(),
			label,
			iva: document.getElementById('pm-iva').value,
			is_kg: document.getElementById('pm-unit').value,
			tosell: document.getElementById('pm-tosell').value,
			group_id: document.getElementById('pm-group').value,
			subcat_id: document.getElementById('pm-subcat').value,
			new_subcat: document.getElementById('pm-new-subcat').value.trim(),
			supplier_id: document.getElementById('pm-supplier').value,
			cost_ht: parseCopInput(document.getElementById('pm-cost-ht').value),
			cost_ttc: parseCopInput(document.getElementById('pm-cost').value),
			detal_ttc: detal,
			mayorista_ttc: parseCopInput(document.getElementById('pm-mayor').value),
			min_ttc: parseCopInput(document.getElementById('pm-min').value),
			stock_mode: id > 0 ? document.getElementById('pm-stock-mode').value : 'set',
			stock_val: parseQtyInput(document.getElementById('pm-stock-val').value),
		});
		if (!res || !res.ok) {
			const err = (res && res.error) ? res.error : 'Error guardando producto';
			setProdModalError(err);
			showToast(err, 'err');
			return;
		}
		showToast('✅ ' + res.message, 'ok');
		await loadMeta();
		loadProducts(prodPage);
		if (keepOpenForNext && id === 0) {
			openProductModal(null);
		} else {
			closeModals();
		}
	} catch (e) {
		setProdModalError('Error de conexión guardando producto.');
		showToast('Error de conexión guardando producto.', 'err');
	} finally {
		btn.disabled = false;
		btn2.disabled = false;
	}
}

function openBulkModal() {
	document.getElementById('bulk-pct').value = '';
	document.getElementById('bulk-modal').classList.add('open');
}

async function runBulkAdjust() {
	const group_id = document.getElementById('bulk-group').value;
	const level = document.getElementById('bulk-level').value;
	const pct = document.getElementById('bulk-pct').value;
	const round_to = document.getElementById('bulk-round').value;
	if (!confirm(`¿Seguro que deseas ajustar en ${pct}% los precios del grupo seleccionado?`)) return;
	const res = await apiPost({ action: 'bulk_price_adjust', group_id, level, pct, round_to });
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	closeModals();
	loadProducts(1);
}

/* ==================== CIERRE DE CAJA DIARIO & RETIRO % ==================== */
function shiftClosureDate(days) {
	const inp = document.getElementById('closure-date');
	const dt = new Date(inp.value + 'T12:00:00');
	dt.setDate(dt.getDate() + days);
	inp.value = dt.toISOString().slice(0, 10);
	loadDailySummary();
}
function setClosureToday() {
	document.getElementById('closure-date').value = <?php echo json_encode($today); ?>;
	loadDailySummary();
}

async function loadDailySummary() {
	const date = document.getElementById('closure-date').value;
	const res = await apiGet({ action: 'daily_summary', date });
	if (!res.ok) { showToast(res.error || 'Error cargando cierre', 'err'); return; }
	dailyData = res;
	const s = res.summary;

	document.getElementById('d-sales-total').textContent = cop(s.sales_total);
	const credInTxt = (s.credit_collected_today > 0) ? ` · Cobro Fiado: ${cop(s.credit_collected_today)}` : '';
	document.getElementById('d-inv-count').textContent = `Contado: ${cop(s.sales_same_day || 0)}${credInTxt} · IVA: ${cop(s.total_tva)}`;
	document.getElementById('d-sales-cash').textContent = cop(s.sales_cash);
	document.getElementById('d-opening-sub').textContent = `Base inicial: ${cop(s.opening)} · Ingresos: ${cop(s.inflows)}`;
	document.getElementById('d-sales-bank').textContent = cop(s.sales_card + s.sales_transfer + s.sales_other);
	document.getElementById('d-bank-detail').textContent = `Tarjeta: ${cop(s.sales_card)} · Transf: ${cop(s.sales_transfer)}`;
	const elCredIss = document.getElementById('d-credit-issued');
	const elCredSub = document.getElementById('d-credit-sub');
	if (elCredIss) elCredIss.textContent = cop(s.credit_issued_today || 0);
	if (elCredSub) elCredSub.textContent = (s.credit_issued_today > 0)
		? `${s.credit_invoices_count || 1} factura(s) fiadas · NO entran al 15% hasta que paguen`
		: 'Sin fiados pendientes emitidos hoy';
	document.getElementById('d-profit').textContent = cop(s.gross_profit);
	document.getElementById('d-margin').textContent = `Costo: ${cop(s.total_cost_ht)} · Margen: ${s.margin_pct}%`;
	document.getElementById('d-expected-cash').textContent = cop(s.expected_cash);
	document.getElementById('d-out-sub').textContent = `Gastos: ${cop(s.expenses)} · Retiros %: ${cop(s.withdrawals)}`;

	// Credit collections received today (from older Fiado invoices)
	const ccCard = document.getElementById('credit-collections-card');
	const ccTb = document.getElementById('credit-col-tbody');
	const ccList = res.credit_collections || [];
	if (ccCard && ccTb) {
		if (ccList.length > 0) {
			ccCard.style.display = 'block';
			ccTb.innerHTML = ccList.map(c => `
				<tr>
					<td>${esc(c.time)}</td>
					<td><b>${esc(c.ref)}</b></td>
					<td>${esc(c.invoice_date)}</td>
					<td>${esc(c.customer)}</td>
					<td>${payBadge(c.pay_code)}</td>
					<td class="num"><b>${cop(c.amount)}</b></td>
				</tr>
			`).join('');
		} else {
			ccCard.style.display = 'none';
			ccTb.innerHTML = '';
		}
	}

	// Movements
	const mtb = document.getElementById('mov-tbody');
	const typeLabels = {
		OPENING: '<span class="badge badge-green">Base</span>',
		EXPENSE: '<span class="badge badge-red">Gasto</span>',
		INFLOW: '<span class="badge badge-blue">Ingreso</span>',
		WITHDRAWAL_PCT: '<span class="badge badge-amber">Retiro %</span>',
	};
	mtb.innerHTML = res.movements.length ? res.movements.map(m => `
		<tr>
			<td>${esc(m.time)}</td>
			<td>${typeLabels[m.type] || esc(m.type)}</td>
			<td>${esc(m.concept)}${m.pct ? ` <b>(${m.pct}%)</b>` : ''}</td>
			<td class="num"><b>${cop(m.amount)}</b></td>
			<td><button class="btn btn-red btn-sm" onclick="deleteMovement(${m.id})">🗑️</button></td>
		</tr>
	`).join('') : '<tr><td colspan="5" style="text-align:center;color:#64748b;">Sin movimientos registrados en esta fecha.</td></tr>';

	// VAT breakdown
	const vtb = document.getElementById('vat-tbody');
	vtb.innerHTML = res.vat_breakdown.length ? res.vat_breakdown.map(v => `
		<tr>
			<td><b>IVA ${v.rate}%</b></td>
			<td class="num">${cop(v.base_ht)}</td>
			<td class="num">${cop(v.iva)}</td>
			<td class="num"><b>${cop(v.total_ttc)}</b></td>
		</tr>
	`).join('') : '<tr><td colspan="4" style="text-align:center;color:#64748b;">Sin ventas en esta fecha.</td></tr>';

	// Saved closures
	const ctb = document.getElementById('closures-tbody');
	ctb.innerHTML = res.closures.length ? res.closures.map(c => `
		<tr>
			<td>${esc((c.date_creation || '').slice(11, 16))}</td>
			<td class="num">${cop(c.sales_total)}</td>
			<td class="num">${cop(c.withdraw_amount)} (${c.withdraw_pct}%)</td>
			<td class="num">${cop(c.counted_cash)}</td>
			<td class="num" style="font-weight:800;color:${c.diff_cash < 0 ? '#dc2626' : '#15803d'};">${cop(c.diff_cash)}</td>
			<td><a class="btn btn-navy btn-sm" href="closure_print.php?id=${c.id}" target="_blank">🖨️ Ver</a></td>
		</tr>
	`).join('') : '<tr><td colspan="6" style="text-align:center;color:#64748b;">Aún no se ha guardado cierre para esta fecha.</td></tr>';

	// Invoices of day
	const itb = document.getElementById('day-inv-tbody');
	itb.innerHTML = res.invoices.length ? res.invoices.map(i => `
		<tr>
			<td>
				<b>${esc(i.ref)}</b>
				${i.type === 2 ? ' <span class="badge badge-red">Nota Crédito</span>' : (i.is_annulled ? ' <span class="badge badge-red">Anulada</span>' : (i.is_credit_unpaid ? ' <span class="badge badge-red">Fiado (No entra hoy)</span>' : ''))}
			</td>
			<td>${esc(i.time)}</td>
			<td>${esc(i.customer)}</td>
			<td>${payBadge(i.pay_code)}</td>
			<td class="num">${cop(i.total_ht)}</td>
			<td class="num">${cop(i.total_tva)}</td>
			<td class="num" style="font-weight:800;color:${i.total_ttc < 0 ? '#dc2626' : '#0f172a'};">${cop(i.total_ttc)}</td>
			<td class="num">${cop(i.pos_change)}</td>
			<td style="white-space:nowrap;">
				<button type="button" class="btn btn-primary btn-sm" onclick="printInvoiceDirectPos(${i.id}, '${esc(i.ref)}')" title="Imprimir directo en POS-80C">POS-80C</button>
				<a class="btn btn-light btn-sm" href="${DOL_ROOT}/takepos/receipt.php?facid=${i.id}&forcenoautoopen=1" target="_blank" title="Ver tirilla 80mm">Tirilla</a>
				<a class="btn btn-light btn-sm" href="invoice_print.php?facid=${i.id}" target="_blank" title="Factura tamaño carta / PDF">Carta</a>
				${(i.type !== 2 && !i.is_annulled) ? `<button type="button" class="btn btn-light btn-sm" onclick="openEditInvoiceModal(${i.id})" title="Editar productos, cantidades, precios, cliente o pago">Editar</button><button type="button" class="btn btn-red btn-sm" onclick="annulInvoicePrompt(${i.id}, '${esc(i.ref)}')" title="Devolver / Anular factura">Anular</button>` : ''}
			</td>
		</tr>
	`).join('') : '<tr><td colspan="9" style="text-align:center;color:#64748b;">Sin facturas emitidas en esta fecha.</td></tr>';

	recalcWithdrawal();
	recalcDiff();
}

function payBadge(code) {
	if (code === 'LIQ') return '<span class="badge badge-green">Efectivo</span>';
	if (code === 'CB') return '<span class="badge badge-blue">Tarjeta</span>';
	if (code === 'VIR') return '<span class="badge badge-amber">Transf.</span>';
	if (code === 'CREDITO') return '<span class="badge badge-red">Crédito</span>';
	return `<span class="badge badge-gray">${esc(code)}</span>`;
}

function setQuickPct(p) {
	document.getElementById('withdraw-pct').value = p;
	document.getElementById('withdraw-concept').value = `Retiro ${p}% del día`;
	recalcWithdrawal();
}

function setWithdrawBase(base) {
	withdrawBase = base;
	document.querySelectorAll('.base-pill[data-base]').forEach(b => b.classList.toggle('active', b.dataset.base === base));
	recalcWithdrawal();
}

function getWithdrawalCalc() {
	const pct = Math.max(0, Math.min(100, parseFloat(document.getElementById('withdraw-pct').value) || 0));
	if (!dailyData) return { pct, baseVal: 0, out: 0, remain: 0, baseLabel: '' };
	const s = dailyData.summary;
	let baseVal = s.sales_total;
	let baseLabel = 'Ventas totales';
	if (withdrawBase === 'CASH') {
		baseVal = Math.max(0, s.opening + s.sales_cash + s.inflows - s.expenses);
		baseLabel = 'Efectivo disponible';
	} else if (withdrawBase === 'PROFIT') {
		baseVal = Math.max(0, s.gross_profit);
		baseLabel = 'Utilidad bruta';
	}
	const out = Math.round(baseVal * (pct / 100));
	const remain = Math.max(0, Math.round(baseVal - out));
	return { pct, baseVal, out, remain, baseLabel };
}

function recalcWithdrawal() {
	const c = getWithdrawalCalc();
	document.getElementById('pct-lbl').textContent = c.pct;
	document.getElementById('pct-amount-out').textContent = cop(c.out);
	document.getElementById('pct-amount-remain').textContent = cop(c.remain);
	document.getElementById('pct-base-info').textContent = `${c.baseLabel}: ${cop(c.baseVal)}`;

	if (dailyData && dailyData.summary) {
		const s = dailyData.summary;
		const elSame = document.getElementById('cap-same-day');
		const elCin = document.getElementById('cap-credit-in');
		const elCout = document.getElementById('cap-credit-out');
		const elIva = document.getElementById('cap-iva');
		if (elSame) elSame.textContent = cop(s.sales_same_day || 0);
		if (elCin) elCin.textContent = cop(s.credit_collected_today || 0);
		if (elCout) elCout.textContent = cop(s.credit_issued_today || 0);
		if (elIva) elIva.textContent = cop(s.total_tva || 0);
	}
}

async function registerPctWithdrawal() {
	const c = getWithdrawalCalc();
	if (c.out <= 0) { showToast('El monto a retirar es $ 0. Verifica que haya ventas o efectivo en esta fecha.', 'err'); return; }
	const date = document.getElementById('closure-date').value;
	const concept = document.getElementById('withdraw-concept').value.trim() || `Retiro ${c.pct}% del día`;
	const res = await apiPost({
		action: 'add_cash_movement',
		date,
		mov_type: 'WITHDRAWAL_PCT',
		amount: c.out,
		pct_applied: c.pct,
		base_type: withdrawBase,
		base_amount: c.baseVal,
		concept,
	});
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast(`✅ Retiro de ${cop(c.out)} (${c.pct}%) registrado en la caja del ${date}.`, 'ok');
	loadDailySummary();
}

async function addCashMovement() {
	const date = document.getElementById('closure-date').value;
	const mov_type = document.getElementById('mov-type').value;
	const amount = document.getElementById('mov-amount').value;
	const concept = document.getElementById('mov-concept').value.trim();
	const res = await apiPost({ action: 'add_cash_movement', date, mov_type, amount, concept });
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	document.getElementById('mov-amount').value = '';
	document.getElementById('mov-concept').value = '';
	showToast('✅ Movimiento registrado en caja.', 'ok');
	loadDailySummary();
}

async function deleteMovement(id) {
	if (!confirm('¿Eliminar este movimiento de caja?')) return;
	await apiPost({ action: 'delete_cash_movement', id });
	showToast('Movimiento eliminado.');
	loadDailySummary();
}

function calcDenoms() {
	let sum = 0;
	document.querySelectorAll('.denom-in').forEach(inp => {
		const qty = parseFloat(inp.value) || 0;
		const val = parseFloat(inp.dataset.val) || 0;
		sum += qty * val;
	});
	document.getElementById('counted-cash').value = Math.round(sum);
	recalcDiff();
}

function recalcDiff() {
	const expected = dailyData ? dailyData.summary.expected_cash : 0;
	const counted = parseFloat(document.getElementById('counted-cash').value) || 0;
	const diff = Math.round(counted - expected);
	const box = document.getElementById('diff-box');
	if (diff === 0) {
		box.style.background = '#dcfce7'; box.style.color = '#166534';
		box.textContent = '✅ CUADRADO ($ 0)';
	} else if (diff > 0) {
		box.style.background = '#dbeafe'; box.style.color = '#1e40af';
		box.textContent = `🟢 SOBRANTE: +${cop(diff)}`;
	} else {
		box.style.background = '#fee2e2'; box.style.color = '#991b1b';
		box.textContent = `🔴 FALTANTE: ${cop(diff)}`;
	}
}

async function saveClosure(openPrint) {
	const date = document.getElementById('closure-date').value;
	const c = getWithdrawalCalc();
	const counted_cash = document.getElementById('counted-cash').value || 0;
	const notes = document.getElementById('closure-notes').value.trim();

	const res = await apiPost({
		action: 'save_closure',
		date,
		counted_cash,
		withdraw_pct: c.pct,
		withdraw_base: withdrawBase,
		withdraw_amount: c.out,
		notes,
	});
	if (!res.ok) { showToast(res.error || 'Error guardando cierre', 'err'); return; }
	const bkpNote = res.auto_backup ? (' · Respaldo automático creado') : '';
	showToast('Cierre de caja guardado' + bkpNote + '.', 'ok');
	await loadDailySummary();
	if (typeof loadClosuresHistory === 'function') loadClosuresHistory();
	if (openPrint && res.closure_id) {
		try {
			const fd = new URLSearchParams();
			fd.append('action', 'print_closure');
			fd.append('token', TOKEN);
			fd.append('id', String(res.closure_id));
			const pr = await fetch('api_print.php', { method: 'POST', credentials: 'same-origin', body: fd });
			const pj = await pr.json();
			if (pj && pj.ok) {
				showToast('Tirilla de Cierre Z enviada directo a ' + (pj.printer || 'POS-80C') + ' (corte automático).', 'ok');
				return;
			}
		} catch (e) {}
		window.open('closure_print.php?id=' + res.closure_id, '_blank', 'width=440,height=720');
	}
}

/* ==================== REPORTE MENSUAL Y FACTURAS ==================== */
function setRange(mode) {
	const now = new Date(<?php echo json_encode($today); ?> + 'T12:00:00');
	let from, to;
	if (mode === 'today') {
		from = to = now.toISOString().slice(0, 10);
	} else if (mode === 'week') {
		to = now.toISOString().slice(0, 10);
		const d = new Date(now); d.setDate(d.getDate() - 6);
		from = d.toISOString().slice(0, 10);
	} else if (mode === 'prevmonth') {
		const y = now.getFullYear(), m = now.getMonth() - 1;
		from = new Date(y, m, 1).toISOString().slice(0, 10);
		to = new Date(y, m + 1, 0).toISOString().slice(0, 10);
	} else if (mode === 'year') {
		const y = now.getFullYear();
		from = `${y}-01-01`;
		to = `${y}-12-31`;
	} else {
		const y = now.getFullYear(), m = now.getMonth();
		from = new Date(y, m, 1).toISOString().slice(0, 10);
		to = new Date(y, m + 1, 0).toISOString().slice(0, 10);
	}
	document.getElementById('rep-from').value = from;
	document.getElementById('rep-to').value = to;
	loadMonthlyReport();
}

async function loadMonthlyReport() {
	const from = document.getElementById('rep-from').value;
	const to = document.getElementById('rep-to').value;
	const res = await apiGet({ action: 'monthly_report', from, to });
	if (!res.ok) { showToast(res.error || 'Error cargando reporte', 'err'); return; }
	monthlyData = res;
	const t = res.totals;

	document.getElementById('m-total').textContent = cop(t.total);
	document.getElementById('m-inv-sub').textContent = `${t.invoices} facturas · IVA: ${cop(t.tva)}`;
	document.getElementById('m-cash').textContent = cop(t.cash);
	document.getElementById('m-bank-sub').textContent = `Tarjeta: ${cop(t.card)} · Transf: ${cop(t.transfer)}`;
	document.getElementById('m-profit').textContent = cop(t.profit);
	document.getElementById('m-cost-sub').textContent = `Costo: ${cop(t.cost)} · Margen: ${t.margin_pct}%`;
	document.getElementById('m-withdraws').textContent = cop(t.expenses + t.withdrawals);
	document.getElementById('m-exp-sub').textContent = `Gastos: ${cop(t.expenses)} · Retiros %: ${cop(t.withdrawals)}`;

	const dtb = document.getElementById('m-days-tbody');
	dtb.innerHTML = res.days.length ? res.days.map(d => `
		<tr style="cursor:pointer;" onclick="jumpToDayClosure('${esc(d.date)}')">
			<td><b>${esc(d.date)}</b></td>
			<td class="num">${d.invoices}</td>
			<td class="num">${cop(d.cash)}</td>
			<td class="num">${cop(d.card)}</td>
			<td class="num">${cop(d.transfer)}</td>
			<td class="num"><b>${cop(d.total)}</b></td>
			<td class="num">${cop(d.cost)}</td>
			<td class="num" style="color:#15803d;font-weight:700;">${cop(d.profit)}</td>
			<td class="num">${cop(d.expenses)}</td>
			<td class="num">${cop(d.withdrawals)}</td>
			<td>${d.closed ? '<span class="badge badge-green">Cerrada</span>' : '<span class="badge badge-amber">Pendiente</span>'}</td>
		</tr>
	`).join('') : '<tr><td colspan="11" style="text-align:center;color:#64748b;padding:20px;">Sin ventas registradas en este rango de fechas.</td></tr>';

	const ttb = document.getElementById('m-top-tbody');
	ttb.innerHTML = res.top_products.length ? res.top_products.map(p => `
		<tr>
			<td><b>${esc(p.ref)}</b></td>
			<td>${esc(p.label)}</td>
			<td class="num">${p.qty}</td>
			<td class="num"><b>${cop(p.sales_ttc)}</b></td>
			<td class="num" style="color:#15803d;">${cop(p.profit_ht)}</td>
		</tr>
	`).join('') : '<tr><td colspan="5" style="text-align:center;color:#64748b;">Sin datos.</td></tr>';

	const gtb = document.getElementById('m-grp-tbody');
	gtb.innerHTML = res.by_group.length ? res.by_group.map(g => `
		<tr>
			<td><b>${esc(g.group)}</b></td>
			<td class="num"><b>${cop(g.sales_ttc)}</b></td>
			<td class="num" style="color:#15803d;">${cop(g.profit_ht)}</td>
		</tr>
	`).join('') : '<tr><td colspan="3" style="text-align:center;color:#64748b;">Sin datos.</td></tr>';

	renderInvoicesTab();
}

function jumpToDayClosure(dateStr) {
	document.getElementById('closure-date').value = dateStr;
	switchTab('tab-closure');
}

let invPage = 1;
let invPages = 1;
let invCache = [];
let invSearchTimer = null;

function debounceInvSearch() {
	clearTimeout(invSearchTimer);
	invSearchTimer = setTimeout(() => loadInvoicesList(1), 220);
}

function setInvFilterPreset(mode) {
	const todayStr = <?php echo json_encode($today); ?>;
	const now = new Date(todayStr + 'T12:00:00');
	const dayEl = document.getElementById('inv-f-day');
	const monEl = document.getElementById('inv-f-month');
	const yrEl = document.getElementById('inv-f-year');

	if (mode === 'today') {
		dayEl.value = todayStr;
		monEl.value = String(now.getMonth() + 1);
		yrEl.value = String(now.getFullYear());
	} else if (mode === 'yesterday') {
		now.setDate(now.getDate() - 1);
		dayEl.value = now.toISOString().slice(0, 10);
		monEl.value = String(now.getMonth() + 1);
		yrEl.value = String(now.getFullYear());
	} else if (mode === 'month') {
		dayEl.value = '';
		monEl.value = String(now.getMonth() + 1);
		yrEl.value = String(now.getFullYear());
	} else if (mode === 'year') {
		dayEl.value = '';
		monEl.value = '0';
		yrEl.value = String(now.getFullYear());
	} else {
		dayEl.value = '';
		monEl.value = '0';
		yrEl.value = '0';
	}
	loadInvoicesList(1);
}

function shiftInvDay(delta) {
	const dayEl = document.getElementById('inv-f-day');
	const base = dayEl.value || <?php echo json_encode($today); ?>;
	const d = new Date(base + 'T12:00:00');
	d.setDate(d.getDate() + delta);
	dayEl.value = d.toISOString().slice(0, 10);
	document.getElementById('inv-f-month').value = String(d.getMonth() + 1);
	const yrEl = document.getElementById('inv-f-year');
	const yStr = String(d.getFullYear());
	if ([...yrEl.options].some(o => o.value === yStr)) yrEl.value = yStr;
	loadInvoicesList(1);
}

function onInvDayChange() {
	const val = document.getElementById('inv-f-day').value;
	if (val && /^\d{4}-\d{2}-\d{2}$/.test(val)) {
		document.getElementById('inv-f-month').value = String(parseInt(val.slice(5, 7), 10));
		const yrEl = document.getElementById('inv-f-year');
		const yStr = val.slice(0, 4);
		if ([...yrEl.options].some(o => o.value === yStr)) yrEl.value = yStr;
	}
	loadInvoicesList(1);
}

function onInvMonthYearChange() {
	// Al elegir Mes o Año explícitamente, limpiamos Día exacto para mostrar todo ese mes o año
	document.getElementById('inv-f-day').value = '';
	loadInvoicesList(1);
}

function changeInvPage(delta) {
	const next = invPage + delta;
	if (next >= 1 && next <= invPages) loadInvoicesList(next);
}

async function loadInvoicesList(page) {
	invPage = page || 1;
	const day = (document.getElementById('inv-f-day')?.value || '').trim();
	const month = document.getElementById('inv-f-month')?.value || '0';
	const year = document.getElementById('inv-f-year')?.value || '0';
	const pay = document.getElementById('inv-f-pay')?.value || '';
	const q = (document.getElementById('inv-filter-q')?.value || '').trim();

	const res = await apiGet({ action: 'list_invoices', day, month, year, pay, q, page: invPage });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error cargando facturas', 'err'); return; }

	// Actualizar dropdown de años disponibles desde BD conservando selección actual
	const yrEl = document.getElementById('inv-f-year');
	if (yrEl && Array.isArray(res.years) && res.years.length) {
		const curY = yrEl.value;
		yrEl.innerHTML = '<option value="0">Todos los años</option>' +
			res.years.map(y => `<option value="${y}">${y}</option>`).join('');
		if ([...yrEl.options].some(o => o.value === curY)) yrEl.value = curY;
	}

	invCache = res.invoices || [];
	invPages = res.pages || 1;
	const s = res.summary || { count: 0, total_ht: 0, total_tva: 0, total_ttc: 0, cash: 0, card: 0, transfer: 0, credit: 0 };

	let scopeLbl = 'Todas las facturas';
	if (day) scopeLbl = `Día ${day}`;
	else if (parseInt(month, 10) > 0 && parseInt(year, 10) > 0) scopeLbl = `${document.getElementById('inv-f-month').selectedOptions[0].text} ${year}`;
	else if (parseInt(year, 10) > 0) scopeLbl = `Año ${year}`;
	else if (parseInt(month, 10) > 0) scopeLbl = `Mes: ${document.getElementById('inv-f-month').selectedOptions[0].text}`;

	document.getElementById('inv-sum-label').textContent = scopeLbl;
	document.getElementById('inv-sum-count').textContent = s.count;
	document.getElementById('inv-sum-ht').textContent = cop(s.total_ht);
	document.getElementById('inv-sum-tva').textContent = cop(s.total_tva);
	document.getElementById('inv-sum-ttc').textContent = cop(s.total_ttc);
	document.getElementById('inv-sum-split').textContent = `Efectivo: ${cop(s.cash)} · Bold: ${cop(s.card)} · Nequi: ${cop(s.transfer)} · Fiado: ${cop(s.credit)}`;

	document.getElementById('inv-count-info').textContent = `Mostrando ${invCache.length} de ${res.total} facturas`;
	document.getElementById('inv-page-info').textContent = `Página ${res.page} / ${invPages}`;
	document.getElementById('inv-prev').disabled = (invPage <= 1);
	document.getElementById('inv-next').disabled = (invPage >= invPages);

	const tb = document.getElementById('all-inv-tbody');
	tb.innerHTML = invCache.length ? invCache.map(i => `
		<tr>
			<td>
				<b>${esc(i.ref)}</b>
				${i.type === 2 ? ' <span class="badge badge-red">Nota Crédito</span>' : (i.is_annulled ? ' <span class="badge badge-red">Anulada</span>' : '')}
			</td>
			<td>${esc(i.date)}${i.time ? ` <small style="color:#64748b;font-family:monospace;">${esc(i.time)}</small>` : ''}</td>
			<td>${esc(i.customer)}</td>
			<td>${payBadge(i.pay_code)}</td>
			<td class="num">${cop(i.total_ht)}</td>
			<td class="num">${cop(i.total_tva)}</td>
			<td class="num" style="font-weight:800;color:${i.total_ttc < 0 ? '#dc2626' : '#0f172a'};">${cop(i.total_ttc)}</td>
			<td style="white-space:nowrap;">
				<button type="button" class="btn btn-primary btn-sm" onclick="printInvoiceDirectPos(${i.id}, '${esc(i.ref)}')" title="Imprimir directo en POS-80C">POS-80C</button>
				<a class="btn btn-light btn-sm" href="${DOL_ROOT}/takepos/receipt.php?facid=${i.id}&forcenoautoopen=1" target="_blank">Tirilla</a>
				<a class="btn btn-light btn-sm" href="invoice_print.php?facid=${i.id}" target="_blank">Carta</a>
				${(i.type !== 2 && !i.is_annulled) ? `<button type="button" class="btn btn-light btn-sm" onclick="openEditInvoiceModal(${i.id})" title="Editar productos, cantidades, precios, cliente o pago">Editar</button><button type="button" class="btn btn-red btn-sm" onclick="annulInvoicePrompt(${i.id}, '${esc(i.ref)}')">Anular</button>` : ''}
			</td>
		</tr>
	`).join('') : '<tr><td colspan="8" style="text-align:center;color:#64748b;padding:24px;">Sin facturas guardadas para este filtro (día / mes / año).</td></tr>';
}

function renderInvoicesTab() {
	if (document.getElementById('tab-invoices')?.classList.contains('active')) {
		loadInvoicesList(invPage || 1);
	}
}

function exportFilteredInvoicesCsv() {
	if (!invCache.length) { showToast('No hay facturas para exportar con este filtro.', 'err'); return; }
	const header = ['Factura', 'Fecha', 'Hora', 'Cliente', 'Medio Pago', 'Subtotal', 'IVA', 'Total', 'Estado'];
	const lines = [header.join(';')];
	invCache.forEach(i => {
		const est = i.type === 2 ? 'Nota Credito' : (i.is_annulled ? 'Anulada' : 'Valida');
		lines.push([i.ref, i.date, i.time || '', '"' + String(i.customer).replace(/"/g, '""') + '"', i.pay_code, i.total_ht, i.total_tva, i.total_ttc, est].join(';'));
	});
	const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
	const a = document.createElement('a');
	a.href = URL.createObjectURL(blob);
	a.download = `Facturas_MaxAhorro_${document.getElementById('inv-f-day').value || (document.getElementById('inv-f-year').value + '_' + document.getElementById('inv-f-month').value)}.csv`;
	a.click();
}

function exportMonthlyCsv() {
	if (!monthlyData || !monthlyData.days.length) { showToast('No hay datos para exportar.', 'err'); return; }
	const header = ['Fecha','Facturas','Efectivo','Tarjeta','Transferencia','Total Ventas','Costo','Utilidad Bruta','Gastos','Retiros %','Cierre'];
	const lines = [header.join(';')];
	monthlyData.days.forEach(d => {
		lines.push([d.date, d.invoices, d.cash, d.card, d.transfer, d.total, d.cost, d.profit, d.expenses, d.withdrawals, d.closed ? 'Cerrada' : 'Pendiente'].join(';'));
	});
	const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
	const a = document.createElement('a');
	a.href = URL.createObjectURL(blob);
	a.download = `Reporte_MaxAhorro_${monthlyData.from}_a_${monthlyData.to}.csv`;
	a.click();
}

/* ==================== EXCEL EXPORTAR / IMPORTAR INVENTARIO ==================== */
let excelImportToken = '';

function openExcelModal(mode) {
	document.getElementById('excel-modal').classList.add('open');
	switchExcelTab(mode === 'import' ? 'import' : 'export');
}

function switchExcelTab(tab) {
	const isImp = (tab === 'import');
	document.getElementById('xl-pane-export').style.display = isImp ? 'none' : 'block';
	document.getElementById('xl-pane-import').style.display = isImp ? 'block' : 'none';
	document.getElementById('xl-tab-export').className = isImp ? 'btn btn-light btn-sm' : 'btn btn-primary btn-sm';
	document.getElementById('xl-tab-import').className = isImp ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
}

function downloadInventoryExcel(mode) {
	const p = new URLSearchParams({ action: 'export_xlsx', token: TOKEN });
	if (mode === 'template') {
		p.set('template', '1');
	} else if (mode === 'filtered') {
		p.set('scope', 'filtered');
		p.set('q', document.getElementById('prod-q').value.trim());
		p.set('group_id', document.getElementById('prod-group-filter').value || '0');
		p.set('audit', document.getElementById('prod-audit-filter').value || '');
		p.set('only_weighed', document.getElementById('prod-only-kg').checked ? '1' : '0');
	} else {
		p.set('scope', 'all');
	}
	window.location.href = 'api_excel.php?' + p.toString();
	showToast(mode === 'template' ? 'Descargando plantilla Excel...' : 'Generando inventario en Excel (.xlsx)...');
}

async function previewExcelImport() {
	const fileInput = document.getElementById('xl-file-input');
	const errBox = document.getElementById('xl-error');
	const prevWrap = document.getElementById('xl-preview-wrap');
	const resBox = document.getElementById('xl-result-box');
	const btn = document.getElementById('xl-analyze-btn');

	errBox.style.display = 'none';
	resBox.style.display = 'none';
	prevWrap.style.display = 'none';
	excelImportToken = '';

	if (!fileInput.files || !fileInput.files.length) {
		errBox.textContent = 'Primero selecciona un archivo Excel (.xlsx, .xls) o .csv.';
		errBox.style.display = 'block';
		return;
	}

	const fd = new FormData();
	fd.append('action', 'preview_import');
	fd.append('token', TOKEN);
	fd.append('file', fileInput.files[0]);

	btn.disabled = true;
	btn.textContent = 'Analizando...';
	try {
		const res = await fetch('api_excel.php', { method: 'POST', body: fd });
		const data = await res.json();
		if (!data.ok) {
			errBox.textContent = data.error || 'No se pudo analizar el archivo.';
			errBox.style.display = 'block';
			return;
		}
		excelImportToken = data.import_token;
		document.getElementById('xl-st-total').textContent = data.stats.total_rows;
		document.getElementById('xl-st-create').textContent = data.stats.to_create;
		document.getElementById('xl-st-update').textContent = data.stats.to_update;
		document.getElementById('xl-st-loss').textContent = data.stats.below_cost;
		document.getElementById('xl-detected-cols').textContent = (data.detected_columns || []).join(' · ') || 'Ninguna';

		document.getElementById('xl-opt-create').checked = data.stats.to_create > 0;
		document.getElementById('xl-opt-update').checked = data.stats.to_update > 0;
		document.getElementById('xl-opt-prices').checked = !!(data.capabilities && data.capabilities.has_prices);
		document.getElementById('xl-opt-costs').checked = !!(data.capabilities && data.capabilities.has_costs);
		document.getElementById('xl-opt-cats').checked = !!(data.capabilities && data.capabilities.has_categories);
		document.getElementById('xl-opt-stock').value = 'ignore';

		const warnBox = document.getElementById('xl-warnings-box');
		const warns = (data.warnings || []).slice();
		if (data.stats.missing_name > 0) {
			warns.unshift(`${data.stats.missing_name} fila(s) nueva(s) sin nombre serán omitidas.`);
		}
		if (data.stats.below_cost > 0) {
			warns.unshift(`Atención: ${data.stats.below_cost} fila(s) tienen Precio Detal menor al Costo.`);
		}
		if (warns.length) {
			warnBox.innerHTML = warns.map(w => `<div>• ${esc(w)}</div>`).join('');
			warnBox.style.display = 'block';
		} else {
			warnBox.style.display = 'none';
		}

		const tb = document.getElementById('xl-sample-tbody');
		tb.innerHTML = (data.sample || []).map(r => `
			<tr>
				<td>${r.row}</td>
				<td><span class="badge ${r.action === 'CREAR' ? 'badge-green' : (r.action === 'ACTUALIZAR' ? 'badge-blue' : 'badge-red')}">${esc(r.action)}</span></td>
				<td><b>${esc(r.ref)}</b></td>
				<td style="font-family:monospace;font-size:12px;">${esc(r.barcode)}</td>
				<td>${esc(r.label)}</td>
				<td>${esc(r.unit)}</td>
				<td class="num">${r.iva}%</td>
				<td class="num">${r.cost_ttc !== null ? cop(r.cost_ttc) : '—'}</td>
				<td class="num">${r.detal > 0 ? cop(r.detal) : '—'}</td>
				<td class="num">${r.mayorista > 0 ? cop(r.mayorista) : '—'}</td>
				<td class="num">${r.stock !== null && r.stock !== undefined ? r.stock : '—'}</td>
			</tr>
		`).join('') || '<tr><td colspan="11" style="text-align:center;color:#71717a;padding:14px;">No se encontraron filas con datos.</td></tr>';

		prevWrap.style.display = 'block';
	} catch (e) {
		errBox.textContent = 'Error de conexión al analizar el archivo.';
		errBox.style.display = 'block';
	} finally {
		btn.disabled = false;
		btn.textContent = '1. Analizar Archivo';
	}
}

async function commitExcelImport() {
	if (!excelImportToken) return;
	const errBox = document.getElementById('xl-error');
	const resBox = document.getElementById('xl-result-box');
	const btn = document.getElementById('xl-commit-btn');

	errBox.style.display = 'none';
	const stockMode = document.getElementById('xl-opt-stock').value;
	if (stockMode === 'set' && !confirm('Elegiste REEMPLAZAR el stock actual por el del Excel. ¿Deseas continuar? (Se creará respaldo SQL previo)')) {
		return;
	}

	const fd = new FormData();
	fd.append('action', 'commit_import');
	fd.append('token', TOKEN);
	fd.append('import_token', excelImportToken);
	fd.append('create_new', document.getElementById('xl-opt-create').checked ? '1' : '0');
	fd.append('update_existing', document.getElementById('xl-opt-update').checked ? '1' : '0');
	fd.append('update_prices', document.getElementById('xl-opt-prices').checked ? '1' : '0');
	fd.append('update_costs', document.getElementById('xl-opt-costs').checked ? '1' : '0');
	fd.append('update_categories', document.getElementById('xl-opt-cats').checked ? '1' : '0');
	fd.append('stock_mode', stockMode);

	btn.disabled = true;
	btn.textContent = 'Importando... (creando respaldo)';
	try {
		const res = await fetch('api_excel.php', { method: 'POST', body: fd });
		const data = await res.json();
		if (!data.ok) {
			errBox.textContent = data.error || 'Error aplicando importación.';
			errBox.style.display = 'block';
			return;
		}
		excelImportToken = '';
		document.getElementById('xl-preview-wrap').style.display = 'none';
		document.getElementById('xl-file-input').value = '';

		let html = `<b>Importación completada correctamente:</b><br>`
			+ `• Productos nuevos creados: <b>${data.created}</b><br>`
			+ `• Productos existentes actualizados: <b>${data.updated}</b><br>`
			+ `• Ajustes de stock aplicados: <b>${data.stock_adjusted}</b><br>`
			+ `• Filas sin cambios / omitidas: <b>${data.skipped}</b>`;
		if (data.backup_file) {
			html += `<br>• Respaldo de seguridad guardado: <code>${esc(data.backup_file)}</code>`;
		}
		if (data.warnings && data.warnings.length) {
			html += `<br><div style="margin-top:6px;color:#92400e;font-size:12px;"><b>Avisos:</b><br>${data.warnings.slice(0, 8).map(w => '• ' + esc(w)).join('<br>')}</div>`;
		}
		if (data.errors && data.errors.length) {
			html += `<br><div style="margin-top:6px;color:#b91c1c;font-size:12px;"><b>Errores (${data.errors.length}):</b><br>${data.errors.slice(0, 8).map(w => '• ' + esc(w)).join('<br>')}</div>`;
		}
		resBox.innerHTML = html;
		resBox.style.display = 'block';

		showToast(`Excel importado: ${data.created} creados, ${data.updated} actualizados.`);
		await loadMeta();
		await loadProducts(1);
	} catch (e) {
		errBox.textContent = 'Error de conexión durante la importación.';
		errBox.style.display = 'block';
	} finally {
		btn.disabled = false;
		btn.textContent = '2. Confirmar e Importar Inventario';
	}
}

function copyLanUrl() {
	const inp = document.getElementById('lan-pos-url');
	if (!inp || !inp.value) return;
	if (navigator.clipboard && navigator.clipboard.writeText) {
		navigator.clipboard.writeText(inp.value).then(() => showToast('Dirección de red local copiada.')).catch(() => {});
	} else {
		inp.select();
		document.execCommand('copy');
		showToast('Dirección de red local copiada.');
	}
}

document.getElementById('prod-q').addEventListener('input', () => {
	clearTimeout(searchTimer);
	searchTimer = setTimeout(() => loadProducts(1), 180);
});
document.getElementById('prod-q').addEventListener('keydown', e => {
	if (e.key === 'Enter') { e.preventDefault(); loadProducts(1); }
});
document.getElementById('prod-group-filter').addEventListener('change', () => loadProducts(1));
document.getElementById('prod-only-kg').addEventListener('change', () => loadProducts(1));

window.addEventListener('keydown', e => {
	if (e.key === 'Escape') closeModals();
});

</script>
<script src="erp_modules.js?v=10"></script>
<script src="ledger_module.js?v=9"></script>
<script src="bot_module.js?v=4"></script>
<script>
// Init (después de cargar TODOS los módulos para que ?tab=bot, ?tab=ledger, etc. inicialicen al instante)
(async function init() {
	await loadMeta();
	const params = new URLSearchParams(window.location.search);
	const reqTab = (params.get('tab') || '').toLowerCase();
	const tabMap = {
		closure: 'tab-closure',
		cierre: 'tab-closure',
		ledger: 'tab-ledger',
		cuaderno: 'tab-ledger',
		cuentas: 'tab-ledger',
		invoices: 'tab-invoices',
		facturas: 'tab-invoices',
		monthly: 'tab-monthly',
		reportes: 'tab-monthly',
		products: 'tab-products',
		purchases: 'tab-purchases',
		customers: 'tab-customers',
		inventory: 'tab-inventory',
		security: 'tab-security',
		config: 'tab-security',
		bot: 'tab-bot',
		whatsapp: 'tab-bot'
	};
	if (reqTab && tabMap[reqTab]) {
		if (reqTab === 'invoices' || reqTab === 'facturas') {
			document.getElementById('inv-f-day').value = <?php echo json_encode($today); ?>;
		}
		switchTab(tabMap[reqTab]);
		loadProducts(1);
	} else {
		await loadProducts(1);
	}
})();
</script>
</body>
</html>
