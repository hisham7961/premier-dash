<script setup>
/*
 * One year of the books, month by month: those that are closed and signed, those being worked on, and those nobody has opened. A
 * quarter and the year itself lie under the months they take in. Each set of books has a line of its own, and each period opens its page.
 */
import { computed, ref } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatMonthOfYear } from '../../../lib/format.js';
import { OWN_BOOKS } from '../../../lib/legalEntities.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the list of closings has them. */
    periods: { type: Array, required: true },
    open: { type: Function, required: true },
});
const { t, locale } = useI18n();

const MONTHS_OF = { month: 1, quarter: 3, half: 6, year: 12 };
const yearOf = (row) => row.period_start.slice(0, 4);
const years = computed(() => [...new Set(props.periods.map(yearOf))].sort());
const chosen = ref(null);
const year = computed(() => (years.value.includes(chosen.value) ? chosen.value : years.value.at(-1)));
const at = computed(() => years.value.indexOf(year.value));

const stateOf = (row) => (row.status === 'approved' ? 'closed' : row.waiting || row.status === 'in_review' ? 'waits' : 'work');
/** Where it lies among the twelve, by its first and its last day. */
function placeOf(row) {
    const from = Number(row.period_start.slice(5, 7));
    const to = row.period_end?.slice(0, 4) === yearOf(row) ? Number(row.period_end.slice(5, 7)) : Math.min(12, from + (MONTHS_OF[row.scope] ?? 1) - 1);

    return { from, wide: Math.max(1, to - from + 1) };
}

const books = computed(() => {
    // In the order the list names the companies.
    const by = new Map();
    for (const row of props.periods) {
        const key = row.company_id ?? `${OWN_BOOKS} ${row.legal_entity_id}`;
        if (!by.has(key)) by.set(key, { key, name: inLocale(row, 'company', locale.value), periods: [] });
        if (yearOf(row) === year.value) by.get(key).periods.push({ row, ...placeOf(row), is: stateOf(row), name: inLocale(row, 'name', locale.value), said: inLocale(row, 'status_label', locale.value) });
    }

    return [...by.values()].map((one) => ({
        ...one,
        months: Array.from({ length: 12 }, (_, n) => one.periods.find(({ from, wide }) => wide === 1 && from === n + 1) ?? null),
        longer: one.periods.filter(({ wide }) => wide > 1).sort((a, b) => a.wide - b.wide || a.from - b.from),
        /** Nobody opened the month by itself, and a longer period that is signed takes it in. */
        isWithin: (n) => one.periods.some(({ from, wide, is }) => wide > 1 && is === 'closed' && n + 1 >= from && n + 1 < from + wide),
    }));
});
const months = computed(() => Array.from({ length: 12 }, (_, n) => {
    const on = `${year.value}-${String(n + 1).padStart(2, '0')}`;

    return { on, name: formatMonthOfYear(`${on}-01`, locale.value), isNow: today().startsWith(on), isAhead: on > today().slice(0, 7) };
}));
const KEY = ['closed', 'waits', 'work', 'none'];
</script>

<template>
  <div class="year" :class="{ 'year--several': books.length > 1 }">
    <div class="year__head">
      <h3>{{ t('legal.closing.year.title', { year }) }}</h3>
      <div v-if="years.length > 1" class="year__ways">
        <button type="button" :disabled="at === 0" :aria-label="t('legal.closing.year.before')" @click="chosen = years[at - 1]"><UiIcon name="chevron" class="year__back" :size="16" /></button>
        <button type="button" :disabled="at === years.length - 1" :aria-label="t('legal.closing.year.after')" @click="chosen = years[at + 1]"><UiIcon name="chevron" class="mirror" :size="16" /></button>
      </div>
      <ul class="year__key" aria-hidden="true"><li v-for="key in KEY" :key="key"><i :class="`is-${key}`" />{{ t(`legal.closing.year.${key}`) }}</li></ul>
    </div>
    <div v-for="one in books" :key="one.key" class="year__books">
      <p v-if="books.length > 1" class="year__whose"><bdi>{{ one.name }}</bdi></p>
      <div class="year__line">
        <template v-for="(month, n) in months" :key="month.on">
          <router-link v-if="one.months[n]" :to="open(one.months[n].row)" class="cell" :class="`is-${one.months[n].is}`" :style="{ gridColumn: n + 1 }" :aria-label="`${one.months[n].name}, ${one.months[n].said}`" :title="`${one.months[n].name}, ${one.months[n].said}`"><UiIcon v-if="one.months[n].is === 'closed'" name="check" :size="18" /></router-link>
          <span v-else class="cell is-none" :class="{ 'is-ahead': month.isAhead, 'is-within': one.isWithin(n) }" :style="{ gridColumn: n + 1 }" aria-hidden="true" />
        </template>
        <router-link v-for="long in one.longer" :key="long.row.id" :to="open(long.row)" class="cell cell--long" :class="`is-${long.is}`" :style="{ gridColumn: `${long.from} / span ${long.wide}`, gridRow: long.wide === 12 ? 3 : 2 }" :aria-label="`${long.name}, ${long.said}`"><span>{{ long.name }}</span></router-link>
      </div>
    </div>
    <div class="year__months" aria-hidden="true"><span v-for="month in months" :key="month.on" :class="{ 'is-now': month.isNow }">{{ month.name }}</span></div>
  </div>
</template>

<style scoped>
.year { min-inline-size: 0; }
.year__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-end: var(--space-3); }
.year__head h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.year__ways { display: flex; }
.year__ways button { display: grid; place-items: center; inline-size: 36px; block-size: 36px; padding: 0; border: 0; border-radius: var(--corner-pill); background: none; color: var(--text); cursor: pointer; }
.year__ways button:disabled { opacity: 0.3; cursor: default; }
.year__back { rotate: 180deg; }
[dir='rtl'] .year__back { rotate: 0deg; }
.year__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; margin-inline-start: auto; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.year__key li { display: flex; align-items: center; gap: 6px; }
.year__key i { inline-size: 12px; block-size: 12px; border-radius: 4px; }
.year__books + .year__books { margin-block-start: var(--space-3); }
.year__whose { margin: 0 0 var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.year__line, .year__months { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 5px; }
.year__months { margin-block-start: var(--space-2); font-size: var(--type-0); text-align: center; color: var(--text-2); }
.year__months .is-now { font-weight: var(--weight-lead); color: var(--text); }
.cell { grid-row: 1; display: grid; place-items: center; block-size: 104px; border-radius: var(--corner-small); color: var(--sky-on); text-decoration: none; }
.year--several .cell { block-size: 46px; }
.cell--long, .year--several .cell--long { block-size: 36px; overflow: hidden; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); white-space: nowrap; }
.is-closed { background: linear-gradient(to top, var(--sky-hue), color-mix(in srgb, var(--sky-hue) 72%, white)); }
.is-waits { background: linear-gradient(to top, var(--lime-hue), color-mix(in srgb, var(--lime-hue) 72%, white)); color: var(--lime-on); }
.is-work { background: repeating-linear-gradient(115deg, color-mix(in srgb, var(--now) 60%, transparent) 0 3px, transparent 3px 9px); box-shadow: inset 0 0 0 2px var(--now); color: var(--text); }
.cell--long.is-work { background: none; }
.is-none { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 9px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-none.is-within { background: color-mix(in srgb, var(--sky-hue) 26%, transparent); box-shadow: none; }
.is-none.is-ahead { background: none; box-shadow: inset 0 0 0 1.5px var(--rest); }
@media (max-width: 640px) { .year__line, .year__months { gap: 3px; } .cell { block-size: 72px; border-radius: var(--corner-mark); } .year__months { font-size: 0; } .year__months span:nth-child(3n + 1) { grid-column: span 3; font-size: var(--type-0); text-align: start; } .year__months span:not(:nth-child(3n + 1)) { display: none; } .year__key { margin-inline-start: 0; } .cell--long span { overflow: hidden; text-overflow: ellipsis; max-inline-size: 100%; } }
</style>
