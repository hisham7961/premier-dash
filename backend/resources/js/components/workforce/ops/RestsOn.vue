<script setup>
/* What the tower rests on: how old the books are, what today has cost, and whether the models and the research answer. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { digitsFor } from '../../../lib/workforce/cost.js';
import { modelSays } from '../../../lib/workforce/health.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `GET tower` */
    now: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.tower.${key}`, words);
const cost = computed(() => props.now.cost_today);
const model = computed(() => modelSays(props.now.models, t, tn));
/** A day can cost less than a cent, and that is not nothing. */
const digits = computed(() => digitsFor(cost.value.total, cost.value.actual, cost.value.estimated, cost.value.held));
/** An amount in a sentence, with its currency. */
const amount = (value) => `${formatDecimal(value, { decimals: digits.value, locale: locale.value })} ${cost.value.currency}`;
/** Only what this reader may turn is told, so that nothing of it is said to anybody else. */
const switches = computed(() => props.now.switches.filter(({ what }) => what.startsWith('research')));
const off = computed(() => switches.value.filter(({ on }) => !on).map(({ name }) => (name ? asWritten(saidIn(name, locale.value)) : word('research'))));
</script>

<template>
  <WorkforceRegion :title="word('rests')">
    <template #actions><OpenableLink class="health" to="/workforce/health">{{ word('health') }}</OpenableLink></template>
    <dl class="rests">
      <div><dt>{{ word('books') }}</dt><dd>{{ now.books_read.oldest ? isolateFigures(word('oldest', { when: formatDateTime(now.books_read.oldest, locale) })) : saidIn(now.books_read.why, locale) }}</dd></div>
      <div v-if="cost">
        <dt>{{ word('cost') }}</dt>
        <dd>
          <OpenableLink to="/workforce/costs"><MoneyText :value="cost.total" :currency="cost.currency" :decimals="digits" /></OpenableLink>
          <span v-if="Number(cost.total) > 0">{{ isolateFigures(word('costParts', { actual: amount(cost.actual), estimated: amount(cost.estimated), held: amount(cost.held) })) }}</span>
          <span v-if="cost.unmeasured > 0">{{ isolateFigures(tn('workforce.ops.tower.unmeasured', cost.unmeasured)) }}</span>
        </dd>
      </div>
      <div><dt>{{ word('models') }}</dt><dd :class="{ bad: now.models.state === 'open' }">{{ isolateFigures(model) }}</dd></div>
      <div v-if="switches.length > 0"><dt>{{ word('research') }}</dt><dd :class="{ bad: off.length > 0 }">{{ off.length === 0 ? word('researchOn') : word('researchOff', { names: formatList(off, locale) }) }}</dd></div>
    </dl>
  </WorkforceRegion>
</template>

<style scoped>
.rests { display: grid; margin: 0; font-size: var(--type-1); line-height: var(--leading-read); }
.rests > div { display: grid; gap: 0 var(--space-4); padding: var(--space-2) 0; border-block-end: 1px solid var(--border); }
.rests > div:last-child { border-block-end: 0; }
.rests dt { font-weight: 500; color: var(--text); }
.rests dd { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; color: var(--text-muted); overflow-wrap: anywhere; }
.rests .bad { color: var(--warning-text); }
.health { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (min-width: 640px) { .rests > div { grid-template-columns: 190px minmax(0, 1fr); } }
</style>
