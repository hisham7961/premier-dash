<script setup>
/*
 * What is on record as owed under a tax register, read before the register is turned off: tax by tax,
 * in the books of each company, with what goes on being estimated.
 *
 * Turning it off takes none of this away and says nothing about the law, and the answer says both.
 * Each company owes in its own currency to its own authorities, so companies are never added up.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import NothingYet from '../NothingYet.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange, formatNumber } from '../../../lib/format.js';
import { bookKey } from '../../../lib/legalEntities.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer of `/legal/modules/{part}/stays`. */
    answer: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, params) => t(`legal.switches.stays.${key}`, params);
const count = (n) => formatNumber(n, { locale: locale.value });
const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const taxOf = (row) => [inLocale(row, 'label', locale.value), inLocale(row.place, 'name', locale.value)].join(comma.value);

const entities = computed(() => props.answer.entities.map((one) => ({
    key: one.entity.id,
    title: word('listed', { name: asWritten(inLocale(one.entity, 'name', locale.value)) }),
    isWhole: one.is_whole,
    kept: word('registrations', { active: count(one.registrations.active), inactive: count(one.registrations.inactive), returns: count(one.returns) }),
    books: one.books.map((book) => ({
        key: bookKey(book.company.id),
        name: asWritten(inLocale(book.company, 'name', locale.value)),
        inAll: book.owed_in_all,
        owed: book.owed.map((row) => ({
            key: `${row.place.id} ${row.tax} ${row.period.from} ${row.period.to}`,
            line: word('line', { tax: taxOf(row), days: formatDateRange(row.period.from, row.period.to, locale.value) }),
            about: [inLocale(row.kind, 'label', locale.value), row.owed_on ? word('until', { on: formatDate(row.owed_on, locale.value) }) : word('noDay')].join(comma.value),
            left: row.outstanding,
        })),
        estimates: book.estimates.map((row) => ({
            key: `${row.place.id} ${row.tax}`,
            line: taxOf(row),
            stands: word(row.may_stop ? 'estimatesStop' : 'estimatesGoOn'),
            because: inLocale({ said: row.because.en, said_ar: row.because.ar }, 'said', locale.value),
        })),
    })),
})));
const notes = computed(() => props.answer.notes.map((note) => inLocale(note, 'text', locale.value)));
</script>

<template>
  <section class="stays" :aria-label="word('title')">
    <h3 class="stays__title">{{ word('title') }}</h3>
    <p v-for="note in notes" :key="note" class="stays__note">{{ isolateFigures(note) }}</p>

    <details v-for="one in entities" :key="one.key" :open="entities.length === 1">
      <summary><bdi>{{ one.title }}</bdi></summary>
      <NothingYet v-if="one.books.length === 0" :text="word('noBooks')" />
      <div v-for="book in one.books" :key="book.key" class="book">
        <p v-if="book.owed.length === 0">{{ word('nothingOwed', { company: book.name }) }}</p>
        <template v-else>
          <p class="book__all"><span>{{ word('owedInAll', { company: book.name }) }}</span> <strong><FigureValue :metric="book.inAll" /></strong></p>
          <ul>
            <li v-for="row in book.owed" :key="row.key">
              <span class="line">{{ isolateFigures(row.line) }}<small>{{ isolateFigures(row.about) }}</small></span>
              <FigureValue :metric="row.left" />
            </li>
          </ul>
        </template>
        <ul v-if="book.estimates.length > 0">
          <li v-for="row in book.estimates" :key="row.key"><span class="line">{{ row.line }}<small>{{ row.stands }}: {{ isolateFigures(row.because) }}</small></span></li>
        </ul>
      </div>
      <p class="stays__note">{{ isolateFigures(one.kept) }}</p>
      <p v-if="!one.isWhole" class="stays__note stays__note--open">{{ word('notWhole') }}</p>
    </details>
    <p v-if="answer.not_listed > 0" class="stays__note stays__note--open">{{ tn('legal.switches.stays.notListed', answer.not_listed, { n: count(answer.not_listed) }) }}</p>
  </section>
</template>

<style scoped>
.stays { margin-block-start: var(--space-4); padding-block-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); border-block-start: 1px solid var(--border); }
.stays__title { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-word); }
.stays__note { max-width: 62ch; margin: 0 0 var(--space-2); color: var(--text-muted); }
.stays__note--open { color: var(--warning-text); }
.stays summary { padding-block: var(--space-2); font-weight: var(--weight-word); cursor: pointer; }
.book + .book { margin-block-start: var(--space-3); }
.book p { margin: 0 0 var(--space-1); }
.book__all { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.book ul { margin: 0 0 var(--space-2); padding: 0; list-style: none; }
.book li { display: flex; justify-content: space-between; gap: var(--space-1) var(--space-4); padding-block: var(--space-2); border-block-start: 1px solid var(--border); }
.line { min-width: 0; overflow-wrap: anywhere; }
.line small { display: block; font-size: var(--type-0); color: var(--text-muted); }
</style>
