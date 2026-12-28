<script setup>
/*
 * A general ledger as one is kept: each account with its entries under it in date order, what each
 * was for, and what the account stood at afterwards.
 *
 * An entry stands on one side. The other is left blank, as a ledger leaves it.
 */
import { computed } from 'vue';
import MoneyText from './MoneyText.vue';
import { inLocale } from '../lib/bilingual.js';
import { formatDate } from '../lib/format.js';
import { decimalsOf } from '../lib/money.js';
import { accountsOf, booksOf } from '../lib/reportShape.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    /** As the report declares them: `{ id, label, label_ar }`. */
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    /** What the table is: read out, and not drawn. */
    caption: { type: String, required: true },
    /** `(entry) => location`, or null where the reader cannot open what it came from. */
    documentOf: { type: Function, default: () => null },
});

const { t, locale } = useI18n();
const opens = useOpenable();

const SIDES = ['debit', 'credit'];

const label = (id) => inLocale(props.columns.find((column) => column.id === id), 'label', locale.value);
const books = computed(() => booksOf(props.rows).map((book) => ({
    ...book,
    accounts: accountsOf(book.rows),
    // Books that were not read back to their beginning have no balance on any entry.
    balanced: book.rows.some((entry) => entry.balance != null),
})));

const other = { debit: 'credit', credit: 'debit' };
const touches = (entry, side) => Number(entry[side]) !== 0 || Number(entry[other[side]]) === 0;
const about = (entry) => [entry.counterparty, inLocale(entry, 'journal', locale.value)].filter(Boolean);
</script>

<template>
    <table class="ledger">
        <caption class="sr-only">{{ caption }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ label('date') }}</th>
                <th scope="col">{{ label('description') }}</th>
                <th v-for="side in SIDES" :key="side" scope="col" class="figure">{{ label(side) }}</th>
                <th scope="col" class="figure">{{ label('balance') }}</th>
            </tr>
        </thead>
        <tbody v-for="book in books" :key="book.key">
            <tr class="is-owner">
                <th colspan="5" scope="rowgroup">
                    <span class="owner"><bdi>{{ book.company }}</bdi><bdi v-if="book.currency" class="owner__currency">{{ book.currency }}</bdi></span>
                    <span v-if="!book.balanced" class="under">{{ t('reports.noBalance') }}</span>
                </th>
            </tr>
            <template v-for="account in book.accounts" :key="account.key">
                <tr class="is-account">
                    <th colspan="5" scope="rowgroup"><span class="code"><bdi>{{ account.code }}</bdi></span> <bdi>{{ account.name }}</bdi></th>
                </tr>
                <tr v-for="entry in account.entries" :key="entry.key">
                    <td class="date">{{ formatDate(entry.date, locale) }}</td>
                    <td class="what">
                        <bdi>{{ entry.description ?? entry.entry }}</bdi>
                        <span class="under under--facts">
                            <router-link v-if="opens(documentOf(entry))" :to="documentOf(entry)"><bdi>{{ entry.entry }}</bdi></router-link>
                            <bdi v-else-if="entry.description">{{ entry.entry }}</bdi>
                            <bdi v-for="fact in about(entry)" :key="fact">{{ fact }}</bdi>
                        </span>
                    </td>
                    <td v-for="side in SIDES" :key="side" class="figure" :class="{ 'figure--none': !touches(entry, side) }" :data-label="label(side)">
                        <MoneyText v-if="touches(entry, side)" :value="entry[side]" :currency="entry.currency" :decimals="decimalsOf(entry[side], 0)" :show-currency="!book.currency" />
                    </td>
                    <td class="figure" :class="{ 'figure--none': !book.balanced }" :data-label="label('balance')">
                        <MoneyText v-if="book.balanced" :value="entry.balance" :currency="entry.currency" :decimals="decimalsOf(entry.balance, 0)" :show-currency="!book.currency" />
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
</template>

<style scoped>
.ledger { width: 100%; border-collapse: collapse; font-size: var(--type-1); line-height: var(--leading-body); }
.ledger th { font-weight: 400; text-align: start; }
/*
 * Deeper than it is wide: a row of two lines reads as one thing, so the room above and below it is plainly greater
 * than the room between its own lines. That, and the figures at the point, hold one row apart from the next; no rule
 * runs between two of them (SYSTEM.md, 28 December). The hairline under the head stays, and the stronger rule where
 * one owner's entries give way to the next.
 */
.ledger th, .ledger td { padding: var(--space-3); vertical-align: baseline; color: var(--text); }
.ledger :is(th, td):first-child { padding-inline-start: var(--space-4); }
.ledger :is(th, td):last-child { padding-inline-end: var(--space-4); }
.ledger thead th { font-size: var(--type-0); font-weight: 500; color: var(--text-muted); background: var(--surface-sunken); border-block-end: 1px solid var(--border); }
.ledger .figure { text-align: var(--side-of-figures); white-space: nowrap; font-variant-numeric: tabular-nums; }
.ledger .date { white-space: nowrap; color: var(--text-muted); }
.ledger .what { overflow-wrap: anywhere; }

.owner { display: flex; justify-content: space-between; align-items: baseline; gap: var(--space-4); font-size: var(--type-2); font-weight: 500; }
.owner__currency { font-size: var(--type-1); color: var(--text-muted); }
.ledger .is-owner th { padding-block: var(--space-4) var(--space-2); }
.ledger tbody + tbody .is-owner th { border-block-start: 1px solid var(--border-strong); }
.ledger .is-account th { padding-block: var(--space-4) var(--space-2); font-weight: 500; }
.code { margin-inline-end: var(--space-2); color: var(--text-muted); font-variant-numeric: tabular-nums; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.under--facts { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.under a { color: var(--brand-ink); text-decoration-line: underline; }
.under a:hover { text-decoration: underline; }

/* On a phone an entry is its date, what it was for, then the side it stands on and the balance. */
@media (max-width: 640px) {
    .ledger, .ledger tbody { display: block; }
    .ledger thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    .ledger tr { display: grid; gap: var(--space-1); padding: var(--space-3) var(--space-4); }
    /* Folded, a row is held apart by the room round it, as it is wide. */
    .ledger tr + tr { padding-block-start: var(--space-4); }
    .ledger .is-owner + .is-account { padding-block-start: var(--space-1); }
    .ledger :is(th, td), .ledger :is(th, td):is(:first-child, :last-child), .ledger .is-owner th, .ledger .is-account th { padding: 0; }
    .ledger .date { font-size: var(--type-0); }
    .ledger .figure { display: flex; justify-content: space-between; gap: var(--space-3); }
    .ledger .figure::before { content: attr(data-label); font-size: var(--type-1); color: var(--text-muted); }
    .ledger .figure--none { display: none; }
}
</style>
