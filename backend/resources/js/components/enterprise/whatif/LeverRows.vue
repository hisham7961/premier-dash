<script setup>
/* The levers of one part: what each is now and where that comes from, and a field for what is tried. Nothing said keeps it as it is. */
import UiInput from '../../UiInput.vue';
import { computed } from 'vue';
import { formatDate, formatNumber, quantityDecimals } from '../../../lib/format.js';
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
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const unitOf = (lever) => (lever.unit === 'money' ? props.currency : lever.unit === 'number' ? '' : word(`units.${lever.unit}`));
const cases = computed(() => [['tried', props.middle], ...(props.careful === null ? [] : [['careful', props.careful], ['hopeful', props.hopeful]])]);

/** What stands now, and in words of its own why there is nothing. A lever the facts say nothing of takes what is usual. */
function standing(lever) {
    const its = props.now[lever.key] ?? null;
    const figure = (value) => `${formatNumber(value, { locale: locale.value, decimals: quantityDecimals(value) })} ${unitOf(lever)}`.trim();
    if (its?.state === 'withheld') return { value: word('withheld'), about: null };
    if ((its?.value ?? null) !== null) return { value: figure(its.value), about: [its.state === 'estimated' ? word('estimated') : null, its.to ? word('asOf', { day: formatDate(its.to, locale.value) }) : null, sentenceOf(its.why, locale.value)].filter(Boolean).join('. ') || null };
    if (lever.usual !== null) return { value: figure(lever.usual), about: word('assumed') };

    return { value: word('notKnown'), about: sentenceOf(its?.why, locale.value) || null };
}
const rows = computed(() => props.levers.map((lever) => ({ ...lever, name: sentenceOf(lever.title, locale.value), ...standing(lever) })));
</script>

<template>
  <ul class="levers" :class="{ 'levers--cases': cases.length > 1 }">
    <li v-for="row in rows" :key="row.key" class="levers__row">
      <div class="levers__what">
        <p class="levers__name">{{ row.name }}</p>
        <p class="levers__now"><span class="levers__label">{{ word('now') }}</span> <bdi>{{ row.value }}</bdi></p>
        <p v-if="row.about" class="levers__about">{{ row.about }}</p>
        <p v-if="missing.includes(row.key)" class="levers__needed">{{ word('needed') }}</p>
      </div>
      <div class="levers__fields">
        <label v-for="[name, values] in cases" :key="name" class="levers__field">
          <span class="levers__label">{{ word(name) }}<template v-if="unitOf(row)"> (<bdi>{{ unitOf(row) }}</bdi>)</template></span>
          <UiInput v-model="values[row.key]" inputmode="decimal" numeric :invalid="name === 'tried' && missing.includes(row.key)" :aria-label="`${called}, ${row.name}, ${word(name)}`" />
        </label>
      </div>
    </li>
  </ul>
</template>

<style scoped>
/* Two rows beside each other where there is one field to a lever; a lever with three cases takes the whole line. */
.levers { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 24rem), 1fr)); gap: var(--space-5) var(--space-8); margin: 0; padding: 0; list-style: none; }
.levers--cases { grid-template-columns: minmax(0, 1fr); }
.levers__row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-2) var(--space-4); align-items: start; }
.levers__name, .levers__now, .levers__about, .levers__needed { margin: 0; line-height: var(--leading-body); }
.levers__name { font-weight: 500; }
.levers__now { font-size: var(--type-1); }
.levers__label, .levers__about { font-size: var(--type-0); color: var(--text-3); }
.levers__needed { font-size: var(--type-1); color: var(--danger-text); }
.levers__fields { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.levers__field { display: grid; gap: var(--space-1); inline-size: 132px; }
@container (max-width: 34rem) { .levers__row { grid-template-columns: minmax(0, 1fr); } .levers__field { flex: 1 1 96px; inline-size: auto; } }
</style>
