/**
 * Módulo Frontend: Cuaderno Contable Mensual (Formato tipo Excel)
 * Max Ahorro Mayorista — Capital del Negocio + Porcentaje 15% + Bold/Nequi/Efectivo/Base/Compras + Arqueo Global
 */

let LEDGER_DATA = null;
let LEDGER_VIEW = 'full'; // 'full' | 'capital' | 'pct'
let LEDGER_LAST_TPV = null;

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

function lgFmtInput(n) {
	const v = Math.round(Number(n) || 0);
	return v === 0 ? '' : String(v);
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
	const ym = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0');
	document.getElementById('lg-month').value = ym;
	loadLedgerMonth();
}

function setLedgerView(view) {
	LEDGER_VIEW = view;
	['full', 'capital', 'pct'].forEach(v => {
		const b = document.getElementById('lg-vbtn-' + v);
		if (b) b.className = (v === view) ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
	});
	renderLedgerTable();
}

async function loadLedgerMonth() {
	const ymEl = document.getElementById('lg-month');
	const ym = ymEl.value || (new Date().toISOString().slice(0, 7));
	ymEl.value = ym;
	try {
		const r = await fetch('api_ledger.php?action=get_month&ym=' + encodeURIComponent(ym), { credentials: 'same-origin' });
		const data = await r.json();
		if (!data.ok) {
			showToast(data.error || 'No se pudo cargar el Cuaderno Contable.', 'err');
			return;
		}
		LEDGER_DATA = data;
		renderLedgerAll();
	} catch (e) {
		showToast('Error de conexión cargando Cuaderno Contable.', 'err');
	}
}

function renderLedgerAll() {
	const d = LEDGER_DATA;
	if (!d) return;
	const t = d.totals;
	const c = d.config;

	// Título del mes
	const lbl = document.getElementById('lg-month-title');
	if (lbl) lbl.textContent = d.month_label;

	// KPIs superiores
	document.getElementById('lg-k-sales').textContent = cop(t.sum_sales_total);
	document.getElementById('lg-k-sales-sub').textContent = `Efectivo: ${cop(t.sum_sales_cash)} · Bold: ${cop(t.sum_sales_bold)} · Nequi: ${cop(t.sum_sales_nequi + t.sum_sales_other)}`;
	document.getElementById('lg-k-purchases').textContent = cop(t.sum_purchases);
	document.getElementById('lg-k-purchases-sub').textContent = `${t.purchase_to_sales_pct}% sobre ventas · Prom. venta/día: ${cop(t.avg_daily_sales)}`;
	document.getElementById('lg-k-business').textContent = cop(t.final_business_cash);
	document.getElementById('lg-k-business-sub').textContent = `Inicial: ${cop(c.initial_business_cash)} + Ventas - Compras - %`;
	document.getElementById('lg-k-pct').textContent = cop(t.final_pct_balance);
	document.getElementById('lg-k-pct-sub').textContent = `Ganado (${c.default_pct}%): ${cop(t.sum_pct_amount)} · Gastos: ${cop(t.sum_pct_expense)}`;
	document.getElementById('lg-k-combined').textContent = cop(t.combined_business_pct);
	document.getElementById('lg-k-combined-sub').textContent = `Negocio + % · Fiado CxC: ${cop(t.cxc_pending)} · CxP: ${cop(t.cxp_pending)}`;

	// Configuración inicial del mes
	document.getElementById('lg-init-bus').value = Math.round(c.initial_business_cash);
	document.getElementById('lg-init-pct').value = Math.round(c.initial_pct_balance);
	document.getElementById('lg-def-pct').value = c.default_pct;
	document.getElementById('lg-round-step').value = String(c.round_step || 100);

	// Botón traer saldo mes anterior
	const prevBtn = document.getElementById('lg-carry-prev-btn');
	if (d.prev_month) {
		prevBtn.style.display = 'inline-flex';
		prevBtn.textContent = `Traer saldo de ${d.prev_month.label} (${cop(d.prev_month.business_balance)})`;
	} else {
		prevBtn.style.display = 'none';
	}

	// Arqueo Global ("¿Dónde está toda mi plata?")
	document.getElementById('lg-real-cash').value = Math.round(c.real_cash_held);
	document.getElementById('lg-real-bold').value = Math.round(c.real_bold_held);
	document.getElementById('lg-real-nequi').value = Math.round(c.real_nequi_held);
	document.getElementById('lg-real-base').value = Math.round(c.real_base_held);
	recalcLedgerGlobalArqueo();

	// Ajustar selector de fecha del formulario al mes seleccionado si está fuera del mes
	const dtEl = document.getElementById('lg-f-date');
	if (!dtEl.value || dtEl.value.slice(0, 7) !== d.ym) {
		const todayYm = new Date().toISOString().slice(0, 7);
		dtEl.value = (d.ym === todayYm) ? new Date().toISOString().slice(0, 10) : (d.ym + '-01');
	}
	document.getElementById('lg-f-pct-rate').value = c.default_pct;
	recalcLedgerFormPreview();
	renderLedgerTable();
}

function recalcLedgerGlobalArqueo() {
	if (!LEDGER_DATA) return;
	const t = LEDGER_DATA.totals;
	const rCash = lgNum(document.getElementById('lg-real-cash').value);
	const rBold = lgNum(document.getElementById('lg-real-bold').value);
	const rNequi = lgNum(document.getElementById('lg-real-nequi').value);
	const rBase = lgNum(document.getElementById('lg-real-base').value);

	const totalReal = rCash + rBold + rNequi + rBase;
	const totalBooks = t.final_business_cash + t.final_pct_balance + rBase;
	const diff = Math.round(totalReal - totalBooks);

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

function recalcLedgerFormPreview() {
	const sCash = lgNum(document.getElementById('lg-f-cash').value);
	const sBold = lgNum(document.getElementById('lg-f-bold').value);
	const sNequi = lgNum(document.getElementById('lg-f-nequi').value);
	const sTotal = sCash + sBold + sNequi;

	const purchases = lgNum(document.getElementById('lg-f-purchases').value);
	const capAdj = lgNum(document.getElementById('lg-f-capadj').value);
	const pctRate = lgNum(document.getElementById('lg-f-pct-rate').value || (LEDGER_DATA ? LEDGER_DATA.config.default_pct : 15));
	const pctManual = document.getElementById('lg-f-pct-manual').checked;
	const roundStep = LEDGER_DATA ? (LEDGER_DATA.config.round_step || 100) : 100;

	const pctEl = document.getElementById('lg-f-pct-amt');
	let pctVal = 0;
	if (pctManual) {
		pctEl.readOnly = false;
		pctVal = lgNum(pctEl.value);
	} else {
		pctEl.readOnly = true;
		pctVal = lgRoundStep(sTotal * (pctRate / 100), roundStep);
		pctEl.value = pctVal > 0 ? Math.round(pctVal) : '';
	}

	const pctExp = lgNum(document.getElementById('lg-f-exp').value);
	const netBusDelta = sTotal - purchases - pctVal + capAdj;
	const netPctDelta = pctVal - pctExp;

	document.getElementById('lg-f-total-disp').textContent = cop(sTotal);
	const prevInfo = document.getElementById('lg-f-live-summary');
	if (prevInfo) {
		let txt = `Efectivo Negocio hoy: ${netBusDelta >= 0 ? '+' : '-'}${cop(Math.abs(netBusDelta))}  ·  Porcentaje hoy: ${cop(pctVal)}  ·  Neto %: ${netPctDelta >= 0 ? '+' : '-'}${cop(Math.abs(netPctDelta))}`;
		if (LEDGER_LAST_TPV && LEDGER_LAST_TPV.sales_total > 0) {
			const diffTpv = Math.round(sTotal - LEDGER_LAST_TPV.sales_total);
			txt += `  ·  TPV del día: ${cop(LEDGER_LAST_TPV.sales_total)} (${diffTpv === 0 ? 'Cuadra exacto' : (diffTpv > 0 ? 'Sobra ' + cop(diffTpv) : 'Falta ' + cop(Math.abs(diffTpv)))})`;
		}
		prevInfo.textContent = txt;
	}
}

function clearLedgerForm(keepDate) {
	if (!keepDate && LEDGER_DATA) {
		const todayYm = new Date().toISOString().slice(0, 7);
		document.getElementById('lg-f-date').value = (LEDGER_DATA.ym === todayYm) ? new Date().toISOString().slice(0, 10) : (LEDGER_DATA.ym + '-01');
	}
	['lg-f-base', 'lg-f-cash', 'lg-f-bold', 'lg-f-nequi', 'lg-f-purchases', 'lg-f-purnote', 'lg-f-capadj', 'lg-f-pct-amt', 'lg-f-exp', 'lg-f-exp-concept'].forEach(id => {
		const el = document.getElementById(id);
		if (el) el.value = '';
	});
	document.getElementById('lg-f-pct-manual').checked = false;
	if (LEDGER_DATA) document.getElementById('lg-f-pct-rate').value = LEDGER_DATA.config.default_pct;
	LEDGER_LAST_TPV = null;
	recalcLedgerFormPreview();
}

function editLedgerRow(dateStr) {
	if (!LEDGER_DATA) return;
	const row = (LEDGER_DATA.rows || []).find(r => r.date === dateStr);
	if (!row) return;
	document.getElementById('lg-f-date').value = row.date;
	document.getElementById('lg-f-base').value = lgFmtInput(row.base_caja);
	document.getElementById('lg-f-cash').value = lgFmtInput(row.sales_cash);
	document.getElementById('lg-f-bold').value = lgFmtInput(row.sales_bold);
	document.getElementById('lg-f-nequi').value = lgFmtInput(row.sales_nequi + row.sales_other);
	document.getElementById('lg-f-purchases').value = lgFmtInput(row.purchases_total);
	document.getElementById('lg-f-purnote').value = row.purchases_note || '';
	document.getElementById('lg-f-capadj').value = lgFmtInput(row.capital_adjust);
	document.getElementById('lg-f-pct-rate').value = row.pct_rate;
	document.getElementById('lg-f-pct-manual').checked = (row.pct_manual === 1);
	document.getElementById('lg-f-pct-amt').value = lgFmtInput(row.pct_amount);
	document.getElementById('lg-f-exp').value = lgFmtInput(row.pct_expense);
	document.getElementById('lg-f-exp-concept').value = row.pct_expense_concept || '';
	LEDGER_LAST_TPV = row.tpv_sales_total > 0 ? { sales_total: row.tpv_sales_total } : null;
	recalcLedgerFormPreview();
	document.getElementById('lg-entry-card').scrollIntoView({ behavior: 'smooth', block: 'center' });
	document.getElementById('lg-f-cash').focus();
}

async function pullTpvForLedgerDate(customDate) {
	const dt = customDate || document.getElementById('lg-f-date').value;
	if (!dt) { showToast('Selecciona primero la fecha.', 'err'); return; }
	if (customDate) document.getElementById('lg-f-date').value = customDate;
	try {
		const r = await fetch('api_ledger.php?action=get_tpv_day&date=' + encodeURIComponent(dt), { credentials: 'same-origin' });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'Error consultando TPV.', 'err'); return; }
		const tpv = data.tpv;
		LEDGER_LAST_TPV = tpv;
		document.getElementById('lg-f-base').value = lgFmtInput(tpv.base);
		document.getElementById('lg-f-cash').value = lgFmtInput(tpv.cash);
		document.getElementById('lg-f-bold').value = lgFmtInput(tpv.bold);
		document.getElementById('lg-f-nequi').value = lgFmtInput(tpv.nequi + tpv.other);
		if (tpv.purchases > 0) {
			document.getElementById('lg-f-purchases').value = lgFmtInput(tpv.purchases);
			if (tpv.purchases_note) document.getElementById('lg-f-purnote').value = tpv.purchases_note;
		}
		if (tpv.expenses > 0) {
			document.getElementById('lg-f-exp').value = lgFmtInput(tpv.expenses);
			if (tpv.expenses_note) document.getElementById('lg-f-exp-concept').value = tpv.expenses_note;
		}
		document.getElementById('lg-f-pct-manual').checked = false;
		recalcLedgerFormPreview();
		if (tpv.sales_total > 0 || tpv.purchases > 0) {
			showToast(`Datos TPV del ${dt} cargados: Ventas ${cop(tpv.sales_total)} · Compras ${cop(tpv.purchases)}. Revisa y pulsa Guardar Día.`);
		} else {
			showToast(`El ${dt} no tiene ventas/compras en TPV todavía; puedes digitar los valores manualmente.`);
		}
	} catch (e) {
		showToast('Error consultando ventas del TPV.', 'err');
	}
}

async function saveLedgerMonthConfig(fromArqueo) {
	const ym = document.getElementById('lg-month').value;
	const fd = new URLSearchParams();
	fd.append('action', 'save_month_config');
	fd.append('token', TOKEN);
	fd.append('ym', ym);
	fd.append('initial_business_cash', String(lgNum(document.getElementById('lg-init-bus').value)));
	fd.append('initial_pct_balance', String(lgNum(document.getElementById('lg-init-pct').value)));
	fd.append('default_pct', String(lgNum(document.getElementById('lg-def-pct').value || 15)));
	fd.append('round_step', document.getElementById('lg-round-step').value || '100');
	fd.append('real_cash_held', String(lgNum(document.getElementById('lg-real-cash').value)));
	fd.append('real_bold_held', String(lgNum(document.getElementById('lg-real-bold').value)));
	fd.append('real_nequi_held', String(lgNum(document.getElementById('lg-real-nequi').value)));
	fd.append('real_base_held', String(lgNum(document.getElementById('lg-real-base').value)));

	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'Error guardando configuración.', 'err'); return; }
		LEDGER_DATA = data;
		renderLedgerAll();
		showToast(fromArqueo ? 'Arqueo global guardado.' : 'Saldos iniciales y porcentaje del mes actualizados.');
	} catch (e) {
		showToast('Error de conexión guardando configuración.', 'err');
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
		renderLedgerAll();
		showToast(`Saldos iniciales cargados desde ${p.label}.`);
	} catch (e) {
		showToast('Error de conexión.', 'err');
	}
}

async function saveLedgerDay() {
	const dt = document.getElementById('lg-f-date').value;
	if (!dt) { showToast('Selecciona la fecha del día.', 'err'); return; }
	const fd = new URLSearchParams();
	fd.append('action', 'save_day');
	fd.append('token', TOKEN);
	fd.append('date', dt);
	fd.append('base_caja', String(lgNum(document.getElementById('lg-f-base').value)));
	fd.append('sales_cash', String(lgNum(document.getElementById('lg-f-cash').value)));
	fd.append('sales_bold', String(lgNum(document.getElementById('lg-f-bold').value)));
	fd.append('sales_nequi', String(lgNum(document.getElementById('lg-f-nequi').value)));
	fd.append('purchases_total', String(lgNum(document.getElementById('lg-f-purchases').value)));
	fd.append('purchases_note', document.getElementById('lg-f-purnote').value.trim());
	fd.append('capital_adjust', String(lgNum(document.getElementById('lg-f-capadj').value)));
	fd.append('pct_rate', String(lgNum(document.getElementById('lg-f-pct-rate').value || 15)));
	fd.append('pct_manual', document.getElementById('lg-f-pct-manual').checked ? '1' : '0');
	fd.append('pct_amount', String(lgNum(document.getElementById('lg-f-pct-amt').value)));
	fd.append('pct_expense', String(lgNum(document.getElementById('lg-f-exp').value)));
	fd.append('pct_expense_concept', document.getElementById('lg-f-exp-concept').value.trim());

	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'Error guardando día.', 'err'); return; }
		document.getElementById('lg-month').value = data.ym;
		LEDGER_DATA = data;
		renderLedgerAll();
		showToast(`Día ${dt} guardado y saldos recalculados.`);

		// Avanzar fecha +1 día para agilizar carga consecutiva del cuaderno
		const nextD = new Date(dt + 'T12:00:00');
		nextD.setDate(nextD.getDate() + 1);
		const nextIso = nextD.toISOString().slice(0, 10);
		clearLedgerForm(true);
		if (nextIso.slice(0, 7) === data.ym) {
			document.getElementById('lg-f-date').value = nextIso;
		}
	} catch (e) {
		showToast('Error de conexión guardando día.', 'err');
	}
}

async function deleteLedgerDay(dateStr) {
	if (!confirm(`¿Eliminar el registro del ${dateStr} del Cuaderno Contable?`)) return;
	const fd = new URLSearchParams();
	fd.append('action', 'delete_day');
	fd.append('token', TOKEN);
	fd.append('date', dateStr);
	try {
		const r = await fetch('api_ledger.php', { method: 'POST', credentials: 'same-origin', body: fd });
		const data = await r.json();
		if (!data.ok) { showToast(data.error || 'No se pudo eliminar.', 'err'); return; }
		LEDGER_DATA = data;
		renderLedgerAll();
		showToast(`Registro del ${dateStr} eliminado.`);
	} catch (e) {
		showToast('Error de conexión.', 'err');
	}
}

function exportLedgerExcel() {
	const ym = document.getElementById('lg-month').value || (new Date().toISOString().slice(0, 7));
	window.location.href = 'api_ledger.php?action=export_xlsx&token=' + encodeURIComponent(TOKEN) + '&ym=' + encodeURIComponent(ym);
	showToast('Descargando Cuaderno Contable en Excel (3 hojas)...');
}

function renderLedgerTable() {
	const thead = document.getElementById('lg-thead');
	const tbody = document.getElementById('lg-tbody');
	if (!LEDGER_DATA || !thead || !tbody) return;

	const c = LEDGER_DATA.config;
	const rows = LEDGER_DATA.rows || [];
	const t = LEDGER_DATA.totals;

	if (LEDGER_VIEW === 'capital') {
		// Espejo exacto Foto 2: Día | Venta | Compra | Porcentaje (-) | Efectivo Negocio | Detalle
		thead.innerHTML = `<tr>
			<th style="width:65px;">Día</th>
			<th class="num">Venta</th>
			<th class="num">Compra</th>
			<th class="num">Porcentaje (${c.default_pct}%)</th>
			<th class="num" style="background:#111111;color:#ffffff;">Efectivo del Negocio</th>
			<th>Detalle / Notas</th>
			<th class="no-print" style="width:95px;">Acción</th>
		</tr>`;
		let html = `<tr style="background:#f4f4f5;font-weight:700;">
			<td>INI</td>
			<td class="num">—</td>
			<td class="num">—</td>
			<td class="num">—</td>
			<td class="num">${cop(c.initial_business_cash)}</td>
			<td style="color:#52525b;">Saldo inicial del mes</td>
			<td class="no-print"></td>
		</tr>`;
		if (!rows.length) {
			html += '<tr><td colspan="7" style="text-align:center;color:#71717a;padding:20px;">Aún no hay días registrados en este mes. Usa el formulario de arriba o pulsa "Traer del TPV".</td></tr>';
		} else {
			html += rows.map(r => `<tr>
				<td><b>${r.day}</b> <small style="color:#71717a;">${r.date.slice(5)}</small></td>
				<td class="num" style="font-weight:700;">${cop(r.sales_total)}</td>
				<td class="num" style="color:${r.purchases_total > 0 ? '#b91c1c' : '#71717a'};">${r.purchases_total > 0 ? cop(r.purchases_total) : '—'}</td>
				<td class="num" style="color:#52525b;">-${cop(r.pct_amount)}</td>
				<td class="num" style="font-weight:900;background:#fafafa;">${cop(r.business_balance)}</td>
				<td style="font-size:12px;color:#52525b;">${esc(r.purchases_note || '')}${r.capital_adjust ? ` <span class="badge badge-blue">Ajuste ${r.capital_adjust > 0 ? '+' : ''}${cop(r.capital_adjust)}</span>` : ''}</td>
				<td class="no-print" style="white-space:nowrap;">
					<button type="button" class="btn btn-light btn-sm" onclick="editLedgerRow('${r.date}')">Editar</button>
					<button type="button" class="btn btn-red btn-sm" onclick="deleteLedgerDay('${r.date}')" title="Eliminar">&times;</button>
				</td>
			</tr>`).join('');
		}
		html += `<tr style="background:#111111;color:#ffffff;font-weight:800;">
			<td>TOTAL</td>
			<td class="num">${cop(t.sum_sales_total)}</td>
			<td class="num">${cop(t.sum_purchases)}</td>
			<td class="num">-${cop(t.sum_pct_amount)}</td>
			<td class="num">${cop(t.final_business_cash)}</td>
			<td>Saldo final Efectivo del Negocio</td>
			<td class="no-print"></td>
		</tr>`;
		tbody.innerHTML = html;
		return;
	}

	if (LEDGER_VIEW === 'pct') {
		// Espejo exacto Foto 1: Día | Porcentaje | Concepto y Gasto | Saldo
		thead.innerHTML = `<tr>
			<th style="width:65px;">Día</th>
			<th class="num">Venta del Día</th>
			<th class="num">Porcentaje (${c.default_pct}%)</th>
			<th>Concepto del Gasto</th>
			<th class="num">Gasto (-)</th>
			<th class="num" style="background:#111111;color:#ffffff;">Saldo Porcentaje</th>
			<th class="no-print" style="width:95px;">Acción</th>
		</tr>`;
		let html = `<tr style="background:#f4f4f5;font-weight:700;">
			<td>INI</td>
			<td class="num">—</td>
			<td class="num">—</td>
			<td style="color:#52525b;">Saldo inicial del porcentaje</td>
			<td class="num">—</td>
			<td class="num">${cop(c.initial_pct_balance)}</td>
			<td class="no-print"></td>
		</tr>`;
		if (!rows.length) {
			html += '<tr><td colspan="7" style="text-align:center;color:#71717a;padding:20px;">Aún no hay días registrados en este mes.</td></tr>';
		} else {
			html += rows.map(r => `<tr>
				<td><b>${r.day}</b> <small style="color:#71717a;">${r.date.slice(5)}</small></td>
				<td class="num" style="color:#52525b;">${cop(r.sales_total)}</td>
				<td class="num" style="font-weight:700;">${cop(r.pct_amount)}</td>
				<td style="font-size:12.5px;">${esc(r.pct_expense_concept || '')}</td>
				<td class="num" style="color:${r.pct_expense > 0 ? '#b91c1c' : '#71717a'};font-weight:${r.pct_expense > 0 ? '700' : '400'};">${r.pct_expense > 0 ? '-' + cop(r.pct_expense) : '—'}</td>
				<td class="num" style="font-weight:900;background:#fafafa;">${cop(r.pct_balance)}</td>
				<td class="no-print" style="white-space:nowrap;">
					<button type="button" class="btn btn-light btn-sm" onclick="editLedgerRow('${r.date}')">Editar</button>
					<button type="button" class="btn btn-red btn-sm" onclick="deleteLedgerDay('${r.date}')" title="Eliminar">&times;</button>
				</td>
			</tr>`).join('');
		}
		html += `<tr style="background:#111111;color:#ffffff;font-weight:800;">
			<td>TOTAL</td>
			<td class="num">${cop(t.sum_sales_total)}</td>
			<td class="num">${cop(t.sum_pct_amount)}</td>
			<td>Saldo final libre del porcentaje</td>
			<td class="num">-${cop(t.sum_pct_expense)}</td>
			<td class="num">${cop(t.final_pct_balance)}</td>
			<td class="no-print"></td>
		</tr>`;
		tbody.innerHTML = html;
		return;
	}

	// Vista Completa (Tipo Excel con Bold, Nequi, Efectivo, Base, Compras, Negocio, % y Gastos)
	thead.innerHTML = `<tr>
		<th style="width:52px;">Día</th>
		<th class="num">Base</th>
		<th class="num">Efectivo</th>
		<th class="num">Bold</th>
		<th class="num">Nequi</th>
		<th class="num" style="background:#f4f4f5;color:#111111;">Total Venta</th>
		<th class="num">Compras</th>
		<th class="num" style="background:#111111;color:#ffffff;">Efectivo Negocio</th>
		<th class="num">% (${c.default_pct}%)</th>
		<th>Gasto del %</th>
		<th class="num" style="background:#27272a;color:#ffffff;">Saldo %</th>
		<th class="no-print" style="width:92px;">Acción</th>
	</tr>`;

	let html = `<tr style="background:#f4f4f5;font-weight:700;font-size:12.5px;">
		<td>INI</td>
		<td colspan="6" style="color:#52525b;">Saldos iniciales de ${esc(LEDGER_DATA.month_label)}</td>
		<td class="num">${cop(c.initial_business_cash)}</td>
		<td class="num">—</td>
		<td style="color:#52525b;">Inicial %</td>
		<td class="num">${cop(c.initial_pct_balance)}</td>
		<td class="no-print"></td>
	</tr>`;

	if (!rows.length) {
		html += '<tr><td colspan="12" style="text-align:center;color:#71717a;padding:24px;">No hay registros en este mes. Digita un día arriba o pulsa <b>Traer del TPV</b> para cargar las ventas y compras de hoy.</td></tr>';
	} else {
		html += rows.map(r => {
			const nequiAll = r.sales_nequi + r.sales_other;
			const expCell = r.pct_expense > 0
				? `<span style="color:#b91c1c;font-weight:700;">-${cop(r.pct_expense)}</span>${r.pct_expense_concept ? ` <small style="color:#52525b;">(${esc(r.pct_expense_concept)})</small>` : ''}`
				: (r.pct_expense_concept ? `<small style="color:#71717a;">${esc(r.pct_expense_concept)}</small>` : '<span style="color:#a1a1aa;">—</span>');
			const diffTag = (r.tpv_sales_total > 0 && Math.abs(r.tpv_diff) >= 100)
				? `<div style="font-size:10.5px;color:${r.tpv_diff > 0 ? '#15803d' : '#b91c1c'};">vs TPV: ${r.tpv_diff > 0 ? '+' : ''}${cop(r.tpv_diff)}</div>`
				: '';
			return `<tr>
				<td><b>${r.day}</b></td>
				<td class="num" style="color:#52525b;">${r.base_caja > 0 ? cop(r.base_caja) : '—'}</td>
				<td class="num">${r.sales_cash > 0 ? cop(r.sales_cash) : '—'}</td>
				<td class="num">${r.sales_bold > 0 ? cop(r.sales_bold) : '—'}</td>
				<td class="num">${nequiAll > 0 ? cop(nequiAll) : '—'}</td>
				<td class="num" style="font-weight:800;background:#fafafa;">${cop(r.sales_total)}${diffTag}</td>
				<td class="num" style="color:${r.purchases_total > 0 ? '#b91c1c' : '#a1a1aa'};">${r.purchases_total > 0 ? cop(r.purchases_total) : '—'}${r.purchases_note ? `<div style="font-size:10.5px;color:#71717a;">${esc(r.purchases_note)}</div>` : ''}</td>
				<td class="num" style="font-weight:900;background:#f4f4f5;">${cop(r.business_balance)}</td>
				<td class="num">${cop(r.pct_amount)}</td>
				<td style="font-size:12px;">${expCell}</td>
				<td class="num" style="font-weight:900;background:#fafafa;">${cop(r.pct_balance)}</td>
				<td class="no-print" style="white-space:nowrap;">
					<button type="button" class="btn btn-light btn-sm" onclick="editLedgerRow('${r.date}')">Editar</button>
					<button type="button" class="btn btn-red btn-sm" onclick="deleteLedgerDay('${r.date}')" title="Eliminar">&times;</button>
				</td>
			</tr>`;
		}).join('');
	}

	html += `<tr style="background:#111111;color:#ffffff;font-weight:800;">
		<td>TOT</td>
		<td class="num">${cop(t.sum_base)}</td>
		<td class="num">${cop(t.sum_sales_cash)}</td>
		<td class="num">${cop(t.sum_sales_bold)}</td>
		<td class="num">${cop(t.sum_sales_nequi + t.sum_sales_other)}</td>
		<td class="num">${cop(t.sum_sales_total)}</td>
		<td class="num">${cop(t.sum_purchases)}</td>
		<td class="num">${cop(t.final_business_cash)}</td>
		<td class="num">${cop(t.sum_pct_amount)}</td>
		<td>-${cop(t.sum_pct_expense)}</td>
		<td class="num">${cop(t.final_pct_balance)}</td>
		<td class="no-print"></td>
	</tr>`;
	tbody.innerHTML = html;
}

// Navegación rápida tipo Excel con Enter dentro del formulario del Cuaderno Contable
(function initLedgerEnterFlow() {
	const order = ['lg-f-base', 'lg-f-cash', 'lg-f-bold', 'lg-f-nequi', 'lg-f-purchases', 'lg-f-purnote', 'lg-f-exp', 'lg-f-exp-concept'];
	order.forEach((id, idx) => {
		const el = document.getElementById(id);
		if (!el) return;
		el.addEventListener('keydown', e => {
			if (e.key === 'Enter') {
				e.preventDefault();
				if (idx < order.length - 1) {
					const next = document.getElementById(order[idx + 1]);
					if (next) { next.focus(); if (next.select) next.select(); }
				} else {
					saveLedgerDay();
				}
			}
		});
	});
})();

