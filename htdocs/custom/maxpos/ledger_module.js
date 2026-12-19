/**
 * Módulo Frontend: Cuaderno Contable Mensual — Única Cuadrícula Global Tipo Excel (Días 1 al 31)
 *
 * LÓGICA AUTOMÁTICA EN CADA FILA:
 * 1) Modo Conteo Global (cuando escribes Ef. Negocio, Ef. Caja, Bold o Nequi):
 *      Plata Global = Ef. Negocio + Ef. Caja + Base + Bold + Nequi
 *      Venta Día    = (Plata Global + Compras) − Queda Negocio de ayer
 *      % (15%)      = Venta Día × 15% (redondeado a $ 100)
 *      Queda Negocio= Plata Global − % (+ Ajuste)   [= Ayer + Venta − Compras − %]
 *      Saldo %      = Saldo % de ayer + % − Gasto %
 *
 * 2) Modo Clásico / Histórico (días sin conteo global como Dic 1–17 o TPV en vivo antes de cerrar):
 *      Venta Día    = Editable directo (o traída en vivo del TPV)
 *      % (15%)      = Venta Día × 15%
 *      Queda Negocio= Ayer + Venta Día − Compras − % (+ Ajuste)
 *      Saldo %      = Saldo % de ayer + % − Gasto %
 */

let LEDGER_DATA = null;
let LEDGER_VIEW = 'full'; // 'full' | 'capital' | 'pct'
let LEDGER_SHEET = [];    // 1..daysInMonth rows in memory
let LEDGER_DIRTY = {};
let LEDGER_CFG_DIRTY = false;

const LG_DOW = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

function lgNum(val) {
	if (typeof val === 'number') return isNaN(val) ? 0 : val;
	let s = String(val || '').replace(/[^0-9.,-]/g, '');
	if (!s || s === '-' || s === '.' || s === ',') return 0;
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

function lgRoundStep(val, step) {
	const st = parseInt(step, 10) || 100;
	if (st <= 1) return Math.round(val * 100) / 100;
	return Math.round(val / st) * st;
}

function lgFmtCell(n) {
	const v = Math.round(Number(n) || 0);
	if (v === 0) return '';
	return v.toLocaleString('es-CO');
}

function lgFmtRaw(n) {
	const v = Math.round(Number(n) || 0);
	return v === 0 ? '' : String(v);
}

function lgSetSaveStatus(text, isOk) {
	const el = document.getElementById('lg-save-status');
	if (!el) return;
	el.textContent = text;
	el.className = 'xl-save-pill no-print' + (isOk ? ' ok' : '');
}

function lgMonthShift(delta) {
	const inp = document.getElementById('lg-month');
	const cur = (inp.value || '').split('-');
	let y = parseInt(cur[0], 10) || new Date().getFullYear();
	let m = (parseInt(cur[1], 10) || (new Date().getMonth() + 1)) + delta;
	while (m < 1) { m += 12; y--; }
	while (m > 12) { m -= 12; y++; }
	inp.value = y + '-' + String(m).padStart(2, '0');
	loadLedgerMonth();
}

function lgSetCurrentMonth() {
	const now = new Date();
	document.getElementById('lg-month').value = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
	loadLedgerMonth();
}

function setLedgerView(view) {
	LEDGER_VIEW = view;
	['full', 'capital', 'pct'].forEach(v => {
		const b = document.getElementById('lg-vbtn-' + v);
		if (b) b.className = (v === view) ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
	});
	renderLedgerGrid();
}

async function loadLedgerMonth() {
	const ymEl = document.getElementById('lg-month');
	const ym = ymEl.value || (new Date().toISOString().slice(0, 7));
	ymEl.value = ym;
	lgSetSaveStatus('Cargando...', false);
	try {
		const r = await fetch('api_ledger.php?action=get_month&ym=' + encodeURIComponent(ym) + '&token=' + encodeURIComponent(TOKEN), { credentials: 'same-origin' });
		const data = await r.json();
		if (!data.ok) {
			showToast(data.error || 'No se pudo cargar el Cuaderno Contable.', 'err');
			lgSetSaveStatus('Error', false);
			return;
		}
		LEDGER_DATA = data;
		LEDGER_DIRTY = {};
		LEDGER_CFG_DIRTY = false;
		buildLedgerSheetFromData();
		renderLedgerAll();
		lgSetSaveStatus('Guardado ✓', true);
	} catch (e) {
		showToast('Error de conexión cargando Cuaderno Contable.', 'err');
		lgSetSaveStatus('Sin conexión', false);
	}
}

function buildLedgerSheetFromData() {
	const d = LEDGER_DATA;
	const parts = d.ym.split('-');
	const year = parseInt(parts[0], 10);
	const month = parseInt(parts[1], 10);
	const daysInMonth = new Date(year, month, 0).getDate();

	const byDay = {};
	(d.rows || []).forEach(r => { byDay[r.day] = r; });

	LEDGER_SHEET = [];
	for (let day = 1; day <= daysInMonth; day++) {
		const dateStr = d.ym + '-' + String(day).padStart(2, '0');
		const dowIdx = new Date(year, month - 1, day).getDay();
		const src = byDay[day];
		LEDGER_SHEET.push({
			day,
			date: dateStr,
			dow: LG_DOW[dowIdx],
			isWeekend: (dowIdx === 0),
			saved: !!(src && src.is_live_tpv !== 1),
			isLiveTpv: !!(src && src.is_live_tpv === 1),
			startedAsLiveTpv: !!(src && src.is_live_tpv === 1),
			// 6 casillas de Conteo Global
			count_cash_business: src ? Number(src.count_cash_business || 0) : 0,
			count_cash_drawer: src ? Number(src.count_cash_drawer || 0) : 0,
			base_caja: src ? Number(src.base_caja || 0) : 0,
			count_bold: src ? Number(src.count_bold || 0) : 0,
			count_nequi: src ? Number(src.count_nequi || 0) : 0,
			purchases_total: src ? Number(src.purchases_total || 0) : 0,
			purchases_note: src ? (src.purchases_note || '') : '',
			// Venta directa (usada cuando el día NO tiene conteo global, ej. días 1-17 del cuaderno o TPV en vivo)
			sales_direct: src ? Number(src.sales_total || 0) : 0,
			capital_adjust: src ? Number(src.capital_adjust || 0) : 0,
			pct_rate: src ? Number(src.pct_rate || d.config.default_pct) : Number(d.config.default_pct || 15),
			pct_manual: src ? (src.pct_manual === 1) : false,
			pct_amount: src ? Number(src.pct_amount || 0) : 0,
			pct_expense: src ? Number(src.pct_expense || 0) : 0,
			pct_expense_concept: src ? (src.pct_expense_concept || '') : '',
			tpv_sales_total: src ? Number(src.tpv_sales_total || 0) : 0,
			// Calculados
			is_global_mode: false,
			plata_global: 0,
			sales_total: 0,
			business_balance: 0,
			pct_balance: 0,
			hasData: false,
		});
	}
	recalcLedgerSheetInMemory();
}

function lgRowHasGlobalCount(r) {
	return (
		Math.abs(r.count_cash_business) > 0.01 ||
		Math.abs(r.count_cash_drawer) > 0.01 ||
		Math.abs(r.count_bold) > 0.01 ||
		Math.abs(r.count_nequi) > 0.01
	);
}

function lgRowHasData(r) {
	return (
		lgRowHasGlobalCount(r) ||
		Math.abs(r.base_caja) > 0.01 ||
		Math.abs(r.sales_direct) > 0.01 ||
		Math.abs(r.purchases_total) > 0.01 ||
		Math.abs(r.capital_adjust) > 0.01 ||
		Math.abs(r.pct_expense) > 0.01 ||
		(r.pct_manual && Math.abs(r.pct_amount) > 0.01) ||
		(r.pct_expense_concept || '').trim() !== '' ||
		(r.purchases_note || '').trim() !== ''
	);
}

function recalcLedgerSheetInMemory() {
	if (!LEDGER_DATA) return null;
	const c = LEDGER_DATA.config;
	const defPct = Number(c.default_pct || 15);
	const rStep = parseInt(c.round_step, 10) || 100;

	let runBus = Number(c.initial_business_cash || 0);
	let runPct = Number(c.initial_pct_balance || 0);
	let sumSales = 0, sumPurchases = 0, sumCapAdj = 0, sumPct = 0, sumExp = 0, activeDays = 0;

	for (let i = 0; i < LEDGER_SHEET.length; i++) {
		const r = LEDGER_SHEET[i];
		r.is_global_mode = lgRowHasGlobalCount(r);
		r.hasData = lgRowHasData(r);

		if (r.hasData) {
			if (r.is_global_mode) {
				// MODO CONTEO GLOBAL EXACTO DEL DUEÑO:
				// Plata Global = Ef. Negocio + Ef. Caja + Base + Bold + Nequi
				r.plata_global = Math.round(r.count_cash_business + r.count_cash_drawer + r.base_caja + r.count_bold + r.count_nequi);
				// Venta del Día = (Plata Global + Compras) − Queda Negocio de ayer
				r.sales_total = Math.round((r.plata_global + r.purchases_total) - runBus);
				if (!r.pct_manual) {
					r.pct_rate = defPct;
					r.pct_amount = r.sales_total > 0 ? lgRoundStep(r.sales_total * (defPct / 100), rStep) : 0;
				}
				// Queda Negocio = Plata Global − Porcentaje (+ Ajuste si hubo)
				runBus = Math.round(r.plata_global - r.pct_amount + r.capital_adjust);
			} else {
				// MODO CLÁSICO / HISTÓRICO (días 1-17 sin conteo global o TPV en vivo)
				r.plata_global = 0;
				r.sales_total = Math.round(r.sales_direct);
				if (!r.pct_manual) {
					r.pct_rate = defPct;
					r.pct_amount = r.sales_total > 0 ? lgRoundStep(r.sales_total * (defPct / 100), rStep) : 0;
				}
				runBus = Math.round(runBus + r.sales_total - r.purchases_total - r.pct_amount + r.capital_adjust);
			}
			runPct = Math.round(runPct + r.pct_amount - r.pct_expense);

			activeDays++;
			sumSales += r.sales_total;
			sumPurchases += r.purchases_total;
			sumCapAdj += r.capital_adjust;
			sumPct += r.pct_amount;
			sumExp += r.pct_expense;
		} else {
			r.plata_global = 0;
			r.sales_total = 0;
			if (!r.pct_manual) r.pct_amount = 0;
		}
		r.business_balance = runBus;
		r.pct_balance = runPct;
	}

	const prevTotals = LEDGER_DATA.totals || {};
	const cxc = Number(prevTotals.cxc_pending || 0);
	const cxp = Number(prevTotals.cxp_pending || 0);

	LEDGER_DATA.totals = {
		days_count: activeDays,
		sum_sales_total: sumSales,
		sum_purchases: sumPurchases,
		sum_capital_adjust: sumCapAdj,
		sum_pct_amount: sumPct,
		sum_pct_expense: sumExp,
		final_business_cash: runBus,
		final_pct_balance: runPct,
		cxc_pending: cxc,
		cxp_pending: cxp,
		net_liquid_worth: runBus + runPct + cxc - cxp,
		avg_daily_sales: activeDays > 0 ? Math.round(sumSales / activeDays) : 0,
		purchase_to_sales_pct: sumSales > 0 ? Math.round((sumPurchases / sumSales) * 1000) / 10 : 0,
	};
	return LEDGER_DATA.totals;
}

function renderLedgerAll() {
	const d = LEDGER_DATA;
	if (!d) return;
	const c = d.config;

	const lbl = document.getElementById('lg-month-title');
	if (lbl) lbl.textContent = d.month_label;

	document.getElementById('lg-def-pct').value = c.default_pct;
	document.getElementById('lg-round-step').value = String(c.round_step || 100);

	const prevBtn = document.getElementById('lg-carry-prev-btn');
	if (d.prev_month) {
		prevBtn.style.display = 'inline-flex';
		prevBtn.textContent = `Traer ${d.prev_month.label} (${cop(d.prev_month.business_balance)})`;
	} else {
		prevBtn.style.display = 'none';
	}

	updateLedgerKpis();
	renderLedgerGrid();
}

function updateLedgerKpis() {
	if (!LEDGER_DATA) return;
	const t = LEDGER_DATA.totals;
	const c = LEDGER_DATA.config;

	document.getElementById('lg-k-sales').textContent = cop(t.sum_sales_total);
	document.getElementById('lg-k-sales-sub').textContent = `Promedio/día: ${cop(t.avg_daily_sales)} · ${t.days_count} días registrados`;
	document.getElementById('lg-k-purchases').textContent = cop(t.sum_purchases);
	document.getElementById('lg-k-purchases-sub').textContent = `${t.purchase_to_sales_pct}% sobre ventas del mes`;
	document.getElementById('lg-k-business').textContent = cop(t.final_business_cash);
	document.getElementById('lg-k-business-sub').textContent = `Inicial: ${cop(c.initial_business_cash)} · Queda para surtir`;
	document.getElementById('lg-k-pct').textContent = cop(t.final_pct_balance);
	document.getElementById('lg-k-pct-sub').textContent = `Ganado (${c.default_pct}%): ${cop(t.sum_pct_amount)} · Gastos: ${cop(t.sum_pct_expense)}`;

	const setTxt = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = v; };
	setTxt('lg-health-cxc', cop(t.cxc_pending));
	setTxt('lg-health-cxp', cop(t.cxp_pending));
	setTxt('lg-health-net', cop(t.net_liquid_worth));
}

/* ==================== RENDERIZADO DE LA CUADRÍCULA GLOBAL TIPO EXCEL ==================== */

function renderLedgerGrid() {
	const thead = document.getElementById('lg-thead');
	const tbody = document.getElementById('lg-tbody');
	if (!LEDGER_DATA || !thead || !tbody) return;

	const c = LEDGER_DATA.config;
	const t = LEDGER_DATA.totals;
	const onlyActive = document.getElementById('lg-only-active') && document.getElementById('lg-only-active').checked;
	const todayIso = new Date().toISOString().slice(0, 10);
	const visibleRows = onlyActive ? LEDGER_SHEET.filter(r => r.hasData) : LEDGER_SHEET;

	if (LEDGER_VIEW === 'capital') {
		thead.innerHTML = `
			<tr class="xl-grp-row">
				<th>FECHA</th>
				<th colspan="5">HOJA CAPITAL DEL NEGOCIO (IGUAL A FOTO 2: VENTA − COMPRA − ${c.default_pct}% = EFECTIVO NEGOCIO)</th>
			</tr>
			<tr class="xl-col-row">
				<th>Día</th>
				<th>Venta Día</th>
				<th>Compras</th>
				<th>Ajuste Cap.</th>
				<th>Porcentaje (−${c.default_pct}%)</th>
				<th>Queda Negocio</th>
			</tr>`;

		let html = `<tr class="xl-init-row">
			<td class="xl-day-cell">INI</td>
			<td colspan="4" style="padding:4px 8px;color:#52525b;">Saldo Inicial de Efectivo del Negocio (edita aquí):</td>
			<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="bus" value="${lgFmtCell(c.initial_business_cash)}" onfocus="lgInitFocus(this,'bus')" oninput="lgInitInput(this,'bus')" onblur="lgInitBlur(this,'bus')" onkeydown="lgInitKey(event,this,'bus')"></td>
		</tr>`;

		visibleRows.forEach(r => {
			const cls = (r.date === todayIso ? 'xl-today ' : '') + (r.isWeekend ? 'xl-weekend' : '');
			html += `<tr class="${cls}" data-day="${r.day}">
				<td class="xl-day-cell"><div class="xl-day-inner"><span>${r.day} <span class="xl-dow">${r.dow}</span>${r.isLiveTpv ? ' <span class="xl-live-badge" style="background:#111;color:#fff;font-size:9px;padding:1px 4px;border-radius:3px;">VIVO</span>' : ''}</span><button type="button" class="xl-tpv-mini no-print" onclick="pullTpvIntoDay(${r.day})">TPV</button></div></td>
				<td><input type="text" inputmode="numeric" class="xl-in" ${r.is_global_mode ? 'readonly style="background:#f4f4f5;font-weight:800;" title="Calculada automático por Conteo Global"' : ''} data-day="${r.day}" data-col="sales_direct" value="${lgFmtCell(r.sales_total)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="purchases_total" value="${lgFmtCell(r.purchases_total)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="capital_adjust" value="${lgFmtCell(r.capital_adjust)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td class="xl-calc ${r.hasData ? '' : 'xl-dim'}" data-calc-day="${r.day}" data-calc="pct">${r.hasData ? '-' + lgFmtCell(r.pct_amount) : '—'}</td>
				<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.business_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="bus">${r.hasData ? lgFmtCell(r.business_balance) : '—'}</td>
			</tr>`;
		});

		html += `<tr class="xl-tot-row">
			<td>TOTAL</td>
			<td style="text-align:right;" id="lg-tot-sales">${cop(t.sum_sales_total)}</td>
			<td style="text-align:right;" id="lg-tot-pur">${cop(t.sum_purchases)}</td>
			<td style="text-align:right;" id="lg-tot-adj">${t.sum_capital_adjust ? cop(t.sum_capital_adjust) : '—'}</td>
			<td style="text-align:right;" id="lg-tot-pct">-${cop(t.sum_pct_amount)}</td>
			<td style="text-align:right;" id="lg-tot-bus">${cop(t.final_business_cash)}</td>
		</tr>`;
		tbody.innerHTML = html;
		return;
	}

	if (LEDGER_VIEW === 'pct') {
		thead.innerHTML = `
			<tr class="xl-grp-row">
				<th>FECHA</th>
				<th colspan="5">HOJA PORCENTAJE Y GASTOS (IGUAL A FOTO 1: ${c.default_pct}% − GASTOS = SALDO)</th>
			</tr>
			<tr class="xl-col-row">
				<th>Día</th>
				<th>Venta Día</th>
				<th>Porcentaje (${c.default_pct}%)</th>
				<th>Concepto Gasto</th>
				<th>Gasto (−)</th>
				<th>Saldo %</th>
			</tr>`;

		let html = `<tr class="xl-init-row">
			<td class="xl-day-cell">INI</td>
			<td colspan="4" style="padding:4px 8px;color:#52525b;">Saldo Inicial del Porcentaje (edita aquí):</td>
			<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="pct" value="${lgFmtCell(c.initial_pct_balance)}" onfocus="lgInitFocus(this,'pct')" oninput="lgInitInput(this,'pct')" onblur="lgInitBlur(this,'pct')" onkeydown="lgInitKey(event,this,'pct')"></td>
		</tr>`;

		visibleRows.forEach(r => {
			const cls = (r.date === todayIso ? 'xl-today ' : '') + (r.isWeekend ? 'xl-weekend' : '');
			html += `<tr class="${cls}" data-day="${r.day}">
				<td class="xl-day-cell"><div class="xl-day-inner"><span>${r.day} <span class="xl-dow">${r.dow}</span></span><button type="button" class="xl-tpv-mini no-print" onclick="pullTpvIntoDay(${r.day})">TPV</button></div></td>
				<td class="xl-calc ${r.hasData ? '' : 'xl-dim'}" data-calc-day="${r.day}" data-calc="sales">${r.hasData ? lgFmtCell(r.sales_total) : '—'}</td>
				<td><input type="text" inputmode="numeric" class="xl-in ${r.pct_manual ? 'xl-pct-manual' : ''}" data-day="${r.day}" data-col="pct_amount" value="${lgFmtCell(r.pct_amount)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" ondblclick="lgResetPctAuto(${r.day})" title="Doble clic vuelve a automático (${c.default_pct}%)"></td>
				<td><input type="text" class="xl-in xl-txt" list="lg-exp-presets" data-day="${r.day}" data-col="pct_expense_concept" value="${esc(r.pct_expense_concept)}" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="pct_expense" value="${lgFmtCell(r.pct_expense)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.pct_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="pctbal">${r.hasData ? lgFmtCell(r.pct_balance) : '—'}</td>
			</tr>`;
		});

		html += `<tr class="xl-tot-row">
			<td>TOTAL</td>
			<td style="text-align:right;" id="lg-tot-sales">${cop(t.sum_sales_total)}</td>
			<td style="text-align:right;" id="lg-tot-pct">${cop(t.sum_pct_amount)}</td>
			<td>Saldo Libre Final →</td>
			<td style="text-align:right;" id="lg-tot-exp">-${cop(t.sum_pct_expense)}</td>
			<td style="text-align:right;" id="lg-tot-pctbal">${cop(t.final_pct_balance)}</td>
		</tr>`;
		tbody.innerHTML = html;
		return;
	}

	// ===== VISTA PRINCIPAL: CUADRÍCULA GLOBAL ÚNICA (TUS 6 CASILLAS + TOTAL PLATA + FÓRMULAS AUTOMÁTICAS) =====
	thead.innerHTML = `
		<tr class="xl-grp-row">
			<th>DÍA</th>
			<th colspan="7">TUS CASILLAS DE LA NOCHE (CONTEO GLOBAL + COMPRAS)</th>
			<th colspan="2">CAPITAL NEGOCIO (AUTOMÁTICO)</th>
			<th colspan="4">PORCENTAJE ${c.default_pct}% Y GASTOS (FOTO 1)</th>
		</tr>
		<tr class="xl-col-row">
			<th>Día</th>
			<th>Ef. Negocio</th>
			<th>Ef. Caja</th>
			<th>Base</th>
			<th>Bold</th>
			<th>Nequi</th>
			<th>Total Plata</th>
			<th>Compras</th>
			<th>Venta Día</th>
			<th>Queda Negocio</th>
			<th>% (${c.default_pct}%)</th>
			<th>Gasto %</th>
			<th>Concepto</th>
			<th>Saldo %</th>
		</tr>`;

	let html = `<tr class="xl-init-row">
		<td class="xl-day-cell">INI</td>
		<td colspan="8" style="padding:4px 8px;color:#52525b;">Saldos iniciales de ${esc(LEDGER_DATA.month_label)} (edita directo aquí):</td>
		<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="bus" value="${lgFmtCell(c.initial_business_cash)}" onfocus="lgInitFocus(this,'bus')" oninput="lgInitInput(this,'bus')" onblur="lgInitBlur(this,'bus')" onkeydown="lgInitKey(event,this,'bus')" title="Efectivo inicial del negocio"></td>
		<td colspan="3" style="padding:4px 8px;text-align:right;color:#52525b;font-size:11.5px;">Saldo Inicial % →</td>
		<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="pct" value="${lgFmtCell(c.initial_pct_balance)}" onfocus="lgInitFocus(this,'pct')" oninput="lgInitInput(this,'pct')" onblur="lgInitBlur(this,'pct')" onkeydown="lgInitKey(event,this,'pct')" title="Saldo inicial del porcentaje"></td>
	</tr>`;

	visibleRows.forEach(r => {
		const cls = (r.date === todayIso ? 'xl-today ' : '') + (r.isWeekend ? 'xl-weekend' : '');
		const saleCellStyle = r.is_global_mode
			? 'background:#f4f4f5;font-weight:800;' + (r.sales_total < 0 ? 'color:#b91c1c;' : 'color:#111111;')
			: (r.hasData ? 'font-weight:700;' : 'color:#a1a1aa;');
		const saleTitle = r.is_global_mode
			? `Venta automática: Total Plata (${cop(r.plata_global)}) + Compras (${cop(r.purchases_total)}) − Queda anterior` + (r.tpv_sales_total > 0 ? ` | TPV: ${cop(r.tpv_sales_total)}` : '')
			: 'Escribe Venta directa (si no llenas el conteo global de la izquierda)';

		html += `<tr class="${cls}" data-day="${r.day}">
			<td class="xl-day-cell"><div class="xl-day-inner"><span>${r.day} <span class="xl-dow">${r.dow}</span>${r.isLiveTpv ? ' <span class="xl-live-badge" style="background:#111;color:#fff;font-size:9px;padding:1px 4px;border-radius:3px;font-weight:800;" title="Actualizado en vivo desde caja TPV">VIVO</span>' : ''}</span><button type="button" class="xl-tpv-mini no-print" onclick="pullTpvIntoDay(${r.day})" title="Traer ventas y compras de caja TPV">TPV</button></div></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="count_cash_business" value="${lgFmtCell(r.count_cash_business)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Efectivo guardado del negocio"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="count_cash_drawer" value="${lgFmtCell(r.count_cash_drawer)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Efectivo contado en caja registradora"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="base_caja" value="${lgFmtCell(r.base_caja)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Base de caja (si ya la incluiste en Ef. Caja, déjala en 0)"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="count_bold" value="${lgFmtCell(r.count_bold)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Saldo total que hay hoy en Bold"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="count_nequi" value="${lgFmtCell(r.count_nequi)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Saldo total que hay hoy en Nequi"></td>
			<td class="xl-calc ${r.is_global_mode ? '' : 'xl-dim'}" data-calc-day="${r.day}" data-calc="plata" style="font-weight:800;background:#f4f4f5;" title="Ef. Negocio + Ef. Caja + Base + Bold + Nequi">${r.is_global_mode ? lgFmtCell(r.plata_global) : '—'}</td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="purchases_total" value="${lgFmtCell(r.purchases_total)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Compras pagadas hoy"></td>
			<td style="background:#f4f4f5;"><input type="text" inputmode="numeric" class="xl-in" style="${saleCellStyle}" ${r.is_global_mode ? 'readonly' : ''} data-day="${r.day}" data-col="sales_direct" value="${r.hasData ? lgFmtCell(r.sales_total) : ''}" placeholder="—" onclick="lgSaleClick(this)" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="${esc(saleTitle)}"></td>
			<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.business_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="bus" title="${r.is_global_mode ? 'Total Plata (' + cop(r.plata_global) + ') − 15% (' + cop(r.pct_amount) + ')' : 'Anterior + Venta − Compras − 15%'}">${r.hasData ? lgFmtCell(r.business_balance) : '—'}</td>
			<td><input type="text" inputmode="numeric" class="xl-in ${r.pct_manual ? 'xl-pct-manual' : ''}" data-day="${r.day}" data-col="pct_amount" value="${lgFmtCell(r.pct_amount)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" ondblclick="lgResetPctAuto(${r.day})" title="Automático ${c.default_pct}%. Al editar cualquier casilla recalcula solo; doble clic también lo devuelve a automático"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="pct_expense" value="${lgFmtCell(r.pct_expense)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" class="xl-in xl-txt" list="lg-exp-presets" data-day="${r.day}" data-col="pct_expense_concept" value="${esc(r.pct_expense_concept)}" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.pct_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="pctbal">${r.hasData ? lgFmtCell(r.pct_balance) : '—'}</td>
		</tr>`;
	});

	html += `<tr class="xl-tot-row">
		<td>TOTAL</td>
		<td colspan="6" style="text-align:right;font-size:11px;color:#d4d4d8;">Totales del mes →</td>
		<td style="text-align:right;" id="lg-tot-pur">${cop(t.sum_purchases)}</td>
		<td style="text-align:right;" id="lg-tot-sales">${cop(t.sum_sales_total)}</td>
		<td style="text-align:right;" id="lg-tot-bus">${cop(t.final_business_cash)}</td>
		<td style="text-align:right;" id="lg-tot-pct">${cop(t.sum_pct_amount)}</td>
		<td style="text-align:right;" id="lg-tot-exp">-${cop(t.sum_pct_expense)}</td>
		<td style="text-align:right;font-size:11px;color:#d4d4d8;">Saldo Final →</td>
		<td style="text-align:right;" id="lg-tot-pctbal">${cop(t.final_pct_balance)}</td>
	</tr>`;

	tbody.innerHTML = html;
}

/**
 * Actualiza solo las celdas calculadas (Venta Día global, Queda Negocio, %, Saldo % y totales) sin perder el foco.
 */
function refreshCalculatedCellsOnly() {
	const t = recalcLedgerSheetInMemory();
	if (!t) return;
	const activeEl = document.activeElement;

	for (let i = 0; i < LEDGER_SHEET.length; i++) {
		const r = LEDGER_SHEET[i];

		// Actualizar celda de Total Plata (Plata Global)
		const cPlata = document.querySelector(`[data-calc-day="${r.day}"][data-calc="plata"]`);
		if (cPlata) {
			cPlata.textContent = r.is_global_mode ? lgFmtCell(r.plata_global) : '—';
			cPlata.classList.toggle('xl-dim', !r.is_global_mode);
		}
		// Actualizar input/celda de Venta Día
		const saleInp = document.querySelector(`input[data-day="${r.day}"][data-col="sales_direct"]`);
		if (saleInp && saleInp !== activeEl) {
			saleInp.readOnly = !!r.is_global_mode;
			saleInp.value = r.hasData ? lgFmtCell(r.sales_total) : '';
			saleInp.style.background = r.is_global_mode ? '#f4f4f5' : 'transparent';
			saleInp.style.fontWeight = r.is_global_mode ? '800' : (r.hasData ? '700' : '400');
			saleInp.style.color = (r.is_global_mode && r.sales_total < 0) ? '#b91c1c' : '#111111';
			saleInp.title = r.is_global_mode
				? `Venta automática: Plata Global (${cop(r.plata_global)}) + Compras (${cop(r.purchases_total)}) − Queda anterior`
				: 'Escribe Venta directa (si no llenas el conteo global de la izquierda)';
		}
		const cSales = document.querySelector(`[data-calc-day="${r.day}"][data-calc="sales"]`);
		if (cSales) {
			cSales.textContent = r.hasData ? lgFmtCell(r.sales_total) : '—';
			cSales.classList.toggle('xl-dim', !r.hasData);
		}
		const cBus = document.querySelector(`[data-calc-day="${r.day}"][data-calc="bus"]`);
		if (cBus) {
			cBus.textContent = r.hasData ? lgFmtCell(r.business_balance) : '—';
			cBus.classList.toggle('xl-dim', !r.hasData);
			cBus.classList.toggle('xl-neg', r.business_balance < 0);
			cBus.title = r.is_global_mode
				? `Plata Global (${cop(r.plata_global)}) − 15% (${cop(r.pct_amount)})`
				: 'Anterior + Venta − Compras − 15%';
		}
		const cPct = document.querySelector(`[data-calc-day="${r.day}"][data-calc="pct"]`);
		if (cPct) {
			cPct.textContent = r.hasData ? '-' + lgFmtCell(r.pct_amount) : '—';
			cPct.classList.toggle('xl-dim', !r.hasData);
		}
		const cPctBal = document.querySelector(`[data-calc-day="${r.day}"][data-calc="pctbal"]`);
		if (cPctBal) {
			cPctBal.textContent = r.hasData ? lgFmtCell(r.pct_balance) : '—';
			cPctBal.classList.toggle('xl-dim', !r.hasData);
			cPctBal.classList.toggle('xl-neg', r.pct_balance < 0);
		}
		const pctInp = document.querySelector(`input[data-day="${r.day}"][data-col="pct_amount"]`);
		if (pctInp && pctInp !== activeEl && !r.pct_manual) {
			pctInp.value = lgFmtCell(r.pct_amount);
			pctInp.classList.remove('xl-pct-manual');
		}
	}

	const setTxt = (id, val) => { const e = document.getElementById(id); if (e) e.textContent = val; };
	setTxt('lg-tot-sales', cop(t.sum_sales_total));
	setTxt('lg-tot-pur', cop(t.sum_purchases));
	setTxt('lg-tot-adj', t.sum_capital_adjust ? cop(t.sum_capital_adjust) : '—');
	setTxt('lg-tot-bus', cop(t.final_business_cash));
	setTxt('lg-tot-pct', LEDGER_VIEW === 'capital' ? '-' + cop(t.sum_pct_amount) : cop(t.sum_pct_amount));
	setTxt('lg-tot-exp', '-' + cop(t.sum_pct_expense));
	setTxt('lg-tot-pctbal', cop(t.final_pct_balance));

	updateLedgerKpis();
}

/* ==================== INTERACCIÓN EXCEL (EDITAR, TAB, ENTER, FLECHAS, AUTO-GUARDADO) ==================== */

function lgSaleClick(inp) {
	if (!inp || !inp.readOnly) return;
	showToast('Venta Día es automática con tus 6 casillas (Ef. Negocio, Ef. Caja, Base, Bold, Nequi y Compras). Edita cualquiera de esas casillas y Venta Día, 15%, Queda y Saldo % se recalculan solos.');
}

function lgCellFocus(inp) {
	if (inp.readOnly) return;
	const day = parseInt(inp.dataset.day, 10);
	const col = inp.dataset.col;
	const row = LEDGER_SHEET[day - 1];
	if (!row || col === 'pct_expense_concept') return;
	const val = (col === 'sales_direct') ? row.sales_total : row[col];
	inp.value = lgFmtRaw(val);
	setTimeout(() => inp.select(), 0);
}

function lgCellInput(inp) {
	if (inp.readOnly) return;
	const day = parseInt(inp.dataset.day, 10);
	const col = inp.dataset.col;
	const row = LEDGER_SHEET[day - 1];
	if (!row) return;

	if (col === 'pct_expense_concept') {
		row.pct_expense_concept = inp.value;
	} else if (col === 'pct_amount') {
		const rawTrim = (inp.value || '').trim();
		if (rawTrim === '') {
			row.pct_manual = false;
			inp.classList.remove('xl-pct-manual');
		} else {
			row.pct_manual = true;
			row.pct_amount = lgNum(rawTrim);
			inp.classList.add('xl-pct-manual');
		}
	} else {
		row[col] = lgNum(inp.value);
		// Al cambiar cualquier casilla de dinero, compras o venta directa, recalcular 15% y Saldo % automáticamente (no dejarlos congelados)
		if (['count_cash_business', 'count_cash_drawer', 'base_caja', 'count_bold', 'count_nequi', 'purchases_total', 'sales_direct'].includes(col)) {
			row.pct_manual = false;
			const pctInpEl = document.querySelector(`input[data-day="${day}"][data-col="pct_amount"]`);
			if (pctInpEl) pctInpEl.classList.remove('xl-pct-manual');
		}
	}
	LEDGER_DIRTY[day] = true;
	lgSetSaveStatus('Sin guardar...', false);
	refreshCalculatedCellsOnly();
}

function lgCellBlur(inp) {
	const day = parseInt(inp.dataset.day, 10);
	const col = inp.dataset.col;
	const row = LEDGER_SHEET[day - 1];
	if (!row) return;
	if (!inp.readOnly && col !== 'pct_expense_concept') {
		const val = (col === 'sales_direct') ? row.sales_total : row[col];
		inp.value = lgFmtCell(val);
	}
	if (LEDGER_DIRTY[day]) {
		saveLedgerRowAuto(day);
	}
}

function lgCellKey(e, inp) {
	const day = parseInt(inp.dataset.day, 10);
	const col = inp.dataset.col;
	if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
		e.preventDefault();
		const step = (e.key === 'ArrowUp') ? -1 : 1;
		const targetDay = day + step;
		const nextInp = document.querySelector(`input[data-day="${targetDay}"][data-col="${col}"]`);
		if (nextInp) nextInp.focus();
		else inp.blur();
	}
}

function lgResetPctAuto(day) {
	const row = LEDGER_SHEET[day - 1];
	if (!row) return;
	row.pct_manual = false;
	LEDGER_DIRTY[day] = true;
	refreshCalculatedCellsOnly();
	const inp = document.querySelector(`input[data-day="${day}"][data-col="pct_amount"]`);
	if (inp) {
		inp.value = lgFmtCell(row.pct_amount);
		inp.classList.remove('xl-pct-manual');
	}
	saveLedgerRowAuto(day);
	showToast(`Día ${day}: porcentaje restablecido a automático (${LEDGER_DATA.config.default_pct}%).`);
}

function lgInitFocus(inp, which) {
	if (!LEDGER_DATA) return;
	const val = which === 'bus' ? LEDGER_DATA.config.initial_business_cash : LEDGER_DATA.config.initial_pct_balance;
	inp.value = lgFmtRaw(val);
	setTimeout(() => inp.select(), 0);
}

function lgInitInput(inp, which) {
	if (!LEDGER_DATA) return;
	const val = lgNum(inp.value);
	if (which === 'bus') LEDGER_DATA.config.initial_business_cash = val;
	else LEDGER_DATA.config.initial_pct_balance = val;
	LEDGER_CFG_DIRTY = true;
	lgSetSaveStatus('Sin guardar...', false);
	refreshCalculatedCellsOnly();
}

function lgInitBlur(inp, which) {
	if (!LEDGER_DATA) return;
	const val = which === 'bus' ? LEDGER_DATA.config.initial_business_cash : LEDGER_DATA.config.initial_pct_balance;
	inp.value = lgFmtCell(val);
	if (LEDGER_CFG_DIRTY) {
		LEDGER_CFG_DIRTY = false;
		saveLedgerMonthConfig(false);
	}
}

function lgInitKey(e, inp, which) {
	if (e.key === 'Enter') {
		e.preventDefault();
		inp.blur();
	}
}

async function saveLedgerRowAuto(day) {
	const row = LEDGER_SHEET[day - 1];
	if (!row) return;
	LEDGER_DIRTY[day] = false;
	lgSetSaveStatus('Guardando...', false);

	const fd = new URLSearchParams();
	fd.append('token', TOKEN);
	fd.append('date', row.date);

	// Si el día venía en vivo del TPV y el usuario borró sus pruebas dejando todo en 0, devolverlo a modo VIVO (borrar fila fija)
	const revertedToPureTpv = row.startedAsLiveTpv &&
		!lgRowHasGlobalCount(row) &&
		Math.abs(row.base_caja) < 0.01 &&
		Math.abs(row.purchases_total) < 0.01 &&
		Math.abs(row.capital_adjust) < 0.01 &&
		Math.abs(row.pct_expense) < 0.01 &&
		!row.pct_manual &&
		(row.pct_expense_concept || '').trim() === '' &&
		Math.abs(row.sales_direct - row.tpv_sales_total) < 0.01;

	if ((!row.hasData || revertedToPureTpv) && row.saved) {
		fd.append('action', 'delete_day');
		try {
			await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
			row.saved = false;
			if (revertedToPureTpv) row.isLiveTpv = true;
			lgSetSaveStatus('Guardado ✓', true);
		} catch (e) {
			lgSetSaveStatus('Error al guardar', false);
		}
		return;
	}
	if (!row.hasData || revertedToPureTpv) {
		lgSetSaveStatus('Guardado ✓', true);
		return;
	}

	fd.append('action', 'save_day');
	fd.append('from_global', row.is_global_mode ? '1' : '0');
	fd.append('base_caja', String(row.base_caja));
	fd.append('sales_cash', String(row.sales_total));
	fd.append('sales_bold', '0');
	fd.append('sales_nequi', '0');
	fd.append('purchases_total', String(row.purchases_total));
	fd.append('purchases_note', row.purchases_note || '');
	fd.append('capital_adjust', String(row.capital_adjust));
	fd.append('pct_rate', String(row.pct_rate || LEDGER_DATA.config.default_pct || 15));
	fd.append('pct_manual', row.pct_manual ? '1' : '0');
	fd.append('pct_amount', String(row.pct_amount));
	fd.append('pct_expense', String(row.pct_expense));
	fd.append('pct_expense_concept', (row.pct_expense_concept || '').trim());
	fd.append('count_cash_business', String(row.count_cash_business || 0));
	fd.append('count_cash_drawer', String(row.count_cash_drawer || 0));
	fd.append('count_bold', String(row.count_bold || 0));
	fd.append('count_nequi', String(row.count_nequi || 0));

	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (data && data.ok) {
			row.saved = true;
			row.isLiveTpv = false;
			const badge = document.querySelector(`tr[data-day="${day}"] .xl-live-badge`);
			if (badge) badge.remove();
			lgSetSaveStatus('Guardado ✓', true);
		} else {
			lgSetSaveStatus('Error al guardar', false);
			showToast((data && data.error) || 'No se pudo guardar el día.', 'err');
		}
	} catch (e) {
		lgSetSaveStatus('Sin conexión', false);
	}
}

async function pullTpvIntoDay(day) {
	const row = LEDGER_SHEET[day - 1];
	if (!row) return;
	lgSetSaveStatus('Leyendo TPV...', false);
	try {
		const r = await fetch('api_ledger.php?action=get_tpv_day&date=' + encodeURIComponent(row.date) + '&token=' + encodeURIComponent(TOKEN), { credentials: 'same-origin' });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'Error leyendo TPV.', 'err'); return; }
		const tpv = data.tpv;
		if (tpv.sales_total <= 0 && tpv.purchases <= 0 && tpv.base <= 0) {
			showToast(`El ${row.date} no tiene ventas/compras en la caja TPV.`);
			lgSetSaveStatus('Guardado ✓', true);
			return;
		}
		if (tpv.base > 0 && row.base_caja === 0) row.base_caja = tpv.base;
		row.sales_direct = tpv.sales_total;
		row.tpv_sales_total = tpv.sales_total;
		if (tpv.purchases > 0) {
			row.purchases_total = tpv.purchases;
			if (tpv.purchases_note) row.purchases_note = tpv.purchases_note;
		}
		if (tpv.expenses > 0 && row.pct_expense === 0) {
			row.pct_expense = tpv.expenses;
			if (tpv.expenses_note) row.pct_expense_concept = tpv.expenses_note;
		}
		row.pct_manual = false;
		recalcLedgerSheetInMemory();
		renderLedgerGrid();
		updateLedgerKpis();
		await saveLedgerRowAuto(day);
		if (row.is_global_mode) {
			showToast(`Día ${day} (Global): Compras TPV ${cop(row.purchases_total)} · Venta Global ${cop(row.sales_total)} (TPV ref: ${cop(tpv.sales_total)}).`);
		} else {
			showToast(`Día ${day} actualizado con TPV: Venta ${cop(tpv.sales_total)} · Compras ${cop(row.purchases_total)}.`);
		}
	} catch (e) {
		showToast('Error consultando ventas del TPV.', 'err');
		lgSetSaveStatus('Error', false);
	}
}

async function pullTpvTodayIntoGrid() {
	const todayIso = new Date().toISOString().slice(0, 10);
	const todayYm = todayIso.slice(0, 7);
	if (!LEDGER_DATA || LEDGER_DATA.ym !== todayYm) {
		document.getElementById('lg-month').value = todayYm;
		await loadLedgerMonth();
	}
	const todayDay = parseInt(todayIso.slice(8, 10), 10);
	await pullTpvIntoDay(todayDay);
	const tr = document.querySelector(`tr[data-day="${todayDay}"]`);
	if (tr) tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
}

async function saveLedgerMonthConfig() {
	if (!LEDGER_DATA) return;
	const c = LEDGER_DATA.config;
	c.default_pct = lgNum(document.getElementById('lg-def-pct').value || 15);
	c.round_step = parseInt(document.getElementById('lg-round-step').value, 10) || 100;

	lgSetSaveStatus('Guardando...', false);
	const fd = new URLSearchParams();
	fd.append('action', 'save_month_config');
	fd.append('token', TOKEN);
	fd.append('ym', LEDGER_DATA.ym);
	fd.append('initial_business_cash', String(c.initial_business_cash || 0));
	fd.append('initial_pct_balance', String(c.initial_pct_balance || 0));
	fd.append('default_pct', String(c.default_pct));
	fd.append('round_step', String(c.round_step));
	fd.append('real_cash_held', String(c.real_cash_held || 0));
	fd.append('real_bold_held', String(c.real_bold_held || 0));
	fd.append('real_nequi_held', String(c.real_nequi_held || 0));
	fd.append('real_base_held', String(c.real_base_held || 0));

	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data.ok) {
			showToast(data.error || 'Error guardando configuración.', 'err');
			lgSetSaveStatus('Error', false);
			return;
		}
		LEDGER_DATA = data;
		buildLedgerSheetFromData();
		renderLedgerAll();
		lgSetSaveStatus('Guardado ✓', true);
		showToast('Saldos iniciales y porcentaje actualizados.');
	} catch (e) {
		showToast('Error de conexión.', 'err');
		lgSetSaveStatus('Sin conexión', false);
	}
}

async function carryPrevMonthBalances() {
	if (!LEDGER_DATA || !LEDGER_DATA.prev_month) return;
	const p = LEDGER_DATA.prev_month;
	const includePct = confirm(`¿Traer también el Saldo del Porcentaje de ${p.label} (${cop(p.pct_balance)})?\n\n• Aceptar = Trae Efectivo Negocio (${cop(p.business_balance)}) + Saldo Porcentaje (${cop(p.pct_balance)})\n• Cancelar = Trae SOLO Efectivo Negocio (${cop(p.business_balance)}) y deja Porcentaje en $ 0 (recomendado)`);
	const fd = new URLSearchParams();
	fd.append('action', 'carry_prev_month');
	fd.append('token', TOKEN);
	fd.append('ym', LEDGER_DATA.ym);
	fd.append('include_pct', includePct ? '1' : '0');
	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'Error trayendo saldo.', 'err'); return; }
		LEDGER_DATA = data;
		buildLedgerSheetFromData();
		renderLedgerAll();
		lgSetSaveStatus('Guardado ✓', true);
		showToast(`Saldos iniciales traídos de ${p.label}.`);
	} catch (e) {
		showToast('Error de conexión.', 'err');
	}
}

function exportLedgerExcel() {
	const ym = document.getElementById('lg-month').value || (new Date().toISOString().slice(0, 7));
	window.location.href = 'api_ledger.php?action=export_xlsx&token=' + encodeURIComponent(TOKEN) + '&ym=' + encodeURIComponent(ym);
	showToast('Descargando Cuaderno Contable en Excel (3 hojas)...');
}
