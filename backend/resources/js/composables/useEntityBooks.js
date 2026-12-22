/*
 * The books behind the chosen legal entity, and which of them a page reads.
 *
 * An entity may answer for several companies and each keeps its own books, in its own currency. One
 * set is read at a time, and every one this reader holds is offered, whichever companies the lists show.
 */
import { computed } from 'vue';
import { useLegalEntity } from './useLegalScope.js';
import { booksAreKept } from '../lib/legalEntities.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

export function useEntityBooks() {
    const { entity, entityId } = useLegalEntity();
    const auth = useAuthStore();
    const filters = useFilterStore();

    const books = computed(() => (entity.value?.company_links ?? [])
        .filter(({ link_state: state }) => state === 'verified')
        .flatMap(({ company_id: id, company_name: name }) => {
            const held = auth.companies.find((company) => company.id === id);

            return held ? [{ id, name, currency: held.currency_code ?? null }] : [];
        }));
    // The same choice the audit pages keep, so somebody who picked a set of books stays with it.
    const book = computed(() => books.value.find(({ id }) => id === filters.booksCompany) ?? books.value[0] ?? null);

    return {
        entity,
        entityId,
        books,
        book,
        /** With no book to read: whether that is because none of them is open to this reader. */
        closed: computed(() => book.value === null && booksAreKept(entity.value)),
        choose: (id) => filters.setBooksCompany(Number(id)),
        /** The report centre reads the companies and the days chosen last: these books, over these days. */
        readInReports({ from, to }) {
            filters.setCompanies([book.value.id]);
            filters.setCustomRange(from, to);
        },
    };
}
