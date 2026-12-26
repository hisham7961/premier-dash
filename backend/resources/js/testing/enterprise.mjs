/*
 * An invented connectivity center, for the tests that open a page of it: two companies, nine areas, and what each says
 * while nothing was given to it. `areas` replaces what one says: `{ marketing: { state: 'closed', needs: { en, ar } } }`.
 */
import { AREAS } from '../lib/enterprise/sitemap.js';

const both = (en, ar) => ({ en, ar });

export const enterpriseCenter = ({ on = true, may = [], states = {}, sources = {}, active = sources, none = false, areas = {}, ...over } = {}) => ({
    data: {
        on, since: on ? '2026-12-20T08:00:00Z' : null, by: null, reason: null, may,
        companies: none ? [] : [
            { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', books: [1] },
            { id: 8, name: 'Gulf Harbour', name_ar: 'ميناء الخليج', books: [2] },
        ].map((one) => {
            const state = on ? states[one.id] ?? 'on' : 'off';

            return { ...one, state, on: { on: true, stopped: true, off: false }[state] ?? null, sources: ['on', 'stopped'].includes(state) ? sources[one.id] ?? 0 : null, sources_active: ['on', 'stopped'].includes(state) ? active[one.id] ?? 0 : null, may, since: null, by: null, reason: null };
        }),
        areas: AREAS.map((key) => ({ key, title: both(`Area ${key}`, `مجال ${key}`), about: both(`About ${key}`, `عن ${key}`), state: 'empty', needs: null, views: [], ...areas[key] })),
        leads_to: [],
        ...over,
    },
});
