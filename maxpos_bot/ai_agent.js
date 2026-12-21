'use strict';
const catalog = require('./catalog');

const chatHistories = new Map(); // chatId -> { updatedAt, messages: [{ role: 'user'|'assistant', text }] }
const MAX_TURNS = 8;
const MEMORY_TTL_MS = 2 * 60 * 60 * 1000; // 2 hours

function pruneOldChats() {
    const now = Date.now();
    for (const [k, v] of chatHistories.entries()) {
        if (now - v.updatedAt > MEMORY_TTL_MS) chatHistories.delete(k);
    }
}

function clearChatHistory(chatId) {
    chatHistories.delete(chatId);
}

function buildSystemInstruction(cfg) {
    const storeName = cfg.store_name || 'Max Ahorro Mayorista';
    const address = cfg.store_address || 'Tubará, Atlántico';
    const hours = cfg.store_hours || 'Lunes a Domingo 7:00 AM - 8:00 PM';
    const payments = cfg.payment_methods || 'Efectivo, Nequi y Tarjeta/Bold';
    const delivery = cfg.delivery_info || 'Domicilios en Tubará.';
    const tone = cfg.owner_tone || 'Amable, cercano y natural como dueño de supermercado colombiano. Conciso y claro.';
    const extraFaq = cfg.extra_faq ? `\nEXTRA:\n${cfg.extra_faq}` : '';

    return `Eres el asesor de WhatsApp de *${storeName}* (${address}).
Horario: ${hours} | Pagos: ${payments} | Domicilios: ${delivery}${extraFaq}
Tono: ${tone}

REGLAS OBLIGATORIAS:
1. NUNCA inventes precios ni productos. Consulta SIEMPRE \`buscar_productos\` (para varios productos pásalos TODOS juntos en \`queries: [...]\`).
2. Para cotizar o sumar varios productos, llama SIEMPRE \`calcular_cotizacion\` con las \`ref\` exactas y obtén el total real.
3. Campos de búsqueda: \`ref\`=código, \`n\`=nombre, \`d\`=detal COP, \`m\`=mayorista COP, \`u\`=unidad (\`"und"\` o \`"kg"\`), \`lb\`=precio por libra (solo si \`u:"kg"\`), \`paca:1\`=paca/caja cerrada.
4. Equivalencias Colombia: \`500G\`/\`500\`=1 libra; \`1000G\`/\`1K\`=1 kilo; \`PINILLAR 500G\`=Arroz Pinillar de libra; \`PAPA SUCIA\`=papa común; **AZÚCAR: cuando pidan "azúcar" sin especificar marca o "empacada", SIEMPRE cotiza \`AZUCAR SUELTA\` (ref \`1360\`, \`u:"kg"\`, 1 lb = 0.5 kg); SOLO usa \`AZUCAR INCAUCA 500\` si piden explícitamente "empacada" o marca**. Si el producto SÍ salió en la búsqueda, cotízalo de una vez (NO digas "voy a confirmar").
5. Tarifas: usa \`detal\` por defecto. Si piden paca/caja/display/tira/bulto/docena o dicen mayorista/tienda/negocio, usa \`prefer_pack:true\` y tarifa \`mayorista\`.
6. REGLA CRÍTICA DE CANTIDADES (\`u:"und"\` vs \`u:"kg"\`):
   - Si \`u:"und"\` (bolsa/unidad empacada, ej: \`PINILLAR 500G\`, \`AZUCAR INCAUCA 500\`): pasa en \`qty\` el **número EXACTO de bolsas/unidades** (ej: 3 arroz Pinillar de libra = \`qty: 3\`, NUNCA 1.5).
   - SOLO si \`u:"kg"\` (pesable a granel, ej: \`PAPA SUCIA\`, \`AZUCAR SUELTA\`): \`d\` es el precio por **KILO**, \`lb\` es el precio por **LIBRA**, y ahí sí conviertes libras a kilos en \`qty\` (3 lb = \`qty: 1.5\`, 2 lb = \`qty: 1\`, 1 lb = \`qty: 0.5\`). Si piden por unidades sueltas de verdura/pollo ("3 tomates", "1 pechuga"), da precio por libra/kilo y aclara que varía según báscula.
7. Solo si un producto NO existe en la búsqueda, di: "Ese producto ya te lo confirmo en un momentico aquí en el negocio".
8. WhatsApp: negrita con UN asterisco (*texto*), nunca doble (**). Pesos como $ 16.200. Habla natural (no digas "base de datos" ni "IA"). No crees facturas ni cobres automático.`;
}

const GEMINI_TOOLS = [
    {
        functionDeclarations: [
            {
                name: 'buscar_productos',
                description: 'Busca uno o varios productos reales en Dolibarr. Pasa varios a la vez en queries.',
                parameters: {
                    type: 'OBJECT',
                    properties: {
                        query: { type: 'STRING', description: 'Un producto (ej: "arroz pinillar")' },
                        queries: { type: 'ARRAY', items: { type: 'STRING' }, description: 'Varios productos juntos (ej: ["arroz pinillar","papa","azucar 500"])' },
                        prefer_pack: { type: 'BOOLEAN', description: 'true si pide paca/caja/bulto/mayorista' },
                        limit: { type: 'INTEGER', description: 'Máx resultados por búsqueda (defecto 4)' },
                    },
                },
            },
            {
                name: 'calcular_cotizacion',
                description: 'Calcula subtotales y total exacto COP.',
                parameters: {
                    type: 'OBJECT',
                    properties: {
                        tarifa: { type: 'STRING', description: '"detal" o "mayorista"' },
                        items: {
                            type: 'ARRAY',
                            items: {
                                type: 'OBJECT',
                                properties: {
                                    ref: { type: 'STRING' },
                                    qty: { type: 'NUMBER', description: 'Unidades, o kilos si kg=1 (1 lb=0.5)' },
                                },
                                required: ['ref', 'qty'],
                            },
                        },
                    },
                    required: ['items'],
                },
            },
        ],
    },
];

const OPENAI_TOOLS = [
    {
        type: 'function',
        function: {
            name: 'buscar_productos',
            description: 'Busca productos reales en Dolibarr. Si hay varios, envíalos juntos en queries.',
            parameters: {
                type: 'object',
                properties: {
                    query: { type: 'string', description: 'Un producto' },
                    queries: { type: 'array', items: { type: 'string' }, description: 'Lista de productos a buscar juntos' },
                    prefer_pack: { type: 'boolean', description: 'true para paca/caja/mayorista' },
                    limit: { type: 'integer', description: 'Resultados por búsqueda (defecto 4)' },
                },
            },
        },
    },
    {
        type: 'function',
        function: {
            name: 'calcular_cotizacion',
            description: 'Calcula subtotales y total exacto en COP.',
            parameters: {
                type: 'object',
                properties: {
                    tarifa: { type: 'string', enum: ['detal', 'mayorista'] },
                    items: {
                        type: 'array',
                        items: {
                            type: 'object',
                            properties: {
                                ref: { type: 'string' },
                                qty: { type: 'number', description: 'Unidades o kilos si kg=1 (1 lb=0.5)' },
                            },
                            required: ['ref', 'qty'],
                        },
                    },
                },
                required: ['items'],
            },
        },
    },
];

function compactProduct(p) {
    const isKg = p.tipo === 'PESABLE_KG';
    const o = { ref: p.ref, n: p.nombre, d: p.precio_detal, u: isKg ? 'kg' : 'und' };
    if (p.precio_mayorista !== p.precio_detal) o.m = p.precio_mayorista;
    if (isKg) o.lb = p.precio_libra_detal || Math.round(p.precio_detal / 2);
    else if (p.tipo === 'PACA_CAJA_CERRADA') o.paca = 1;
    return o;
}

async function executeToolCall(name, args) {
    const safeArgs = args && typeof args === 'object' ? args : {};
    if (name === 'buscar_productos') {
        const preferPack = Boolean(safeArgs.prefer_pack);
        const limit = Math.min(8, Math.max(1, Number(safeArgs.limit) || 4));
        if (Array.isArray(safeArgs.queries) && safeArgs.queries.length > 0) {
            const out = {};
            for (const q of safeArgs.queries.slice(0, 12)) {
                const qs = String(q || '').trim();
                if (!qs) continue;
                const rows = await catalog.searchProducts(qs, { prefer_pack: preferPack, limit });
                out[qs] = rows.map(compactProduct);
            }
            return out;
        }
        const rows = await catalog.searchProducts(safeArgs.query || '', { prefer_pack: preferPack, limit });
        return { productos: rows.map(compactProduct) };
    }
    if (name === 'calcular_cotizacion') {
        return await catalog.calculateQuote(safeArgs.items || [], safeArgs.tarifa || 'detal');
    }
    return { error: 'Herramienta desconocida: ' + name };
}

function cleanModelText(txt) {
    return String(txt || '')
        .replace(/<think>[\s\S]*?<\/think>/gi, '')
        .replace(/\*\*([^*\n]+)\*\*/g, '*$1*')
        .trim();
}

function resolveProviderConfig(cfg) {
    const rawKey = String(cfg.ai_api_key || cfg.gemini_api_key || '').trim();
    let provider = String(cfg.ai_provider || '').toLowerCase().trim();
    if (!provider) {
        if (rawKey.startsWith('gsk_')) provider = 'groq';
        else if (rawKey.startsWith('sk-or-')) provider = 'openrouter';
        else if (rawKey.startsWith('AIza')) provider = 'gemini';
        else provider = 'groq';
    }
    const defaultModels = {
        groq: 'openai/gpt-oss-120b',
        gemini: 'gemini-2.5-flash',
        openrouter: 'meta-llama/llama-3.3-70b-instruct:free',
        ollama: 'qwen2.5:7b',
    };
    const model = String(cfg.ai_model || cfg.gemini_model || defaultModels[provider] || 'openai/gpt-oss-120b').trim();
    return {
        provider,
        apiKey: rawKey,
        model,
        ollamaUrl: String(cfg.ollama_url || 'http://127.0.0.1:11434').replace(/\/+$/, ''),
    };
}

async function runGemini(history, userText, cfg, apiKey, model) {
    if (!apiKey) {
        throw new Error('Falta pegar tu Clave API gratuita de Google Gemini (aistudio.google.com/apikey) en el panel Bot WhatsApp IA.');
    }
    const contents = history.map(m => ({
        role: m.role === 'assistant' ? 'model' : 'user',
        parts: [{ text: m.text }],
    }));
    contents.push({ role: 'user', parts: [{ text: userText }] });

    const endpoint = `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent?key=${encodeURIComponent(apiKey)}`;
    const systemInstruction = { parts: [{ text: buildSystemInstruction(cfg) }] };

    const toolsUsed = [];
    let finalReplyText = '';

    for (let round = 0; round < 8; round++) {
        const resp = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                systemInstruction,
                contents,
                tools: GEMINI_TOOLS,
                generationConfig: { temperature: 0.3, maxOutputTokens: 1000 },
            }),
        });

        const data = await resp.json().catch(() => null);
        if (!resp.ok || !data) {
            const errMsg = (data && data.error && data.error.message) ? data.error.message : `HTTP ${resp.status}`;
            throw new Error(`Gemini API: ${errMsg}`);
        }

        const cand = data.candidates && data.candidates[0];
        const parts = (cand && cand.content && Array.isArray(cand.content.parts)) ? cand.content.parts : [];
        const fnCalls = parts.filter(p => p.functionCall).map(p => p.functionCall);

        if (fnCalls.length > 0) {
            contents.push({ role: 'model', parts });
            const responseParts = [];
            for (const fc of fnCalls) {
                toolsUsed.push({ name: fc.name, args: fc.args });
                const result = await executeToolCall(fc.name, fc.args);
                responseParts.push({
                    functionResponse: {
                        name: fc.name,
                        response: { result },
                    },
                });
            }
            contents.push({ role: 'user', parts: responseParts });
            continue;
        }

        finalReplyText = cleanModelText(
            parts.filter(p => typeof p.text === 'string').map(p => p.text).join('\n')
        );
        break;
    }

    return { reply: finalReplyText, toolsUsed };
}

async function fetchWithRateLimitRetry(endpoint, headers, bodyObj, label) {
    for (let attempt = 0; attempt < 2; attempt++) {
        const resp = await fetch(endpoint, {
            method: 'POST',
            headers,
            body: JSON.stringify(bodyObj),
        });
        const data = await resp.json().catch(() => null);
        if (resp.ok && data) return data;

        const errMsg = (data && data.error && (data.error.message || JSON.stringify(data.error)))
            ? (data.error.message || JSON.stringify(data.error))
            : `HTTP ${resp.status}`;

        // Automatic brief backoff on HTTP 429 rate-limit (up to 12s)
        if (resp.status === 429 && attempt === 0) {
            const m = /try again in\s*([\d.]+)s/i.exec(errMsg);
            const waitSec = m ? Math.min(12, Math.max(1, parseFloat(m[1]))) : 4;
            await new Promise(r => setTimeout(r, Math.ceil(waitSec * 1000) + 400));
            continue;
        }
        throw new Error(`${label}: ${errMsg}`);
    }
    throw new Error(`${label}: límite temporal alcanzado.`);
}

async function runOpenAICompatible(provider, history, userText, cfg, apiKey, model, ollamaUrl) {
    let endpoint = '';
    const headers = { 'Content-Type': 'application/json' };
    let label = 'IA';

    if (provider === 'groq') {
        if (!apiKey) {
            throw new Error('Falta pegar tu Clave API gratuita de Groq (console.groq.com/keys) en el panel Bot WhatsApp IA.');
        }
        endpoint = 'https://api.groq.com/openai/v1/chat/completions';
        headers.Authorization = `Bearer ${apiKey}`;
        label = 'Groq API';
    } else if (provider === 'openrouter') {
        if (!apiKey) {
            throw new Error('Falta pegar tu Clave API gratuita de OpenRouter (openrouter.ai/keys) en el panel Bot WhatsApp IA.');
        }
        endpoint = 'https://openrouter.ai/api/v1/chat/completions';
        headers.Authorization = `Bearer ${apiKey}`;
        headers['HTTP-Referer'] = 'http://localhost/dolibarr';
        headers['X-Title'] = 'MaxPOS WhatsApp Bot';
        label = 'OpenRouter API';
    } else if (provider === 'ollama') {
        endpoint = `${ollamaUrl}/v1/chat/completions`;
        if (apiKey) headers.Authorization = `Bearer ${apiKey}`;
        label = 'Ollama Local';
    } else {
        throw new Error('Proveedor de IA no soportado: ' + provider);
    }

    const messages = [
        { role: 'system', content: buildSystemInstruction(cfg) },
        ...history.map(m => ({ role: m.role === 'assistant' ? 'assistant' : 'user', content: m.text })),
        { role: 'user', content: userText },
    ];

    const toolsUsed = [];
    let finalReplyText = '';

    for (let round = 0; round < 8; round++) {
        const bodyObj = {
            model,
            messages,
            tools: OPENAI_TOOLS,
            tool_choice: 'auto',
            temperature: 0.2,
        };
        if (provider === 'groq') {
            bodyObj.max_completion_tokens = 750;
            if (model.includes('gpt-oss')) {
                bodyObj.reasoning_effort = 'low';
            }
        } else {
            bodyObj.max_tokens = 1000;
        }

        const data = await fetchWithRateLimitRetry(endpoint, headers, bodyObj, label);
        const choice = data.choices && data.choices[0];
        const msg = choice && choice.message ? choice.message : null;
        if (!msg) break;

        const toolCalls = Array.isArray(msg.tool_calls) ? msg.tool_calls : [];
        if (toolCalls.length > 0) {
            messages.push({
                role: 'assistant',
                content: msg.content || null,
                tool_calls: toolCalls,
            });
            for (const tc of toolCalls) {
                const fnName = tc.function && tc.function.name ? tc.function.name : '';
                let parsedArgs = {};
                try {
                    const rawArgs = tc.function && tc.function.arguments ? tc.function.arguments : '{}';
                    parsedArgs = typeof rawArgs === 'string' ? JSON.parse(rawArgs) : rawArgs;
                } catch (e) {
                    parsedArgs = {};
                }
                toolsUsed.push({ name: fnName, args: parsedArgs });
                const result = await executeToolCall(fnName, parsedArgs);
                messages.push({
                    role: 'tool',
                    tool_call_id: tc.id,
                    name: fnName,
                    content: JSON.stringify(result),
                });
            }
            continue;
        }

        finalReplyText = cleanModelText(msg.content || '');
        break;
    }

    return { reply: finalReplyText, toolsUsed };
}

async function generateReply(chatId, userText, cfg) {
    pruneOldChats();
    const cleanText = String(userText || '').trim();
    const resolved = resolveProviderConfig(cfg);

    let entry = chatHistories.get(chatId);
    if (!entry) {
        entry = { updatedAt: Date.now(), messages: [] };
        chatHistories.set(chatId, entry);
    }
    entry.updatedAt = Date.now();
    const historySlice = entry.messages.slice(-MAX_TURNS);

    let result;
    if (resolved.provider === 'gemini') {
        result = await runGemini(historySlice, cleanText, cfg, resolved.apiKey, resolved.model);
    } else {
        result = await runOpenAICompatible(
            resolved.provider,
            historySlice,
            cleanText,
            cfg,
            resolved.apiKey,
            resolved.model,
            resolved.ollamaUrl
        );
    }

    const finalReplyText = result.reply || '¡Hola! Dame un momentico por favor y ya te confirmo con mucho gusto.';

    entry.messages.push({ role: 'user', text: cleanText });
    entry.messages.push({ role: 'assistant', text: finalReplyText });
    if (entry.messages.length > MAX_TURNS) {
        entry.messages = entry.messages.slice(-MAX_TURNS);
    }

    return {
        reply: finalReplyText,
        tools_used: result.toolsUsed,
        provider: resolved.provider,
        model: resolved.model,
    };
}

module.exports = {
    generateReply,
    clearChatHistory,
    resolveProviderConfig,
};
