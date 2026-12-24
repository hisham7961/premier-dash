/*
 * What the server says of the pages of a reader, worked out for a test that names only permissions.
 *
 * The table is the server's own, written out by `php tools/navigation/table.php` and held to it by
 * `PageRegistryTest`. No code of the application reads it: there the answer comes with `/auth/me`.
 */
import { readFileSync } from 'node:fs';

const table = JSON.parse(readFileSync(new URL('./pages.json', import.meta.url), 'utf8'));

export const PAGES = new Map(table.map((page) => [page.id, page]));

/** A permission in words that are nobody's: a page that prints a key is caught by its tests. */
const named = (permission) => { const words = permission.replace(/[._]/g, ' '); return { permission, name: { en: `Permission to ${words}`, ar: `صلاحية ${words}` } }; };

/** Every permission a page asks for, by its id. */
export const asksOf = (id) => PAGES.get(id)?.all ?? [];

/** The pages of the areas of an engagement, as `/auth/me` gives them with it. Without `given` it does not stand. */
export function pagesEngagedFor(areas, given) {
    const isOpen = ({ given_as: as }) => given !== null && (!as || given.includes(as));
    const of = (area) => table.filter((page) => page.engaged_for === area);

    return {
        open_pages: Object.fromEntries(areas.map((area) => [area, of(area).filter(isOpen).map(({ id }) => id)]).filter(([, ids]) => ids.length > 0)),
        closed_pages: areas.flatMap((area) => of(area).filter((page) => !isOpen(page)).map(({ id }) => id)),
    };
}

/** Why a page is closed to somebody who holds these, as `/auth/pages/{page}` answers. Null for a page nobody knows. */
export function whyClosed(id, held = []) {
    const page = PAGES.get(id);
    if (!page) return null;
    const lacks = page.all.filter((key) => !held.includes(key));
    const isOneEnough = lacks.length === 0 && (page.any ?? []).length > 0 && !page.any.some((key) => held.includes(key));

    return {
        page: id,
        state: lacks.length === 0 && !isOneEnough ? 'open' : 'closed',
        one_is_enough: isOneEnough,
        needs: (isOneEnough ? page.any : lacks).map(named),
        ask: ['The owner'],
    };
}

/** Somebody as `/auth/me` answers of them. What a test says itself is left as it is. */
export function withPages(user) {
    return user && { authority: markOf(user), ...pagesOf(user) };
}

/** The same for the same rights, and another for others, as the server's is. */
const markOf = ({ permissions, company_permissions: given, is_owner: isOwner, companies, engagements }) => JSON.stringify([permissions, given, isOwner, companies?.map(({ id }) => id), engagements]);

function pagesOf(user) {
    if (user.pages) return user;

    if (user.from_outside) {
        const engagements = (user.engagements ?? []).map((one) => ({ ...pagesEngagedFor(one.areas ?? [], one.state === 'standing' ? one.pages ?? [] : null), ...one }));
        const own = table.filter((page) => !page.engaged_for && (page.for_advisers || ['notifications', 'settings'].includes(page.id)));
        const opened = engagements.filter(({ state }) => state === 'standing').flatMap(({ entity, open_pages: opens }) => Object.values(opens).flat().map((id) => [id, entity.id]));

        return {
            ...user,
            engagements,
            pages: {
                ...Object.fromEntries(own.map(({ id }) => [id, { state: 'open' }])),
                ...Object.fromEntries(opened.map(([id]) => [id, { state: 'open', entities: opened.filter(([other]) => other === id).map(([, entity]) => entity) }])),
            },
        };
    }

    const held = new Set(user.permissions ?? []);
    const given = user.company_permissions ?? {};
    const lacks = (keys) => (user.is_owner ? [] : keys.filter((key) => !held.has(key)));
    /** For which companies all of these are held: null for every one, and an empty list for none. */
    const reach = (keys) => lacks(keys).reduce((some, key) => (some ?? given[key] ?? []).filter((id) => (given[key] ?? []).includes(id)), null);

    const said = table.filter((page) => !page.for_advisers).flatMap((page) => {
        const companies = reach(page.all ?? []);
        if (companies?.length === 0 || (page.any && page.any.every((key) => reach([key])?.length === 0))) return [];
        if ((user.legal_parts_off ?? []).includes(page.capability)) return [[page.id, { state: 'off' }]];

        const parts = Object.entries(page.parts ?? {}).map(([part, needs]) => ({ part, needs: lacks(needs), companies: reach(needs) }))
            .filter((one) => one.companies !== null)
            .map((one) => ({ ...one, name: { en: `Section ${one.part}`, ar: `قسم ${one.part}` }, needs: one.needs.map(named) }));

        return [[page.id, {
            state: parts.length > 0 ? 'partial' : 'open',
            ...(companies && { companies }),
            ...(parts.length > 0 && { parts }),
            ...((user.legal_parts_resting ?? []).includes(page.capability) && { resting: true }),
        }]];
    });

    return { ...user, pages: Object.fromEntries(said) };
}
