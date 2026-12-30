<script setup>
/*
 * The levers of one part, a line each: what it is now, and a field for what is tried. Nothing said keeps it as it is. Where a figure
 * comes from can be a page of words, so it opens from the word for how sure it is. The first one leads: it is what the part is about.
 */
import UiInput from '../../UiInput.vue';
import { computed, reactive, ref, watch } from 'vue';
import { foldedOf } from '../../../lib/enterprise/whatif.js';
import { formatDate, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    levers: { type: Array, required: true },
    now: { type: Object, default: () => ({}) },
    /** Values that are typed, by the lever, and the same for the two outer cases where somebody sets them. */
    middle: { type: Object, required: true },
    careful: { type: Object, default: null },
    hopeful: { type: Object, default: null },
    currency: { type: String, required: true },
    missing: { type: Array, default: () => [] },
    called: { type: String, required: true },
    /** The day all of the page is known until: said by whoever stands around this, and not in every line. */
    day: { type: String, default: null },
    /** The answer it stands beside, where the part is too long to stand there whole. */
    after: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const unitOf = (lever) => (lever.unit === 'money' ? props.currency : lever.unit === 'number' ? '' : word(`units.${lever.unit}`));
const cases = computed(() => [['tried', props.middle], ...(props.careful === null ? [] : [['careful', props.careful], ['hopeful', props.hopeful]])]);
const open = reactive({});

/** What stands now, and in words of its own why there is nothing. A lever the facts say nothing of takes what is usual. */
function standing(lever) {
    const its = props.now[lever.key] ?? null;
    const figure = (value) => ({ digits: formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) }), unit: unitOf(lever) });
    const why = sentenceOf(its?.why, locale.value) || null;
    if (its?.state === 'withheld') return { label: word('now'), value: { digits: word('withheld'), unit: '' }, why: null };
    if ((its?.value ?? null) !== null) return { label: word('now'), value: figure(its.value), isEstimated: its.state === 'estimated', told: its.to && its.to !== props.day ? word('asOf', { day: formatDate(its.to, locale.value) }) : null, why };
    if (lever.usual !== null) return { label: word('assumed'), value: figure(lever.usual), why: null };

    return { label: word('now'), value: { digits: word('notKnown'), unit: '' }, isNeeded: lever.is_needed, why };
}
const rowsOf = (levers) => levers.map((lever) => ({ ...lever, name: sentenceOf(lever.title, locale.value), ...standing(lever) }));
// Which ones stay is settled when the answer comes, so that no field moves away under whoever types in it.
const kept = ref(null);
watch(() => props.after, (now) => { kept.value = now === null ? null : props.levers.filter(({ key, is_needed: isNeeded, usual }) => cases.value.some(([, values]) => (values?.[key] ?? '') !== '') || (isNeeded && usual === null && (props.now[key]?.value ?? null) === null)).map(({ key }) => key); }, { immediate: true });
const folded = computed(() => foldedOf(props.levers, props.now, props.middle, kept.value));
const parts = computed(() => [{ key: 'first', rows: rowsOf(folded.value.first) }, ...(folded.value.rest.length > 0 ? [{ key: 'rest', rows: rowsOf(folded.value.rest) }] : [])]);
</script>

<template>
  <div class="levers" :class="{ 'levers--cases': cases.length > 1 }">
    <component :is="part.key === 'rest' ? 'details' : 'div'" v-for="part in parts" :key="part.key" :open="part.key === 'rest' && folded.isSaid ? true : null" class="levers__part">
      <summary v-if="part.key === 'rest'">{{ word('more') }}<small>{{ inOneLine([...part.rows.map(({ name }) => name), ...($slots.rest ? [word('least'), word('most')] : [])], locale) }}</small></summary>
      <ul>
        <li v-for="(row, at) in part.rows" :key="row.key" class="levers__row" :class="{ 'levers__row--leads': part.key === 'first' && at === 0 }">
          <div class="levers__what">
            <p class="levers__name">{{ row.name }}</p>
            <p class="levers__now">
              <span class="levers__label">{{ row.label }}</span>{{ ' ' }}<bdi class="levers__value" :dir="row.value.unit === '%' ? 'ltr' : null">{{ row.value.digits }}<small v-if="row.value.unit">{{ ' ' }}{{ row.value.unit }}</small></bdi>
              <button v-if="row.why" type="button" class="levers__why" :aria-expanded="open[row.key] ? 'true' : 'false'" :aria-label="`${row.isEstimated ? word('estimated') : word('why')}, ${called}, ${row.name}`" @click="open[row.key] = !open[row.key]">{{ row.isEstimated ? word('estimated') : word('why') }}</button>
              <span v-else-if="row.isEstimated" class="levers__label">{{ word('estimated') }}</span>
              <span v-if="row.told" class="levers__label">{{ row.told }}</span>
            </p>
            <p v-if="row.isNeeded || missing.includes(row.key)" class="levers__ask" :class="{ 'levers__ask--now': missing.includes(row.key) }">{{ word('needed') }}</p>
          </div>
          <div class="levers__fields">
            <label v-for="[name, values] in cases" :key="name" class="levers__field">
              <span v-if="cases.length > 1" class="levers__label">{{ word(name) }}</span>
              <UiInput v-model="values[row.key]" inputmode="decimal" numeric :invalid="name === 'tried' && missing.includes(row.key)" :aria-label="`${called}, ${row.name}, ${word(name)}`" />
            </label>
            <bdi class="levers__unit">{{ unitOf(row) }}</bdi>
          </div>
          <p v-if="row.why && open[row.key]" class="levers__told">{{ row.why }}</p>
          <slot v-if="part.key === 'first' && at === 0" name="lead" />
        </li>
      </ul>
      <slot v-if="part.key === parts.at(-1).key" name="rest" />
    </component>
  </div>
</template>

<style scoped>
.levers { display: grid; gap: var(--space-4); container-type: inline-size; }
.levers ul { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3) var(--space-7); margin: 0; padding: 0; list-style: none; }
.levers__row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-4); align-items: center; align-content: start; }
.levers__name, .levers__now, .levers__told, .levers__ask { margin: 0; line-height: var(--leading-body); }
.levers__name { font-weight: var(--weight-name); font-size: var(--type-1); }
.levers__now { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); }
.levers__value { font-weight: var(--weight-figure); }
.levers__value small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-2); }
.levers__label, .levers__unit { font-size: var(--type-0); color: var(--text-3); }
.levers__why { min-block-size: 24px; padding: 0; border: 0; background: none; font: inherit; font-size: var(--type-0); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; cursor: pointer; }
.levers__why:hover { color: var(--text); }
.levers__ask { font-size: var(--type-0); font-weight: var(--weight-name); color: var(--watch); }
.levers__ask--now { color: var(--danger-text); }
.levers__told { grid-column: 1 / -1; max-inline-size: 76ch; max-block-size: 220px; overflow: auto; font-size: var(--type-0); color: var(--text-2); }
.levers__fields { display: flex; align-items: center; gap: var(--space-2); }
.levers__field { display: grid; gap: var(--space-1); inline-size: 112px; }
.levers__unit { min-inline-size: 28px; }
/* What the part is about: its name, what it is now, and the field, on the whole line. */
.levers__row--leads { grid-column: 1 / -1; padding-block-end: var(--space-2); }
.levers__row--leads .levers__value { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.levers__row--leads .levers__value small { font-size: var(--type-2); }
.levers--cases .levers__row { grid-template-columns: minmax(0, 1fr); }
.levers--cases .levers__fields { align-items: end; }
.levers--cases .levers__field { flex: 1 1 88px; inline-size: auto; max-inline-size: 160px; }
.levers--cases .levers__unit { padding-block-end: var(--space-3); }
.levers summary { min-block-size: var(--frame-touch); font-size: var(--type-1); font-weight: var(--weight-name); cursor: pointer; }
.levers summary small { display: block; font-size: var(--type-0); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.levers details[open] > ul { padding-block-start: var(--space-3); }
@container (max-width: 400px) { .levers__row--leads .levers__value { font-size: var(--type-4); } }
@container (min-width: 720px) { .levers ul { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@container (min-width: 1100px) { .levers:not(.levers--cases) .levers__row--leads { grid-template-columns: auto auto; justify-content: start; column-gap: var(--space-7); } .levers ul { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
</style>
