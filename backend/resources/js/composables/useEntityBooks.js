/*
 * The books behind the chosen legal entity, and which of them a page reads.
 *
 * An entity may answer for several companies and each keeps its own books, in its own currency. One
 * set is read at a time, and every one this reader holds is offered, whichever companies the lists show.
 *
 * One that is not on Odoo keeps its own books. They are no company's, so `id` is null, and a question
 * asked without a company's number is about them. They stand beside a company that came later as long
 * as something is recorded over them.
 */
import { computed } from 'vue';
import { useLegalEntity } from './useLegalScope.js';
import { bookKey, booksAreKept } from '../lib/legalEntities.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';

/** `onOdoo` leaves the entity's own books out: for what only Odoo can answer. */
export function useEntityBooks({ onOdoo = false } = {}) {
    const { entity, entityId } = useLegalEntity();
    const auth = useAuthStore();
    const filters = useFilterStore();
    const { t } = useI18n();

    const ofCompanies = computed(() => (entity.value?.company_links ?? [])
        .filter(({ link_state: state }) => state === 'verified')
        .flatMap(({ company_id: id, company_name: name }) => {
            const held = auth.companies.find((company) => company.id === id);

            return held ? [{ id, name, currency: held.currency_code ?? null }] : [];
        }));
    const own = computed(() => (entity.value?.own_books ? [{
        id: null,
        name: entity.value.own_books.are_read ? entity.value.display_name || entity.value.name : t('legal.frame.ownBooksBefore'),
        currency: entity.value.functional_currency ?? null,
    }] : []));
    const books = computed(() => [...ofCompanies.value, ...(onOdoo ? [] : own.value)]);
    // The same choice the audit pages keep, so somebody who picked a set of books stays with it.
    const book = computed(() => books.value.find(({ id }) => bookKey(id) === filters.booksCompany) ?? books.value[0] ?? null);

    return {
        entity,
        entityId,
        books,
        book,
        /** With no book to read: whether that is because none of them is open to this reader. */
        closed: computed(() => book.value === null && booksAreKept(entity.value)),
        choose: (id) => filters.setBooksCompany(id),
        /**
         * The report centre reads the companies and the days chosen last: these books, over these days.
         * The own books of an entity are in it whichever companies are chosen, so those stay as they are.
         */
        readInReports({ from, to }) {
            if (book.value.id !== null) filters.setCompanies([book.value.id]);
            filters.setCustomRange(from, to);
        },
    };
}
