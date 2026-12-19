// Max Ahorro Mayorista — ERP Modules JS (Compras/Costos/CxP, Clientes/Cartera, Conteo/Kardex, Cajeros/Backups)
const API_ERP = 'api_erp.php';

let purCart = [];
let purSearchList = [];
let supCache = [];
let purHistoryCache = [];
let custCache = [];
let cxcCache = [];
let countCart = [];

async function erpGet(params) {
	const qs = new URLSearchParams({ ...params, token: TOKEN }).toString();
	const r = await fetch(API_ERP + '?' + qs);
	return r.json();
}

async function erpPost(params) {
	const body = new URLSearchParams({ ...params, token: TOKEN });
	const r = await fetch(API_ERP, { method: 'POST', body });
	return r.json();
}

/* ==================== ETIQUETAS Y KARDEX DESDE PRODUCTOS ==================== */
function openLabelsForCurrentFilter() {
	const gid = document.getElementById('prod-group-filter').value || 0;
	if (parseInt(gid, 10) > 0) {
		window.open('labels_print.php?group_id=' + gid + '&limit=60', '_blank');
	} else if (prodCache && prodCache.length) {
		const ids = prodCache.slice(0, 36).map(p => p.id).join(',');
		window.open('labels_print.php?ids=' + ids, '_blank');
	} else {
		showToast('Filtra un grupo o busca productos para imprimir sus habladores.', 'err');
	}
}

function openProductLabel(prodId) {
	window.open('labels_print.php?ids=' + prodId, '_blank');
}

function openKardexFromProduct(prodId) {
	switchTab('tab-inventory');
	loadKardex(prodId, '');
}

/* ==================== TAB: COMPRAS, COSTOS, PROVEEDORES Y CxP ==================== */
async function loadPurchasesTab() {
	await Promise.all([loadSuppliersList(), loadPurchasesList()]);
}

async function loadSuppliersList() {
	const q = (document.getElementById('sup-q') ? document.getElementById('sup-q').value.trim() : '');
	const res = await erpGet({ action: 'suppliers_list', q });
	if (!res.ok) return;
	supCache = res.items || [];

	const sel = document.getElementById('pur-supplier');
	if (sel) {
		const prev = sel.value;
		sel.innerHTML = '<option value="0">— Seleccionar proveedor —</option>' +
			supCache.map(s => `<option value="${s.id}">${esc(s.name)}${s.nit ? ' (' + esc(s.nit) + ')' : ''}</option>`).join('');
		if (prev) sel.value = prev;
	}

	const tb = document.getElementById('sup-tbody');
	if (tb) {
		tb.innerHTML = supCache.length ? supCache.map((s, idx) => `
			<tr>
				<td><b>${esc(s.name)}</b></td>
				<td>${esc(s.nit || '—')}</td>
				<td>${esc(s.phone || '—')}</td>
				<td class="num" style="font-weight:800;color:${s.debt > 0 ? '#dc2626' : '#15803d'};">${cop(s.debt)}</td>
				<td><button class="btn btn-light btn-sm" onclick="openSupplierModal(${idx})">✏️ Editar</button></td>
			</tr>
		`).join('') : '<tr><td colspan="5" style="text-align:center;color:#64748b;">Sin proveedores.</td></tr>';
	}
}

function openSupplierModal(idx) {
	const s = (idx !== null && idx !== undefined && supCache[idx]) ? supCache[idx] : null;
	document.getElementById('supm-id').value = s ? s.id : 0;
	document.getElementById('supm-title').textContent = s ? '✏️ Editar Proveedor' : '➕ Nuevo Proveedor';
	document.getElementById('supm-name').value = s ? s.name : '';
	document.getElementById('supm-nit').value = s ? s.nit : '';
	document.getElementById('supm-phone').value = s ? s.phone : '';
	document.getElementById('supm-email').value = s ? s.email : '';
	document.getElementById('supm-address').value = s ? s.address : '';
	document.getElementById('sup-modal').classList.add('open');
	setTimeout(() => document.getElementById('supm-name').focus(), 50);
}

async function saveSupplier() {
	const res = await erpPost({
		action: 'save_supplier',
		id: document.getElementById('supm-id').value,
		name: document.getElementById('supm-name').value.trim(),
		nit: document.getElementById('supm-nit').value.trim(),
		phone: document.getElementById('supm-phone').value.trim(),
		email: document.getElementById('supm-email').value.trim(),
		address: document.getElementById('supm-address').value.trim(),
	});
	if (!res.ok) { showToast(res.error || 'Error guardando proveedor', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	closeModals();
	await loadSuppliersList();
	await loadMeta();
}

async function searchPurchaseProduct(autoPickExact) {
	const q = document.getElementById('pur-prod-q').value.trim();
	const box = document.getElementById('pur-prod-results');
	if (!q) { box.innerHTML = ''; return; }
	const res = await apiGet({ action: 'search_products', q, page: 1 });
	if (!res.ok) return;
	purSearchList = (res.items || []).slice(0, 10);
	if (autoPickExact && purSearchList.length > 0) {
		const exact = purSearchList.find(x => x.barcode === q || x.ref === q) || purSearchList[0];
		addProductToPurchase(exact);
		document.getElementById('pur-prod-q').value = '';
		box.innerHTML = '';
		return;
	}
	box.innerHTML = purSearchList.map((p, i) => `
		<div style="padding:7px 10px;border-bottom:1px solid #e2e8f0;cursor:pointer;display:flex;justify-content:space-between;background:#fff;" onclick="pickPurSearch(${i})">
			<span><b>[${esc(p.ref)}]</b> ${esc(p.label)} <small style="color:#64748b;">(${esc(p.barcode)})</small></span>
			<span>Costo: <b>${cop(p.cost_ttc)}</b> · Detal: ${cop(p.detal_ttc)}</span>
		</div>
	`).join('');
}

function pickPurSearch(i) {
	if (!purSearchList[i]) return;
	addProductToPurchase(purSearchList[i]);
	document.getElementById('pur-prod-q').value = '';
	document.getElementById('pur-prod-results').innerHTML = '';
	document.getElementById('pur-prod-q').focus();
}

function addProductToPurchase(p) {
	const ex = purCart.find(x => x.id === p.id);
	if (ex) {
		ex.qty = Math.round((ex.qty + 1) * 1000) / 1000;
	} else {
		purCart.push({
			id: p.id,
			ref: p.ref,
			label: p.label,
			iva: p.iva,
			qty: 1,
			old_cost_ttc: p.cost_ttc,
			cost_ttc: p.cost_ttc,
			detal_ttc: p.detal_ttc,
			mayor_ttc: p.mayorista_ttc,
			update_prices: false,
		});
	}
	renderPurchaseCart();
}

function updatePurLine(idx, field, val) {
	const ln = purCart[idx];
	if (!ln) return;
	if (field === 'update_prices') {
		ln.update_prices = !!val;
	} else {
		ln[field] = parseFloat(val) || 0;
		if (field === 'detal_ttc' || field === 'mayor_ttc') {
			ln.update_prices = true;
		}
	}
	renderPurchaseCart();
}

function removePurLine(idx) {
	purCart.splice(idx, 1);
	renderPurchaseCart();
}

function applyPurLineDefaultMargins(idx) {
	const ln = purCart[idx];
	if (!ln || !ln.cost_ttc || ln.cost_ttc <= 0) return;
	// Estándar del negocio: 20% Detal (÷0,80) y 15% Mayorista (÷0,85) redondeado a $ 50
	ln.detal_ttc = Math.max(50, Math.round((ln.cost_ttc / 0.80) / 50) * 50);
	ln.mayor_ttc = Math.max(50, Math.round((ln.cost_ttc / 0.85) / 50) * 50);
	ln.update_prices = true;
	renderPurchaseCart();
}

function renderPurchaseCart() {
	const tb = document.getElementById('pur-cart-tbody');
	let total = 0;
	if (!purCart.length) {
		tb.innerHTML = '<tr><td colspan="9" style="text-align:center;color:#64748b;padding:18px;">Escanea o busca productos arriba para ingresar una compra y actualizar costos/stock.</td></tr>';
		document.getElementById('pur-total-display').textContent = '$ 0';
		return;
	}
	tb.innerHTML = purCart.map((ln, idx) => {
		const sub = Math.round(ln.qty * ln.cost_ttc);
		total += sub;
		const costDiff = ln.cost_ttc - ln.old_cost_ttc;
		const diffBadge = Math.abs(costDiff) >= 1
			? `<div style="font-size:11px;font-weight:700;color:${costDiff > 0 ? '#dc2626' : '#15803d'};">${costDiff > 0 ? '▲' : '▼'} ${cop(costDiff)}</div>`
			: '';
		const fmtPurMargin = (sale, cost) => {
			if (!cost || cost <= 0 || !sale || sale <= 0) return '<div style="font-size:11px;color:#71717a;">—</div>';
			const pct = ((sale - cost) / sale) * 100;
			const fac = (cost / sale).toFixed(2).replace('.', ',');
			const clr = pct < -0.05 ? '#b91c1c' : (pct < 14.95 ? '#b45309' : (pct >= 20 ? '#15803d' : '#111111'));
			return `<div style="font-size:11px;font-weight:700;color:${clr};">${pct < -0.05 ? 'PÉRDIDA ' : ''}${pct.toFixed(1)}% (÷${fac})</div>`;
		};
		return `
			<tr>
				<td><b>${esc(ln.ref)}</b></td>
				<td>${esc(ln.label)} <small style="color:#64748b;">(IVA ${ln.iva}%)</small></td>
				<td><input type="number" step="0.001" min="0.001" value="${ln.qty}" style="width:76px;" onchange="updatePurLine(${idx},'qty',this.value)"></td>
				<td class="num" style="color:#64748b;">${cop(ln.old_cost_ttc)}</td>
				<td>
					<input type="number" step="1" min="0" value="${ln.cost_ttc}" style="width:98px;font-weight:700;" onchange="updatePurLine(${idx},'cost_ttc',this.value)">
					${diffBadge}
				</td>
				<td>
					<input type="number" step="1" min="0" value="${ln.detal_ttc}" style="width:94px;" onchange="updatePurLine(${idx},'detal_ttc',this.value)">
					${fmtPurMargin(ln.detal_ttc, ln.cost_ttc)}
				</td>
				<td>
					<input type="number" step="1" min="0" value="${ln.mayor_ttc}" style="width:94px;" onchange="updatePurLine(${idx},'mayor_ttc',this.value)">
					${fmtPurMargin(ln.mayor_ttc, ln.cost_ttc)}
				</td>
				<td class="num"><b>${cop(sub)}</b></td>
				<td>
					<label style="font-size:11px;display:block;white-space:nowrap;"><input type="checkbox" ${ln.update_prices ? 'checked' : ''} onchange="updatePurLine(${idx},'update_prices',this.checked)"> Act. precios</label>
					<div style="display:flex;gap:4px;margin-top:3px;">
						<button type="button" class="btn btn-light btn-sm" onclick="applyPurLineDefaultMargins(${idx})" title="Recalcular a 20% Detal (÷0,80) y 15% Mayorista (÷0,85)">20/15%</button>
						<button type="button" class="btn btn-red btn-sm" onclick="removePurLine(${idx})">✕</button>
					</div>
				</td>
			</tr>
		`;
	}).join('');
	document.getElementById('pur-total-display').textContent = cop(total);
}

function togglePurCreditFields() {
	const mode = document.getElementById('pur-pay-mode').value;
	document.getElementById('pur-credit-wrap').style.display = (mode === 'CREDITO') ? 'grid' : 'none';
}

async function submitPurchase() {
	if (!purCart.length) { showToast('Agrega al menos un producto a la compra.', 'err'); return; }
	const res = await erpPost({
		action: 'save_purchase',
		supplier_id: document.getElementById('pur-supplier').value,
		supplier_invoice: document.getElementById('pur-sup-inv').value.trim(),
		date_purchase: document.getElementById('pur-date').value,
		date_due: document.getElementById('pur-due').value,
		pay_mode: document.getElementById('pur-pay-mode').value,
		paid_amount: document.getElementById('pur-initial-paid').value || 0,
		notes: document.getElementById('pur-notes').value.trim(),
		lines_json: JSON.stringify(purCart),
	});
	if (!res.ok) { showToast(res.error || 'Error guardando compra', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	purCart = [];
	document.getElementById('pur-sup-inv').value = '';
	document.getElementById('pur-notes').value = '';
	document.getElementById('pur-initial-paid').value = '0';
	renderPurchaseCart();
	loadPurchasesTab();
	loadProducts(prodPage);
}

async function loadPurchasesList() {
	const status = document.getElementById('pur-filter-status') ? document.getElementById('pur-filter-status').value : '';
	const res = await erpGet({ action: 'list_purchases', status });
	if (!res.ok) return;
	purHistoryCache = res.items || [];
	document.getElementById('cxp-total-debt').textContent = cop(res.total_debt);
	const tb = document.getElementById('pur-history-tbody');
	tb.innerHTML = purHistoryCache.length ? purHistoryCache.map((p, idx) => `
		<tr>
			<td><b>${esc(p.ref)}</b>${p.supplier_invoice ? `<div style="font-size:11px;color:#64748b;">Fact: ${esc(p.supplier_invoice)}</div>` : ''}</td>
			<td>${esc(p.date_purchase)}</td>
			<td>${esc(p.supplier_name)}</td>
			<td><span class="badge badge-gray">${esc(p.pay_mode)}</span></td>
			<td class="num"><b>${cop(p.total_ttc)}</b></td>
			<td class="num">${cop(p.paid_amount)}</td>
			<td class="num" style="font-weight:800;color:${p.balance > 0 ? '#dc2626' : '#15803d'};">${cop(p.balance)}</td>
			<td>${p.status === 'PAGADA' ? '<span class="badge badge-green">Pagada</span>' : '<span class="badge badge-red">Pendiente CxP</span>'}</td>
			<td>${p.balance > 0 ? `<button class="btn btn-green btn-sm" onclick="paySupplierPrompt(${idx})">💵 Abonar</button>` : '—'}</td>
		</tr>
	`).join('') : '<tr><td colspan="9" style="text-align:center;color:#64748b;padding:18px;">Aún no hay compras registradas.</td></tr>';
}

async function paySupplierPrompt(idx) {
	const p = purHistoryCache[idx];
	if (!p) return;
	const purId = p.id, maxBal = p.balance, supName = p.supplier_name;
	const raw = prompt(`Registrar abono a ${supName}\nSaldo pendiente: ${cop(maxBal)}\n\nIngresa el valor a abonar en COP:`, String(Math.round(maxBal)));
	if (raw === null) return;
	const amt = parseFloat(raw.replace(/\./g, '').replace(',', '.'));
	if (isNaN(amt) || amt <= 0) { showToast('Monto inválido.', 'err'); return; }
	const fromCash = confirm('¿Este pago sale del EFECTIVO DE CAJA de hoy?\n\nAceptar = Sí, descontar de la caja de hoy\nCancelar = No, pago desde Banco / Transferencia');
	const res = await erpPost({
		action: 'pay_supplier_debt',
		purchase_id: purId,
		amount: amt,
		pay_mode: fromCash ? 'CAJA' : 'BANCO',
		date_pay: document.getElementById('closure-date').value,
	});
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	loadPurchasesTab();
}

/* ==================== TAB: CLIENTES Y CARTERA (FIADO) ==================== */
async function loadCustomersAndReceivables() {
	await Promise.all([loadCustomersList(), loadReceivablesList()]);
}

async function loadCustomersList() {
	const q = document.getElementById('cust-q') ? document.getElementById('cust-q').value.trim() : '';
	const res = await erpGet({ action: 'customers_list', q });
	if (!res.ok) return;
	custCache = res.items || [];
	const tb = document.getElementById('cust-tbody');
	tb.innerHTML = custCache.length ? custCache.map((c, idx) => `
		<tr>
			<td><b>${esc(c.name)}</b></td>
			<td>${esc(c.nit || '—')}</td>
			<td>${esc(c.phone || '—')}</td>
			<td>${c.price_level === 2 ? '<span class="badge badge-green">Mayorista (N2)</span>' : '<span class="badge badge-blue">Detal (N1)</span>'}</td>
			<td class="num">${cop(c.credit_limit)}</td>
			<td class="num" style="font-weight:800;color:${c.debt > 0 ? '#dc2626' : '#15803d'};">${cop(c.debt)}</td>
			<td><button class="btn btn-light btn-sm" onclick="openCustomerModal(${idx})">✏️ Editar</button></td>
		</tr>
	`).join('') : '<tr><td colspan="7" style="text-align:center;color:#64748b;">Sin clientes.</td></tr>';
}

function openCustomerModal(idx) {
	const c = (idx !== null && idx !== undefined && custCache[idx]) ? custCache[idx] : null;
	document.getElementById('custm-id').value = c ? c.id : 0;
	document.getElementById('custm-title').textContent = c ? '✏️ Editar Cliente' : '➕ Nuevo Cliente';
	document.getElementById('custm-name').value = c ? c.name : '';
	document.getElementById('custm-nit').value = c ? c.nit : '';
	document.getElementById('custm-phone').value = c ? c.phone : '';
	document.getElementById('custm-address').value = c ? c.address : '';
	document.getElementById('custm-level').value = c ? String(c.price_level) : '1';
	document.getElementById('custm-limit').value = c ? c.credit_limit : '0';
	document.getElementById('cust-modal').classList.add('open');
	setTimeout(() => document.getElementById('custm-name').focus(), 50);
}

async function saveCustomer() {
	const res = await erpPost({
		action: 'save_customer',
		id: document.getElementById('custm-id').value,
		name: document.getElementById('custm-name').value.trim(),
		nit: document.getElementById('custm-nit').value.trim(),
		phone: document.getElementById('custm-phone').value.trim(),
		address: document.getElementById('custm-address').value.trim(),
		price_level: document.getElementById('custm-level').value,
		credit_limit: document.getElementById('custm-limit').value || 0,
	});
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	closeModals();
	loadCustomersAndReceivables();
}

let cxcSelectedIds = new Set();

async function loadReceivablesList() {
	const res = await erpGet({ action: 'receivables_list' });
	if (!res.ok) return;
	cxcCache = res.items || [];
	cxcSelectedIds = new Set();
	document.getElementById('cxc-total-owed').textContent = cop(res.total_owed);

	// Poblar filtro por cliente con cantidad de facturas pendientes
	const custSel = document.getElementById('cxc-cust-filter');
	if (custSel) {
		const prevVal = custSel.value || '0';
		const counts = {};
		cxcCache.forEach(r => {
			if (!counts[r.customer_id]) counts[r.customer_id] = { id: r.customer_id, name: r.customer_name, n: 0, bal: 0 };
			counts[r.customer_id].n++;
			counts[r.customer_id].bal += r.balance;
		});
		const list = Object.values(counts).sort((a, b) => b.n - a.n || a.name.localeCompare(b.name));
		custSel.innerHTML = '<option value="0">Todos los clientes (' + cxcCache.length + ')</option>' +
			list.map(c => `<option value="${c.id}">${esc(c.name)} (${c.n} fact. · ${cop(c.bal)})</option>`).join('');
		if ([...custSel.options].some(o => o.value === prevVal)) custSel.value = prevVal;
	}
	renderReceivablesTable();
}

function renderReceivablesTable() {
	const custId = parseInt(document.getElementById('cxc-cust-filter')?.value || '0', 10) || 0;
	const rows = custId > 0 ? cxcCache.filter(r => r.customer_id === custId) : cxcCache;
	const tb = document.getElementById('cxc-tbody');
	const selAll = document.getElementById('cxc-select-all');
	if (selAll) selAll.checked = false;

	tb.innerHTML = rows.length ? rows.map(r => {
		const origIdx = cxcCache.indexOf(r);
		const checked = cxcSelectedIds.has(r.id) ? 'checked' : '';
		return `
		<tr>
			<td style="text-align:center;">
				<input type="checkbox" class="cxc-row-chk" value="${r.id}" ${checked} onchange="toggleCxcSelect(${r.id}, this.checked)" title="Seleccionar para unir facturas del mismo cliente">
			</td>
			<td><b>${esc(r.ref)}</b></td>
			<td>${esc(r.date)} <span class="badge ${r.days_old > 15 ? 'badge-red' : 'badge-amber'}">${r.days_old} d</span></td>
			<td><b>${esc(r.customer_name)}</b>${r.phone ? `<div style="font-size:11px;color:#64748b;">Tel: ${esc(r.phone)}</div>` : ''}</td>
			<td class="num">${cop(r.total_ttc)}</td>
			<td class="num">${cop(r.paid)}</td>
			<td class="num" style="font-weight:800;color:#dc2626;">${cop(r.balance)}</td>
			<td style="white-space:nowrap;">
				<button type="button" class="btn btn-primary btn-sm" onclick="collectReceivablePrompt(${origIdx})">Abono / Pagar</button>
				<button type="button" class="btn btn-light btn-sm" onclick="openEditInvoiceModal(${r.id})" title="Editar productos, cantidades o precios de esta factura">Editar</button>
				<button type="button" class="btn btn-light btn-sm" onclick="printInvoiceDirectPos(${r.id}, '${esc(r.ref)}')" title="Imprimir directo en POS-80C">POS-80C</button>
				<a class="btn btn-light btn-sm" href="${DOL_ROOT}/takepos/receipt.php?facid=${r.id}&forcenoautoopen=1" target="_blank">Tirilla</a>
				<a class="btn btn-light btn-sm" href="invoice_print.php?facid=${r.id}" target="_blank">Carta</a>
			</td>
		</tr>`;
	}).join('') : '<tr><td colspan="8" style="text-align:center;color:#15803d;padding:20px;font-weight:700;">No hay cartera pendiente por cobrar (todas las facturas están pagadas).</td></tr>';

	updateCxcMergeBar();
}

function toggleCxcSelect(id, isChecked) {
	if (isChecked) cxcSelectedIds.add(id);
	else cxcSelectedIds.delete(id);
	updateCxcMergeBar();
}

function toggleCxcSelectAll(checked) {
	const custId = parseInt(document.getElementById('cxc-cust-filter')?.value || '0', 10) || 0;
	const rows = custId > 0 ? cxcCache.filter(r => r.customer_id === custId) : cxcCache;
	if (!checked) {
		rows.forEach(r => cxcSelectedIds.delete(r.id));
	} else {
		// Si hay filtro de cliente, marca todas las de ese cliente; si no, marca las del primer cliente con >=2 facturas o las visibles del primer cliente
		let targetCid = custId;
		if (!targetCid && rows.length) targetCid = rows[0].customer_id;
		cxcSelectedIds.clear();
		rows.filter(r => r.customer_id === targetCid).forEach(r => cxcSelectedIds.add(r.id));
	}
	renderReceivablesTable();
}

function updateCxcMergeBar() {
	const bar = document.getElementById('cxc-merge-bar');
	const info = document.getElementById('cxc-merge-info');
	const btn = document.getElementById('cxc-merge-btn');
	if (!bar || !info || !btn) return;
	const picked = cxcCache.filter(r => cxcSelectedIds.has(r.id));
	if (!picked.length) {
		bar.style.display = 'none';
		return;
	}
	const custIds = new Set(picked.map(r => r.customer_id));
	const sumTot = picked.reduce((a, r) => a + r.total_ttc, 0);
	const sumBal = picked.reduce((a, r) => a + r.balance, 0);
	bar.style.display = 'flex';
	if (custIds.size > 1) {
		info.innerHTML = `<span style="color:#b91c1c;font-weight:800;">Seleccionaste facturas de ${custIds.size} clientes distintos.</span> Elige solo facturas del mismo cliente para unirlas.`;
		btn.disabled = true;
	} else if (picked.length < 2) {
		info.innerHTML = `<b>1 factura seleccionada</b> (${esc(picked[0].customer_name)} · Saldo ${cop(sumBal)}). Marca al menos <b>2 facturas</b> del mismo cliente para unirlas en una sola.`;
		btn.disabled = true;
	} else {
		info.innerHTML = `<b>${picked.length} facturas de ${esc(picked[0].customer_name)}</b> listas para unir en 1 sola · Total: <b>${cop(sumTot)}</b> · Saldo pendiente: <b>${cop(sumBal)}</b>`;
		btn.disabled = false;
	}
}

async function mergeSelectedCreditInvoices() {
	const picked = cxcCache.filter(r => cxcSelectedIds.has(r.id));
	if (picked.length < 2) { showToast('Selecciona al menos 2 facturas del mismo cliente.', 'err'); return; }
	const custIds = new Set(picked.map(r => r.customer_id));
	if (custIds.size > 1) { showToast('Solo puedes unir facturas del mismo cliente.', 'err'); return; }

	const refs = picked.map(r => r.ref).join(', ');
	const sumTot = picked.reduce((a, r) => a + r.total_ttc, 0);
	const groupSame = document.getElementById('cxc-merge-group')?.checked ? 1 : 0;

	if (!confirm(`¿Unir estas ${picked.length} facturas a crédito de ${picked[0].customer_name} en UNA SOLA FACTURA?\n\nFacturas: ${refs}\nTotal unificado: ${cop(sumTot)}\n\n• Se creará 1 sola factura a crédito con todos los productos.\n• Las ${picked.length} originales se borrarán (el inventario NO se descuenta dos veces).\n• Luego podrás imprimirla en POS-80C / Carta o cobrarla.`)) {
		return;
	}

	const btn = document.getElementById('cxc-merge-btn');
	btn.disabled = true;
	btn.textContent = 'Uniendo...';
	try {
		const res = await erpPost({
			action: 'merge_credit_invoices',
			ids: picked.map(r => r.id).join(','),
			group_same: groupSame,
		});
		if (!res || !res.ok) {
			showToast((res && res.error) || 'No se pudieron unir las facturas.', 'err');
			return;
		}
		showToast(res.message, 'ok');
		const banner = document.getElementById('cxc-merged-result');
		if (banner) {
			banner.style.display = 'flex';
			banner.innerHTML = `
				<div><b>Factura única creada: ${esc(res.ref)}</b> (${esc(res.customer_name)} · Total ${cop(res.total_ttc)} · Saldo ${cop(res.balance)})</div>
				<div style="display:flex;gap:6px;flex-wrap:wrap;">
					<button type="button" class="btn btn-primary btn-sm" onclick="printInvoiceDirectPos(${res.id}, '${esc(res.ref)}')">Imprimir POS-80C</button>
					<a class="btn btn-light btn-sm" href="${DOL_ROOT}/takepos/receipt.php?facid=${res.id}&forcenoautoopen=1" target="_blank">Ver Tirilla</a>
					<a class="btn btn-light btn-sm" href="invoice_print.php?facid=${res.id}" target="_blank">Ver Carta</a>
				</div>`;
		}
		await loadCustomersAndReceivables();
	} finally {
		btn.disabled = false;
		btn.textContent = 'Unir en 1 sola factura';
	}
}

async function collectReceivablePrompt(idx) {
	const r = cxcCache[idx];
	if (!r) return;
	const facid = r.id, maxBal = r.balance, ref = r.ref, custName = r.customer_name;
	const raw = prompt(`Cobrar abono de ${custName} (${ref})\nSaldo pendiente: ${cop(maxBal)}\n\nMonto recibido (COP):`, String(Math.round(maxBal)));
	if (raw === null) return;
	const amt = parseFloat(raw.replace(/\./g, '').replace(',', '.'));
	if (isNaN(amt) || amt <= 0) { showToast('Monto inválido.', 'err'); return; }
	const isCash = confirm('¿El cliente pagó en EFECTIVO (Caja)?\n\nAceptar = Efectivo en Caja\nCancelar = Transferencia / Nequi / Banco');
	const res = await erpPost({
		action: 'collect_receivable',
		facid,
		amount: amt,
		pay_code: isCash ? 'LIQ' : 'VIR',
		date_pay: document.getElementById('closure-date').value,
		note: 'Abono cartera Panel Admin',
	});
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	loadCustomersAndReceivables();
}

/* ==================== TAB: CONTEO FÍSICO, MERMAS Y KARDEX ==================== */
async function loadInventoryTab() {
	const res = await erpGet({ action: 'list_stock_counts' });
	if (!res.ok) return;
	const tb = document.getElementById('cnt-history-tbody');
	tb.innerHTML = res.items.length ? res.items.map(c => `
		<tr>
			<td>${esc(c.date)}</td>
			<td>${c.type === 'MERMA' ? '<span class="badge badge-red">Merma</span>' : '<span class="badge badge-blue">Conteo</span>'}</td>
			<td><b>${esc(c.ref)}</b> — ${esc(c.label)}</td>
			<td class="num">${c.system_qty}</td>
			<td class="num">${c.counted_qty}</td>
			<td class="num" style="font-weight:800;color:${c.diff_qty < 0 ? '#dc2626' : '#15803d'};">${c.diff_qty > 0 ? '+' : ''}${c.diff_qty}</td>
			<td class="num" style="color:${c.diff_value < 0 ? '#dc2626' : '#15803d'};">${cop(c.diff_value)}</td>
			<td>${esc(c.reason || '—')}</td>
		</tr>
	`).join('') : '<tr><td colspan="8" style="text-align:center;color:#64748b;padding:18px;">Sin conteos o mermas registrados aún.</td></tr>';
}

async function scanForStockCount() {
	const inp = document.getElementById('cnt-scan-q');
	const q = inp.value.trim();
	if (!q) return;
	const res = await apiGet({ action: 'search_products', q, page: 1 });
	if (!res.ok || !res.items.length) { showToast('Producto no encontrado: ' + q, 'err'); inp.select(); return; }
	const p = res.items.find(x => x.barcode === q || x.ref === q) || res.items[0];
	const ex = countCart.find(x => x.id === p.id);
	if (ex) {
		ex.qty = Math.round((ex.qty + 1) * 1000) / 1000;
	} else {
		countCart.push({ id: p.id, ref: p.ref, label: p.label, system_qty: p.stock, qty: 1, cost_ttc: p.cost_ttc });
	}
	inp.value = '';
	inp.focus();
	renderCountCart();
}

function updateCountLine(idx, val) {
	if (!countCart[idx]) return;
	countCart[idx].qty = parseFloat(val) || 0;
	renderCountCart();
}

function removeCountLine(idx) {
	countCart.splice(idx, 1);
	renderCountCart();
}

function renderCountCart() {
	const mode = document.getElementById('cnt-type').value;
	const tb = document.getElementById('cnt-cart-tbody');
	if (!countCart.length) {
		tb.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#64748b;padding:16px;">Escanea productos con la pistola o escribe el código arriba para iniciar conteo o merma.</td></tr>';
		return;
	}
	tb.innerHTML = countCart.map((c, i) => {
		const diff = (mode === 'MERMA') ? -Math.abs(c.qty) : Math.round((c.qty - c.system_qty) * 1000) / 1000;
		const val = Math.round(diff * c.cost_ttc);
		return `
			<tr>
				<td><b>${esc(c.ref)}</b></td>
				<td>${esc(c.label)}</td>
				<td class="num">${c.system_qty}</td>
				<td><input type="number" step="0.001" min="0" value="${c.qty}" style="width:90px;font-weight:700;" onchange="updateCountLine(${i}, this.value)"></td>
				<td class="num" style="font-weight:800;color:${diff < 0 ? '#dc2626' : '#15803d'};">${diff > 0 ? '+' : ''}${diff}</td>
				<td class="num" style="color:${val < 0 ? '#dc2626' : '#15803d'};">${cop(val)}</td>
				<td><button class="btn btn-red btn-sm" onclick="removeCountLine(${i})">✕</button></td>
			</tr>
		`;
	}).join('');
}

async function submitStockCount() {
	if (!countCart.length) { showToast('Escanea al menos un producto.', 'err'); return; }
	const count_type = document.getElementById('cnt-type').value;
	const reason = document.getElementById('cnt-reason').value.trim();
	const res = await erpPost({ action: 'apply_stock_count', count_type, reason, lines_json: JSON.stringify(countCart) });
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	countCart = [];
	document.getElementById('cnt-reason').value = '';
	renderCountCart();
	loadInventoryTab();
	loadProducts(prodPage);
}

async function loadKardex(prodId, query) {
	const q = query !== undefined ? query : (document.getElementById('kdx-q').value.trim());
	const res = await erpGet({ action: 'product_kardex', product_id: prodId || 0, q });
	if (!res.ok) { showToast(res.error || 'Producto no encontrado', 'err'); return; }
	const p = res.product;
	document.getElementById('kdx-header').innerHTML =
		`<b>[${esc(p.ref)}] ${esc(p.label)}</b> · Barras: <code>${esc(p.barcode)}</code> · Stock actual: <b>${p.stock} ${p.is_kg ? 'kg' : 'und'}</b> · Costo: ${cop(p.cost_ttc)} · Detal: ${cop(p.detal_ttc)}`;
	const tb = document.getElementById('kdx-tbody');
	tb.innerHTML = res.movements.length ? res.movements.map(m => `
		<tr>
			<td>${esc(m.date)}</td>
			<td>${m.type === 'ENTRADA' ? '<span class="badge badge-green">ENTRADA</span>' : '<span class="badge badge-red">SALIDA</span>'}</td>
			<td class="num" style="font-weight:800;color:${m.qty >= 0 ? '#15803d' : '#dc2626'};">${m.qty > 0 ? '+' : ''}${m.qty}</td>
			<td class="num">${cop(m.cost_ht)}</td>
			<td>${esc(m.label)}</td>
			<td>${esc(m.user)}</td>
		</tr>
	`).join('') : '<tr><td colspan="6" style="text-align:center;color:#64748b;padding:16px;">Este producto aún no tiene movimientos de Kardex registrados.</td></tr>';
}

/* ==================== TAB: NEGOCIO, USUARIOS / CAJEROS Y BACKUPS ==================== */
async function loadSecurityTab() {
	await Promise.all([loadStoreInfo(), loadThermalPrinterConfig(), loadUsersList(), loadBackupsList()]);
}

async function loadThermalPrinterConfig() {
	const sel = document.getElementById('pr-name');
	const st = document.getElementById('pr-status');
	if (!sel) return;
	if (st) st.textContent = 'Buscando impresoras en Windows...';
	try {
		const url = 'api_print.php?action=list_printers&token=' + encodeURIComponent(TOKEN);
		const r = await fetch(url, { credentials: 'same-origin' });
		const res = await r.json();
		if (!res || !res.ok || !res.config) {
			if (st) st.textContent = 'No se pudieron listar impresoras.';
			return;
		}
		const cfg = res.config;
		const printers = Array.isArray(cfg.printers) ? cfg.printers : [];
		let opts = '<option value="">— Ninguna (usar navegador) —</option>';
		let foundSelected = false;
		printers.forEach(p => {
			const nm = p.name || '';
			if (!nm) return;
			const isSel = (nm === cfg.printer);
			if (isSel) foundSelected = true;
			const tag = p.is_thermal ? ' [TÉRMICA]' : '';
			opts += `<option value="${esc(nm)}" ${isSel ? 'selected' : ''}>${esc(nm)}${tag} (${esc(p.port || '')})</option>`;
		});
		if (cfg.printer && !foundSelected) {
			opts += `<option value="${esc(cfg.printer)}" selected>${esc(cfg.printer)} (guardada)</option>`;
		}
		sel.innerHTML = opts;
		const cEl = document.getElementById('pr-cols');
		if (cEl) cEl.value = String(cfg.cols || 48);
		const eEl = document.getElementById('pr-enabled');
		if (eEl) eEl.value = cfg.enabled ? '1' : '0';
		const cutEl = document.getElementById('pr-cut');
		if (cutEl) cutEl.checked = !!cfg.cut;
		const drEl = document.getElementById('pr-drawer');
		if (drEl) drEl.checked = !!cfg.drawer;
		if (st) st.textContent = cfg.printer ? (`✅ Activa: ${cfg.printer}`) : 'Selecciona tu impresora térmica (ej: POS-80C).';
	} catch (e) {
		if (st) st.textContent = 'Error consultando impresoras.';
	}
}

async function saveThermalPrinterConfig() {
	const fd = new URLSearchParams();
	fd.append('action', 'save_printer_config');
	fd.append('token', TOKEN);
	fd.append('printer', (document.getElementById('pr-name')?.value || '').trim());
	fd.append('cols', document.getElementById('pr-cols')?.value || '48');
	fd.append('enabled', document.getElementById('pr-enabled')?.value || '1');
	fd.append('cut', document.getElementById('pr-cut')?.checked ? '1' : '0');
	fd.append('drawer', document.getElementById('pr-drawer')?.checked ? '1' : '0');
	const r = await fetch('api_print.php', { method: 'POST', credentials: 'same-origin', body: fd });
	const res = await r.json();
	if (!res || !res.ok) { showToast((res && res.error) || 'Error guardando impresora', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	loadThermalPrinterConfig();
}

async function testThermalPrinter() {
	const pr = (document.getElementById('pr-name')?.value || '').trim();
	if (!pr) { showToast('Selecciona primero una impresora térmica.', 'err'); return; }
	const fd = new URLSearchParams();
	fd.append('action', 'print_test');
	fd.append('token', TOKEN);
	fd.append('printer', pr);
	const r = await fetch('api_print.php', { method: 'POST', credentials: 'same-origin', body: fd });
	const res = await r.json();
	if (!res || !res.ok) { showToast('❌ ' + ((res && res.error) || 'Error enviando prueba'), 'err'); return; }
	showToast('✅ Ticket de prueba enviado a ' + pr + ' (' + (res.bytes || 0) + ' bytes)', 'ok');
}

async function loadStoreInfo() {
	const res = await apiGet({ action: 'get_store_info' });
	if (!res || !res.ok || !res.store) return;
	const s = res.store;
	const setV = (id, v) => { const el = document.getElementById(id); if (el) el.value = v || ''; };
	setV('st-name', s.name);
	setV('st-nit', s.nit);
	setV('st-address', s.address);
	setV('st-town', s.town);
	setV('st-phone', s.phone);
	setV('st-email', s.email);
	setV('st-regime', s.regime);
	setV('st-footer', s.footer);
	setV('st-qrnote', s.qr_note);
}

async function saveStoreInfo() {
	const res = await apiPost({
		action: 'save_store_info',
		name: document.getElementById('st-name').value.trim(),
		nit: document.getElementById('st-nit').value.trim(),
		address: document.getElementById('st-address').value.trim(),
		town: document.getElementById('st-town').value.trim(),
		phone: document.getElementById('st-phone').value.trim(),
		email: document.getElementById('st-email').value.trim(),
		regime: document.getElementById('st-regime').value.trim(),
		footer: document.getElementById('st-footer').value.trim(),
		qr_note: document.getElementById('st-qrnote').value.trim(),
	});
	if (!res || !res.ok) { showToast((res && res.error) || 'Error guardando datos', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
}

async function annulInvoicePrompt(facid, ref) {
	const reason = prompt(`¿Anular / Devolver la factura ${ref}?\n\nEsto creará una Nota Crédito, reingresará los productos al inventario y ajustará la caja del día.\n\nEscribe el motivo de la devolución:`, 'Devolución de cliente / Error en caja');
	if (reason === null) return;
	const res = await erpPost({ action: 'annul_invoice', facid, reason: reason.trim() });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error anulando factura', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	if (typeof loadDailySummary === 'function') loadDailySummary();
	if (typeof loadMonthlyReport === 'function') loadMonthlyReport();
	if (typeof loadReceivablesList === 'function') loadReceivablesList();
}

/* ==================== HISTORIAL COMPLETO DE CIERRES DE CAJA (DÍA / MES / AÑO / HORA) ==================== */
let closuresHistoryCache = [];
let closuresPresetRange = null;

function setClosuresPreset(mode) {
	const today = document.getElementById('closure-date').value || new Date().toISOString().slice(0, 10);
	const y = parseInt(today.slice(0, 4), 10);
	const m = parseInt(today.slice(5, 7), 10);
	const ySel = document.getElementById('ch-year');
	const mSel = document.getElementById('ch-month');
	closuresPresetRange = null;

	if (mode === 'today') {
		closuresPresetRange = { from: today, to: today };
		if (ySel) ySel.value = String(y);
		if (mSel) mSel.value = String(m);
	} else if (mode === 'month') {
		if (ySel) ySel.value = String(y);
		if (mSel) mSel.value = String(m);
	} else if (mode === 'year') {
		if (ySel) ySel.value = String(y);
		if (mSel) mSel.value = '0';
	} else {
		if (ySel) ySel.value = '0';
		if (mSel) mSel.value = '0';
	}
	loadClosuresHistory(mode === 'today' ? 'range' : 'ym');
}

async function loadClosuresHistory(source) {
	if (source === 'ym') closuresPresetRange = null;
	const params = { action: 'closures_history' };
	if (closuresPresetRange) {
		params.from = closuresPresetRange.from;
		params.to = closuresPresetRange.to;
	} else {
		const ySel = document.getElementById('ch-year');
		const mSel = document.getElementById('ch-month');
		if (ySel && parseInt(ySel.value, 10) > 0) params.year = ySel.value;
		if (mSel && parseInt(mSel.value, 10) > 0) params.month = mSel.value;
	}
	const res = await apiGet(params);
	if (!res || !res.ok) return;

	// Populate years selector dynamically keeping current choice
	const ySel = document.getElementById('ch-year');
	if (ySel && Array.isArray(res.years)) {
		const prevY = ySel.value;
		ySel.innerHTML = '<option value="0">Todos los años</option>' +
			res.years.map(yr => `<option value="${yr}">${yr}</option>`).join('');
		ySel.value = prevY;
	}

	closuresHistoryCache = res.items || [];
	const t = res.totals || {};
	document.getElementById('ch-kpi-count').textContent = String(t.count || 0);
	document.getElementById('ch-kpi-invs').textContent = `${t.invoices || 0} facturas en cierres`;
	document.getElementById('ch-kpi-sales').textContent = cop(t.sales_total || 0);
	document.getElementById('ch-kpi-split').textContent = `Efectivo: ${cop(t.sales_cash || 0)} · Banco: ${cop(t.sales_bank || 0)}`;
	document.getElementById('ch-kpi-profit').textContent = cop(t.gross_profit || 0);
	document.getElementById('ch-kpi-withdraw').textContent = `Retiros %: ${cop(t.withdraw_amount || 0)} · Gastos: ${cop(t.expenses_total || 0)}`;
	const diffEl = document.getElementById('ch-kpi-diff');
	diffEl.textContent = cop(t.diff_cash || 0);
	diffEl.style.color = (t.diff_cash || 0) < 0 ? '#dc2626' : '#15803d';
	document.getElementById('ch-kpi-counted').textContent = `Total contado: ${cop(t.counted_cash || 0)}`;

	const tb = document.getElementById('ch-tbody');
	tb.innerHTML = closuresHistoryCache.length ? closuresHistoryCache.map(c => {
		const diffBadge = Math.abs(c.diff_cash) < 1
			? '<span class="badge badge-green">$ 0</span>'
			: (c.diff_cash > 0
				? `<span class="badge badge-blue">+${cop(c.diff_cash)}</span>`
				: `<span class="badge badge-red">${cop(c.diff_cash)}</span>`);
		return `
			<tr>
				<td><b>${esc(c.date_closure)}</b>${c.notes ? `<div style="font-size:11px;color:#64748b;">${esc(c.notes)}</div>` : ''}</td>
				<td style="font-family:monospace;"><b>${esc(c.time || '—')}</b></td>
				<td>${esc(c.user)}</td>
				<td class="num">${c.invoices_count}</td>
				<td class="num">${cop(c.sales_cash)}</td>
				<td class="num">${cop(c.sales_bank)}</td>
				<td class="num"><b>${cop(c.sales_total)}</b></td>
				<td class="num" style="color:#15803d;font-weight:700;">${cop(c.gross_profit)}</td>
				<td class="num">${cop(c.withdraw_amount)} <small style="color:#64748b;">(${c.withdraw_pct}%)</small></td>
				<td class="num">${cop(c.expected_cash)}</td>
				<td class="num"><b>${cop(c.counted_cash)}</b></td>
				<td class="num">${diffBadge}</td>
				<td style="white-space:nowrap;">
					<a class="btn btn-navy btn-sm" href="closure_print.php?id=${c.id}" target="_blank" title="Reimprimir Tirilla Z">🖨️ Tirilla Z</a>
					<button type="button" class="btn btn-light btn-sm" onclick="jumpToDayClosure('${esc(c.date_closure)}')" title="Ver detalle y facturas de ese día">📅 Ver Día</button>
				</td>
			</tr>
		`;
	}).join('') : '<tr><td colspan="13" style="text-align:center;color:#64748b;padding:18px;">No hay cierres de caja guardados para el filtro seleccionado. Pulsa "💾 Guardar Cierre de Caja" arriba para registrar el cierre del día.</td></tr>';
}

function exportClosuresCsv() {
	if (!closuresHistoryCache.length) { showToast('No hay cierres para exportar.', 'err'); return; }
	const header = ['Fecha','Hora','Usuario','Facturas','Base','Efectivo','Tarjeta','Transferencia','Total Ventas','Costo','Utilidad Bruta','Gastos','Retiro %','Monto Retiro','Esperado','Contado','Diferencia','Notas'];
	const lines = [header.join(';')];
	closuresHistoryCache.forEach(c => {
		lines.push([
			c.date_closure, c.time, c.user, c.invoices_count, c.opening_amount,
			c.sales_cash, c.sales_card, c.sales_transfer, c.sales_total,
			c.total_cost, c.gross_profit, c.expenses_total, c.withdraw_pct,
			c.withdraw_amount, c.expected_cash, c.counted_cash, c.diff_cash,
			String(c.notes || '').replace(/;/g, ',')
		].join(';'));
	});
	const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
	const a = document.createElement('a');
	a.href = URL.createObjectURL(blob);
	a.download = `Historial_Cierres_MaxAhorro_${new Date().toISOString().slice(0,10)}.csv`;
	a.click();
}

async function loadUsersList() {
	const res = await erpGet({ action: 'users_list' });
	if (!res.ok) return;
	const tb = document.getElementById('usr-tbody');
	tb.innerHTML = res.items.map(u => `
		<tr>
			<td><b>${esc(u.login)}</b></td>
			<td>${esc((u.firstname + ' ' + u.lastname).trim())}</td>
			<td>${u.admin ? '<span class="badge badge-blue">Administrador</span>' : '<span class="badge badge-amber">Cajero (Solo TPV)</span>'}</td>
			<td>${u.active ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-red">Inactivo</span>'}</td>
			<td>${esc(u.last_login)}</td>
			<td>${u.id > 1 ? `<button class="btn btn-light btn-sm" onclick="toggleUser(${u.id})">${u.active ? 'Desactivar' : 'Activar'}</button>` : '<small style="color:#64748b;">Principal</small>'}</td>
		</tr>
	`).join('');
}

async function createCashierUser() {
	const res = await erpPost({
		action: 'save_cashier',
		login: document.getElementById('u-login').value.trim(),
		firstname: document.getElementById('u-first').value.trim(),
		lastname: document.getElementById('u-last').value.trim(),
		password: document.getElementById('u-pass').value,
		is_admin: document.getElementById('u-role').value,
	});
	if (!res.ok) { showToast(res.error || 'Error creando usuario', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	document.getElementById('u-login').value = '';
	document.getElementById('u-first').value = '';
	document.getElementById('u-last').value = '';
	document.getElementById('u-pass').value = '';
	loadUsersList();
}

async function toggleUser(id) {
	const res = await erpPost({ action: 'toggle_user', id });
	if (!res.ok) { showToast(res.error || 'Error', 'err'); return; }
	showToast('Estado de usuario actualizado.', 'ok');
	loadUsersList();
}

async function loadBackupsList() {
	const res = await erpGet({ action: 'list_backups' });
	if (!res.ok) return;
	const tb = document.getElementById('bkp-tbody');
	tb.innerHTML = res.items.length ? res.items.map(b => `
		<tr>
			<td style="font-family:monospace;"><b>${esc(b.name)}</b></td>
			<td>${esc(b.date)}</td>
			<td class="num">${b.size_kb} KB</td>
			<td><a class="btn btn-primary btn-sm" href="api_erp.php?action=download_backup&file=${encodeURIComponent(b.name)}&token=${encodeURIComponent(TOKEN)}">⬇️ Descargar SQL</a></td>
		</tr>
	`).join('') : '<tr><td colspan="4" style="text-align:center;color:#64748b;padding:16px;">Aún no hay copias de seguridad. Pulsa "Crear Respaldo Ahora".</td></tr>';
}

async function runBackupNow() {
	const btn = document.getElementById('bkp-run-btn');
	btn.disabled = true;
	btn.textContent = 'Generando respaldo...';
	const res = await erpPost({ action: 'run_backup' });
	btn.disabled = false;
	btn.textContent = '💾 Crear Respaldo Ahora';
	if (!res.ok) { showToast(res.error || 'Error generando respaldo', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	loadBackupsList();
}

/* ==================== 9. EDITAR FACTURA GUARDADA (100% FUNCIONES DE CAJA TPV + TODAS LAS TECLAS F) ==================== */
let editInvData = null;
let editInvLines = [];
let editInvCustomers = [];
let editInvSearchTimer = null;
let editInvSearchItems = [];
let editInvSearchCursor = 0;
let editInvSelectedIdx = -1;
let editInvPriceLevel = 1;
let editInvRowMode = false;      // F4 Modo Filas (igual que Modo Edición en Caja)
let editInvQuickMode = null;     // 'qty' | 'price' | 'scale'
let editInvQuickSubMode = 'a';   // qty: 'a'=gramos, 'b'=unidades/kg | price: 'a'=unitario, 'b'=total
let editInvScalePort = null;
let editInvScaleReader = null;
let editInvScaleLastWeight = 0;

function eiBeep(ok) {
	try {
		const AC = window.AudioContext || window.webkitAudioContext;
		if (!AC) return;
		const ctx = new AC();
		const osc = ctx.createOscillator();
		const gain = ctx.createGain();
		osc.type = 'sine';
		osc.frequency.value = ok ? 960 : 280;
		gain.gain.value = 0.04;
		osc.connect(gain);
		gain.connect(ctx.destination);
		osc.start();
		osc.stop(ctx.currentTime + (ok ? 0.06 : 0.14));
	} catch (e) {}
}

function eiParseScaleWeight(rawText) {
	const s = String(rawText || '').trim();
	if (!s) return NaN;
	const m = s.match(/([+-]?\d+(?:[.,]\d+)?)\s*(kg|k|g|gr|lb)?/i);
	if (!m) return NaN;
	let val = parseFloat(m[1].replace(',', '.'));
	if (isNaN(val)) return NaN;
	const unit = (m[2] || '').toLowerCase();
	if (unit === 'g' || unit === 'gr') val = val / 1000.0;
	return Math.abs(val);
}

async function openEditInvoiceModal(facid) {
	const errBox = document.getElementById('ei-error-box');
	if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }
	eiCloseQuickPrompt(true);
	eiToggleRowMode(false, true);
	document.getElementById('ei-facid').value = String(facid);
	document.getElementById('ei-title').textContent = 'Cargando factura...';
	document.getElementById('ei-lines-tbody').innerHTML = '<tr><td colspan="5" style="text-align:center;padding:20px;color:#71717a;">Cargando productos de la factura...</td></tr>';
	document.getElementById('ei-add-q').value = '';
	document.getElementById('ei-search-results').style.display = 'none';
	document.getElementById('edit-inv-modal').classList.add('open');

	const res = await erpGet({ action: 'get_invoice', facid });
	if (!res || !res.ok) {
		closeModals();
		showToast((res && res.error) || 'No se pudo cargar la factura.', 'err');
		return;
	}

	editInvData = res.invoice;
	editInvLines = (res.lines || []).map(l => ({ ...l }));
	editInvCustomers = res.customers || [];
	editInvSelectedIdx = editInvLines.length ? (editInvLines.length - 1) : -1;
	editInvPriceLevel = Number(editInvData.price_level || 1) === 2 ? 2 : 1;

	document.getElementById('ei-title').textContent = `Editar Factura ${editInvData.ref}`;
	document.getElementById('ei-date').value = editInvData.date || '';
	document.getElementById('ei-pay').value = ['LIQ', 'CB', 'VIR', 'CREDITO'].includes(editInvData.pay_code) ? editInvData.pay_code : 'LIQ';
	document.getElementById('ei-note').value = editInvData.note_private || '';

	const socSel = document.getElementById('ei-soc');
	socSel.innerHTML = editInvCustomers.map(c =>
		`<option value="${c.id}">${esc(c.name)}${c.price_level === 2 ? ' (L2 Mayorista)' : ''}</option>`
	).join('');
	if (!editInvCustomers.some(c => c.id === editInvData.fk_soc)) {
		socSel.innerHTML = `<option value="${editInvData.fk_soc}">${esc(editInvData.customer_name)}</option>` + socSel.innerHTML;
	}
	socSel.value = String(editInvData.fk_soc);

	const paidBan = document.getElementById('ei-paid-banner');
	if (editInvData.pay_code === 'CREDITO' && editInvData.paid_amount > 0) {
		paidBan.textContent = `Esta factura a crédito ya tiene abonos registrados por ${cop(editInvData.paid_amount)}. Si la dejas en Crédito, esos abonos se conservan automáticamente.`;
		paidBan.style.display = 'block';
	} else {
		paidBan.style.display = 'none';
	}

	eiRenderPriceLevelButtons();
	renderEditInvoiceLines();
	// Auto-enfocar el lector de código de barras igual que en Caja
	setTimeout(() => { eiFocusSearch(); }, 40);
}

function eiRenderPriceLevelButtons() {
	const b1 = document.getElementById('ei-lvl-1');
	const b2 = document.getElementById('ei-lvl-2');
	if (!b1 || !b2) return;
	b1.className = (editInvPriceLevel === 1) ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
	b2.className = (editInvPriceLevel === 2) ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
}

function eiSwitchPriceList(level) {
	editInvPriceLevel = (level === 2) ? 2 : 1;
	eiRenderPriceLevelButtons();
	let updated = 0;
	editInvLines.forEach(l => {
		if (l.fk_product > 0) {
			const target = (editInvPriceLevel === 2 && Number(l.mayorista_ttc) > 0)
				? Number(l.mayorista_ttc)
				: (Number(l.detal_ttc) > 0 ? Number(l.detal_ttc) : Number(l.pu_ttc));
			if (target > 0) {
				l.pu_ttc = Math.round(target);
				updated++;
			}
		}
	});
	renderEditInvoiceLines();
	showToast(`Tarifa cambiada a ${editInvPriceLevel === 2 ? 'Lista 2 MAYORISTA' : 'Lista 1 DETAL'} (${updated} producto(s) actualizados).`, 'ok');
}

function getEditInvPriceLevel() {
	return editInvPriceLevel === 2 ? 2 : 1;
}

function eiToggleRowMode(forceState, silent) {
	const next = (typeof forceState === 'boolean') ? forceState : !editInvRowMode;
	editInvRowMode = next;
	const ban = document.getElementById('ei-edit-banner');
	const btn = document.getElementById('ei-f4-btn');
	if (ban) ban.style.display = next ? 'flex' : 'none';
	if (btn) {
		btn.className = next ? 'btn btn-primary btn-sm' : 'btn btn-light btn-sm';
		btn.innerHTML = next ? '<b>F4</b> Editando...' : '<b>F4</b> Filas (↑↓)';
	}
	if (next) {
		eiCloseQuickPrompt(true);
		const sr = document.getElementById('ei-search-results');
		if (sr) sr.style.display = 'none';
		if (document.activeElement && document.activeElement.blur) document.activeElement.blur();
		if (editInvLines.length) {
			if (editInvSelectedIdx < 0 || editInvSelectedIdx >= editInvLines.length) editInvSelectedIdx = editInvLines.length - 1;
			eiSelectRow(editInvSelectedIdx, false);
		}
	} else {
		if (editInvLines.length) {
			editInvSelectedIdx = editInvLines.length - 1;
			eiSelectRow(editInvSelectedIdx, false);
		}
		if (!silent) eiFocusSearch();
	}
}

function eiSelectRow(idx, activateRowMode) {
	if (!editInvLines.length) {
		editInvSelectedIdx = -1;
		const actLbl = document.getElementById('ei-active-lbl');
		if (actLbl) actLbl.textContent = '';
		return;
	}
	editInvSelectedIdx = Math.max(0, Math.min(editInvLines.length - 1, idx));
	if (activateRowMode && editInvSelectedIdx !== editInvLines.length - 1 && !editInvRowMode) {
		editInvRowMode = true;
		const ban = document.getElementById('ei-edit-banner');
		const btn = document.getElementById('ei-f4-btn');
		if (ban) ban.style.display = 'flex';
		if (btn) { btn.className = 'btn btn-primary btn-sm'; btn.innerHTML = '<b>F4</b> Editando...'; }
	}
	document.querySelectorAll('#ei-lines-tbody tr[data-ei-idx]').forEach(tr => {
		const isSel = parseInt(tr.dataset.eiIdx, 10) === editInvSelectedIdx;
		tr.style.background = isSel ? '#f4f4f5' : '';
		tr.style.outline = isSel ? '2px solid #111111' : '';
		tr.style.outlineOffset = isSel ? '-2px' : '';
	});
	const ln = editInvLines[editInvSelectedIdx];
	const actLbl = document.getElementById('ei-active-lbl');
	if (actLbl) actLbl.textContent = ln ? `${editInvRowMode ? 'Editando' : 'Último'}: ${ln.label} (${ln.qty}${ln.is_kg ? ' kg' : ' und'})` : '';
	const banTxt = document.getElementById('ei-edit-banner-text');
	if (banTxt && ln) {
		banTxt.innerHTML = `<b>EDITANDO (F4):</b> ${esc(ln.label)} (${ln.qty}${ln.is_kg ? ' kg' : ' und'}) · ↑/↓ fila · Enter/F5 cant · F8 báscula · F7 precio · +/− · Supr quitar · Esc lector`;
	}
}

function eiGetTargetIdx() {
	if (!editInvLines.length) return -1;
	// Igual que en Caja: si no está en F4 Modo Filas, siempre apunta al ÚLTIMO producto
	if (!editInvRowMode) {
		editInvSelectedIdx = editInvLines.length - 1;
	} else if (editInvSelectedIdx < 0 || editInvSelectedIdx >= editInvLines.length) {
		editInvSelectedIdx = editInvLines.length - 1;
	}
	return editInvSelectedIdx;
}

function eiStepSelected(delta) {
	if (!editInvLines.length) return;
	if (!editInvRowMode) eiToggleRowMode(true, true);
	if (editInvSelectedIdx < 0) editInvSelectedIdx = editInvLines.length - 1;
	else editInvSelectedIdx = (editInvSelectedIdx + delta + editInvLines.length) % editInvLines.length;
	eiSelectRow(editInvSelectedIdx, false);
	const tr = document.querySelector(`#ei-lines-tbody tr[data-ei-idx="${editInvSelectedIdx}"]`);
	if (tr && tr.scrollIntoView) tr.scrollIntoView({ block: 'nearest' });
}

function eiStepQtySelected(delta) {
	const idx = eiGetTargetIdx();
	if (idx < 0) return;
	const ln = editInvLines[idx];
	if (!ln) return;
	const step = ln.is_kg ? (delta * 0.5) : delta;
	const nextQ = Math.round((Number(ln.qty) + step) * 1000) / 1000;
	if (nextQ <= 0) { showToast('Usa Supr para quitar el producto.', 'err'); return; }
	ln.qty = nextQ;
	renderEditInvoiceLines();
	eiBeep(true);
}

function eiDeleteSelected() {
	const idx = eiGetTargetIdx();
	if (idx < 0) return;
	removeEditInvLine(idx);
}

function eiFocusSearch() {
	eiCloseQuickPrompt(true);
	const el = document.getElementById('ei-add-q');
	if (el) { el.focus(); el.select(); }
}

function eiOpenQuickPrompt(mode) {
	const idx = eiGetTargetIdx();
	if (idx < 0) { showToast('Agrega primero un producto (F12).', 'err'); return; }
	const ln = editInvLines[idx];
	if (!ln) return;
	eiSelectRow(idx, false);

	editInvQuickMode = mode; // 'qty' | 'price' | 'scale'
	const box = document.getElementById('ei-quick-box');
	const title = document.getElementById('ei-q-title');
	const inp = document.getElementById('ei-q-input');
	const modeWrap = document.getElementById('ei-q-mode-wrap');
	const scaleCtrl = document.getElementById('ei-scale-controls');
	const scaleBtn = document.getElementById('ei-q-scale-shortcut');
	const bA = document.getElementById('ei-qm-a');
	const bB = document.getElementById('ei-qm-b');

	scaleCtrl.style.display = 'none';
	scaleBtn.style.display = 'none';

	if (mode === 'qty') {
		modeWrap.style.display = 'inline-flex';
		scaleBtn.style.display = 'inline-block';
		bA.textContent = 'Gramos ➜ kg (2000 = 2 kg)';
		bB.textContent = 'Unidades / Kilos';
		title.textContent = `F5 Cantidad / Peso — ${ln.label}`;
		eiSetQuickSubMode(ln.is_kg ? 'a' : 'b');
	} else if (mode === 'price') {
		modeWrap.style.display = 'inline-flex';
		bA.textContent = 'Precio Unitario';
		bB.textContent = 'Total de la Línea';
		title.textContent = `F7 Cambiar Precio — ${ln.label} (${ln.qty}${ln.is_kg ? ' kg' : ' und'})`;
		eiSetQuickSubMode('a');
	} else if (mode === 'scale') {
		modeWrap.style.display = 'none';
		scaleCtrl.style.display = 'inline-flex';
		const savedBaud = localStorage.getItem('maxpos_scale_baud');
		const baudSel = document.getElementById('ei-scale-baud');
		if (savedBaud && baudSel) baudSel.value = savedBaud;
		title.textContent = `F8 Báscula Electrónica — ${ln.label}`;
		inp.value = editInvScaleLastWeight > 0 ? editInvScaleLastWeight.toFixed(3) : '';
		document.getElementById('ei-q-hint').textContent = 'Conecta tu báscula (COM/USB) o pesa directo por teclado USB. Pulsa Enter para aplicar el peso en kg.';
		eiUpdateQuickPreview();
		eiRequestScaleReading();
	}

	box.style.display = 'block';
	setTimeout(() => { inp.focus(); inp.select(); }, 10);
}

function eiSetQuickSubMode(sub) {
	editInvQuickSubMode = (sub === 'b') ? 'b' : 'a';
	const bA = document.getElementById('ei-qm-a');
	const bB = document.getElementById('ei-qm-b');
	const inp = document.getElementById('ei-q-input');
	const hint = document.getElementById('ei-q-hint');
	const ln = editInvLines[editInvSelectedIdx];
	if (bA && bB) {
		bA.style.background = (editInvQuickSubMode === 'a') ? '#ffffff' : '#27272a';
		bA.style.color = (editInvQuickSubMode === 'a') ? '#111111' : '#d4d4d8';
		bB.style.background = (editInvQuickSubMode === 'b') ? '#ffffff' : '#27272a';
		bB.style.color = (editInvQuickSubMode === 'b') ? '#111111' : '#d4d4d8';
	}
	if (ln && inp) {
		if (editInvQuickMode === 'qty') {
			if (editInvQuickSubMode === 'a') {
				inp.value = String(Math.round((Number(ln.qty) || 0) * 1000));
				if (hint) hint.textContent = 'Escribe gramos (ej: 500 = 0,5 kg · 1500 = 1,5 kg · 2000 = 2 kg) y pulsa Enter';
			} else {
				inp.value = String(ln.qty || 1);
				if (hint) hint.textContent = 'Escribe las unidades o kilos exactos (ej: 3 ó 1.5) y pulsa Enter';
			}
		} else if (editInvQuickMode === 'price') {
			if (editInvQuickSubMode === 'b') {
				inp.value = String(Math.round((Number(ln.qty) || 1) * (Number(ln.pu_ttc) || 0)));
				if (hint) hint.textContent = 'Escribe el TOTAL de esta línea en COP (calcula el unitario solo, sin límites)';
			} else {
				inp.value = String(Math.round(Number(ln.pu_ttc) || 0));
				if (hint) hint.textContent = `Escribe el precio por ${ln.is_kg ? 'kilo' : 'unidad'} en COP (sin límites, mayor o menor)`;
			}
		}
		eiUpdateQuickPreview();
		inp.focus();
		inp.select();
	}
}

function eiUpdateQuickPreview() {
	const prev = document.getElementById('ei-q-preview');
	const ln = editInvLines[editInvSelectedIdx];
	if (!prev || !ln || !editInvQuickMode) return;
	const raw = (document.getElementById('ei-q-input')?.value || '').trim();
	const pu = Number(ln.pu_ttc) || 0;
	const qty = Number(ln.qty) || 1;

	if (editInvQuickMode === 'qty') {
		const clean = raw.replace(/\s+/g, '').replace(',', '.');
		const val = parseFloat(clean);
		if (isNaN(val) || val <= 0) { prev.textContent = ''; return; }
		const finalQty = (editInvQuickSubMode === 'a')
			? Math.round((val / 1000) * 1000) / 1000
			: Math.round(val * 1000) / 1000;
		const sub = Math.round(finalQty * pu);
		prev.textContent = `= ${finalQty}${editInvQuickSubMode === 'a' || ln.is_kg ? ' kg' : ' und'} · ${cop(sub)}`;
	} else if (editInvQuickMode === 'scale') {
		const kg = eiParseScaleWeight(raw);
		if (isNaN(kg) || kg <= 0) { prev.textContent = 'Esperando peso...'; return; }
		prev.textContent = `⚖️ ${kg.toFixed(3)} kg · ${cop(Math.round(kg * pu))}`;
	} else if (editInvQuickMode === 'price') {
		const val = parseCopInput(raw);
		if (isNaN(val) || val < 0 || !raw) { prev.textContent = ''; return; }
		if (editInvQuickSubMode === 'b') {
			const unitCalc = val / qty;
			prev.textContent = `Unitario: ${cop(unitCalc)} · Total: ${cop(val)}`;
		} else {
			prev.textContent = `${cop(val)} × ${qty} = ${cop(Math.round(val * qty))}`;
		}
	}
}

function eiCloseQuickPrompt(skipFocus) {
	editInvQuickMode = null;
	const box = document.getElementById('ei-quick-box');
	if (box) box.style.display = 'none';
	if (!skipFocus && !editInvRowMode) {
		const qEl = document.getElementById('ei-add-q');
		if (qEl && document.getElementById('edit-inv-modal')?.classList.contains('open')) qEl.focus();
	}
}

function eiQuickKey(e) {
	if (e.key === 'Enter') {
		e.preventDefault();
		e.stopPropagation();
		eiApplyQuickPrompt();
	} else if (e.key === 'Escape') {
		e.preventDefault();
		e.stopPropagation();
		eiCloseQuickPrompt();
	} else if (e.key === 'Tab' && (editInvQuickMode === 'qty' || editInvQuickMode === 'price')) {
		e.preventDefault();
		eiSetQuickSubMode(editInvQuickSubMode === 'a' ? 'b' : 'a');
	}
}

function eiApplyQuickPrompt() {
	const ln = editInvLines[editInvSelectedIdx];
	if (!ln || !editInvQuickMode) return;
	const raw = (document.getElementById('ei-q-input')?.value || '').trim();

	if (editInvQuickMode === 'qty') {
		const clean = raw.replace(/\s+/g, '').replace(',', '.');
		const val = parseFloat(clean);
		if (isNaN(val) || val <= 0) { showToast('Ingresa una cantidad mayor a 0.', 'err'); return; }
		if (editInvQuickSubMode === 'a') {
			ln.qty = Math.round((val / 1000) * 1000) / 1000;
		} else {
			ln.qty = Math.round(val * 1000) / 1000;
		}
	} else if (editInvQuickMode === 'scale') {
		const kg = eiParseScaleWeight(raw);
		if (isNaN(kg) || kg <= 0) { showToast('No hay peso válido (> 0 kg).', 'err'); return; }
		ln.qty = Math.round(kg * 1000) / 1000;
		editInvScaleLastWeight = ln.qty;
	} else if (editInvQuickMode === 'price') {
		const val = parseCopInput(raw);
		if (isNaN(val) || val < 0 || !raw) { showToast('Ingresa un precio válido en COP.', 'err'); return; }
		if (editInvQuickSubMode === 'b') {
			const q = Number(ln.qty) || 1;
			ln.pu_ttc = Math.round((val / q) * 100) / 100;
		} else {
			ln.pu_ttc = Math.round(val);
		}
	}
	eiCloseQuickPrompt();
	renderEditInvoiceLines();
	eiBeep(true);
}

/* ===== Báscula Web Serial (F8) compartida con Caja ===== */
async function eiStartSerialLoop(port) {
	try {
		if (!port || !port.readable || port.readable.locked) return;
		const decoder = new TextDecoderStream();
		port.readable.pipeTo(decoder.writable).catch(() => {});
		const reader = decoder.readable.getReader();
		editInvScaleReader = reader;
		let buf = '';
		while (true) {
			const { value, done } = await reader.read();
			if (done) break;
			if (!value) continue;
			buf += value;
			const parts = buf.split(/[\r\n]+/);
			buf = parts.pop() || '';
			for (const chunk of parts) {
				const w = eiParseScaleWeight(chunk);
				if (!isNaN(w) && w > 0) {
					editInvScaleLastWeight = w;
					if (editInvQuickMode === 'scale') {
						const inp = document.getElementById('ei-q-input');
						if (inp) { inp.value = w.toFixed(3); eiUpdateQuickPreview(); }
					}
				}
			}
		}
	} catch (e) {}
}

async function eiConnectScale() {
	if (!('serial' in navigator)) {
		showToast('Tu navegador no soporta Web Serial. Usa Chrome/Edge o conecta la báscula por teclado USB.', 'err');
		return;
	}
	try {
		const baud = parseInt(document.getElementById('ei-scale-baud')?.value || '9600', 10) || 9600;
		localStorage.setItem('maxpos_scale_baud', String(baud));
		const port = await navigator.serial.requestPort();
		if (!port.readable) await port.open({ baudRate: baud, dataBits: 8, stopBits: 1, parity: 'none' });
		editInvScalePort = port;
		document.getElementById('ei-q-hint').textContent = `✅ Báscula conectada (${baud} bps). Coloca el producto y pulsa Enter para aplicar.`;
		eiStartSerialLoop(port);
		eiRequestScaleReading();
	} catch (e) {
		if (e && e.name !== 'NotFoundError') showToast('Error conectando báscula: ' + e.message, 'err');
	}
}

async function eiRequestScaleReading() {
	const baud = parseInt(localStorage.getItem('maxpos_scale_baud') || '9600', 10) || 9600;
	if (!editInvScalePort && 'serial' in navigator) {
		try {
			const ports = await navigator.serial.getPorts();
			if (ports && ports.length) {
				const p = ports[0];
				if (!p.readable) await p.open({ baudRate: baud, dataBits: 8, stopBits: 1, parity: 'none' });
				editInvScalePort = p;
				eiStartSerialLoop(p);
			}
		} catch (e) {}
	}
	if (editInvScalePort && editInvScalePort.writable) {
		try {
			const w = editInvScalePort.writable.getWriter();
			await w.write(new TextEncoder().encode('W\r\nP\r\n'));
			w.releaseLock();
			const h = document.getElementById('ei-q-hint');
			if (h) h.textContent = `✅ Báscula conectada (${baud} bps) — solicitando lectura... Pulsa Enter para aplicar.`;
		} catch (e) {}
	}
}

function renderEditInvoiceLines() {
	const tb = document.getElementById('ei-lines-tbody');
	if (!editInvLines.length) {
		editInvSelectedIdx = -1;
		tb.innerHTML = '<tr><td colspan="5" style="text-align:center;padding:18px;color:#b91c1c;font-weight:700;">Sin productos. Escanea un código de barras o pulsa F12 para agregar.</td></tr>';
		recalcEditInvoiceTotals();
		eiSelectRow(-1, false);
		return;
	}
	if (editInvSelectedIdx < 0 || editInvSelectedIdx >= editInvLines.length) {
		editInvSelectedIdx = editInvLines.length - 1;
	}
	tb.innerHTML = editInvLines.map((l, idx) => {
		const sub = Math.round((Number(l.qty) || 0) * (Number(l.pu_ttc) || 0));
		const nameCell = l.fk_product > 0
			? `<div><b>${esc(l.label)}</b></div><div style="font-size:11px;color:#71717a;">Ref: ${esc(l.product_ref || '—')} · IVA ${l.tva_tx}%${l.is_kg ? ' · Pesable (kg)' : ''}</div>`
			: `<input type="text" value="${esc(l.label)}" style="width:100%;padding:5px 7px;border:1px solid #d4d4d8;border-radius:6px;font-weight:700;" oninput="onEditInvLineChange(${idx}, 'label', this.value)">`;
		return `
		<tr data-ei-idx="${idx}" onclick="eiSelectRow(${idx}, true)" style="cursor:pointer;">
			<td>${nameCell}</td>
			<td class="num">
				<input type="number" step="any" min="0.001" value="${l.qty}" style="width:92px;padding:6px;text-align:right;font-weight:700;border:1px solid #d4d4d8;border-radius:6px;" onfocus="eiSelectRow(${idx}, true)" oninput="onEditInvLineChange(${idx}, 'qty', this.value)">
			</td>
			<td class="num">
				<input type="number" step="50" min="0" value="${Math.round(Number(l.pu_ttc) || 0)}" style="width:116px;padding:6px;text-align:right;font-weight:700;border:1px solid #d4d4d8;border-radius:6px;" onfocus="eiSelectRow(${idx}, true)" oninput="onEditInvLineChange(${idx}, 'pu_ttc', this.value)">
			</td>
			<td class="num" style="font-weight:800;" id="ei-sub-${idx}">${cop(sub)}</td>
			<td style="text-align:center;">
				<button type="button" class="btn btn-red btn-sm" onclick="event.stopPropagation(); removeEditInvLine(${idx})" title="Quitar línea">&times;</button>
			</td>
		</tr>`;
	}).join('');
	recalcEditInvoiceTotals();
	eiSelectRow(editInvSelectedIdx, false);
}

function onEditInvLineChange(idx, field, val) {
	const ln = editInvLines[idx];
	if (!ln) return;
	if (field === 'label') {
		ln.label = String(val || '');
	} else if (field === 'qty') {
		ln.qty = parseFloat(val) || 0;
	} else if (field === 'pu_ttc') {
		ln.pu_ttc = parseFloat(val) || 0;
	}
	const subEl = document.getElementById('ei-sub-' + idx);
	if (subEl) subEl.textContent = cop((Number(ln.qty) || 0) * (Number(ln.pu_ttc) || 0));
	recalcEditInvoiceTotals();
}

function removeEditInvLine(idx) {
	editInvLines.splice(idx, 1);
	if (editInvSelectedIdx >= editInvLines.length) editInvSelectedIdx = editInvLines.length - 1;
	renderEditInvoiceLines();
}

function addFreeLineToEditInv() {
	editInvLines.push({
		id: 0,
		fk_product: 0,
		product_ref: '',
		label: 'Artículo libre',
		qty: 1,
		is_kg: 0,
		tva_tx: 0,
		pu_ttc: 0,
		buy_price_ht: 0,
		fk_unit: 28,
	});
	editInvSelectedIdx = editInvLines.length - 1;
	renderEditInvoiceLines();
}

function recalcEditInvoiceTotals() {
	let sumHt = 0, sumTva = 0, sumTtc = 0;
	editInvLines.forEach(l => {
		const q = Number(l.qty) || 0;
		const pu = Number(l.pu_ttc) || 0;
		const iva = Number(l.tva_tx) || 0;
		const lineTtc = q * pu;
		const lineHt = iva > 0 ? (lineTtc / (1 + iva / 100)) : lineTtc;
		sumTtc += lineTtc;
		sumHt += lineHt;
		sumTva += (lineTtc - lineHt);
	});
	document.getElementById('ei-sum-lines').textContent = String(editInvLines.length);
	document.getElementById('ei-sum-ht').textContent = cop(sumHt);
	document.getElementById('ei-sum-tva').textContent = cop(sumTva);
	document.getElementById('ei-sum-ttc').textContent = cop(sumTtc);
}

/* ===== Lector de código de barras + 5*código + Navegación ↑↓+Enter en F12 ===== */
function eiParseMultiplierQuery(raw) {
	const s = String(raw || '').trim();
	// Soporta: "5*770123", "1.5*1339", "500g*1339", "3*arroz"
	const m = s.match(/^(\d+(?:[.,]\d+)?)\s*(g|gr|kg|k)?\s*\*\s*(.+)$/i);
	if (!m) return { qty: null, query: s };
	let q = parseFloat(m[1].replace(',', '.'));
	const unit = (m[2] || '').toLowerCase();
	if (unit === 'g' || unit === 'gr') q = q / 1000;
	if (isNaN(q) || q <= 0) return { qty: null, query: s };
	return { qty: Math.round(q * 1000) / 1000, query: m[3].trim() };
}

function debounceEditInvSearch() {
	clearTimeout(editInvSearchTimer);
	editInvSearchTimer = setTimeout(() => searchEditInvProducts(false), 180);
}

function eiRenderSearchDropdown() {
	const box = document.getElementById('ei-search-results');
	if (!box) return;
	if (!editInvSearchItems.length) {
		box.style.display = 'none';
		return;
	}
	const lvl = getEditInvPriceLevel();
	box.innerHTML = editInvSearchItems.map((p, idx) => {
		const priceShow = (lvl === 2 && Number(p.mayorista_ttc) > 0) ? p.mayorista_ttc : p.detal_ttc;
		const isAct = (idx === editInvSearchCursor);
		return `<div data-eis-idx="${idx}" style="padding:8px 12px;border-bottom:1px solid #f4f4f5;cursor:pointer;display:flex;justify-content:space-between;align-items:center;gap:10px;background:${isAct ? '#111111' : '#ffffff'};color:${isAct ? '#ffffff' : '#111111'};" onmouseover="editInvSearchCursor=${idx};eiHighlightSearchRow()" onclick="addProductToEditInv(${idx})">
			<div><b>${esc(p.label)}</b> <small style="color:${isAct ? '#d4d4d8' : '#71717a'};">[${esc(p.ref)}] ${esc(p.barcode || '')}${p.is_kg ? ' · ⚖️ kg' : ''}</small></div>
			<div style="font-weight:800;white-space:nowrap;">${cop(priceShow)} <small style="color:${isAct ? '#d4d4d8' : '#71717a'};">${lvl === 2 ? 'May' : 'Det'}</small></div>
		</div>`;
	}).join('');
	box.style.display = 'block';
}

function eiHighlightSearchRow() {
	const box = document.getElementById('ei-search-results');
	if (!box) return;
	box.querySelectorAll('[data-eis-idx]').forEach(el => {
		const isAct = parseInt(el.dataset.eisIdx, 10) === editInvSearchCursor;
		el.style.background = isAct ? '#111111' : '#ffffff';
		el.style.color = isAct ? '#ffffff' : '#111111';
		el.querySelectorAll('small').forEach(sm => { sm.style.color = isAct ? '#d4d4d8' : '#71717a'; });
		if (isAct && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' });
	});
}

async function onEditInvSearchKey(e) {
	const box = document.getElementById('ei-search-results');
	const open = box && box.style.display === 'block' && editInvSearchItems.length > 0;

	if (e.key === 'Escape') {
		e.preventDefault();
		e.stopPropagation();
		if (box) box.style.display = 'none';
		return;
	}
	if (e.key === 'ArrowDown' && open) {
		e.preventDefault();
		editInvSearchCursor = (editInvSearchCursor + 1) % editInvSearchItems.length;
		eiHighlightSearchRow();
		return;
	}
	if (e.key === 'ArrowUp' && open) {
		e.preventDefault();
		editInvSearchCursor = (editInvSearchCursor - 1 + editInvSearchItems.length) % editInvSearchItems.length;
		eiHighlightSearchRow();
		return;
	}
	if (e.key === 'Enter') {
		e.preventDefault();
		e.stopPropagation();
		clearTimeout(editInvSearchTimer);
		const rawVal = (document.getElementById('ei-add-q')?.value || '').trim();
		if (!rawVal) return;
		const parsed = eiParseMultiplierQuery(rawVal);
		// Si el desplegable ya está abierto y corresponde al texto actual (no es un código nuevo recién escaneado)
		if (open && editInvSearchCursor >= 0 && editInvSearchCursor < editInvSearchItems.length && box.dataset.lastQuery === parsed.query) {
			addProductToEditInv(editInvSearchCursor, parsed.qty);
			return;
		}
		await searchEditInvProducts(true);
	}
}

async function searchEditInvProducts(autoPickOnEnter) {
	const rawVal = (document.getElementById('ei-add-q')?.value || '').trim();
	const box = document.getElementById('ei-search-results');
	if (!rawVal) {
		if (box) box.style.display = 'none';
		editInvSearchItems = [];
		editInvSearchCursor = 0;
		return;
	}
	const parsed = eiParseMultiplierQuery(rawVal);
	const q = parsed.query;
	if (!q) return;

	const res = await apiGet({ action: 'search_products', q, page: 1 });
	const rawItems = (res && res.ok && Array.isArray(res.items)) ? res.items : [];
	const items = rawItems.filter(p => Number(p.tosell) !== 0).slice(0, 15);
	editInvSearchItems = items;
	editInvSearchCursor = 0;
	if (box) box.dataset.lastQuery = q;

	if (autoPickOnEnter) {
		// 1. Coincidencia exacta por código de barras o referencia -> agrega al instante (pistola de barras)
		const exact = items.findIndex(p => String(p.barcode || '') === q || String(p.ref || '') === q);
		if (exact >= 0) { addProductToEditInv(exact, parsed.qty); return; }
		// 2. Un solo resultado -> agrega al instante
		if (items.length === 1) { addProductToEditInv(0, parsed.qty); return; }
		// 3. Varios resultados al pulsar Enter -> selecciona el primero si el usuario ya vio o despliega lista para ↑↓+Enter
		if (!items.length) {
			eiBeep(false);
			showToast(`Código o producto no encontrado: "${q}"`, 'err');
			document.getElementById('ei-add-q').select();
			return;
		}
	}

	if (!items.length) {
		box.innerHTML = '<div style="padding:10px 12px;color:#71717a;font-size:12.5px;">No se encontraron productos para "' + esc(q) + '".</div>';
		box.style.display = 'block';
		return;
	}
	eiRenderSearchDropdown();
}

function addProductToEditInv(idx, explicitQty) {
	const p = editInvSearchItems[idx];
	if (!p) return;
	const rawVal = (document.getElementById('ei-add-q')?.value || '').trim();
	const parsed = eiParseMultiplierQuery(rawVal);
	const addQty = (explicitQty && explicitQty > 0) ? explicitQty : ((parsed.qty && parsed.qty > 0) ? parsed.qty : 1);

	const lvl = getEditInvPriceLevel();
	const pu = (lvl === 2 && Number(p.mayorista_ttc) > 0) ? Number(p.mayorista_ttc) : Number(p.detal_ttc || 0);
	const iva = Number(p.iva !== undefined ? p.iva : (p.tva_tx || 0));
	const costHt = Number(p.cost_ht || 0) > 0 ? Number(p.cost_ht) : (iva > 0 ? (Number(p.cost_ttc || 0) / (1 + iva / 100)) : Number(p.cost_ttc || 0));

	// Si el mismo producto con el mismo precio ya existe en la factura, sumar cantidad
	const existingIdx = editInvLines.findIndex(l => l.fk_product === p.id && Math.abs(Number(l.pu_ttc) - pu) < 0.01);
	if (existingIdx >= 0) {
		editInvLines[existingIdx].qty = Math.round((Number(editInvLines[existingIdx].qty) + addQty) * 1000) / 1000;
		editInvSelectedIdx = existingIdx;
	} else {
		editInvLines.push({
			id: 0,
			fk_product: p.id,
			product_ref: p.ref || '',
			label: p.label || 'Producto',
			qty: addQty,
			is_kg: p.is_kg ? 1 : 0,
			tva_tx: iva,
			pu_ttc: Math.round(pu),
			detal_ttc: Math.round(Number(p.detal_ttc || pu)),
			mayorista_ttc: Math.round(Number(p.mayorista_ttc || pu)),
			buy_price_ht: Math.round(costHt * 10000) / 10000,
			fk_unit: Number(p.fk_unit || (p.is_kg ? 2 : 28)),
		});
		editInvSelectedIdx = editInvLines.length - 1;
	}

	editInvRowMode = false;
	const ban = document.getElementById('ei-edit-banner');
	const f4Btn = document.getElementById('ei-f4-btn');
	if (ban) ban.style.display = 'none';
	if (f4Btn) { f4Btn.className = 'btn btn-light btn-sm'; f4Btn.innerHTML = '<b>F4</b> Filas (↑↓)'; }

	const qEl = document.getElementById('ei-add-q');
	if (qEl) qEl.value = '';
	const box = document.getElementById('ei-search-results');
	if (box) { box.style.display = 'none'; box.dataset.lastQuery = ''; }
	editInvSearchItems = [];
	renderEditInvoiceLines();
	eiBeep(true);

	// Si es producto pesable (kg) recién agregado SIN peso explícito (ej. no escribió 1.5*1339), abrir F5 automático igual que en Caja!
	if (p.is_kg && existingIdx < 0 && !(explicitQty > 0 || parsed.qty > 0)) {
		eiOpenQuickPrompt('qty');
	} else if (qEl) {
		qEl.focus();
	}
}

async function saveEditedInvoice(andPrintPos) {
	const errBox = document.getElementById('ei-error-box');
	errBox.style.display = 'none';
	const facid = parseInt(document.getElementById('ei-facid').value, 10) || 0;
	const validLines = editInvLines.filter(l => (Number(l.qty) || 0) > 0 && (Number(l.pu_ttc) || 0) >= 0);
	if (!validLines.length) {
		errBox.textContent = 'Debe quedar al menos 1 producto con cantidad mayor a 0.';
		errBox.style.display = 'block';
		return;
	}

	const btnSave = document.getElementById('ei-save-btn');
	const btnPrint = document.getElementById('ei-save-print-btn');
	btnSave.disabled = true;
	btnPrint.disabled = true;
	btnSave.textContent = 'Guardando...';

	const res = await erpPost({
		action: 'update_invoice',
		facid,
		date: document.getElementById('ei-date').value,
		fk_soc: document.getElementById('ei-soc').value,
		pay_mode: document.getElementById('ei-pay').value,
		note_private: document.getElementById('ei-note').value.trim(),
		lines: JSON.stringify(validLines),
	});

	btnSave.disabled = false;
	btnPrint.disabled = false;
	btnSave.textContent = 'Guardar Cambios (F9)';

	if (!res || !res.ok) {
		errBox.textContent = (res && res.error) ? res.error : 'No se pudo actualizar la factura.';
		errBox.style.display = 'block';
		return;
	}

	eiCloseQuickPrompt(true);
	eiToggleRowMode(false, true);
	closeModals();
	showToast('✅ ' + res.message, 'ok');

	// Refrescar vistas abiertas automáticamente
	if (typeof loadInvoicesList === 'function') loadInvoicesList(invPage || 1);
	if (typeof loadReceivables === 'function') loadReceivables();
	if (typeof loadDailySummary === 'function' && document.getElementById('tab-closure')?.classList.contains('active')) loadDailySummary();
	if (typeof loadLedgerMonth === 'function' && document.getElementById('tab-ledger')?.classList.contains('active')) loadLedgerMonth();

	if (andPrintPos && typeof printInvoiceDirectPos === 'function') {
		printInvoiceDirectPos(res.id, res.ref);
	}
}

// Atajos completos estilo Caja TPV cuando está abierto el modal de Editar Factura
document.addEventListener('keydown', function(e) {
	const modal = document.getElementById('edit-inv-modal');
	if (!modal || !modal.classList.contains('open')) return;

	// Todas las teclas F funcionan siempre (incluso si el foco está en un input!)
	if (e.key === 'F12' || e.keyCode === 123) {
		e.preventDefault(); e.stopPropagation();
		eiToggleRowMode(false, true);
		eiFocusSearch();
		return;
	}
	if (e.key === 'F2' || e.keyCode === 113) {
		e.preventDefault(); e.stopPropagation();
		eiSwitchPriceList(editInvPriceLevel === 2 ? 1 : 2);
		return;
	}
	if (e.key === 'F4' || e.keyCode === 115) {
		e.preventDefault(); e.stopPropagation();
		eiToggleRowMode();
		return;
	}
	if ((e.key === 'F5' || e.keyCode === 116) && !e.ctrlKey && !e.shiftKey) {
		e.preventDefault(); e.stopPropagation();
		eiOpenQuickPrompt('qty');
		return;
	}
	if (e.key === 'F7' || e.keyCode === 118) {
		e.preventDefault(); e.stopPropagation();
		eiOpenQuickPrompt('price');
		return;
	}
	if (e.key === 'F8' || e.keyCode === 119) {
		e.preventDefault(); e.stopPropagation();
		eiOpenQuickPrompt('scale');
		return;
	}
	if (e.key === 'F9' || e.keyCode === 120) {
		e.preventDefault(); e.stopPropagation();
		saveEditedInvoice(false);
		return;
	}
	if (e.key === 'F10' || e.keyCode === 121 || e.key === 'PageDown' || e.keyCode === 34) {
		e.preventDefault(); e.stopPropagation();
		saveEditedInvoice(true);
		return;
	}
	if (e.key === 'Escape') {
		if (editInvQuickMode) {
			e.preventDefault(); e.stopPropagation();
			eiCloseQuickPrompt();
			return;
		}
		const sr = document.getElementById('ei-search-results');
		if (sr && sr.style.display === 'block') {
			e.preventDefault(); e.stopPropagation();
			sr.style.display = 'none';
			return;
		}
		if (editInvRowMode) {
			e.preventDefault(); e.stopPropagation();
			eiToggleRowMode(false);
			return;
		}
		return;
	}

	const ae = document.activeElement;
	const tag = ae ? ae.tagName : '';
	const typing = (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT');

	// Si el usuario está en el lector VACÍO y sin desplegable abierto -> +, -, *, ↑, ↓ y Supr actúan directo como en Caja!
	const srOpen = document.getElementById('ei-search-results')?.style.display === 'block' && editInvSearchItems.length > 0;
	if (ae && ae.id === 'ei-add-q' && !ae.value.trim() && !srOpen && !editInvQuickMode) {
		if (e.key === '*') { e.preventDefault(); eiOpenQuickPrompt('qty'); return; }
		if (e.key === '+') { e.preventDefault(); eiStepQtySelected(1); return; }
		if (e.key === '-') { e.preventDefault(); eiStepQtySelected(-1); return; }
		if (e.key === 'Delete') { e.preventDefault(); eiDeleteSelected(); return; }
		if (e.key === 'ArrowUp') { e.preventDefault(); eiStepSelected(-1); return; }
		if (e.key === 'ArrowDown') { e.preventDefault(); eiStepSelected(1); return; }
	}

	if (!typing && !editInvQuickMode) {
		if (e.key === 'ArrowUp') { e.preventDefault(); eiStepSelected(-1); return; }
		if (e.key === 'ArrowDown') { e.preventDefault(); eiStepSelected(1); return; }
		if (e.key === 'Enter' && editInvRowMode) { e.preventDefault(); eiOpenQuickPrompt('qty'); return; }
		if (e.key === '*') { e.preventDefault(); eiOpenQuickPrompt('qty'); return; }
		if (e.key === 'Delete') { e.preventDefault(); eiDeleteSelected(); return; }
		if (e.key === '+') { e.preventDefault(); eiStepQtySelected(1); return; }
		if (e.key === '-') { e.preventDefault(); eiStepQtySelected(-1); return; }
		// Auto-captura pistola de barras o escritura directa cuando no estás en ningún campo
		if (e.key && e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey && /^[0-9a-zA-Z]$/.test(e.key)) {
			const qEl = document.getElementById('ei-add-q');
			if (qEl) {
				eiToggleRowMode(false, true);
				qEl.focus();
			}
		}
	}
}, true);
