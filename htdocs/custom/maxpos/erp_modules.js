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
		const marginD = ln.cost_ttc > 0 ? (((ln.detal_ttc - ln.cost_ttc) / ln.cost_ttc) * 100).toFixed(1) + '%' : '—';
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
					<div style="font-size:11px;color:#15803d;">Margen: ${marginD}</div>
				</td>
				<td><input type="number" step="1" min="0" value="${ln.mayor_ttc}" style="width:94px;" onchange="updatePurLine(${idx},'mayor_ttc',this.value)"></td>
				<td class="num"><b>${cop(sub)}</b></td>
				<td>
					<label style="font-size:11px;display:block;white-space:nowrap;"><input type="checkbox" ${ln.update_prices ? 'checked' : ''} onchange="updatePurLine(${idx},'update_prices',this.checked)"> Act. precios</label>
					<button class="btn btn-red btn-sm" onclick="removePurLine(${idx})">✕</button>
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

async function loadReceivablesList() {
	const res = await erpGet({ action: 'receivables_list' });
	if (!res.ok) return;
	cxcCache = res.items || [];
	document.getElementById('cxc-total-owed').textContent = cop(res.total_owed);
	const tb = document.getElementById('cxc-tbody');
	tb.innerHTML = cxcCache.length ? cxcCache.map((r, idx) => `
		<tr>
			<td><b>${esc(r.ref)}</b></td>
			<td>${esc(r.date)} <span class="badge ${r.days_old > 15 ? 'badge-red' : 'badge-amber'}">${r.days_old} d</span></td>
			<td><b>${esc(r.customer_name)}</b>${r.phone ? `<div style="font-size:11px;color:#64748b;">Tel: ${esc(r.phone)}</div>` : ''}</td>
			<td class="num">${cop(r.total_ttc)}</td>
			<td class="num">${cop(r.paid)}</td>
			<td class="num" style="font-weight:800;color:#dc2626;">${cop(r.balance)}</td>
			<td>
				<button class="btn btn-green btn-sm" onclick="collectReceivablePrompt(${idx})">💵 Abono / Pagar</button>
				<a class="btn btn-light btn-sm" href="${DOL_ROOT}/takepos/receipt.php?facid=${r.id}&forcenoautoopen=1" target="_blank">🧾</a>
			</td>
		</tr>
	`).join('') : '<tr><td colspan="7" style="text-align:center;color:#15803d;padding:20px;font-weight:700;">✅ No hay cartera pendiente por cobrar (todas las facturas están pagadas).</td></tr>';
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
	await Promise.all([loadStoreInfo(), loadUsersList(), loadBackupsList()]);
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
