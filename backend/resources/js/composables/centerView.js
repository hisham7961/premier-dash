/*
 * What a page of a center is about, and an answer that follows it. The strategic center and the connectivity center
 * are two of these: `useStrategyView.js`, `useEnterpriseView.js`.
 *
 * A page says once, in the list of its piece, whom it is about and what it can be narrowed to. Nothing else has to be
 * passed: every request goes to the company or the companies in view, with the filters the page takes and no other.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { api } from '../api/client.js';
import { inAddress as namesOf, companiesIn } from '../lib/strategy/filters.js';
import { fromTheFirstPage } from './useLegalScope.js';
import { useResource } from './useResource.js';

const CENTER = { kind: 'center' };

/** Whom a page of this kind is about now, or null where nobody is chosen for it yet. */
function scopeOf(store, of) {
    if (of === 'center') return CENTER;
    if (of !== 'company' && store.group !== null) return { kind: 'group', ids: store.asked };

    return of === 'group' || store.company === null ? null : { kind: 'company', id: store.company.id };
}

/**
 * @param {object} center
 * @param {() => object} center.useStore made by `centerInView`
 * @param {(scope: object, path: string, params: object, signal?: AbortSignal) => Promise<object>} center.get
 * @param {(scope: object, path: string) => string} center.addressIn
 * @param {(scope: object, path: string) => object} center.namedIn what names the companies where the address does not
 */
export function centerView({ useStore, get, addressIn, namedIn }) {
    /**
     * Whom the page is about, and what it is narrowed to.
     *
     * @param {'company'|'either'|'group'|'center'} [of] for a part of a page that is about somebody else than the page
     */
    function useView(of = null) {
        const store = useStore();
        // As it was opened: the address changes before a page is gone, and that is not a question of this one.
        const page = useRoute().meta.page ?? { of: 'company', takes: [] };

        return {
            page,
            scope: computed(() => scopeOf(store, of ?? page.of)),
            /** The company in view, `{ id, name, name_ar, books, … }`, also while several are. */
            company: computed(() => store.company),
            /** The filters the page takes, as its requests send them. */
            asked: computed(() => store.inRequest(page.takes)),
            /** Something is left out by them, so that an empty answer is not one that has nothing on record. */
            isNarrowed: computed(() => page.takes.some((name) => !['days', 'basis', 'currency'].includes(name) && store.valueOf(name) !== null)),
            valueOf: store.valueOf,
            narrow: store.narrow,
        };
    }

    /**
     * Something about whom the page is about: `loader(ask, signal)`, where `ask('/brands', { page: 2 })` reads
     * an address behind the door of the company in view, with the filters the page takes.
     *
     * It asks by itself and again whenever the view changes. For another company the answer goes before
     * anything is drawn; for another filter it stays, dimmed, until the new one is there (`ResourceState`).
     *
     * @param {(ask: (path: string, params?: object) => Promise<object>, signal: AbortSignal) => Promise<object>} loader
     * @param {object} [options]
     * @param {() => unknown} [options.also] what else the page narrows by: a page number, a word that is looked for
     * @param {() => boolean} [options.ready] whether there is a question yet
     * @param {string} [options.of] as `useView` has it
     */
    function useAnswer(loader, { also = () => null, ready = () => true, of = null } = {}) {
        const { scope, asked } = useView(of);
        const isReady = () => scope.value !== null && ready();
        const narrowed = () => [asked.value, also()];
        const resource = useResource((signal) => {
            const [whose, params] = [scope.value, asked.value];

            return loader((path, own = {}) => get(whose, path, { ...params, ...own }, signal), signal);
        }, { ready: isReady, also: narrowed });

        watch(() => JSON.stringify(scope.value), () => resource.clear(), { flush: 'sync' });
        watch(() => JSON.stringify([scope.value, isReady(), narrowed()]), () => { if (isReady()) resource.load(); }, { immediate: true });

        return resource;
    }

    /**
     * What a page does, to whom it is about: `post('/brands', body)`, `raw('/brands/export')`. Several companies
     * are named with it. What the page is narrowed to is not: an act is about a record and no list.
     */
    function useApi(of = null) {
        const { scope } = useView(of);
        const to = (path) => [addressIn(scope.value, path), { params: namedIn(scope.value, path) }];
        const sends = (method) => (path, body) => { const [address, options] = to(path); return api[method](address, body, options); };

        return {
            /** What a form offers, asked for when it is opened. A page reads with `useAnswer`. */
            get: (path, params = {}) => get(scope.value, path, params),
            post: sends('post'),
            put: sends('put'),
            patch: sends('patch'),
            /** With what was said about it, which goes in the request and not into an address that is logged. */
            delete: (path, body) => { const [address, options] = to(path); return api.delete(address, { ...options, ...(body ? { body } : {}) }); },
            /** A file: `useDownload().download(() => center.raw('/papers/3/file'), name)`. */
            raw: (path, params = {}) => { const [address, options] = to(path); return api.raw(address, { params: { ...params, ...options.params } }); },
        };
    }

    /**
     * Keeps the address and the choice in step, once, in the frame. What an address names is taken before its
     * page is drawn. What it does not name stays as it was chosen, and is written into it, so that every
     * address of the center can be handed on.
     */
    function useAddress() {
        const store = useStore();
        const route = useRoute();
        const router = useRouter();
        const page = computed(() => route.meta.page ?? null);

        let onTheirWay = 0;
        /** The path whose address says everything already. What changes in it now, somebody chose. */
        let complete = null;

        watch(() => [route.path, route.query], () => {
            if (onTheirWay > 0 || page.value === null) return;
            const { of, takes } = page.value;
            store.read(of === 'center' ? {} : route.query, takes, { alone: of === 'either' });
            const several = ['either', 'group'].includes(of) ? companiesIn(route.query.entities) : null;
            if (several !== null) store.chooseSeveral(several);
        }, { immediate: true, flush: 'sync' });

        const wanted = computed(() => {
            if (page.value === null || store.state !== 'ready' || store.named !== null || store.refused !== null) return null;
            const scope = scopeOf(store, page.value.of);

            return {
                ...(scope?.kind === 'company' ? { entity: String(scope.id) } : {}),
                ...(scope?.kind === 'group' ? { entities: scope.ids.join(',') } : {}),
                ...store.inAddress(page.value.takes),
            };
        });

        watch(() => [route.path, wanted.value], () => {
            if (wanted.value === null) return;
            const names = ['entity', 'entities', ...page.value.takes.flatMap(namesOf)];
            const said = Object.fromEntries(names.filter((name) => name in route.query).map((name) => [name, String(route.query[name])]));
            const isSame = names.every((name) => said[name] === wanted.value[name]);
            const rest = Object.fromEntries(Object.entries(route.query).filter(([name]) => !names.includes(name)));
            const own = complete === route.path ? fromTheFirstPage(rest) : rest;
            complete = route.path;
            if (isSame) return;

            onTheirWay += 1;
            router.replace({ query: { ...own, ...wanted.value }, hash: route.hash }).finally(() => { onTheirWay -= 1; });
        }, { immediate: true, flush: 'post' });

        return {
            page,
            /** Goes on without the company the address named, on one the reader does have. */
            forget() {
                store.forgetNamed();
            },
        };
    }

    return { useView, useAnswer, useApi, useAddress };
}
