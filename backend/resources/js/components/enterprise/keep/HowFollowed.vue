<script setup>
/* How often a procedure was followed, which steps were left out or came in another order, and the cases it is seen in. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ followed: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const steps = computed(() => [...props.followed.steps].sort((a, b) => b.count - a.count).map((one) => ({ key: `${one.how}-${one.activity}`, name: one.activity, about: [`${say(one.title)}: ${number(one.count)}`] })));
const cases = computed(() => props.followed.otherwise.map((one) => ({ key: one.key, name: one.key, to: one.link, state: say(one.title), tone: 'warning', about: [one.steps.join(locale.value === 'ar' ? '، ' : ', '), word('caseLine', { day: formatDate(one.began, locale.value), n: one.version })] })));
</script>

<template>
  <NothingYet v-if="!followed.is_known" :text="say(followed.why)" />
  <div v-else class="followed">
    <dl class="counts"><div v-for="one in followed.counts" :key="one.key"><dt>{{ say(one.title) }}</dt><dd>{{ number(one.count) }}</dd></div></dl>
    <p class="quiet">{{ word('casesOf', { n: number(followed.cases), from: formatDate(followed.from, locale), to: formatDate(followed.to, locale) }) }} <template v-if="!followed.is_all">{{ word('notAllCases') }}</template> <template v-if="followed.before > 0">{{ word('beforeAny', { n: number(followed.before) }) }}</template></p>
    <RowList v-if="steps.length > 0" :rows="steps" />
    <FoldedPart v-if="cases.length > 0" :label="word('theCases')"><RowList :rows="cases" bare /></FoldedPart>
    <p v-if="followed.not_measured.length > 0" class="quiet">{{ word('notMeasured', { steps: followed.not_measured.join(locale === 'ar' ? '، ' : ', ') }) }}</p>
  </div>
</template>

<style scoped>
.followed { display: grid; gap: var(--space-3); }
.counts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 140px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
dt, .quiet { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-4); font-weight: 500; font-variant-numeric: tabular-nums; }
.quiet { margin: 0; line-height: var(--leading-body); }
</style>
