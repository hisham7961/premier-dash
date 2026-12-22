/*
 * The books behind the chosen legal entity, and which of them a page reads.
 *
 * An entity may answer for several companies and each keeps its own books, in its own currency. One
 * set is read at a time, and only those of the companies the reader is looking at are offered.
 */
import { computed, ref } from 'vue';
import { useLegalEntity } from './useLegalScope.js';
import { booksAreKept } from '../lib/legalEntities.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

export function useEntityBooks() {
    const { entity, entityId } = useLegalEntity();
    const auth = useAuthStore();
    const filters = useFilterStore();
    const asked = ref(null);

    const books = computed(() => (entity.value?.company_links ?? [])
        .filter(({ link_state: state }) => state === 'verified')
        .flatMap(({ company_id: id, company_name: name }) => {
            const held = auth.companies.find((company) => company.id === id);

            return held ? [{ id, name, currency: held.currency_code ?? null }] : [];
        }));
    const book = computed(() => books.value.find(({ id }) => id === asked.value) ?? books.value[0] ?? null);

    return {
        entity,
        entityId,
        books,
        book,
        /** With no book to read: whether that is because none of them is open to this reader. */
        closed: computed(() => book.value === null && booksAreKept(entity.value)),
        choose: (id) => { asked.value = Number(id); },
        /** The report centre reads the companies and the days chosen last: these books, over these days. */
        readInReports({ from, to }) {
            filters.setCompanies([book.value.id]);
            filters.setCustomRange(from, to);
        },
    };
}
