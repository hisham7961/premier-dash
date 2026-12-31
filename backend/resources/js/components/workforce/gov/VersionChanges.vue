<script setup>
/* What a version of an employee changes against the one in force: before and after, or added and taken away. A first one changes nothing and is said to be the first. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatList, formatNumber } from '../../../lib/format.js';
import { digitsAsSet } from '../../../lib/workforce/cost.js';
import { namesOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    version: { type: Object, required: true },
    /** It stands in the piece of what a request rests on, and has no ground of its own. */
    within: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.gov.changes.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const isFirst = computed(() => props.version.before === null);
const levelOf = (level) => (level === null ? word('none') : t(`workforce.parts.level.names.${level}`));
const listed = (many) => formatList(namesOf(many, locale.value), locale.value);
const SPANS = ['month', 'day', 'run'];
const amounts = (budget) => SPANS.filter((span) => budget?.[span]).map((span) => ({ span, value: budget[span], currency: budget.currency }));
const called = computed(() => (isFirst.value ? word('first') : word('title', { n: number(props.version.before) })));
/** Of a first version everything is new, and stands above already. */
const changes = computed(() => (isFirst.value ? [] : props.version.changes));
const paid = computed(() => amounts(props.version.budget));
</script>

<template>
  <component :is="within ? 'div' : WorkforceRegion" v-bind="within ? {} : { title: called, subtitle: isFirst ? word('firstNote') : null }">
    <div class="both">
    <div v-if="within" class="cost">
      <h3>{{ called }}</h3>
      <p v-if="isFirst">{{ word('firstNote') }}</p>
    </div>
    <dl v-if="changes.length > 0" class="changes">
      <div v-for="one in changes" :key="one.what">
        <dt>{{ word(`what.${one.what}`) }}</dt>
        <dd v-if="one.what === 'level'">{{ word('fromTo', { from: levelOf(one.from), to: levelOf(one.to) }) }}</dd>
        <dd v-else-if="one.what === 'budget'">
          <p v-for="[key, side] in [['before', one.from], ['after', one.to]]" :key="key"><span class="changes__side">{{ word(key) }}</span> <template v-if="amounts(side).length > 0"><span v-for="its in amounts(side)" :key="its.span" class="changes__amount"><MoneyText :value="its.value" :currency="its.currency" :decimals="digitsAsSet(its.value)" /> {{ t(`workforce.cost.windows.${its.span}`) }}</span></template><template v-else>{{ word('noBudget') }}</template></p>
        </dd>
        <dd v-else>
          <p v-if="one.added.length > 0"><span class="changes__side changes__side--more">{{ word('added') }}</span> {{ listed(one.added) }}</p>
          <p v-if="one.taken_away.length > 0"><span class="changes__side">{{ word('takenAway') }}</span> {{ listed(one.taken_away) }}</p>
        </dd>
      </div>
    </dl>
    <p v-else-if="!isFirst" class="changes__none">{{ word('nothing') }}</p>
    <div class="cost">
      <h3>{{ t('workforce.gov.approval.cost') }}</h3>
      <p v-if="paid.length > 0"><span v-for="its in paid" :key="its.span" class="changes__amount">{{ word('atMost') }} <MoneyText :value="its.value" :currency="its.currency" :decimals="digitsAsSet(its.value)" /> {{ t(`workforce.cost.windows.${its.span}`) }}</span></p>
      <p v-else>{{ word('costsNothing') }}</p>
    </div>
    </div>
  </component>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-3); margin: 0; }
.changes dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.changes dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.changes p, .changes__none, .cost p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.changes__side { font-weight: 500; }
.changes__side--more { color: var(--warning-text); }
.changes__amount { margin-inline-end: var(--space-3); }
/* What it changes and what it costs are read beside each other; a first version has the cost alone. */
.both { display: grid; gap: var(--space-4) var(--space-7); grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); }
.cost h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); }
</style>
