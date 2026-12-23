/*
 * The address of every page of the Legal & Compliance Center, from the router and from the parts of a
 * company's page. Where an address names a record there is an example in its place.
 */
import './openPage.mjs'; // what the router looks for as it loads

const { ENTITY_PARTS, partPath } = await import('../lib/entityParts.js');
const { routes } = await import('../router.js');

/**
 * @param {{entity?: number, record?: number}} examples the company an address names, and any other record
 */
export function legalPages({ entity = 7, record = 7 } = {}) {
    // The first that fits. Several scenarios are told apart by commas, a year has four figures and a day is written out.
    const fitting = (only) => [`${record},${record + 1}`, String(record), '2026', '2026-03-31'].find((one) => new RegExp(`^(?:${only})$`).test(one));

    /** Each address of one route: every word it may stand for, and nothing where a part may be left out. */
    const written = (path) => path.split('/').slice(1).reduce((all, part) => {
        const [, name, only, optional] = /^:(\w+)(?:\((.+)\))?(\?)?$/.exec(part) ?? [];
        const words = name === 'entity' ? [entity] : /^[\w|]+$/.test(only ?? '') ? only.split('|') : [fitting(only ?? '\\d+')];
        const said = name === undefined ? [part] : optional && only === undefined ? [] : words;

        return all.flatMap((before) => [...(optional ? [before] : []), ...said.map((one) => `${before}/${one}`)]);
    }, ['']);

    return [
        ...routes.find(({ path }) => path === '/legal').children.filter(({ component }) => component).flatMap(({ path }) => written(path)),
        // A company's page has parts, which its route only knows as a word.
        ...ENTITY_PARTS.slice(1).map(({ key }) => partPath(entity, key)),
        // Without the version it is written into, or the draft put right, this address leads to the law's own page.
        `/legal/rules/packs/${record}/write?version=${record}`,
        `/legal/rules/packs/${record}/write?correct=${record}`,
    ];
}
