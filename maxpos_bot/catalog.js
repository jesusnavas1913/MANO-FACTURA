'use strict';
const mysql = require('mysql2/promise');

const DB_CONFIG = {
    host: process.env.DB_HOST || '127.0.0.1',
    port: Number(process.env.DB_PORT || 3307),
    user: process.env.DB_USER || 'root',
    password: process.env.DB_PASS !== undefined ? process.env.DB_PASS : '',
    database: process.env.DB_NAME || 'dolibarr',
    waitForConnections: true,
    connectionLimit: 5,
    charset: 'utf8mb4',
};

let pool = null;
let catalogCache = [];
let catalogByRef = new Map();
let tokenDocFreq = new Map(); // IDF weighting so brand names beat generic words
let lastRefreshAt = 0;
const CACHE_TTL_MS = 30000; // 30 seconds live sync with Dolibarr

function getPool() {
    if (!pool) pool = mysql.createPool(DB_CONFIG);
    return pool;
}

function norm(s) {
    return String(s || '')
        .toUpperCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^A-Z0-9.]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function isPackLabel(n) {
    if (/\b(PACA|CAJA|CJA|PCA|BULTO|BTO|DISPLAY|DISP|DSP|TIRA|DOCENA|RISTRA|EXHIBIDOR)\b/.test(n)) return true;
    if (/\bX\s*(6|8|9|10|12|14|15|16|18|20|21|24|25|30|32|36|40|48|50|72|96|100)\b(?!\s*(G|GR|GM|GMS|ML|L|LT|KG|KL|K|LB|OZ|M|MT|MTS))/.test(n)) return true;
    return false;
}

async function refreshCatalog(force = false) {
    const now = Date.now();
    if (!force && catalogCache.length > 0 && (now - lastRefreshAt) < CACHE_TTL_MS) {
        return catalogCache;
    }
    const db = getPool();
    const sql = `
        SELECT p.rowid AS id, p.ref, p.barcode, p.label, p.tva_tx, p.fk_unit,
               p.price_ttc AS detal_ttc,
               COALESCE(ps.reel, 0) AS stock,
               (SELECT pp.price_ttc
                  FROM llx_product_price pp
                 WHERE pp.fk_product = p.rowid AND pp.price_level = 2
                 ORDER BY pp.date_price DESC, pp.rowid DESC LIMIT 1) AS mayorista_ttc
          FROM llx_product p
          LEFT JOIN llx_product_stock ps ON ps.fk_product = p.rowid AND ps.fk_entrepot = 1
         WHERE p.tosell = 1
         ORDER BY p.label ASC
    `;
    const [rows] = await db.query(sql);
    const list = [];
    const byRef = new Map();
    for (const r of rows) {
        const detal = Math.round(Number(r.detal_ttc) || 0);
        const may = r.mayorista_ttc != null && Number(r.mayorista_ttc) > 0
            ? Math.round(Number(r.mayorista_ttc))
            : detal;
        const n = norm(r.label);
        const isKg = Number(r.fk_unit) === 2;
        const item = {
            id: Number(r.id),
            ref: String(r.ref || ''),
            barcode: String(r.barcode || ''),
            label: String(r.label || ''),
            norm: n,
            is_kg: isKg,
            is_pack: isPackLabel(n),
            iva: Math.round(Number(r.tva_tx) || 0),
            detal_ttc: detal,
            mayorista_ttc: may,
            stock: Math.round((Number(r.stock) || 0) * 1000) / 1000,
        };
        list.push(item);
        byRef.set(item.ref, item);
    }
    const df = new Map();
    for (const item of list) {
        const uniq = new Set(item.norm.split(' ').filter(t => t.length >= 2));
        for (const t of uniq) df.set(t, (df.get(t) || 0) + 1);
    }
    catalogCache = list;
    catalogByRef = byRef;
    tokenDocFreq = df;
    lastRefreshAt = now;
    return catalogCache;
}

const SYNONYMS = {
    'LIBRA': ['500', '500G', '500GR'],
    'LB': ['500', '500G', '500GR'],
    'KILO': ['1000', '1000G', '1K', '1KG'],
    'KL': ['1000', '1000G', '1K', '1KG'],
    'KG': ['1000', '1000G', '1K', '1KG'],
    'LITRO': ['900', '900ML', '1000', '1000ML', '1L', '1.1L', '1100', 'LITRO'],
    'LT': ['900', '900ML', '1000', '1L', '1.1L', '1100'],
    'L': ['900ML', '1000ML', '1L', '1.1L'],
    '2L': ['2L', '2000', '2000ML'],
    '3L': ['3L', '3000', '3000ML'],
    '1.75': ['1.7', '1.7L', '1.75'],
    '1.75L': ['1.7', '1.7L', '1.75'],
    '1.7': ['1.7', '1.7L', '1.75'],
    '1.5': ['1.5', '1.5L'],
    '2.5': ['2.5', '2.5L'],
    '400': ['400', '400ML', '0.4'],
    'PRESTOBARBA': ['PRESTOBARBA', 'PRESTOBARBAS', 'DORCO', 'GILLETTE', 'GILETTE', 'SCHICK', 'SHICK'],
    'AFEITADORA': ['DORCO', 'GILLETTE', 'GILETTE', 'SCHICK', 'SHICK'],
    'RASTRILLO': ['DORCO', 'GILLETTE', 'GILETTE', 'SCHICK', 'SHICK'],
    'GASEOSA': ['COCACOLA', 'POSTOBON', 'BIGCOLA', 'BIGKOLA', 'PEPSI', 'KOLA'],
    'COCA': ['COCACOLA', 'COCA'],
    'COLA': ['COCACOLA', 'BIGCOLA', 'BIGKOLA', 'KOLA'],
    'BIG': ['BIGCOLA', 'BIGKOLA', 'BIG'],
    'ESPAGUETI': ['ESPAGUETI', 'ESPAGUETTI'],
    'PASTA': ['ESPAGUETI', 'FIDEO', 'MACARRON', 'TORNILLO', 'CONCHA'],
    'FIDEOS': ['FIDEO', 'FIDEOS'],
    'ARVEJA': ['ARVEJA', 'ALVERJA'],
    'ALVERJA': ['ARVEJA', 'ALVERJA'],
    'GALLETA': ['GALLETA', 'GALLETAS', 'SALTIN', 'DUCALES', 'OREO'],
    'GALLETAS': ['GALLETA', 'GALLETAS', 'SALTIN', 'DUCALES'],
    'SODA': ['SALTIN', 'SALTINA', 'SALADITAS', 'SODA'],
    'MANTEQUILLA': ['GUSTOSITA', 'MANTEQUILLA', 'RAMA', 'MARGARINA', 'LA FINA'],
    'CREMA': ['CREMA', 'COLGATE', 'FORTIDENT'],
    'DENTAL': ['COLGATE', 'FORTIDENT'],
    'JABON': ['JABON', 'LACK', 'PALMOLIVE', 'PROTEX', 'DOVE', 'UNICO', 'DERSA', 'ORO', 'PURO', 'COCO'],
    'BANO': ['LACK', 'PALMOLIVE', 'PROTEX', 'DOVE', 'TOCADOR', 'MIO'],
    'DETERGENTE': ['DETERGENTE', 'FAB', '3D', 'DERSA', 'ARIEL', 'AK1', 'SUPER B'],
    'BLANQUEADOR': ['CLOROX', 'BLANCOX', 'BLX', 'BLANQUEADOR'],
    'CLORO': ['CLOROX', 'BLANCOX', 'CLORO'],
    'HIGIENICO': ['HIGIENICO', 'FAMILIA', 'SCOTT', 'PAPAEL', 'PAPEL'],
    'PANAL': ['WINNY', 'HUGGIES'],
    'PANALES': ['WINNY', 'HUGGIES'],
    'TOALLA': ['NOSOTRAS', 'TOALLA', 'TOALLAS', 'STAYFREE', 'ANGELA'],
    'TOALLAS': ['NOSOTRAS', 'TOALLA', 'TOALLAS', 'STAYFREE'],
    'CARNE': ['MOLIDA', 'CERDO', 'LOMO', 'PULPA', 'COSTILLA', 'RES', 'PECHUGA', 'POLLO'],
    'POLLO': ['PECHUGA', 'POLLO', 'BUCANERO', 'PURO POLLO'],
    'PACA': ['X 25', 'X25', 'X 24', 'X24', 'X 12', 'X12', 'X 20', 'X20', 'X 8', 'X8', 'X 15', 'X15', 'X 48', 'X48', 'X 50', 'X50', 'PACA', 'CAJA'],
    'CAJA': ['CAJA', 'X 24', 'X 12', 'X 6', 'X 9', 'X 32', 'X 40', 'X 48', 'X 50'],
    'BULTO': ['BULTO', '45K', '50', '40K', '25'],
    'MEDIANO': ['250', '250G', '400', '500'],
    'GRANDE': ['1000', '1000G', '500', '425', 'GRANDE', 'GDE', '2.5'],
    'PEQUENO': ['90', '125', '155', '200', '250', 'PEQ'],
    'SUELTO': ['SUELTO', 'SUELTA'],
};

const STOP = new Set(['DE', 'DEL', 'LA', 'LAS', 'EL', 'LOS', 'UN', 'UNA', 'CON', 'SIN', 'PARA', 'POR', 'EN', 'Y', 'O', 'AL', 'QUE', 'ME', 'HAY', 'TIENE', 'TIENES', 'VALE', 'CUESTA', 'PRECIO']);

async function searchProducts(query, opts = {}) {
    await refreshCatalog();
    const raw = String(query || '').trim();
    if (!raw) return [];
    const limit = Math.min(20, Math.max(1, Number(opts.limit) || 10));
    const preferPack = Boolean(opts.prefer_pack);

    // 1. Exact ref or barcode
    if (catalogByRef.has(raw)) {
        return [formatProductForAI(catalogByRef.get(raw))];
    }
    const exactBc = catalogCache.find(p => p.barcode === raw);
    if (exactBc) {
        return [formatProductForAI(exactBc)];
    }

    const nq = norm(raw);
    const rawTokens = nq.split(' ').filter(t => t.length >= 2 && !STOP.has(t));
    if (!rawTokens.length) return [];

    // Also create joined bigram forms for brands like "BIG COLA" -> "BIGCOLA"
    const joinedQuery = rawTokens.join('');
    const wantsPack = preferPack || /\b(PACA|CAJA|BULTO|DISPLAY|TIRA|DOCENA|RISTRA|MAYORISTA|POR MAYOR|X\s*\d+)\b/.test(nq);
    const totalDocs = Math.max(1, catalogCache.length);

    function idfWeight(tok) {
        const df = tokenDocFreq.get(tok) || 2;
        return Math.log(totalDocs / df) + 1.2; // Rare brand ~7.5, generic word ~4.2
    }

    const scored = [];
    for (const p of catalogCache) {
        let score = 0;
        let matchedTokens = 0;
        const pWords = p.norm.split(' ');
        const pWordSet = new Set(pWords);
        const pCompact = p.norm.replace(/\s+/g, '');

        // Direct substring, prefix, or joined brand boost
        if (p.norm.startsWith(nq)) score += 26;
        else if (p.norm.includes(nq)) score += 18;
        else if (joinedQuery.length >= 6 && pCompact.includes(joinedQuery)) score += 16;

        for (const tok of rawTokens) {
            const w = idfWeight(tok);
            if (pWordSet.has(tok)) {
                score += w * 1.9 + (pWords[0] === tok ? 4 : 0);
                matchedTokens++;
                continue;
            }
            if (p.norm.includes(tok)) {
                // Only award strong substring score for joined brands/numbers (>= 4 chars) or word prefix
                const isWordPrefix = pWords.some(pw => pw.startsWith(tok));
                score += w * (isWordPrefix ? 1.35 : 0.9);
                matchedTokens++;
                continue;
            }
            // Check synonyms (lower weight if generic, higher if specific size/brand)
            const syns = SYNONYMS[tok];
            if (syns) {
                let synHit = false;
                for (const sy of syns) {
                    if (p.norm.includes(sy)) {
                        score += w * 1.15;
                        matchedTokens++;
                        synHit = true;
                        break;
                    }
                }
                if (synHit) continue;
            }
            // Prefix stem match (e.g. CEBOLLAS -> CEBOLLA, TOMATES -> TOMATE)
            if (tok.length >= 5) {
                const stem = tok.slice(0, tok.length - 1);
                if (p.norm.includes(stem)) {
                    score += w * 1.3;
                    matchedTokens++;
                    continue;
                }
            }
        }

        if (matchedTokens === 0 || score < 5) continue;

        // Strong bonus for matching ALL query tokens
        if (matchedTokens === rawTokens.length) score += 12;

        // Pack vs unit alignment
        if (wantsPack && p.is_pack) score += 6;
        if (!wantsPack && !p.is_pack) score += 3;

        scored.push({ score, matchedTokens, p });
    }

    scored.sort((a, b) => b.score - a.score || b.matchedTokens - a.matchedTokens || a.p.label.length - b.p.label.length);
    return scored.slice(0, limit).map(s => formatProductForAI(s.p));
}

function formatProductForAI(p) {
    const out = {
        ref: p.ref,
        nombre: p.label,
        tipo: p.is_kg ? 'PESABLE_KG' : (p.is_pack ? 'PACA_CAJA_CERRADA' : 'UNIDAD'),
        precio_detal: p.detal_ttc,
        precio_mayorista: p.mayorista_ttc,
        iva_pct: p.iva,
    };
    if (p.is_kg) {
        out.precio_libra_detal = Math.round(p.detal_ttc / 2);
        out.precio_libra_mayorista = Math.round(p.mayorista_ttc / 2);
        out.nota_peso = 'Precio en catalogo es por KILO (1 kg = 2 libras; 1 libra = 0.5 kg)';
    }
    return out;
}

async function calculateQuote(items, tarifa = 'detal') {
    await refreshCatalog();
    const isMay = String(tarifa || '').toLowerCase().includes('may');
    const lines = [];
    const notFound = [];
    let total = 0;

    for (const it of (Array.isArray(items) ? items : [])) {
        const ref = String(it.ref || '').trim();
        const qty = Number(it.qty);
        if (!ref || isNaN(qty) || qty <= 0) continue;
        const p = catalogByRef.get(ref);
        if (!p) {
            notFound.push(ref);
            continue;
        }
        const unitPrice = (isMay && p.mayorista_ttc > 0) ? p.mayorista_ttc : p.detal_ttc;
        const subtotal = Math.round(unitPrice * qty);
        total += subtotal;
        lines.push({
            ref: p.ref,
            nombre: p.label,
            cantidad: qty,
            unidad: p.is_kg ? 'kg' : 'und',
            precio_unitario: unitPrice,
            subtotal,
            tarifa_usada: p.is_pack ? 'Paca/Mayorista' : (isMay ? 'Mayorista (L2)' : 'Detal (L1)'),
        });
    }

    return {
        tarifa: isMay ? 'MAYORISTA' : 'DETAL',
        lineas: lines,
        total_cop: Math.round(total),
        no_encontrados: notFound,
    };
}

async function getCatalogStats() {
    await refreshCatalog();
    return {
        active_products: catalogCache.length,
        last_sync: lastRefreshAt ? new Date(lastRefreshAt).toISOString() : null,
    };
}

module.exports = {
    refreshCatalog,
    searchProducts,
    calculateQuote,
    getCatalogStats,
};
