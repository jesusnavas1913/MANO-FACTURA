/**
 * Módulo Frontend: Cuaderno Contable Mensual en Cuadrícula Editable Tipo Excel (Días 1 al 31)
 * Max Ahorro Mayorista — Base, Efectivo, Bold, Nequi, Total Venta, Compras, Efectivo Negocio, 15%, Gastos y Saldo %
 */

let LEDGER_DATA = null;
let LEDGER_VIEW = 'full'; // 'full' | 'capital' | 'pct'
let LEDGER_SHEET = [];    // 1..daysInMonth rows in memory
let LEDGER_DIRTY = {};    // dayNum => true if modified since last save
let LEDGER_CFG_DIRTY = false;

const LG_DOW = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

function lgNum(val) {
	if (typeof val === 'number') return isNaN(val) ? 0 : val;
	let s = String(val || '').replace(/[^0-9.,-]/g, '');
	if (!s || s === '-' || s === '.' || s === ',') return 0;
	if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(s)) {
		s = s.replace(/\./g, '').replace(',', '.');
	} else if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(s)) {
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
			base_caja: src ? Number(src.base_caja || 0) : 0,
			sales_cash: src ? Number(src.sales_cash || 0) : 0,
			sales_bold: src ? Number(src.sales_bold || 0) : 0,
			sales_nequi: src ? Number((src.sales_nequi || 0) + (src.sales_other || 0)) : 0,
			purchases_total: src ? Number(src.purchases_total || 0) : 0,
			purchases_note: src ? (src.purchases_note || '') : '',
			capital_adjust: src ? Number(src.capital_adjust || 0) : 0,
			pct_rate: src ? Number(src.pct_rate || d.config.default_pct) : Number(d.config.default_pct || 15),
			pct_manual: src ? (src.pct_manual === 1) : false,
			pct_amount: src ? Number(src.pct_amount || 0) : 0,
			pct_expense: src ? Number(src.pct_expense || 0) : 0,
			pct_expense_concept: src ? (src.pct_expense_concept || '') : '',
			count_cash_business: src ? Number(src.count_cash_business || 0) : 0,
			count_cash_drawer: src ? Number(src.count_cash_drawer || 0) : 0,
			count_bold: src ? Number(src.count_bold || 0) : 0,
			count_nequi: src ? Number(src.count_nequi || 0) : 0,
			tpv_sales_total: src ? Number(src.tpv_sales_total || 0) : 0,
			// computed
			sales_total: 0,
			business_balance: 0,
			pct_balance: 0,
			hasData: false,
		});
	}
	recalcLedgerSheetInMemory();
}

function lgRowHasData(r) {
	return (
		Math.abs(r.base_caja) > 0.01 ||
		Math.abs(r.sales_cash) > 0.01 ||
		Math.abs(r.sales_bold) > 0.01 ||
		Math.abs(r.sales_nequi) > 0.01 ||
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
	let sumBase = 0, latestBase = 0, sumCash = 0, sumBold = 0, sumNequi = 0, sumSales = 0;
	let sumPurchases = 0, sumCapAdj = 0, sumPct = 0, sumExp = 0, activeDays = 0;

	for (let i = 0; i < LEDGER_SHEET.length; i++) {
		const r = LEDGER_SHEET[i];
		r.sales_total = Math.round((r.sales_cash + r.sales_bold + r.sales_nequi) * 100) / 100;
		if (!r.pct_manual) {
			r.pct_rate = defPct;
			r.pct_amount = r.sales_total > 0 ? lgRoundStep(r.sales_total * (defPct / 100), rStep) : 0;
		}
		r.hasData = lgRowHasData(r);
		if (r.hasData) {
			runBus = Math.round((runBus + r.sales_total - r.purchases_total - r.pct_amount + r.capital_adjust) * 100) / 100;
			runPct = Math.round((runPct + r.pct_amount - r.pct_expense) * 100) / 100;
			activeDays++;
			if (r.base_caja > 0) latestBase = r.base_caja;
			sumBase += r.base_caja;
			sumCash += r.sales_cash;
			sumBold += r.sales_bold;
			sumNequi += r.sales_nequi;
			sumSales += r.sales_total;
			sumPurchases += r.purchases_total;
			sumCapAdj += r.capital_adjust;
			sumPct += r.pct_amount;
			sumExp += r.pct_expense;
		}
		r.business_balance = runBus;
		r.pct_balance = runPct;
	}

	const prevTotals = LEDGER_DATA.totals || {};
	const cxc = Number(prevTotals.cxc_pending || 0);
	const cxp = Number(prevTotals.cxp_pending || 0);
	const effBase = Number(c.real_base_held || 0) > 0 ? Number(c.real_base_held) : latestBase;

	LEDGER_DATA.totals = {
		days_count: activeDays,
		sum_base: sumBase,
		latest_base: latestBase,
		effective_base: effBase,
		sum_sales_cash: sumCash,
		sum_sales_bold: sumBold,
		sum_sales_nequi: sumNequi,
		sum_sales_other: 0,
		sum_sales_total: sumSales,
		sum_purchases: sumPurchases,
		sum_capital_adjust: sumCapAdj,
		sum_pct_amount: sumPct,
		sum_pct_expense: sumExp,
		final_business_cash: runBus,
		final_pct_balance: runPct,
		combined_business_pct: runBus + runPct,
		combined_with_base: runBus + runPct + effBase,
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

	document.getElementById('lg-real-cash').value = Math.round(c.real_cash_held || 0) || '';
	document.getElementById('lg-real-bold').value = Math.round(c.real_bold_held || 0) || '';
	document.getElementById('lg-real-nequi').value = Math.round(c.real_nequi_held || 0) || '';
	const baseHold = Math.round(c.real_base_held || d.totals.latest_base || 0);
	document.getElementById('lg-real-base').value = baseHold || '';

	updateLedgerKpisAndArqueo();
	renderLedgerGrid();
	populateGlobalDaySelector();
}

function updateLedgerKpisAndArqueo() {
	if (!LEDGER_DATA) return;
	const t = LEDGER_DATA.totals;
	const c = LEDGER_DATA.config;

	document.getElementById('lg-k-sales').textContent = cop(t.sum_sales_total);
	document.getElementById('lg-k-sales-sub').textContent = `Efectivo: ${cop(t.sum_sales_cash)} · Bold: ${cop(t.sum_sales_bold)} · Nequi: ${cop(t.sum_sales_nequi)}`;
	document.getElementById('lg-k-purchases').textContent = cop(t.sum_purchases);
	document.getElementById('lg-k-purchases-sub').textContent = `${t.purchase_to_sales_pct}% s/ventas · Prom/día: ${cop(t.avg_daily_sales)}`;
	document.getElementById('lg-k-business').textContent = cop(t.final_business_cash);
	document.getElementById('lg-k-business-sub').textContent = `Inicial: ${cop(c.initial_business_cash)} + Ventas - Compras - %`;
	document.getElementById('lg-k-pct').textContent = cop(t.final_pct_balance);
	document.getElementById('lg-k-pct-sub').textContent = `Ganado (${c.default_pct}%): ${cop(t.sum_pct_amount)} · Gastos: ${cop(t.sum_pct_expense)}`;

	const baseInputVal = lgNum(document.getElementById('lg-real-base').value);
	const effBase = baseInputVal > 0 ? baseInputVal : (t.latest_base || 0);
	document.getElementById('lg-k-combined').textContent = cop(t.final_business_cash + t.final_pct_balance + effBase);
	document.getElementById('lg-k-combined-sub').textContent = `Base: ${cop(effBase)} · Fiado CxC: ${cop(t.cxc_pending)} · CxP: ${cop(t.cxp_pending)}`;

	recalcLedgerGlobalArqueo();
}

function recalcLedgerGlobalArqueo() {
	if (!LEDGER_DATA) return;
	const t = LEDGER_DATA.totals;
	const rCash = lgNum(document.getElementById('lg-real-cash').value);
	const rBold = lgNum(document.getElementById('lg-real-bold').value);
	const rNequi = lgNum(document.getElementById('lg-real-nequi').value);
	const rBase = lgNum(document.getElementById('lg-real-base').value);
	const mode = document.getElementById('lg-arq-mode')?.value || 'capital';
	const baseInside = !!document.getElementById('lg-arq-base-inside')?.checked;

	// Si la Base está aparte en registradora, el dinero del negocio que comparamos es Efectivo+Bold+Nequi (o +Base en ambos lados)
	const totalReal = baseInside ? (rCash + rBold + rNequi) : (rCash + rBold + rNequi);
	const booksBase = (mode === 'both') ? (t.final_business_cash + t.final_pct_balance) : t.final_business_cash;
	const totalBooks = baseInside ? (booksBase + rBase) : booksBase;
	const diff = Math.round(totalReal - totalBooks);

	const realLbl = document.getElementById('lg-arq-real-lbl');
	const booksLbl = document.getElementById('lg-arq-books-lbl');
	if (realLbl) realLbl.textContent = baseInside ? 'Total Dinero Real (Efectivo c/Base + Bold + Nequi)' : 'Total Dinero Real (Efectivo + Bold + Nequi · Base aparte)';
	if (booksLbl) booksLbl.textContent = (mode === 'both' ? 'Total Libros (Negocio + %' : 'Total Libros (Solo Efectivo Negocio') + (baseInside ? ' + Base)' : ')');

	document.getElementById('lg-arq-real').textContent = cop(totalReal);
	document.getElementById('lg-arq-books').textContent = cop(totalBooks);

	const diffEl = document.getElementById('lg-arq-diff');
	const stEl = document.getElementById('lg-arq-status');
	if (Math.abs(diff) < 1) {
		diffEl.textContent = '$ 0';
		diffEl.style.color = '#111111';
		stEl.textContent = 'CUADRADO EXACTO';
		stEl.className = 'badge badge-green';
	} else if (diff > 0) {
		diffEl.textContent = '+ ' + cop(diff);
		diffEl.style.color = '#15803d';
		stEl.textContent = 'SOBRANTE';
		stEl.className = 'badge badge-green';
	} else {
		diffEl.textContent = '- ' + cop(Math.abs(diff));
		diffEl.style.color = '#b91c1c';
		stEl.textContent = 'FALTANTE';
		stEl.className = 'badge badge-red';
	}

	document.getElementById('lg-health-cxc').textContent = cop(t.cxc_pending);
	document.getElementById('lg-health-cxp').textContent = cop(t.cxp_pending);
	document.getElementById('lg-health-net').textContent = cop(t.net_liquid_worth);
}

/* ==================== RENDERIZADO DE LA CUADRÍCULA EXCEL ==================== */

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
				<th colspan="5">CUADERNO CAPITAL DEL NEGOCIO (IGUAL A FOTO 2: VENTA - COMPRA - ${c.default_pct}% = EFECTIVO NEGOCIO)</th>
			</tr>
			<tr class="xl-col-row">
				<th>Día</th>
				<th>Venta (Efect.+Bold+Nequi)</th>
				<th>Compra (Surtido)</th>
				<th>Ajuste Cap.</th>
				<th>Porcentaje (-${c.default_pct}%)</th>
				<th>Efectivo del Negocio</th>
			</tr>`;

		let html = `<tr class="xl-init-row">
			<td class="xl-day-cell">INI</td>
			<td colspan="4" style="padding:4px 8px;color:#52525b;">Saldo Inicial de Efectivo del Negocio (edita aquí):</td>
			<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="bus" value="${lgFmtCell(c.initial_business_cash)}" onfocus="lgInitFocus(this,'bus')" oninput="lgInitInput(this,'bus')" onblur="lgInitBlur(this,'bus')" onkeydown="lgInitKey(event,this,'bus')"></td>
		</tr>`;

		visibleRows.forEach(r => {
			const cls = (r.date === todayIso ? 'xl-today ' : '') + (r.isWeekend ? 'xl-weekend' : '');
			html += `<tr class="${cls}" data-day="${r.day}">
				<td class="xl-day-cell"><div class="xl-day-inner"><span>${r.day} <span class="xl-dow">${r.dow}</span></span><button type="button" class="xl-tpv-mini no-print" onclick="pullTpvIntoDay(${r.day})" title="Traer ventas y compras del TPV">TPV</button></div></td>
				<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="sales_cash" value="${lgFmtCell(r.sales_total)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Si tienes Bold/Nequi, edítalos en Cuadrícula Completa"></td>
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
			<td style="text-align:right;" id="lg-tot-adj">${cop(t.sum_capital_adjust)}</td>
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
				<th colspan="5">CUADERNO PORCENTAJE Y GASTOS (IGUAL A FOTO 1: ${c.default_pct}% - GASTOS = SALDO)</th>
			</tr>
			<tr class="xl-col-row">
				<th>Día</th>
				<th>Venta del Día</th>
				<th>Porcentaje (${c.default_pct}%)</th>
				<th>Concepto Gasto</th>
				<th>Gasto (-)</th>
				<th>Saldo Porcentaje</th>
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
				<td><input type="text" inputmode="numeric" class="xl-in ${r.pct_manual ? 'xl-pct-manual' : ''}" data-day="${r.day}" data-col="pct_amount" value="${lgFmtCell(r.pct_amount)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" ondblclick="lgResetPctAuto(${r.day})" title="Doble clic para volver a automático (${c.default_pct}%)"></td>
				<td><input type="text" class="xl-in xl-txt" list="lg-exp-presets" data-day="${r.day}" data-col="pct_expense_concept" value="${esc(r.pct_expense_concept)}" placeholder="" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="pct_expense" value="${lgFmtCell(r.pct_expense)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
				<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.pct_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="pctbal">${r.hasData ? lgFmtCell(r.pct_balance) : '—'}</td>
			</tr>`;
		});

		html += `<tr class="xl-tot-row">
			<td>TOTAL</td>
			<td style="text-align:right;" id="lg-tot-sales">${cop(t.sum_sales_total)}</td>
			<td style="text-align:right;" id="lg-tot-pct">${cop(t.sum_pct_amount)}</td>
			<td>Saldo Libre Final -></td>
			<td style="text-align:right;" id="lg-tot-exp">-${cop(t.sum_pct_expense)}</td>
			<td style="text-align:right;" id="lg-tot-pctbal">${cop(t.final_pct_balance)}</td>
		</tr>`;
		tbody.innerHTML = html;
		return;
	}

	// ===== VISTA COMPLETA: CUADRÍCULA EXCEL CON TODAS LAS COLUMNAS AMARRADAS =====
	thead.innerHTML = `
		<tr class="xl-grp-row">
			<th>FECHA</th>
			<th colspan="5">VENTAS DE ESE DÍA (SOLO LO VENDIDO HOY)</th>
			<th colspan="3">CAPITAL DEL NEGOCIO (FOTO 2)</th>
			<th colspan="4">PORCENTAJE ${c.default_pct}% Y GASTOS (FOTO 1)</th>
		</tr>
		<tr class="xl-col-row">
			<th>Día</th>
			<th>Base</th>
			<th>Vta Efectivo</th>
			<th>Vta Bold</th>
			<th>Vta Nequi</th>
			<th>Total Venta</th>
			<th>Compras</th>
			<th>Ajuste</th>
			<th>Efectivo Negocio</th>
			<th>% (${c.default_pct}%)</th>
			<th>Gasto %</th>
			<th>Concepto Gasto</th>
			<th>Saldo %</th>
		</tr>`;

	let html = `<tr class="xl-init-row">
		<td class="xl-day-cell">INI</td>
		<td colspan="7" style="padding:4px 8px;color:#52525b;">Saldos iniciales con que arranca ${esc(LEDGER_DATA.month_label)} (edita directo aquí):</td>
		<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="bus" value="${lgFmtCell(c.initial_business_cash)}" onfocus="lgInitFocus(this,'bus')" oninput="lgInitInput(this,'bus')" onblur="lgInitBlur(this,'bus')" onkeydown="lgInitKey(event,this,'bus')" title="Efectivo inicial del negocio"></td>
		<td colspan="3" style="padding:4px 8px;text-align:right;color:#52525b;font-size:11.5px;">Saldo Inicial % →</td>
		<td><input type="text" inputmode="numeric" class="xl-in" style="font-weight:900;" data-init="pct" value="${lgFmtCell(c.initial_pct_balance)}" onfocus="lgInitFocus(this,'pct')" oninput="lgInitInput(this,'pct')" onblur="lgInitBlur(this,'pct')" onkeydown="lgInitKey(event,this,'pct')" title="Saldo inicial del porcentaje"></td>
	</tr>`;

	visibleRows.forEach(r => {
		const cls = (r.date === todayIso ? 'xl-today ' : '') + (r.isWeekend ? 'xl-weekend' : '');
		html += `<tr class="${cls}" data-day="${r.day}">
			<td class="xl-day-cell"><div class="xl-day-inner"><span>${r.day} <span class="xl-dow">${r.dow}</span>${r.isLiveTpv ? ' <span style="background:#111;color:#fff;font-size:9px;padding:1px 4px;border-radius:3px;font-weight:800;" title="Actualizado en vivo desde las facturas de caja">VIVO</span>' : ''}</span><button type="button" class="xl-tpv-mini no-print" onclick="pullTpvIntoDay(${r.day})" title="Traer Base, Efectivo, Bold, Nequi y Compras del TPV">TPV</button></div></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="base_caja" value="${lgFmtCell(r.base_caja)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="sales_cash" value="${lgFmtCell(r.sales_cash)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="sales_bold" value="${lgFmtCell(r.sales_bold)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="sales_nequi" value="${lgFmtCell(r.sales_nequi)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td class="xl-calc ${r.hasData ? '' : 'xl-dim'}" data-calc-day="${r.day}" data-calc="sales">${r.hasData ? lgFmtCell(r.sales_total) : '—'}</td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="purchases_total" value="${lgFmtCell(r.purchases_total)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="capital_adjust" value="${lgFmtCell(r.capital_adjust)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" title="Solo si inyectas o sacas capital aparte"></td>
			<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.business_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="bus">${r.hasData ? lgFmtCell(r.business_balance) : '—'}</td>
			<td><input type="text" inputmode="numeric" class="xl-in ${r.pct_manual ? 'xl-pct-manual' : ''}" data-day="${r.day}" data-col="pct_amount" value="${lgFmtCell(r.pct_amount)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)" ondblclick="lgResetPctAuto(${r.day})" title="Automático ${c.default_pct}%. Puedes editarlo manual o hacer doble clic para volver a automático"></td>
			<td><input type="text" inputmode="numeric" class="xl-in" data-day="${r.day}" data-col="pct_expense" value="${lgFmtCell(r.pct_expense)}" onfocus="lgCellFocus(this)" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td><input type="text" class="xl-in xl-txt" list="lg-exp-presets" data-day="${r.day}" data-col="pct_expense_concept" value="${esc(r.pct_expense_concept)}" oninput="lgCellInput(this)" onblur="lgCellBlur(this)" onkeydown="lgCellKey(event,this)"></td>
			<td class="xl-bal ${r.hasData ? '' : 'xl-dim'} ${r.pct_balance < 0 ? 'xl-neg' : ''}" data-calc-day="${r.day}" data-calc="pctbal">${r.hasData ? lgFmtCell(r.pct_balance) : '—'}</td>
		</tr>`;
	});

	html += `<tr class="xl-tot-row">
		<td>TOTAL</td>
		<td style="text-align:right;" id="lg-tot-base">${t.latest_base > 0 ? cop(t.latest_base) : '—'}</td>
		<td style="text-align:right;" id="lg-tot-cash">${cop(t.sum_sales_cash)}</td>
		<td style="text-align:right;" id="lg-tot-bold">${cop(t.sum_sales_bold)}</td>
		<td style="text-align:right;" id="lg-tot-nequi">${cop(t.sum_sales_nequi)}</td>
		<td style="text-align:right;" id="lg-tot-sales">${cop(t.sum_sales_total)}</td>
		<td style="text-align:right;" id="lg-tot-pur">${cop(t.sum_purchases)}</td>
		<td style="text-align:right;" id="lg-tot-adj">${t.sum_capital_adjust ? cop(t.sum_capital_adjust) : '—'}</td>
		<td style="text-align:right;" id="lg-tot-bus">${cop(t.final_business_cash)}</td>
		<td style="text-align:right;" id="lg-tot-pct">${cop(t.sum_pct_amount)}</td>
		<td style="text-align:right;" id="lg-tot-exp">-${cop(t.sum_pct_expense)}</td>
		<td style="text-align:right;font-size:11px;color:#d4d4d8;">Saldo Final →</td>
		<td style="text-align:right;" id="lg-tot-pctbal">${cop(t.final_pct_balance)}</td>
	</tr>`;

	tbody.innerHTML = html;
}

/**
 * Actualiza solo las celdas calculadas (fórmulas y totales) sin perder el foco del teclado.
 */
function refreshCalculatedCellsOnly() {
	const t = recalcLedgerSheetInMemory();
	if (!t) return;
	const activeEl = document.activeElement;

	for (let i = 0; i < LEDGER_SHEET.length; i++) {
		const r = LEDGER_SHEET[i];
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
		// Actualizar celda % si es automática y el usuario no está escribiendo en ella
		const pctInp = document.querySelector(`input[data-day="${r.day}"][data-col="pct_amount"]`);
		if (pctInp && pctInp !== activeEl && !r.pct_manual) {
			pctInp.value = lgFmtCell(r.pct_amount);
			pctInp.classList.remove('xl-pct-manual');
		}
	}

	const setTxt = (id, val) => { const e = document.getElementById(id); if (e) e.textContent = val; };
	setTxt('lg-tot-base', t.latest_base > 0 ? cop(t.latest_base) : '—');
	setTxt('lg-tot-cash', cop(t.sum_sales_cash));
	setTxt('lg-tot-bold', cop(t.sum_sales_bold));
	setTxt('lg-tot-nequi', cop(t.sum_sales_nequi));
	setTxt('lg-tot-sales', cop(t.sum_sales_total));
	setTxt('lg-tot-pur', cop(t.sum_purchases));
	setTxt('lg-tot-adj', t.sum_capital_adjust ? cop(t.sum_capital_adjust) : '—');
	setTxt('lg-tot-bus', cop(t.final_business_cash));
	setTxt('lg-tot-pct', LEDGER_VIEW === 'capital' ? '-' + cop(t.sum_pct_amount) : cop(t.sum_pct_amount));
	setTxt('lg-tot-exp', '-' + cop(t.sum_pct_expense));
	setTxt('lg-tot-pctbal', cop(t.final_pct_balance));

	updateLedgerKpisAndArqueo();
	if (typeof recalcGlobalClose === 'function') recalcGlobalClose();
}

/* ==================== INTERACCIÓN EXCEL (EDITAR, ENTER, FLECHAS, AUTO-GUARDADO) ==================== */

function lgCellFocus(inp) {
	const day = parseInt(inp.dataset.day, 10);
	const col = inp.dataset.col;
	const row = LEDGER_SHEET[day - 1];
	if (!row || col === 'pct_expense_concept') return;
	const val = (LEDGER_VIEW === 'capital' && col === 'sales_cash') ? row.sales_total : row[col];
	inp.value = lgFmtRaw(val);
	setTimeout(() => inp.select(), 0);
}

function lgCellInput(inp) {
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
	} else if (LEDGER_VIEW === 'capital' && col === 'sales_cash') {
		row.sales_cash = lgNum(inp.value);
		row.sales_bold = 0;
		row.sales_nequi = 0;
	} else {
		row[col] = lgNum(inp.value);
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
	if (col !== 'pct_expense_concept') {
		const val = (LEDGER_VIEW === 'capital' && col === 'sales_cash') ? row.sales_total : row[col];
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
		if (nextInp) {
			nextInp.focus();
		} else {
			inp.blur();
		}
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

	if (!row.hasData && row.saved) {
		fd.append('action', 'delete_day');
		try {
			await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
			row.saved = false;
			lgSetSaveStatus('Guardado ✓', true);
		} catch (e) {
			lgSetSaveStatus('Error al guardar', false);
		}
		return;
	}
	if (!row.hasData) {
		lgSetSaveStatus('Guardado ✓', true);
		return;
	}

	fd.append('action', 'save_day');
	fd.append('base_caja', String(row.base_caja));
	fd.append('sales_cash', String(row.sales_cash));
	fd.append('sales_bold', String(row.sales_bold));
	fd.append('sales_nequi', String(row.sales_nequi));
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
		if (tpv.base > 0) row.base_caja = tpv.base;
		row.sales_cash = tpv.cash;
		row.sales_bold = tpv.bold;
		row.sales_nequi = tpv.nequi + tpv.other;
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
		updateLedgerKpisAndArqueo();
		await saveLedgerRowAuto(day);
		showToast(`Día ${day} cargado desde TPV: Venta ${cop(row.sales_total)} · Base ${cop(row.base_caja)} · Compras ${cop(row.purchases_total)}.`);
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

async function saveLedgerMonthConfig(fromArqueo) {
	if (!LEDGER_DATA) return;
	const c = LEDGER_DATA.config;
	c.default_pct = lgNum(document.getElementById('lg-def-pct').value || 15);
	c.round_step = parseInt(document.getElementById('lg-round-step').value, 10) || 100;
	c.real_cash_held = lgNum(document.getElementById('lg-real-cash').value);
	c.real_bold_held = lgNum(document.getElementById('lg-real-bold').value);
	c.real_nequi_held = lgNum(document.getElementById('lg-real-nequi').value);
	c.real_base_held = lgNum(document.getElementById('lg-real-base').value);

	lgSetSaveStatus('Guardando...', false);
	const fd = new URLSearchParams();
	fd.append('action', 'save_month_config');
	fd.append('token', TOKEN);
	fd.append('ym', LEDGER_DATA.ym);
	fd.append('initial_business_cash', String(c.initial_business_cash || 0));
	fd.append('initial_pct_balance', String(c.initial_pct_balance || 0));
	fd.append('default_pct', String(c.default_pct));
	fd.append('round_step', String(c.round_step));
	fd.append('real_cash_held', String(c.real_cash_held));
	fd.append('real_bold_held', String(c.real_bold_held));
	fd.append('real_nequi_held', String(c.real_nequi_held));
	fd.append('real_base_held', String(c.real_base_held));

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
		showToast(fromArqueo ? 'Cuadre total de plata guardado.' : 'Saldos iniciales y porcentaje actualizados.');
	} catch (e) {
		showToast('Error de conexión.', 'err');
		lgSetSaveStatus('Sin conexión', false);
	}
}

async function carryPrevMonthBalances() {
	if (!LEDGER_DATA || !LEDGER_DATA.prev_month) return;
	const p = LEDGER_DATA.prev_month;
	const includePct = confirm(`¿Traer también el Saldo del Porcentaje de ${p.label} (${cop(p.pct_balance)})?\n\n• Aceptar = Trae Efectivo Negocio (${cop(p.business_balance)}) + Saldo Porcentaje (${cop(p.pct_balance)})\n• Cancelar = Trae SOLO Efectivo Negocio (${cop(p.business_balance)}) y deja Porcentaje en $ 0`);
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

/* ==================== CIERRE GLOBAL DEL DÍA (CUENTA GLOBAL DEL DUEÑO) ==================== */

function getPrevBalancesBeforeDay(dayNum) {
	if (!LEDGER_DATA) return { bus: 0, pct: 0 };
	let prevBus = Number(LEDGER_DATA.config.initial_business_cash || 0);
	let prevPct = Number(LEDGER_DATA.config.initial_pct_balance || 0);
	for (let i = 0; i < LEDGER_SHEET.length; i++) {
		const r = LEDGER_SHEET[i];
		if (r.day >= dayNum) break;
		if (r.hasData) {
			prevBus = r.business_balance;
			prevPct = r.pct_balance;
		}
	}
	return { bus: prevBus, pct: prevPct };
}

function populateGlobalDaySelector() {
	const sel = document.getElementById('lg-g-day');
	if (!sel || !LEDGER_SHEET.length) return;
	const todayIso = new Date().toISOString().slice(0, 10);
	let targetDay = parseInt(sel.value, 10) || 0;
	const inMonthToday = LEDGER_SHEET.find(r => r.date === todayIso);
	if (!targetDay || targetDay > LEDGER_SHEET.length) {
		targetDay = inMonthToday ? inMonthToday.day : LEDGER_SHEET[0].day;
	}
	sel.innerHTML = LEDGER_SHEET.map(r => {
		const tag = r.date === todayIso ? ' (Hoy)' : (r.saved ? ' ✓' : '');
		return `<option value="${r.day}">Día ${r.day} · ${r.dow}${tag}</option>`;
	}).join('');
	sel.value = String(targetDay);
	loadGlobalFormForDay(targetDay);
}

function loadGlobalFormForDay(dayNum) {
	const r = LEDGER_SHEET[dayNum - 1];
	if (!r) return;
	document.getElementById('lg-g-efneg').value = lgFmtRaw(r.count_cash_business);
	document.getElementById('lg-g-efcaja').value = lgFmtRaw(r.count_cash_drawer);
	document.getElementById('lg-g-base').value = lgFmtRaw(r.base_caja);
	document.getElementById('lg-g-bold').value = lgFmtRaw(r.count_bold);
	document.getElementById('lg-g-nequi').value = lgFmtRaw(r.count_nequi);
	document.getElementById('lg-g-compras').value = lgFmtRaw(r.purchases_total);
	document.getElementById('lg-g-exp').value = lgFmtRaw(r.pct_expense);
	document.getElementById('lg-g-expc').value = r.pct_expense_concept || '';
	recalcGlobalClose();
}

function clearGlobalForm() {
	['lg-g-efneg', 'lg-g-efcaja', 'lg-g-base', 'lg-g-bold', 'lg-g-nequi', 'lg-g-compras', 'lg-g-exp', 'lg-g-expc'].forEach(id => {
		const el = document.getElementById(id);
		if (el) el.value = '';
	});
	recalcGlobalClose();
	document.getElementById('lg-g-efneg')?.focus();
}

function lgGlobalKey(e, nextId) {
	if (e.key === 'Enter') {
		e.preventDefault();
		const nx = document.getElementById(nextId);
		if (nx) { nx.focus(); if (nx.select) nx.select(); }
	}
}

function recalcGlobalClose() {
	if (!LEDGER_DATA || !LEDGER_SHEET.length) return null;
	const dayNum = parseInt(document.getElementById('lg-g-day')?.value || '1', 10) || 1;
	const row = LEDGER_SHEET[dayNum - 1];
	const prev = getPrevBalancesBeforeDay(dayNum);
	const defPct = Number(LEDGER_DATA.config.default_pct || 15);
	const rStep = parseInt(LEDGER_DATA.config.round_step, 10) || 100;

	const efNeg = lgNum(document.getElementById('lg-g-efneg').value);
	const efCaja = lgNum(document.getElementById('lg-g-efcaja').value);
	const base = lgNum(document.getElementById('lg-g-base').value);
	const bold = lgNum(document.getElementById('lg-g-bold').value);
	const nequi = lgNum(document.getElementById('lg-g-nequi').value);
	const compras = lgNum(document.getElementById('lg-g-compras').value);
	const gastoPct = lgNum(document.getElementById('lg-g-exp').value);

	// FÓRMULA GLOBAL EXACTA DEL DUEÑO:
	// 1. Plata Global Hoy = Efectivo Negocio + Efectivo Caja + Base + Bold + Nequi
	const plataGlobal = Math.round(efNeg + efCaja + base + bold + nequi);
	// 2. Total con Compras = Plata Global + Compras pagadas hoy
	const totalConCompras = Math.round(plataGlobal + compras);
	// 3. Venta del Día = (Plata Global + Compras) - Efectivo Anterior del Negocio
	const hasAnyInput = (plataGlobal > 0 || compras > 0);
	const ventaDia = hasAnyInput ? Math.round(totalConCompras - prev.bus) : 0;
	// 4. Porcentaje (15%) de esa Venta
	const pctAmt = ventaDia > 0 ? lgRoundStep(ventaDia * (defPct / 100), rStep) : 0;
	// 5. Efectivo del Negocio que queda en Cuaderno = Plata Global - Porcentaje (equivale exacto a Anterior + Venta - Compras - 15%)
	const quedaNegocio = hasAnyInput ? Math.round(plataGlobal - pctAmt) : prev.bus;
	const nuevoSaldoPct = Math.round(prev.pct + pctAmt - gastoPct);

	document.getElementById('lg-g-prev-badge').textContent = `Efectivo Anterior (antes del día ${dayNum}): ${cop(prev.bus)}`;
	document.getElementById('lg-g-res-global').textContent = cop(plataGlobal);
	document.getElementById('lg-g-res-global-sub').textContent = `+ Compras (${cop(compras)}) = ${cop(totalConCompras)}`;

	const vEl = document.getElementById('lg-g-res-venta');
	vEl.textContent = cop(ventaDia);
	vEl.style.color = ventaDia < 0 ? '#b91c1c' : '#111111';

	let vSub = `(${cop(totalConCompras)} - ${cop(prev.bus)})`;
	if (row && row.tpv_sales_total > 0 && hasAnyInput) {
		const diffTpv = Math.round(ventaDia - row.tpv_sales_total);
		vSub = `TPV: ${cop(row.tpv_sales_total)} · ` + (Math.abs(diffTpv) < 100 ? 'Cuadra exacto' : (diffTpv > 0 ? 'Sobra ' + cop(diffTpv) : 'Falta ' + cop(Math.abs(diffTpv))));
	}
	document.getElementById('lg-g-res-venta-sub').textContent = vSub;
	document.getElementById('lg-g-res-pct-lbl').textContent = `Porcentaje (${defPct}%) a Sacar`;
	document.getElementById('lg-g-res-pct').textContent = cop(pctAmt);
	document.getElementById('lg-g-res-pct-sub').textContent = `Nuevo Saldo %: ${cop(nuevoSaldoPct)}`;
	document.getElementById('lg-g-res-queda').textContent = cop(quedaNegocio);

	return { dayNum, row, efNeg, efCaja, base, bold, nequi, compras, gastoPct, plataGlobal, ventaDia, pctAmt, quedaNegocio };
}

async function saveGlobalCloseToLedger() {
	const calc = recalcGlobalClose();
	if (!calc || !calc.row) return;
	if (calc.plataGlobal <= 0 && calc.compras <= 0) {
		showToast('Escribe los valores de tu conteo global (Efectivo, Base, Bold, Nequi, Compras).', 'err');
		return;
	}
	if (calc.ventaDia < 0) {
		if (!confirm(`Atención: la Venta calculada dio negativa (${cop(calc.ventaDia)}) porque tu Plata Global + Compras (${cop(calc.plataGlobal + calc.compras)}) es menor al Efectivo Anterior (${cop(getPrevBalancesBeforeDay(calc.dayNum).bus)}).\n\n¿Seguro que quieres guardarlo así? Revisa si te faltó escribir algún efectivo, Bold, Nequi o compra.`)) {
			return;
		}
	}

	const expConcept = (document.getElementById('lg-g-expc').value || '').trim();
	lgSetSaveStatus('Guardando cierre global...', false);

	const fd = new URLSearchParams();
	fd.append('action', 'save_day');
	fd.append('token', TOKEN);
	fd.append('from_global', '1');
	fd.append('date', calc.row.date);
	fd.append('base_caja', String(calc.base));
	fd.append('sales_cash', String(Math.max(0, calc.ventaDia)));
	fd.append('sales_bold', '0');
	fd.append('sales_nequi', '0');
	fd.append('purchases_total', String(calc.compras));
	fd.append('purchases_note', calc.row.purchases_note || '');
	fd.append('capital_adjust', String(calc.row.capital_adjust || 0));
	fd.append('pct_rate', String(LEDGER_DATA.config.default_pct || 15));
	fd.append('pct_manual', '0');
	fd.append('pct_amount', String(calc.pctAmt));
	fd.append('pct_expense', String(calc.gastoPct));
	fd.append('pct_expense_concept', expConcept);
	fd.append('count_cash_business', String(calc.efNeg));
	fd.append('count_cash_drawer', String(calc.efCaja));
	fd.append('count_bold', String(calc.bold));
	fd.append('count_nequi', String(calc.nequi));
	fd.append('notes', 'Cierre Global');

	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data || !data.ok) {
			showToast((data && data.error) || 'No se pudo guardar el Cierre Global.', 'err');
			lgSetSaveStatus('Error', false);
			return;
		}
		LEDGER_DATA = data;
		buildLedgerSheetFromData();
		renderLedgerAll();
		document.getElementById('lg-g-day').value = String(calc.dayNum);
		loadGlobalFormForDay(calc.dayNum);
		lgSetSaveStatus('Guardado ✓', true);
		showToast(`Día ${calc.dayNum} guardado: Venta ${cop(calc.ventaDia)} · 15% ${cop(calc.pctAmt)} · Queda en Cuaderno ${cop(calc.quedaNegocio)}.`);
	} catch (e) {
		showToast('Error de conexión guardando Cierre Global.', 'err');
		lgSetSaveStatus('Sin conexión', false);
	}
}
