/*
 * The offices of an invented reader, as `/workforce/center/offices` answers, and the rights to the pages.
 *
 * Two companies with an office each, a third without one, and a group of the first two. `off`, `paused`,
 * `stopped` and `part` name those that are so. The numbers of the companies are not those of their offices.
 */
export const GROUP = 30;

export function workforceOffices({ on = true, off = [], paused = [], stopped = [], part = [], refused = [], none = false, administers = true } = {}) {
    const rosalie = { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة' };
    const harbour = { id: 8, name: 'Gulf Harbour', name_ar: 'ميناء الخليج' };
    const dune = { id: 9, name: 'Dune Studio', name_ar: 'استوديو الكثيب' };
    const stateOf = (id) => (id === null ? 'none' : off.includes(id) ? 'off' : paused.includes(id) ? 'paused' : stopped.includes(id) ? 'stopped' : 'on');
    const whyOf = (id) => (part.includes(id) ? 'part_of_the_books' : refused.includes(id) ? 'not_permitted' : off.includes(id) ? 'off' : null);

    const mayOf = (id) => [...(whyOf(id) === null && id !== null ? ['enter'] : []), ...(administers && [null, 'off'].includes(whyOf(id)) ? [id === null ? 'open' : 'turn'] : [])];

    /** The harbour lives an hour ahead of the others. */
    const clockOf = (id) => (id === null ? null : id === 22 ? { zone: 'Asia/Dubai', ahead: [{ from: '2025-01-01T00:00:00+00:00', minutes: 240 }] } : { zone: 'Asia/Kuwait', ahead: [{ from: '2025-01-01T00:00:00+00:00', minutes: 180 }] });

    return {
        on,
        may: administers ? ['turn'] : [],
        offices: none ? [] : [
            { id: 21, kind: 'company', name: rosalie.name, name_ar: rosalie.name_ar, companies: [rosalie] },
            { id: 22, kind: 'company', name: harbour.name, name_ar: harbour.name_ar, companies: [harbour] },
            { id: null, kind: 'company', name: dune.name, name_ar: dune.name_ar, companies: [dune] },
            { id: GROUP, kind: 'group', name: 'Northern Group', name_ar: 'المجموعة الشمالية', companies: [rosalie, harbour] },
        ].map((one) => ({ ...one, clock: clockOf(one.id), state: stateOf(one.id), why: whyOf(one.id), may: mayOf(one.id) })),
    };
}

/** What only the tests of the frame ask for. Everything else a page asks stands in `docs/openapi.json`. */
export const NOT_THERE_YET = /^\/workforce\/offices\/\d+\/probe.*$/;

/** Somebody who holds these pages of the center, whatever the table of the server knows of them today. */
export const holderOf = (pages, { permissions, locale = 'en' } = {}) => ({
    demo_mode: false,
    server_time: '2026-12-22T09:00:00Z',
    user: {
        id: 1, name: 'Test reader', is_owner: permissions === undefined, permissions: permissions ?? [], companies: [{ id: 1, name: 'First Trading' }], selected_company_ids: [1],
        security: { must_change_password: false, two_factor_enabled: true }, preferences: { locale, reporting_currency: 'KWD' },
        authority: JSON.stringify([permissions, pages]), pages: Object.fromEntries(pages.map((id) => [id, { state: 'open' }])),
    },
});
