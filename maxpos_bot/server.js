'use strict';
const http = require('http');
const fs = require('fs');
const path = require('path');

// Carga opcional de .env local (para VPS Linux con usuario/clave MariaDB propios)
(function loadDotEnv() {
    try {
        const envPath = path.join(__dirname, '.env');
        if (!fs.existsSync(envPath)) return;
        const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
        for (const line of lines) {
            const m = /^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)\s*$/.exec(line);
            if (!m) continue;
            let val = m[2].trim();
            if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
                val = val.slice(1, -1);
            }
            if (process.env[m[1]] === undefined) process.env[m[1]] = val;
        }
    } catch (e) {}
})();

const pino = require('pino');
const QRCode = require('qrcode');
const {
    default: makeWASocket,
    useMultiFileAuthState,
    makeCacheableSignalKeyStore,
    DisconnectReason,
    fetchLatestBaileysVersion,
    Browsers,
} = require('@whiskeysockets/baileys');

// Blindaje 24/7: evitar que promesas internas de Baileys (ej. bad-request en sendRetryRequest) tumben el bot
process.on('unhandledRejection', (reason) => {
    const msg = reason && reason.message ? reason.message : String(reason || '');
    console.warn('[MaxPOS Bot] Aviso interno controlado (unhandledRejection):', msg);
});
process.on('uncaughtException', (err) => {
    const msg = err && err.message ? err.message : String(err || '');
    console.error('[MaxPOS Bot] Excepcion controlada (uncaughtException):', msg);
});

const catalog = require('./catalog');
const aiAgent = require('./ai_agent');

const PORT = 3850;
const HOST = '127.0.0.1';
const BASE_DIR = __dirname;
const CONFIG_PATH = path.join(BASE_DIR, 'config.json');
const AUTH_DIR = path.join(BASE_DIR, 'auth_session');
const LOGS_PATH = path.join(BASE_DIR, 'chat_logs.json');

const DEFAULT_CONFIG = {
    bot_enabled: false,
    ai_provider: 'groq', // groq | gemini | openrouter | ollama
    ai_api_key: '',
    ai_model: 'openai/gpt-oss-120b',
    ollama_url: 'http://127.0.0.1:11434',
    gemini_api_key: '',
    gemini_model: 'gemini-2.5-flash',
    store_name: 'Max Ahorro Mayorista',
    store_address: 'Tubará, Atlántico',
    store_hours: 'Lunes a Domingo de 7:00 AM a 8:00 PM',
    payment_methods: 'Efectivo, Nequi y Tarjeta / Bold',
    delivery_info: 'Hacemos domicilios en Tubará. Confírmanos tu dirección y te avisamos el tiempo de entrega.',
    owner_tone: 'Habla amable, cercano, respetuoso y natural como el dueño del supermercado ("¡Hola! Claro que sí, con mucho gusto..."). Respuestas claras, ordenadas y concisas.',
    extra_faq: '',
    human_pause_minutes: 30,
    debounce_seconds: 3.5,
    test_mode: true,
    test_numbers: '',
};

let config = loadConfig();
let sock = null;
let waStatus = 'disconnected'; // disconnected | connecting | qr | connected
let waPhone = '';
let waName = '';
let qrDataUrl = '';
let lastError = '';
let reconnectTimer = null;
let manualDisconnect = false;

const sentByBotIds = new Set();          // Track bot-originated message IDs
const pausedChats = new Map();           // jid -> { until: ms, name, phone, reason }
const pendingBuffers = new Map();        // jid -> { texts: [], timer, pushName }
let recentLogs = loadLogs();             // [{ ts, jid, phone, name, direction, text, note }]

function loadConfig() {
    try {
        if (fs.existsSync(CONFIG_PATH)) {
            const raw = JSON.parse(fs.readFileSync(CONFIG_PATH, 'utf8'));
            return { ...DEFAULT_CONFIG, ...raw };
        }
    } catch (e) {}
    return { ...DEFAULT_CONFIG };
}

function saveConfig() {
    fs.writeFileSync(CONFIG_PATH, JSON.stringify(config, null, 2), 'utf8');
}

function loadLogs() {
    try {
        if (fs.existsSync(LOGS_PATH)) {
            const arr = JSON.parse(fs.readFileSync(LOGS_PATH, 'utf8'));
            if (Array.isArray(arr)) return arr.slice(0, 120);
        }
    } catch (e) {}
    return [];
}

function pushLog(entry) {
    recentLogs.unshift({
        ts: new Date().toISOString(),
        ...entry,
    });
    if (recentLogs.length > 120) recentLogs = recentLogs.slice(0, 120);
    try {
        fs.writeFileSync(LOGS_PATH, JSON.stringify(recentLogs, null, 2), 'utf8');
    } catch (e) {}
}

function cleanDigits(s) {
    return String(s || '').replace(/\D+/g, '');
}

function jidToPhone(jid) {
    return cleanDigits(String(jid || '').split('@')[0].split(':')[0]);
}

function isAllowedInTestMode(phone) {
    if (!config.test_mode) return true;
    const allowed = String(config.test_numbers || '')
        .split(/[\s,;]+/)
        .map(cleanDigits)
        .filter(x => x.length >= 7);
    if (!allowed.length) return false;
    const p = cleanDigits(phone);
    return allowed.some(a => p === a || p.endsWith(a) || a.endsWith(p));
}

function isChatPaused(jid) {
    const p = pausedChats.get(jid);
    if (!p) return false;
    if (Date.now() >= p.until) {
        pausedChats.delete(jid);
        return false;
    }
    return true;
}

function pauseChat(jid, minutes, info = {}) {
    const mins = Number(minutes) || 0;
    if (mins <= 0) {
        pausedChats.delete(jid);
        return;
    }
    pausedChats.set(jid, {
        jid,
        until: Date.now() + mins * 60 * 1000,
        phone: info.phone || jidToPhone(jid),
        name: info.name || info.phone || jidToPhone(jid),
        reason: info.reason || 'Pausa manual',
    });
}

function extractMessageText(msg) {
    const m = msg && msg.message ? msg.message : null;
    if (!m) return { type: 'empty', text: '' };
    if (m.conversation) return { type: 'text', text: m.conversation };
    if (m.extendedTextMessage && m.extendedTextMessage.text) return { type: 'text', text: m.extendedTextMessage.text };
    if (m.imageMessage) return { type: 'image', text: m.imageMessage.caption || '' };
    if (m.audioMessage) return { type: 'audio', text: '' };
    if (m.videoMessage) return { type: 'video', text: m.videoMessage.caption || '' };
    if (m.documentMessage) return { type: 'document', text: m.documentMessage.caption || '' };
    if (m.stickerMessage) return { type: 'sticker', text: '' };
    if (m.ephemeralMessage && m.ephemeralMessage.message) {
        return extractMessageText({ message: m.ephemeralMessage.message });
    }
    if (m.viewOnceMessage && m.viewOnceMessage.message) {
        return extractMessageText({ message: m.viewOnceMessage.message });
    }
    return { type: 'other', text: '' };
}

async function sendBotMessage(jid, text, meta = {}) {
    if (!sock || waStatus !== 'connected') return;
    try {
        await sock.presenceSubscribe(jid).catch(() => {});
        await sock.sendPresenceUpdate('composing', jid).catch(() => {});
        const delayMs = Math.min(2800, Math.max(900, text.length * 12));
        await new Promise(r => setTimeout(r, delayMs));
        await sock.sendPresenceUpdate('paused', jid).catch(() => {});

        const sent = await sock.sendMessage(jid, { text });
        if (sent && sent.key && sent.key.id) {
            sentByBotIds.add(sent.key.id);
            setTimeout(() => sentByBotIds.delete(sent.key.id), 10 * 60 * 1000);
        }
        pushLog({
            jid,
            phone: meta.phone || jidToPhone(jid),
            name: meta.name || jidToPhone(jid),
            direction: 'bot',
            text,
            note: meta.note || '',
        });
    } catch (e) {
        lastError = 'Error enviando mensaje: ' + e.message;
        pushLog({
            jid,
            phone: meta.phone || jidToPhone(jid),
            name: meta.name || jidToPhone(jid),
            direction: 'error',
            text: e.message,
            note: 'sendMessage',
        });
    }
}

async function flushCustomerBuffer(jid) {
    const buf = pendingBuffers.get(jid);
    if (!buf) return;
    pendingBuffers.delete(jid);

    if (!config.bot_enabled || waStatus !== 'connected') return;
    if (isChatPaused(jid)) return;

    const combinedText = buf.texts.join('\n').trim();
    if (!combinedText) return;

    const phone = jidToPhone(jid);
    const name = buf.pushName || phone;

    try {
        const res = await aiAgent.generateReply(jid, combinedText, config);
        // Re-check pause in case owner replied while Gemini was thinking
        if (!config.bot_enabled || isChatPaused(jid)) return;
        const toolsSummary = (res.tools_used || []).map(t => t.name).join(', ');
        await sendBotMessage(jid, res.reply, { phone, name, note: toolsSummary ? `Consultó: ${toolsSummary}` : '' });
    } catch (e) {
        lastError = e.message;
        pushLog({ jid, phone, name, direction: 'error', text: e.message, note: 'IA' });
    }
}

async function handleIncomingMessage(msg) {
    if (!msg || !msg.key) return;
    const jid = msg.key.remoteJid || '';
    if (!jid) return;

    // Strictly ignore groups, status broadcasts, newsletters
    if (jid.endsWith('@g.us') || jid === 'status@broadcast' || jid.endsWith('@newsletter')) return;

    // Ignore stale messages (> 2 min old)
    const msgTs = Number(msg.messageTimestamp || 0);
    if (msgTs > 0 && (Date.now() / 1000 - msgTs) > 120) return;

    const msgId = msg.key.id || '';
    const phone = jidToPhone(msg.key.remoteJidAlt || msg.key.senderPn || jid);
    const pushName = msg.pushName || phone;

    // 1. Detect OWNER manual reply from phone or WhatsApp Web -> AUTO-PAUSE bot for this chat!
    if (msg.key.fromMe) {
        if (sentByBotIds.has(msgId)) return; // Our own bot message
        const extracted = extractMessageText(msg);
        if (extracted.type === 'empty') return;
        const pauseMins = Math.max(1, Number(config.human_pause_minutes) || 30);
        pauseChat(jid, pauseMins, {
            phone,
            name: pushName,
            reason: `Tú respondiste manualmente (pausado ${pauseMins} min)`,
        });
        if (pendingBuffers.has(jid)) {
            clearTimeout(pendingBuffers.get(jid).timer);
            pendingBuffers.delete(jid);
        }
        pushLog({
            jid, phone, name: pushName,
            direction: 'owner',
            text: extracted.text || `[${extracted.type}]`,
            note: `Bot pausado ${pauseMins} min automáticamente`,
        });
        return;
    }

    // 2. Incoming customer message
    const extracted = extractMessageText(msg);
    if (extracted.type === 'empty' || extracted.type === 'sticker') return;

    const allowedTest = isAllowedInTestMode(phone);
    pushLog({
        jid, phone, name: pushName,
        direction: 'in',
        text: extracted.text || `[${extracted.type}]`,
        note: !config.bot_enabled
            ? 'Bot apagado'
            : (!allowedTest ? 'Modo prueba (número no en lista)' : (isChatPaused(jid) ? 'Chat en pausa' : '')),
    });

    if (!config.bot_enabled) return;
    if (!allowedTest) return;
    if (isChatPaused(jid)) return;

    // Handle audio/image without text gracefully
    if (!extracted.text && (extracted.type === 'audio' || extracted.type === 'image' || extracted.type === 'document')) {
        await sendBotMessage(jid, '¡Hola! Dame un momentico por favor, ya reviso tu mensaje aquí en el negocio y te confirmo con mucho gusto.', {
            phone, name: pushName, note: `Recibió ${extracted.type} → pausa 10 min`,
        });
        pauseChat(jid, 10, { phone, name: pushName, reason: `Cliente envió ${extracted.type}` });
        return;
    }

    if (!extracted.text) return;

    // Debounce rapid consecutive customer bubbles into one reply
    const waitMs = Math.max(1500, Math.min(10000, Math.round((Number(config.debounce_seconds) || 3.5) * 1000)));
    let buf = pendingBuffers.get(jid);
    if (!buf) {
        buf = { texts: [], timer: null, pushName };
        pendingBuffers.set(jid, buf);
    }
    buf.texts.push(extracted.text);
    buf.pushName = pushName;
    if (buf.timer) clearTimeout(buf.timer);
    buf.timer = setTimeout(() => flushCustomerBuffer(jid), waitMs);
}

async function connectWhatsApp() {
    if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
    manualDisconnect = false;
    lastError = '';
    waStatus = 'connecting';
    qrDataUrl = '';

    try {
        if (!fs.existsSync(AUTH_DIR)) fs.mkdirSync(AUTH_DIR, { recursive: true });
        const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
        let version;
        try {
            const latest = await fetchLatestBaileysVersion();
            version = latest.version;
        } catch (e) {
            version = [2, 3000, 1015901307];
        }

        const waLogger = pino({ level: 'silent' });
        sock = makeWASocket({
            version,
            auth: {
                creds: state.creds,
                keys: makeCacheableSignalKeyStore(state.keys, waLogger),
            },
            logger: waLogger,
            printQRInTerminal: false,
            browser: Browsers.windows('Chrome'),
            syncFullHistory: false,
            markOnlineOnConnect: false,
            shouldIgnoreJid: (jid) => !jid || jid === 'status@broadcast' || jid.endsWith('@newsletter') || jid.endsWith('@g.us'),
        });

        sock.ev.on('creds.update', saveCreds);

        sock.ev.on('connection.update', async (update) => {
            const { connection, lastDisconnect, qr } = update;
            if (qr) {
                waStatus = 'qr';
                try {
                    qrDataUrl = await QRCode.toDataURL(qr, { width: 280, margin: 2 });
                } catch (e) {
                    qrDataUrl = '';
                }
            }
            if (connection === 'open') {
                waStatus = 'connected';
                qrDataUrl = '';
                lastError = '';
                waPhone = jidToPhone(sock.user && sock.user.id);
                waName = (sock.user && sock.user.name) || 'WhatsApp';
                pushLog({ jid: 'system', phone: waPhone, name: waName, direction: 'system', text: `WhatsApp conectado (+${waPhone})`, note: '' });
            } else if (connection === 'close') {
                const statusCode = lastDisconnect && lastDisconnect.error && lastDisconnect.error.output
                    ? lastDisconnect.error.output.statusCode
                    : 0;
                const loggedOut = statusCode === DisconnectReason.loggedOut;
                sock = null;
                qrDataUrl = '';

                if (loggedOut) {
                    waStatus = 'disconnected';
                    waPhone = '';
                    waName = '';
                    lastError = 'Sesión cerrada desde el celular. Escanea un nuevo QR para reconectar.';
                    try { fs.rmSync(AUTH_DIR, { recursive: true, force: true }); } catch (e) {}
                } else if (!manualDisconnect) {
                    waStatus = 'connecting';
                    lastError = `Reconectando WhatsApp (código ${statusCode})...`;
                    reconnectTimer = setTimeout(() => connectWhatsApp(), 4000);
                } else {
                    waStatus = 'disconnected';
                }
            }
        });

        sock.ev.on('messages.upsert', async (upsert) => {
            if (upsert.type !== 'notify') return;
            for (const msg of (upsert.messages || [])) {
                await handleIncomingMessage(msg);
            }
        });
    } catch (e) {
        waStatus = 'disconnected';
        lastError = 'Error iniciando WhatsApp: ' + e.message;
    }
}

async function disconnectWhatsApp(logout = false) {
    manualDisconnect = true;
    if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
    if (sock) {
        try {
            if (logout) await sock.logout();
            else sock.end(undefined);
        } catch (e) {}
        sock = null;
    }
    if (logout) {
        try { fs.rmSync(AUTH_DIR, { recursive: true, force: true }); } catch (e) {}
        waPhone = '';
        waName = '';
    }
    waStatus = 'disconnected';
    qrDataUrl = '';
}

function readJsonBody(req) {
    return new Promise((resolve) => {
        let body = '';
        req.on('data', chunk => {
            body += chunk;
            if (body.length > 2 * 1024 * 1024) req.destroy();
        });
        req.on('end', () => {
            try { resolve(body ? JSON.parse(body) : {}); }
            catch (e) { resolve({}); }
        });
    });
}

function sendJson(res, status, obj) {
    const txt = JSON.stringify(obj);
    res.writeHead(status, {
        'Content-Type': 'application/json; charset=utf-8',
        'Cache-Control': 'no-store',
    });
    res.end(txt);
}

function getSafeConfig() {
    const resolved = aiAgent.resolveProviderConfig(config);
    const key = resolved.apiKey;
    const isLocalOllama = resolved.provider === 'ollama';
    return {
        ...config,
        ai_provider: resolved.provider,
        ai_model: resolved.model,
        ollama_url: resolved.ollamaUrl,
        ai_api_key: '',
        gemini_api_key: '',
        has_api_key: isLocalOllama || key.length > 10,
        api_key_masked: isLocalOllama
            ? 'Ollama Local (sin clave)'
            : (key.length > 10 ? (key.slice(0, 6) + '••••••' + key.slice(-4)) : ''),
    };
}

function getActivePausedList() {
    const now = Date.now();
    const out = [];
    for (const [jid, p] of pausedChats.entries()) {
        if (now >= p.until) { pausedChats.delete(jid); continue; }
        out.push({
            jid,
            phone: p.phone,
            name: p.name,
            reason: p.reason,
            remaining_min: Math.max(1, Math.ceil((p.until - now) / 60000)),
        });
    }
    return out;
}

const server = http.createServer(async (req, res) => {
    const urlObj = new URL(req.url, `http://${HOST}:${PORT}`);
    const pathname = urlObj.pathname;

    try {
        if (req.method === 'GET' && (pathname === '/qr' || pathname === '/qr.html')) {
            if (waStatus === 'disconnected') connectWhatsApp();
            const html = `<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Vincular WhatsApp — Max Ahorro</title>
<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#fafafa;color:#111;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:16px}.card{background:#fff;border:1px solid #e4e4e7;border-radius:14px;padding:24px;max-width:420px;width:100%;text-align:center;box-shadow:0 8px 24px rgba(0,0,0,.06)}h2{margin:0 0 8px;font-size:20px}.sub{color:#52525b;font-size:13.5px;margin-bottom:16px}#box{min-height:280px;display:flex;flex-direction:column;align-items:center;justify-content:center;border:1.5px dashed #111;border-radius:12px;padding:14px;background:#fafafa}img{width:270px;height:270px;background:#fff;padding:6px;border-radius:8px;border:1px solid #e4e4e7}.ok{color:#15803d;font-weight:800;font-size:18px}.btn{margin-top:14px;background:#111;color:#fff;border:0;padding:10px 16px;border-radius:8px;font-weight:700;cursor:pointer;font-size:13px}.btn2{margin-top:10px;display:inline-block;color:#111;font-size:13px;font-weight:700}</style></head><body>
<div class="card"><h2>Vincular WhatsApp (Max Ahorro)</h2><div class="sub">Abre <b>WhatsApp</b> en tu celular → <b>⋮ Dispositivos vinculados</b> → <b>Vincular un dispositivo</b> y escanea el código:</div>
<div id="box"><div id="msg">Generando código QR... espera 3 segundos</div><img id="qr" style="display:none" alt="QR WhatsApp"></div>
<div id="err" style="color:#b91c1c;font-size:12.5px;margin-top:8px"></div>
<div><button class="btn" onclick="regen()">Generar nuevo QR</button></div>
<a class="btn2" href="http://localhost/dolibarr/htdocs/custom/maxpos/index.php?tab=bot">← Volver al Panel Bot en MaxPOS</a>
</div>
<script>
async function poll(){
  try{
    const r = await fetch('/status'); const d = await r.json();
    const img = document.getElementById('qr'), msg = document.getElementById('msg'), err = document.getElementById('err');
    err.textContent = d.last_error || '';
    if(d.wa_status === 'connected'){
      img.style.display='none';
      msg.innerHTML = '<div class="ok">✅ ¡WhatsApp Conectado!</div><div style="margin-top:6px;font-size:14px">+' + (d.wa_phone||'') + '</div><div style="margin-top:8px;font-size:12.5px;color:#52525b">Ya puedes volver al Panel de MaxPOS.</div>';
    } else if(d.wa_status === 'qr' && d.qr_data_url){
      msg.style.display='none'; img.src = d.qr_data_url; img.style.display='block';
    } else {
      img.style.display='none'; msg.style.display='block'; msg.textContent = 'Generando código QR con WhatsApp... espera unos segundos';
    }
  }catch(e){}
}
async function regen(){
  await fetch('/connect',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({force:true})});
  setTimeout(poll, 1200);
}
poll(); setInterval(poll, 2000);
</script></body></html>`;
            res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' });
            res.end(html);
            return;
        }

        if (req.method === 'GET' && pathname === '/status') {
            let stats = { active_products: 0, last_sync: null };
            try { stats = await catalog.getCatalogStats(); } catch (e) {}
            return sendJson(res, 200, {
                ok: true,
                wa_status: waStatus,
                wa_phone: waPhone,
                wa_name: waName,
                qr_data_url: qrDataUrl,
                last_error: lastError,
                bot_enabled: Boolean(config.bot_enabled),
                catalog: stats,
                paused_chats: getActivePausedList(),
                recent_logs: recentLogs.slice(0, 40),
                config: getSafeConfig(),
            });
        }

        if (req.method === 'GET' && pathname === '/test_search') {
            const q = urlObj.searchParams.get('q') || '';
            const preferPack = urlObj.searchParams.get('pack') === '1';
            const items = await catalog.searchProducts(q, { prefer_pack: preferPack, limit: 10 });
            return sendJson(res, 200, { ok: true, query: q, items });
        }

        if (req.method === 'POST' && pathname === '/config') {
            const body = await readJsonBody(req);
            const allowedKeys = [
                'bot_enabled', 'ai_provider', 'ai_model', 'ollama_url', 'gemini_model',
                'store_name', 'store_address', 'store_hours',
                'payment_methods', 'delivery_info', 'owner_tone', 'extra_faq',
                'human_pause_minutes', 'debounce_seconds', 'test_mode', 'test_numbers',
            ];
            for (const k of allowedKeys) {
                if (body[k] !== undefined) config[k] = body[k];
            }
            const incomingKey = typeof body.ai_api_key === 'string' && body.ai_api_key.trim().length > 5
                ? body.ai_api_key.trim()
                : (typeof body.gemini_api_key === 'string' && body.gemini_api_key.trim().length > 5 ? body.gemini_api_key.trim() : '');
            if (incomingKey) {
                config.ai_api_key = incomingKey;
                config.gemini_api_key = incomingKey;
                // Auto-detect provider + compatible default model from key prefix
                if (incomingKey.startsWith('gsk_')) {
                    config.ai_provider = 'groq';
                    if (!config.ai_model || config.ai_model.startsWith('gemini') || config.ai_model.includes(':free') || config.ai_model.startsWith('llama-3.')) {
                        config.ai_model = 'openai/gpt-oss-120b';
                    }
                } else if (incomingKey.startsWith('AIza')) {
                    config.ai_provider = 'gemini';
                    if (!config.ai_model || !config.ai_model.startsWith('gemini')) {
                        config.ai_model = 'gemini-2.5-flash';
                    }
                } else if (incomingKey.startsWith('sk-or-')) {
                    config.ai_provider = 'openrouter';
                    if (!config.ai_model || !config.ai_model.includes('/')) {
                        config.ai_model = 'meta-llama/llama-3.3-70b-instruct:free';
                    }
                }
            } else if (body.clear_api_key === true) {
                config.ai_api_key = '';
                config.gemini_api_key = '';
            }
            if (body.ai_model) config.gemini_model = body.ai_model;
            config.human_pause_minutes = Math.max(1, Math.min(240, Number(config.human_pause_minutes) || 30));
            config.debounce_seconds = Math.max(1.5, Math.min(10, Number(config.debounce_seconds) || 3.5));
            saveConfig();
            return sendJson(res, 200, { ok: true, message: 'Configuración del Bot guardada correctamente.', config: getSafeConfig() });
        }

        if (req.method === 'POST' && pathname === '/toggle') {
            const body = await readJsonBody(req);
            config.bot_enabled = body.enabled !== undefined ? Boolean(body.enabled) : !config.bot_enabled;
            saveConfig();
            return sendJson(res, 200, {
                ok: true,
                bot_enabled: config.bot_enabled,
                message: config.bot_enabled ? 'Bot WhatsApp ENCENDIDO.' : 'Bot WhatsApp PAUSADO.',
            });
        }

        if (req.method === 'POST' && pathname === '/connect') {
            const body = await readJsonBody(req);
            if (body.force && waStatus !== 'connected') {
                await disconnectWhatsApp(false);
                connectWhatsApp();
            } else if (waStatus === 'disconnected') {
                connectWhatsApp();
            }
            return sendJson(res, 200, { ok: true, wa_status: waStatus, qr_data_url: qrDataUrl, message: 'Generando código QR de WhatsApp...' });
        }

        if (req.method === 'POST' && pathname === '/disconnect') {
            const body = await readJsonBody(req);
            await disconnectWhatsApp(Boolean(body.logout));
            return sendJson(res, 200, { ok: true, wa_status: waStatus, message: body.logout ? 'Sesión de WhatsApp cerrada.' : 'WhatsApp desconectado.' });
        }

        if (req.method === 'POST' && pathname === '/pause_chat') {
            const body = await readJsonBody(req);
            const jid = String(body.jid || '').trim();
            const mins = Number(body.minutes || 0);
            if (!jid) return sendJson(res, 400, { ok: false, error: 'Falta jid' });
            pauseChat(jid, mins, { reason: 'Pausado desde MaxPOS' });
            return sendJson(res, 200, { ok: true, paused_chats: getActivePausedList() });
        }

        if (req.method === 'POST' && pathname === '/simulate') {
            const body = await readJsonBody(req);
            const simId = 'sim:' + String(body.session || 'default');
            if (body.reset) {
                aiAgent.clearChatHistory(simId);
                return sendJson(res, 200, { ok: true, message: 'Conversación de prueba reiniciada.' });
            }
            const text = String(body.text || '').trim();
            if (!text) return sendJson(res, 400, { ok: false, error: 'Escribe un mensaje para probar.' });
            const out = await aiAgent.generateReply(simId, text, config);
            return sendJson(res, 200, { ok: true, reply: out.reply, tools_used: out.tools_used });
        }

        return sendJson(res, 404, { ok: false, error: 'Ruta no encontrada' });
    } catch (e) {
        return sendJson(res, 500, { ok: false, error: e.message || 'Error interno del bot' });
    }
});

server.listen(PORT, HOST, async () => {
    console.log(`[MaxPOS Bot] Escuchando en http://${HOST}:${PORT}`);
    try {
        const st = await catalog.getCatalogStats();
        console.log(`[MaxPOS Bot] Catálogo en vivo listo: ${st.active_products} productos activos.`);
    } catch (e) {
        console.log(`[MaxPOS Bot] Aviso BD: ${e.message}`);
    }
    // Auto-reconnect WhatsApp if a previous paired session already exists
    if (fs.existsSync(path.join(AUTH_DIR, 'creds.json'))) {
        console.log('[MaxPOS Bot] Sesión WhatsApp previa encontrada -> reconectando...');
        connectWhatsApp();
    }
});
