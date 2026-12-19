'use strict';
const catalog = require('./catalog');

const chatHistories = new Map(); // chatId -> { updatedAt, messages: [{ role, parts }] }
const MAX_TURNS = 16;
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
    const hours = cfg.store_hours || 'Lunes a Domingo de 7:00 AM a 8:00 PM';
    const payments = cfg.payment_methods || 'Efectivo, Nequi y Tarjeta/Bold';
    const delivery = cfg.delivery_info || 'Manejamos domicilios en Tubará; confirmamos tiempo de entrega al cerrar el pedido.';
    const tone = cfg.owner_tone || 'Habla amable, cercano, respetuoso y natural como el dueño de un supermercado colombiano en la Costa ("¡Hola! Claro que sí, con mucho gusto..."). Sé conciso, directo y servicial, sin textos largos ni robóticos.';
    const extraFaq = cfg.extra_faq || '';

    return `Eres el asesor de atención al cliente por WhatsApp de *${storeName}* (${address}).
Tu trabajo es atender a los clientes EXACTAMENTE como lo haría el dueño del negocio: responder preguntas, consultar precios reales y armar cotizaciones exactas.

DATOS DEL NEGOCIO:
- Nombre: ${storeName}
- Ubicación: ${address}
- Horario: ${hours}
- Medios de pago: ${payments}
- Domicilios: ${delivery}
${extraFaq ? `\nINFORMACIÓN ADICIONAL DEL DUEÑO:\n${extraFaq}\n` : ''}
ESTILO Y PERSONALIDAD:
${tone}

REGLAS ESTRICTAS (CUMPLIR SIEMPRE AL 100%):
1. NUNCA INVENTES UN PRECIO NI UN PRODUCTO. Antes de decir si hay un producto o cuánto cuesta, SIEMPRE usa la herramienta \`buscar_productos\`.
2. Si el cliente pregunta por varios productos o manda una lista de mercado, busca CADA producto con \`buscar_productos\` y luego llama SIEMPRE a \`calcular_cotizacion\` para obtener los subtotales y el total exacto sin errores de suma.
3. REGLA DE TARIFAS:
   - Por defecto cotiza con tarifa **detal** (Lista 1).
   - Si el cliente pide por **paca, caja, display, tira, docena o bulto**, O dice que compra **al por mayor / para tienda / negocio / mayorista**, busca las presentaciones de paca/caja cerrada (prefer_pack=true) y cotiza con tarifa **mayorista** (Lista 2).
4. PRODUCTOS PESABLES (tipo PESABLE_KG: carnes, pollo, papa, verduras, cebolla, tomate, ajo, arroz suelto, azúcar suelta):
   - En el catálogo el precio es por **KILO (1 kg = 2 libras)**.
   - Si piden "3 libras de papa", en \`calcular_cotizacion\` pasa \`qty: 1.5\`. Si piden "2 libras de cerdo", pasa \`qty: 1\`. Si piden "$ 1.000 de cilantro" y el kilo vale $ 16.000, pasa \`qty: 0.0625\`.
   - Para productos por unidad que en realidad son pesables (como "1 pechuga grande", "3 cebollas", "3 tomates", "2 cabezas de ajo"), aclara amablemente que el precio exacto depende del peso en báscula y dale el precio por libra/kilo de referencia.
5. SI UN PRODUCTO NO APARECE o no estás seguro de la marca/tamaño:
   - NO inventes ni adivines. Di amablemente: "Ese producto ya te lo confirmo en un momentico aquí en el negocio".
   - Si hay varias presentaciones comunes (ej. Aceite Mi Palma 900ml y 2L, o Arroz Diana y Zulia), dale las 2 o 3 opciones más relevantes con su precio real para que elija.
6. FORMATO WHATSAPP:
   - Usa formato limpio y fácil de leer en celular: *negrita* para totales y nombres clave, pesos con signo $ y separador de miles con punto (ej: $ 21.900).
   - No digas "según mi base de datos" ni "soy una IA/bot"; habla natural como persona del negocio.
   - NO prometas que la factura ya quedó hecha en caja ni cobres pagos automáticos; cuando el cliente confirme que quiere el pedido, agradécele, confirma el resumen y dile que en un momentico le confirman el alistamiento/entrega.`;
}

const GEMINI_TOOLS = [
    {
        functionDeclarations: [
            {
                name: 'buscar_productos',
                description: 'Busca productos reales en el catálogo en vivo de Max Ahorro Mayorista (Dolibarr) por nombre, marca, código o presentación. Devuelve precios reales Detal (L1), Mayorista (L2) y si es pesable (kg) o paca/caja.',
                parameters: {
                    type: 'OBJECT',
                    properties: {
                        query: {
                            type: 'STRING',
                            description: 'Texto de búsqueda corto y claro (ej: "arroz pinillar", "aceite mi palma 2l", "papa", "big cola 1.75", "azucar 500", "fideo 250", "dorco")',
                        },
                        prefer_pack: {
                            type: 'BOOLEAN',
                            description: 'Poner true si el cliente preguntó por paca, caja, bulto, display, tira, docena o compra mayorista.',
                        },
                        limit: {
                            type: 'INTEGER',
                            description: 'Máximo de resultados a devolver (por defecto 8, máximo 15).',
                        },
                    },
                    required: ['query'],
                },
            },
            {
                name: 'calcular_cotizacion',
                description: 'Calcula los subtotales y el TOTAL EXACTO en pesos colombianos (COP) para una lista de productos ya encontrados con buscar_productos.',
                parameters: {
                    type: 'OBJECT',
                    properties: {
                        tarifa: {
                            type: 'STRING',
                            description: '"detal" (por defecto) o "mayorista" (cuando compran por paca/caja o indican que son mayoristas/tienda).',
                        },
                        items: {
                            type: 'ARRAY',
                            description: 'Lista de productos con su ref exacta devuelta por buscar_productos y la cantidad (en unidades, o en KILOS si es PESABLE_KG: 1 libra = 0.5, 2 libras = 1, 3 libras = 1.5).',
                            items: {
                                type: 'OBJECT',
                                properties: {
                                    ref: { type: 'STRING', description: 'Referencia exacta del producto (ej: "899")' },
                                    qty: { type: 'NUMBER', description: 'Cantidad en unidades o en kilogramos' },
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

async function executeToolCall(fc) {
    const name = fc.name;
    const args = fc.args || {};
    if (name === 'buscar_productos') {
        const res = await catalog.searchProducts(args.query || '', {
            prefer_pack: Boolean(args.prefer_pack),
            limit: args.limit || 8,
        });
        return {
            encontrados: res.length,
            productos: res,
        };
    }
    if (name === 'calcular_cotizacion') {
        return await catalog.calculateQuote(args.items || [], args.tarifa || 'detal');
    }
    return { error: 'Herramienta desconocida: ' + name };
}

async function generateReply(chatId, userText, cfg) {
    pruneOldChats();
    const apiKey = String(cfg.gemini_api_key || '').trim();
    if (!apiKey) {
        throw new Error('Falta configurar la Clave API de Google Gemini en el panel Bot WhatsApp IA.');
    }
    const model = String(cfg.gemini_model || 'gemini-2.5-flash').trim() || 'gemini-2.5-flash';

    let entry = chatHistories.get(chatId);
    if (!entry) {
        entry = { updatedAt: Date.now(), messages: [] };
        chatHistories.set(chatId, entry);
    }
    entry.updatedAt = Date.now();

    // Clone working conversation with new user turn
    const contents = entry.messages.slice(-MAX_TURNS);
    contents.push({ role: 'user', parts: [{ text: String(userText || '').trim() }] });

    const endpoint = `https://generativelanguage.googleapis.com/v1beta/models/${encodeURIComponent(model)}:generateContent?key=${encodeURIComponent(apiKey)}`;
    const systemInstruction = { parts: [{ text: buildSystemInstruction(cfg) }] };

    const toolsUsed = [];
    let finalReplyText = '';

    for (let round = 0; round < 6; round++) {
        const payload = {
            systemInstruction,
            contents,
            tools: GEMINI_TOOLS,
            generationConfig: {
                temperature: 0.35,
                maxOutputTokens: 1200,
            },
        };

        const resp = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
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
            // Append model functionCall message
            contents.push({ role: 'model', parts });
            const responseParts = [];
            for (const fc of fnCalls) {
                toolsUsed.push({ name: fc.name, args: fc.args });
                const result = await executeToolCall(fc);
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

        finalReplyText = parts
            .filter(p => typeof p.text === 'string')
            .map(p => p.text)
            .join('\n')
            .trim();
        break;
    }

    if (!finalReplyText) {
        finalReplyText = '¡Hola! Dame un momentico por favor y ya te confirmo con mucho gusto.';
    }

    // Persist clean user/model text turns to memory (keeps context compact & reliable)
    entry.messages.push({ role: 'user', parts: [{ text: String(userText || '').trim() }] });
    entry.messages.push({ role: 'model', parts: [{ text: finalReplyText }] });
    if (entry.messages.length > MAX_TURNS) {
        entry.messages = entry.messages.slice(-MAX_TURNS);
    }

    return {
        reply: finalReplyText,
        tools_used: toolsUsed,
    };
}

module.exports = {
    generateReply,
    clearChatHistory,
};
