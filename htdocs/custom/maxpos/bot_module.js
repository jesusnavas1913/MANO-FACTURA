/* ==================== BOT WHATSAPP IA (MAX AHORRO MAYORISTA) ==================== */
let botPollTimer = null;
let botConfigLoaded = false;
let botLastStatus = null;

const BOT_PROVIDERS = {
	groq: {
		label: 'Groq (GRATIS · sin tarjeta · ultra rápida)',
		linkUrl: 'https://console.groq.com/keys',
		linkText: 'Sacar clave GRATIS en Groq',
		placeholder: 'Pega tu clave gsk_... (deja vacío para conservar la guardada)',
		needsKey: true,
		models: [
			{ id: 'openai/gpt-oss-120b', name: 'GPT-OSS 120B Open-Source (Recomendado — rápido y preciso)' },
			{ id: 'openai/gpt-oss-20b', name: 'GPT-OSS 20B Open-Source (Ultra rápido)' },
			{ id: 'qwen/qwen3.8-27b', name: 'Qwen 3.8 27B (Alibaba Cloud)' },
		],
	},
	gemini: {
		label: 'Google Gemini (GRATIS · sin tarjeta · cuenta Gmail)',
		linkUrl: 'https://aistudio.google.com/apikey',
		linkText: 'Sacar clave GRATIS en Google AI Studio',
		placeholder: 'Pega tu clave AIzaSy... (deja vacío para conservar la guardada)',
		needsKey: true,
		models: [
			{ id: 'gemini-2.5-flash', name: 'Gemini 2.5 Flash (Recomendado — listas largas)' },
			{ id: 'gemini-2.5-flash-lite', name: 'Gemini 2.5 Flash Lite (Ultra rápido)' },
		],
	},
	openrouter: {
		label: 'OpenRouter (Modelos open-source gratis :free)',
		linkUrl: 'https://openrouter.ai/keys',
		linkText: 'Sacar clave GRATIS en OpenRouter',
		placeholder: 'Pega tu clave sk-or-... (deja vacío para conservar la guardada)',
		needsKey: true,
		models: [
			{ id: 'meta-llama/llama-3.3-70b-instruct:free', name: 'Llama 3.3 70B (:free)' },
			{ id: 'openrouter/free', name: 'Auto-Router Gratis (openrouter/free)' },
		],
	},
	ollama: {
		label: 'Ollama Local (100% código abierto en tu PC, sin internet)',
		linkUrl: 'https://ollama.com/download',
		linkText: 'Descargar Ollama gratis',
		placeholder: 'No necesita clave API (usa tu Ollama en http://127.0.0.1:11434)',
		needsKey: false,
		models: [
			{ id: 'qwen2.5:7b', name: 'Qwen 2.5 7B (Excelente español y herramientas)' },
			{ id: 'llama3.1:8b', name: 'Llama 3.1 8B' },
		],
	},
};

function botOnProviderChange(selectedModel) {
	const provEl = document.getElementById('bot-provider');
	const modelEl = document.getElementById('bot-model');
	const keyLbl = document.getElementById('bot-key-label');
	const keyInp = document.getElementById('bot-api-key');
	const prov = (provEl && provEl.value) ? provEl.value : 'groq';
	const meta = BOT_PROVIDERS[prov] || BOT_PROVIDERS.groq;

	if (keyLbl) {
		keyLbl.innerHTML = meta.needsKey
			? `Clave API (${esc(prov.toUpperCase())}) — <a href="${meta.linkUrl}" target="_blank" style="color:#111111;text-decoration:underline;font-weight:800;">${esc(meta.linkText)}</a>`
			: `Ollama Local — <a href="${meta.linkUrl}" target="_blank" style="color:#111111;text-decoration:underline;font-weight:800;">${esc(meta.linkText)}</a>`;
	}
	if (keyInp) {
		keyInp.placeholder = meta.placeholder;
		keyInp.disabled = !meta.needsKey;
	}
	if (modelEl) {
		modelEl.innerHTML = meta.models.map(m => `<option value="${esc(m.id)}">${esc(m.name)}</option>`).join('');
		if (selectedModel && meta.models.some(m => m.id === selectedModel)) {
			modelEl.value = selectedModel;
		} else {
			modelEl.value = meta.models[0].id;
		}
	}
}

function botAutoDetectKeyProvider() {
	const keyVal = (document.getElementById('bot-api-key')?.value || '').trim();
	const provEl = document.getElementById('bot-provider');
	if (!provEl || keyVal.length < 6) return;
	let detected = '';
	if (keyVal.startsWith('gsk_')) detected = 'groq';
	else if (keyVal.startsWith('AIza')) detected = 'gemini';
	else if (keyVal.startsWith('sk-or-')) detected = 'openrouter';
	if (detected && provEl.value !== detected) {
		provEl.value = detected;
		botOnProviderChange('');
	}
}

async function botGet(params) {
	const qs = new URLSearchParams(params);
	const r = await fetch('api_bot.php?' + qs.toString(), { credentials: 'same-origin' });
	return r.json();
}

async function botPost(action, payloadObj) {
	const fd = new URLSearchParams();
	fd.append('action', action);
	fd.append('token', TOKEN);
	fd.append('payload', JSON.stringify(payloadObj || {}));
	const r = await fetch('api_bot.php', { method: 'POST', credentials: 'same-origin', body: fd });
	return r.json();
}

async function loadBotTab() {
	await refreshBotStatus(true);
	startBotPolling();
}

function startBotPolling() {
	if (botPollTimer) clearInterval(botPollTimer);
	botPollTimer = setInterval(() => {
		const tab = document.getElementById('tab-bot');
		if (!tab || !tab.classList.contains('active')) {
			clearInterval(botPollTimer);
			botPollTimer = null;
			return;
		}
		refreshBotStatus(false);
	}, 1800);
}

async function refreshBotStatus(populateForm) {
	let res = null;
	try {
		res = await botGet({ action: 'status' });
	} catch (e) {
		res = { ok: false, offline: true, error: 'Error consultando el motor del bot.' };
	}

	const offlineBox = document.getElementById('bot-offline-box');
	const onlineGrid = document.getElementById('bot-main-wrap');
	const badge = document.getElementById('bot-wa-badge');
	const qrWrap = document.getElementById('bot-qr-wrap');
	const qrImg = document.getElementById('bot-qr-img');
	const errEl = document.getElementById('bot-last-err');
	const toggleBtn = document.getElementById('bot-toggle-btn');
	const modeChip = document.getElementById('bot-mode-chip');
	const catChip = document.getElementById('bot-cat-chip');
	const sbDot = document.getElementById('sb-bot-dot');

	if (!res || !res.ok) {
		if (offlineBox) offlineBox.style.display = 'flex';
		if (onlineGrid) onlineGrid.style.opacity = '0.55';
		if (badge) { badge.textContent = 'Motor apagado'; badge.className = 'badge badge-red'; }
		if (sbDot) sbDot.style.background = '#d4d4d8';
		return;
	}

	botLastStatus = res;
	if (offlineBox) offlineBox.style.display = 'none';
	if (onlineGrid) onlineGrid.style.opacity = '1';

	// Sidebar dot indicator
	if (sbDot) {
		if (res.wa_status === 'connected' && res.bot_enabled) sbDot.style.background = '#16a34a';
		else if (res.wa_status === 'connected') sbDot.style.background = '#f59e0b';
		else sbDot.style.background = '#a1a1aa';
	}

	// WA connection badge
	if (badge) {
		if (res.wa_status === 'connected') {
			badge.textContent = `Conectado · +${res.wa_phone || ''}`;
			badge.className = 'badge badge-green';
		} else if (res.wa_status === 'qr') {
			badge.textContent = 'Esperando escaneo QR...';
			badge.className = 'badge badge-amber';
		} else if (res.wa_status === 'connecting') {
			badge.textContent = 'Conectando WhatsApp...';
			badge.className = 'badge badge-blue';
		} else {
			badge.textContent = 'WhatsApp desconectado';
			badge.className = 'badge badge-red';
		}
	}

	// Connect / Disconnect buttons (NUNCA ocultar el botón de QR mientras no esté conectado)
	const btnConn = document.getElementById('bot-btn-connect');
	const btnDisc = document.getElementById('bot-btn-disconnect');
	const btnLog = document.getElementById('bot-btn-logout');
	if (btnConn) {
		btnConn.style.display = (res.wa_status === 'connected') ? 'none' : 'inline-flex';
		btnConn.textContent = (res.wa_status === 'qr' || res.wa_status === 'connecting') ? 'Nuevo QR WhatsApp' : 'Mostrar QR WhatsApp';
	}
	if (btnDisc) btnDisc.style.display = (res.wa_status !== 'disconnected') ? 'inline-flex' : 'none';
	if (btnLog) btnLog.style.display = (res.wa_status === 'connected') ? 'inline-flex' : 'none';

	// QR image / loading state
	const qrLoading = document.getElementById('bot-qr-loading');
	if (qrWrap && qrImg) {
		if (res.wa_status === 'qr' && res.qr_data_url) {
			qrImg.src = res.qr_data_url;
			qrImg.style.display = 'block';
			if (qrLoading) qrLoading.style.display = 'none';
			qrWrap.style.display = 'flex';
		} else if (res.wa_status === 'connecting') {
			qrImg.style.display = 'none';
			if (qrLoading) { qrLoading.style.display = 'block'; qrLoading.textContent = 'Generando código QR con WhatsApp... espera 3 segundos...'; }
			qrWrap.style.display = 'flex';
		} else {
			qrWrap.style.display = 'none';
		}
	}

	// Master ON/OFF toggle button
	if (toggleBtn) {
		if (res.bot_enabled) {
			toggleBtn.textContent = 'BOT ENCENDIDO — Clic para Pausar';
			toggleBtn.className = 'btn btn-green';
		} else {
			toggleBtn.textContent = 'BOT PAUSADO — Clic para Encender';
			toggleBtn.className = 'btn btn-primary';
		}
	}

	const cfg = res.config || {};
	if (modeChip) {
		if (cfg.test_mode) {
			modeChip.textContent = 'Modo Prueba (solo números permitidos)';
			modeChip.className = 'badge badge-amber';
		} else {
			modeChip.textContent = 'Modo Público (todos los clientes)';
			modeChip.className = 'badge badge-green';
		}
	}
	if (catChip && res.catalog) {
		catChip.textContent = `${res.catalog.active_products || 0} productos en vivo`;
	}
	if (errEl) {
		if (res.last_error) {
			errEl.textContent = res.last_error;
			errEl.style.display = 'block';
		} else {
			errEl.style.display = 'none';
		}
	}

	// Populate config inputs once (or when explicitly requested)
	if (populateForm || !botConfigLoaded) {
		botConfigLoaded = true;
		const setV = (id, v) => { const el = document.getElementById(id); if (el) el.value = v ?? ''; };
		const prov = cfg.ai_provider || 'groq';
		setV('bot-provider', prov);
		botOnProviderChange(cfg.ai_model || cfg.gemini_model || '');
		const keySt = document.getElementById('bot-key-status');
		if (keySt) {
			keySt.innerHTML = cfg.has_api_key
				? `<span class="badge badge-green">${esc(prov.toUpperCase())} listo (${esc(cfg.api_key_masked)})</span>`
				: `<span class="badge badge-red">Falta pegar clave API gratuita (${esc(prov.toUpperCase())})</span>`;
		}
		setV('bot-store-name', cfg.store_name);
		setV('bot-store-addr', cfg.store_address);
		setV('bot-store-hours', cfg.store_hours);
		setV('bot-payments', cfg.payment_methods);
		setV('bot-delivery', cfg.delivery_info);
		setV('bot-tone', cfg.owner_tone);
		setV('bot-faq', cfg.extra_faq);
		setV('bot-pause-min', cfg.human_pause_minutes || 30);
		setV('bot-test-nums', cfg.test_numbers || '');
		const tm = document.getElementById('bot-test-mode');
		if (tm) tm.checked = Boolean(cfg.test_mode);
	}

	renderBotPausedChats(res.paused_chats || []);
	renderBotLogs(res.recent_logs || []);
}

function renderBotPausedChats(list) {
	const el = document.getElementById('bot-paused-list');
	if (!el) return;
	if (!list.length) {
		el.innerHTML = '<div style="font-size:12px;color:#71717a;">Ningún cliente pausado en este momento. Cuando tú respondas a un cliente desde tu celular, aparecerá aquí automáticamente.</div>';
		return;
	}
	el.innerHTML = list.map(p => `
		<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:7px 10px;border:1px solid #e4e4e7;border-radius:7px;background:#fafafa;margin-bottom:6px;">
			<div>
				<b>${esc(p.name)}</b> <small style="color:#71717a;">(+${esc(p.phone)})</small>
				<div style="font-size:11.5px;color:#52525b;">${esc(p.reason)} · faltan ${p.remaining_min} min</div>
			</div>
			<button type="button" class="btn btn-light btn-sm" onclick="botPauseChat('${esc(p.jid)}', 0)">Reanudar Bot</button>
		</div>
	`).join('');
}

function renderBotLogs(logs) {
	const tb = document.getElementById('bot-logs-tbody');
	if (!tb) return;
	if (!logs.length) {
		tb.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#71717a;padding:16px;">Aún no hay actividad de WhatsApp registrada.</td></tr>';
		return;
	}
	tb.innerHTML = logs.slice(0, 25).map(l => {
		const time = l.ts ? new Date(l.ts).toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' }) : '';
		const dirBadge = l.direction === 'in'
			? '<span class="badge badge-blue">Cliente</span>'
			: (l.direction === 'bot'
				? '<span class="badge badge-green">Bot IA</span>'
				: (l.direction === 'owner'
					? '<span class="badge badge-amber">Tú (Cel)</span>'
					: (l.direction === 'error'
						? '<span class="badge badge-red">Error</span>'
						: '<span class="badge badge-light">Sistema</span>')));
		const actBtn = (l.jid && l.jid !== 'system')
			? `<button type="button" class="btn btn-light btn-sm" onclick="botPauseChat('${esc(l.jid)}', 30)" title="Pausar bot 30 min con este cliente">Pausar</button>`
			: '';
		return `
		<tr>
			<td style="white-space:nowrap;font-family:monospace;font-size:12px;">${esc(time)}</td>
			<td style="white-space:nowrap;">${dirBadge} <b>${esc(l.name || l.phone || '')}</b></td>
			<td style="font-size:12.5px;white-space:pre-wrap;max-width:460px;">${esc(l.text || '')}${l.note ? `<div style="font-size:11px;color:#71717a;margin-top:2px;">${esc(l.note)}</div>` : ''}</td>
			<td style="text-align:right;">${actBtn}</td>
		</tr>`;
	}).join('');
}

async function botStartService() {
	const btn = document.getElementById('bot-start-srv-btn');
	if (btn) { btn.disabled = true; btn.textContent = 'Iniciando motor...'; }
	const res = await botPost('start_service', {});
	if (btn) { btn.disabled = false; btn.textContent = 'Iniciar Motor del Bot'; }
	if (!res || !res.ok) {
		showToast((res && res.error) || 'No se pudo iniciar el motor.', 'err');
		return;
	}
	showToast('✅ ' + res.message, 'ok');
	refreshBotStatus(true);
}

async function botConnectWA() {
	const qrWrap = document.getElementById('bot-qr-wrap');
	const qrImg = document.getElementById('bot-qr-img');
	const qrLoading = document.getElementById('bot-qr-loading');
	const forceNew = Boolean(botLastStatus && (botLastStatus.wa_status === 'qr' || botLastStatus.wa_status === 'connecting'));
	if (qrWrap) {
		qrWrap.style.display = 'flex';
		if (qrImg) qrImg.style.display = 'none';
		if (qrLoading) { qrLoading.style.display = 'block'; qrLoading.textContent = 'Generando código QR con WhatsApp... espera 3 segundos...'; }
	}
	startBotPolling();
	const res = await botPost('connect', { force: forceNew });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error conectando WhatsApp', 'err'); return; }
	showToast('Generando código QR... aparecerá en 3 segundos.', 'ok');
	setTimeout(() => refreshBotStatus(false), 1500);
	setTimeout(() => refreshBotStatus(false), 3500);
}

async function botDisconnectWA(logout) {
	if (logout && !confirm('¿Cerrar sesión de WhatsApp? Tendrás que escanear el código QR nuevamente.')) return;
	const res = await botPost('disconnect', { logout: Boolean(logout) });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error desconectando', 'err'); return; }
	showToast(res.message || 'WhatsApp desconectado.', 'ok');
	refreshBotStatus(false);
}

async function botToggleEnabled() {
	if (botLastStatus && !botLastStatus.bot_enabled && botLastStatus.config && !botLastStatus.config.has_api_key) {
		showToast('Primero pega y guarda tu Clave API gratuita (Groq o Gemini) abajo.', 'err');
		document.getElementById('bot-api-key')?.focus();
		return;
	}
	const next = !(botLastStatus && botLastStatus.bot_enabled);
	const res = await botPost('toggle', { enabled: next });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error cambiando estado', 'err'); return; }
	showToast('✅ ' + res.message, 'ok');
	refreshBotStatus(false);
}

async function botPauseChat(jid, minutes) {
	const res = await botPost('pause_chat', { jid, minutes });
	if (!res || !res.ok) { showToast((res && res.error) || 'Error', 'err'); return; }
	showToast(minutes > 0 ? `Bot pausado ${minutes} min para ese cliente.` : 'Bot reanudado para ese cliente.', 'ok');
	refreshBotStatus(false);
}

async function saveBotConfig() {
	const keyVal = (document.getElementById('bot-api-key')?.value || '').trim();
	const provVal = document.getElementById('bot-provider')?.value || 'groq';
	const modelVal = document.getElementById('bot-model')?.value || 'openai/gpt-oss-120b';
	const payload = {
		ai_provider: provVal,
		ai_model: modelVal,
		gemini_model: modelVal,
		store_name: document.getElementById('bot-store-name')?.value.trim() || 'Max Ahorro Mayorista',
		store_address: document.getElementById('bot-store-addr')?.value.trim() || '',
		store_hours: document.getElementById('bot-store-hours')?.value.trim() || '',
		payment_methods: document.getElementById('bot-payments')?.value.trim() || '',
		delivery_info: document.getElementById('bot-delivery')?.value.trim() || '',
		owner_tone: document.getElementById('bot-tone')?.value.trim() || '',
		extra_faq: document.getElementById('bot-faq')?.value.trim() || '',
		human_pause_minutes: parseInt(document.getElementById('bot-pause-min')?.value || '30', 10) || 30,
		test_mode: Boolean(document.getElementById('bot-test-mode')?.checked),
		test_numbers: document.getElementById('bot-test-nums')?.value.trim() || '',
	};
	if (keyVal) payload.ai_api_key = keyVal;

	const res = await botPost('config', payload);
	if (!res || !res.ok) { showToast((res && res.error) || 'Error guardando configuración', 'err'); return; }
	if (document.getElementById('bot-api-key')) document.getElementById('bot-api-key').value = '';
	showToast('✅ ' + res.message, 'ok');
	refreshBotStatus(true);
}

/* ===== SIMULADOR DE CHAT EN VIVO DENTRO DE MAXPOS ===== */
async function botSendSim() {
	const inp = document.getElementById('bot-sim-input');
	const log = document.getElementById('bot-sim-chat');
	const btn = document.getElementById('bot-sim-btn');
	const text = (inp?.value || '').trim();
	if (!text) return;

	inp.value = '';
	log.innerHTML += `<div style="align-self:flex-end;background:#111111;color:#ffffff;padding:8px 12px;border-radius:10px 10px 2px 10px;max-width:85%;font-size:13px;white-space:pre-wrap;">${esc(text)}</div>`;
	const waitId = 'sim-wait-' + Date.now();
	log.innerHTML += `<div id="${waitId}" style="align-self:flex-start;background:#f4f4f5;color:#52525b;padding:8px 12px;border-radius:10px;font-size:12.5px;">Consultando tus precios en vivo...</div>`;
	log.scrollTop = log.scrollHeight;
	if (btn) btn.disabled = true;

	try {
		const res = await botPost('simulate', { session: 'admin_test', text });
		document.getElementById(waitId)?.remove();
		if (!res || !res.ok) {
			log.innerHTML += `<div style="align-self:flex-start;background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;padding:8px 12px;border-radius:10px;max-width:90%;font-size:12.5px;">${esc((res && res.error) || 'Error generando respuesta')}</div>`;
		} else {
			const toolsCount = Array.isArray(res.tools_used) ? res.tools_used.length : 0;
			const toolsInfo = toolsCount > 0 ? `<div style="font-size:10.5px;color:#71717a;margin-top:4px;border-top:1px solid #e4e4e7;padding-top:3px;">Consultó catálogo real (${toolsCount} consulta${toolsCount > 1 ? 's' : ''})</div>` : '';
			const formatted = esc(res.reply || '').replace(/\*([^*]+)\*/g, '<b>$1</b>');
			log.innerHTML += `<div style="align-self:flex-start;background:#ffffff;color:#111111;border:1px solid #d4d4d8;padding:9px 12px;border-radius:10px 10px 10px 2px;max-width:88%;font-size:13px;white-space:pre-wrap;">${formatted}${toolsInfo}</div>`;
		}
	} catch (e) {
		document.getElementById(waitId)?.remove();
		log.innerHTML += `<div style="align-self:flex-start;background:#fef2f2;color:#b91c1c;padding:8px 12px;border-radius:10px;font-size:12.5px;">Error de conexión con el bot.</div>`;
	}
	if (btn) btn.disabled = false;
	log.scrollTop = log.scrollHeight;
	inp.focus();
}

async function botResetSim() {
	await botPost('simulate', { session: 'admin_test', reset: true });
	const log = document.getElementById('bot-sim-chat');
	if (log) {
		log.innerHTML = '<div style="align-self:flex-start;background:#f4f4f5;color:#52525b;padding:8px 12px;border-radius:10px;font-size:12.5px;">Chat de prueba reiniciado. Escribe como un cliente (ej: <i>"Hola, a cómo el arroz Pinillar y cotízame 3 arroz Pinillar, 3 libras de papa y 2 de azúcar"</i>).</div>';
	}
}

// Auto-cargar si la pestaña Bot ya está activa al terminar de cargar el script (?tab=bot)
(function autoInitBotTab() {
	const tab = document.getElementById('tab-bot');
	if (tab && tab.classList.contains('active')) {
		loadBotTab();
	}
})();
