(function (root) {
    'use strict';
    const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[char]));
    const code = value => {
        const text = typeof value === 'string' ? value.trim() : '';
        return text.length >= 2 && text.length <= 20 && /^\d+(?:\.\d+)*$/.test(text) ? text : '';
    };
    const page = value => {
        const number = Number(value);
        return Number.isSafeInteger(number) && number > 0 ? number : 1;
    };
    const tax = value => {
        if (value === null || value === undefined || value === '') return null;
        const number = Number(value);
        return Number.isFinite(number) && number >= 0 ? number : null;
    };
    const text = value => typeof value === 'string' ? value : '';
    const normalizedCode = value => code(value).replace(/\./g, '');
    function item(value) {
        if (!value || !code(value.codigo) || typeof value.descricao !== 'string') return null;
        return {
            id: Number.isSafeInteger(Number(value.id)) && Number(value.id) > 0 ? Number(value.id) : null,
            codigo: code(value.codigo), descricao: value.descricao,
            iva: tax(value.impostos?.iva ?? value.iva),
            ieq: tax(value.impostos?.ieq ?? value.ieq),
            unidade: text(value.unidade), requisitos: text(value.requisitos), observacao: text(value.observacao),
            nivel: Number.isInteger(value.nivel) ? value.nivel : null
        };
    }
    function collection(data) {
        const rows = Array.isArray(data?.data?.data) ? data.data.data : data?.data;
        return Array.isArray(rows) ? rows.map(item).filter(Boolean) : [];
    }
    function searchURL(base, query, currentPage) {
        const term = String(query || '').trim();
        if (term.length > 100) throw new Error('A pesquisa pode ter até 100 caracteres.');
        const params = new URLSearchParams();
        let endpoint = '/pauta';
        if (term && /^[\d.]+$/.test(term)) {
            if (!code(term)) throw new Error('Introduza um código pautal válido.');
            params.set('codigo', term);
            params.set('page', String(page(currentPage)));
        } else if (term) {
            if (term.length < 2) throw new Error('Introduza pelo menos dois caracteres.');
            endpoint += '/busca';
            params.set('q', term); params.set('tipo', 'descricao'); params.set('limit', '20');
        } else params.set('page', String(page(currentPage)));
        return base.replace(/\/$/, '') + endpoint + '?' + params.toString();
    }
    function readState(search) {
        const params = new URLSearchParams(search);
        return {
            q: (params.get('termo') || params.get('q') || '').slice(0, 100),
            page: page(params.get('pagina') || params.get('page')),
            selected: code((params.get('codigo_pautal') || params.get('codigo'))),
            searched: params.has('termo') || params.has('q') || params.get('consulta') === '1'
        };
    }
    function consultationURL(base, state, selected = state.selected, selectedId = null) {
        const url = new URL(base, 'https://logigate.invalid');
        ['termo', 'pagina', 'consulta', 'codigo_pautal', 'q', 'page', 'codigo', 'pauta_id'].forEach(key => url.searchParams.delete(key));
        if (state.searched) { url.searchParams.set('q', state.q || ''); }
        if (page(state.page) > 1) url.searchParams.set('page', String(page(state.page)));
        if (code(selected)) {
            url.searchParams.set('codigo', code(selected));
            if (Number.isSafeInteger(Number(selectedId)) && Number(selectedId) > 0) url.searchParams.set('pauta_id', String(selectedId));
        }
        return url.pathname + url.search + url.hash;
    }
    function marketplaceURL(base, selected, state) {
        const url = new URL(base, 'https://logigate.invalid');
        const valid = item(selected);
        if (valid) {
            url.searchParams.set('codigo', valid.codigo);
            url.searchParams.set('mercadoria_descricao', valid.descricao.slice(0, 1000));
            if (Number.isInteger(Number(selected.id)) && Number(selected.id) > 0) url.searchParams.set('pauta_id', String(selected.id));
        }
        if (state?.searched) url.searchParams.set('pauta_q', state.q || '');
        url.searchParams.set('pauta_page', String(page(state?.page)));
        return url.pathname + url.search;
    }
    function marketContext(search) {
        const params = new URLSearchParams(search);
        return {
            codigo: code((params.get('codigo_pautal') || params.get('codigo'))),
            q: ((params.get('pauta_q') || params.get('pauta_termo')) || '').slice(0, 100),
            page: page((params.get('pauta_page') || params.get('pauta_pagina'))),
            searched: params.has('pauta_q') || params.has('pauta_termo')
        };
    }
    const api = { escape, code, page, tax, item, collection, normalizedCode, searchURL, readState, consultationURL, marketplaceURL, marketContext };
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    else root.LogiGatePauta = api;
})(typeof window !== 'undefined' ? window : globalThis);
