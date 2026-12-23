/*
 * Whose records an address is about, brought into view before a page about them opens.
 *
 * The center shows the legal entities behind the companies chosen at the top. A link can be about
 * another one, and its page would open on somebody else's records, or say that a record the reader
 * holds does not exist. One of its companies comes into view instead, as it does when a notice is
 * opened. Where the reader cannot open it at all, nothing of another company stands in its place.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { legal as api } from '../api/endpoints.js';
import { booksOfCompany } from '../lib/legalEntities.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { useUiStore } from '../stores/ui.js';
import { useI18n } from '../i18n/index.js';

const numbered = (value) => (/^[1-9]\d*$/.test(value ?? '') ? Number(value) : null);

export function useNamedEntity() {
    const auth = useAuthStore();
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const ui = useUiStore();
    const route = useRoute();
    const router = useRouter();
    const { t } = useI18n();

    /** The legal entity, as in `?entity=7` or on its own page, and the books, as in `?company=12`. */
    const named = computed(() => ({
        entity: numbered(route.query.entity ?? route.params.entity),
        company: numbered(route.query.company),
    }));
    const state = ref('here'); // here | looking | outOfReach

    const isNamed = ({ entity, company }) => entity !== null || company !== null;
    const holds = (id) => auth.companies.some((one) => one.id === id);
    /** What only one company has, as the closing of its books. It is read with that company in view, and not with another of the same entity. */
    const isOfOneCompany = ({ company }) => route.meta.ofOneCompany === true && holds(company);
    const isShown = (about) => {
        if (isOfOneCompany(about)) return filters.companies.includes(about.company);

        return about.entity === null
            ? booksOfCompany(directory.rows, about.company) !== null
            : directory.rows.some(({ id }) => id === about.entity);
    };

    /** The reader's own companies that show it, or null where it is not theirs to open. */
    async function companiesBehind({ entity, company }) {
        if (entity === null || isOfOneCompany({ company })) return holds(company) ? [company] : null;

        const row = (await api.entities({ entities: [entity] })).data.find(({ id }) => id === entity);
        if (row === undefined) return null;

        const own = row.company_links.filter((link) => link.link_state === 'verified' && holds(link.company_id)).map((link) => link.company_id);

        return own.includes(company) ? [company] : own;
    }

    async function look(about) {
        const isLeft = () => named.value !== about;

        // An adviser's own pages are drawn from their engagements, one that has ended among them.
        if (!isNamed(about) || route.meta.fromOutside || isShown(about)) {
            state.value = 'here';

            return;
        }

        state.value = 'looking';
        await directory.ensure();
        if (isLeft()) return;

        if (directory.state === 'ready' && !isShown(about)) {
            const companies = await companiesBehind(about).catch(() => []);
            if (isLeft()) return;

            if (companies !== null) {
                const shown = filters.bringIntoView(companies);
                const { display_name: called, name } = auth.companies.find(({ id }) => id === shown) ?? {};
                if (shown !== null) ui.toast(t('notifications.nowShowing', { company: called ?? name ?? '' }));

                // Where no company had to move, it was recorded after the list was read.
                await (shown === null ? directory.load() : directory.ensure());
                if (isLeft()) return;
            }
        }

        // A list that could not be read is the page's to say, and so is a company that is not there
        // on that company's own page.
        state.value = directory.state !== 'ready' || isShown(about) || route.params.entity !== undefined ? 'here' : 'outOfReach';
    }

    // At once, so that the page of the next address is never drawn for the entity of the last one.
    watch(() => [named.value.entity, named.value.company, route.path], () => look(named.value), { immediate: true, flush: 'sync' });

    /** Goes on without what the address named, among the entities the reader does have. */
    function forget() {
        const { entity, company, ...query } = route.query;

        return router.replace({ query });
    }

    // Somebody who chooses other companies has left what the address named. A list drops the name, or
    // it would take them back when it is opened again. A record has nothing else to show.
    watch(() => filters.companies, async () => {
        const about = named.value;
        if (state.value !== 'here' || !isNamed(about) || Object.values(route.params).some((value) => numbered(value) !== null)) return;

        await directory.ensure();
        if (named.value === about && directory.state === 'ready' && !isShown(about)) forget();
    });

    return { state, forget };
}
