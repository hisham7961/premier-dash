/*
 * What a page of the AI Workforce Center is about, and an answer that belongs to it.
 *
 * A page is drawn for one office and goes with it: where another office is chosen, the frame puts a new
 * page in its place. So nothing a page holds, an answer, a half filled form, somebody picked or an act
 * under way, can reach the next office, and what arrives late has nowhere to go.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/client.js';
import { addressIn, workforce } from '../api/workforce.js';
import { OF_AN_OFFICE, inAddress as namesOf } from '../lib/workforce/filters.js';
import { useWorkforceStore } from '../stores/workforce.js';
import { fromTheFirstPage } from './useLegalScope.js';
import { useResource } from './useResource.js';

/** Whom a page of this kind is about now, or null where no office is open. */
function scopeOf(store, of) {
    if (of !== 'office') return { kind: of };

    return store.openId === null ? null : { kind: 'office', id: store.openId };
}

/** The names of the frame in the address of a page. */
const wordsOf = ({ takes, drawn }) => [...takes, ...(drawn ? ['picked'] : [])];

/**
 * The office the page belongs to, and what it is narrowed to.
 *
 * @param {'office'|'mine'|'center'} [of] for a part of a page that is about somebody else than the page
 */
export function useWorkforceView(of = null) {
    const store = useWorkforceStore();
    // As it was opened: the address changes before a page is gone, and that is not a question of this one.
    // On a page of another center a part of this one is narrowed by nothing: the words there are not of this frame.
    const { path, meta } = useRoute();
    const page = (path.startsWith('/workforce') ? meta.page : null) ?? { of: 'office', takes: [] };

    return {
        page,
        /** Never another one for as long as the page stands. */
        scope: shallowRef(scopeOf(store, of ?? page.of)),
        /** The office in view: `{ id, kind, name, companies, state, … }`. */
        office: computed(() => store.office),
        /** The filters the page takes, as its requests send them. */
        asked: computed(() => store.inAddress(page.takes)),
        /** Something is left out by them, so that an empty answer is not one that has nothing on record. */
        isNarrowed: computed(() => page.takes.some((name) => OF_AN_OFFICE.includes(name) && store.valueOf(name) !== null)),
        valueOf: store.valueOf,
        narrow: store.narrow,
        /** `office` or `management`: which way a page that is `drawn` is read. */
        view: computed(() => store.view),
        setView: store.setView,
        /** Who or what is chosen in either view, `d12` or a room, and stays so in the other. */
        picked: computed(() => store.valueOf('picked')),
        pick: (id) => store.narrow({ picked: id }),
    };
}

/**
 * Something about whom the page is about: `loader(ask, signal)`, where `ask('/orders', { page: 2 })` reads
 * an address behind the door of its office, with the filters the page takes.
 *
 * It asks by itself, and again when a filter changes: the answer then stays, dimmed, until the new one is
 * there (`ResourceState`).
 *
 * @param {(ask: (path: string, params?: object) => Promise<object>, signal: AbortSignal) => Promise<object>} loader
 * @param {object} [options]
 * @param {() => unknown} [options.also] what else the page narrows by
 * @param {() => boolean} [options.ready] whether there is a question yet
 * @param {string} [options.of] as `useWorkforceView` has it
 */
export function useWorkforceResource(loader, { also = () => null, ready = () => true, of = null } = {}) {
    const store = useWorkforceStore();
    const { page, scope, asked } = useWorkforceView(of);
    const mine = JSON.stringify(scope.value);
    const isStill = () => scope.value !== null && JSON.stringify(scopeOf(store, of ?? page.of)) === mine;
    const isReady = () => isStill() && ready();
    const narrowed = () => [asked.value, also()];
    const resource = useResource(
        (signal) => loader((path, own = {}) => workforce.get(scope.value, path, { ...asked.value, ...own }, signal), signal),
        { ready: isReady, also: narrowed },
    );

    watch(isStill, (still) => { if (!still) resource.clear(); }, { flush: 'sync' });
    watch(() => JSON.stringify([isReady(), narrowed()]), () => { if (isReady()) resource.load(); }, { immediate: true });

    return resource;
}

/**
 * What a page does, in the office it belongs to: `post('/orders', body)`, `raw('/results/3/file')`. What the
 * page is narrowed to does not go with it: an act is about a record and no list.
 */
export function useWorkforceApi(of = null) {
    const { scope } = useWorkforceView(of);
    const to = (path) => addressIn(scope.value, path);
    const sends = (method) => (path, body) => api[method](to(path), body);

    return {
        /** What a form offers, asked for when it is opened. A page reads with `useWorkforceResource`. */
        get: (path, params = {}) => workforce.get(scope.value, path, params),
        post: sends('post'),
        put: sends('put'),
        patch: sends('patch'),
        delete: (path, body) => api.delete(to(path), body ? { body } : {}),
        /** A file: `useDownload().download(() => office.raw('/results/3/file'), name)`. */
        raw: (path, params = {}) => api.raw(to(path), { params }),
    };
}

/**
 * Keeps the address and the choice in step, once, in the frame. What an address names is taken before its
 * page is drawn. What it does not name stays as it was chosen, and is written into it, so that every
 * address of the center can be handed on.
 */
export function useWorkforceAddress() {
    const store = useWorkforceStore();
    const route = useRoute();
    const router = useRouter();
    const page = computed(() => route.meta.page ?? null);

    let onTheirWay = 0;
    /** The path whose address says everything already. What changes in it now, somebody chose. */
    let complete = null;

    watch(() => [route.path, route.query], () => {
        if (onTheirWay > 0 || page.value === null) return;
        store.read(route.query, page.value);
    }, { immediate: true, flush: 'sync' });

    const wanted = computed(() => {
        if (page.value === null || store.state !== 'ready' || store.named !== null || store.isRefused) return null;
        const { of, drawn } = page.value;

        return {
            ...(of === 'office' && store.office?.id ? { office: String(store.office.id) } : {}),
            ...store.inAddress(wordsOf(page.value)),
            ...(drawn ? { view: store.view } : {}),
        };
    });

    watch(() => [route.path, wanted.value], () => {
        if (wanted.value === null) return;
        const names = ['office', 'entity', ...(page.value.drawn ? ['view'] : []), ...wordsOf(page.value).flatMap(namesOf)];
        const said = Object.fromEntries(names.filter((name) => name in route.query).map((name) => [name, String(route.query[name])]));
        const isSame = names.every((name) => said[name] === wanted.value[name]);
        const rest = Object.fromEntries(Object.entries(route.query).filter(([name]) => !names.includes(name)));
        // Picking somebody or reading the page the other way is no other question to its lists.
        const isAnother = names.some((name) => !['view', 'picked'].includes(name) && said[name] !== wanted.value[name]);
        const own = complete === route.path && isAnother ? fromTheFirstPage(rest) : rest;
        complete = route.path;
        if (isSame) return;

        onTheirWay += 1;
        router.replace({ query: { ...own, ...wanted.value }, hash: route.hash }).finally(() => { onTheirWay -= 1; });
    }, { immediate: true, flush: 'post' });

    return { page };
}
