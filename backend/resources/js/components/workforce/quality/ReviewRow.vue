<script setup>
/* One review in a list: which work, whose it is, who looks at it and what they said. It opens on its own page. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import StateMark from '../shared/StateMark.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { amidLine, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line as the server tells a review. */
    review: { type: Object, required: true },
    /** It waits for whoever reads this. */
    mine: { type: Boolean, default: false },
    /** What the list says once for all it is true of: `kind`, `why`, `state`, `verdict`. */
    without: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.${key}`, values);
const told = computed(() => (props.review.verdict ? markOf('verdict', props.review.verdict) : markOf('review', props.review.state)));
const when = computed(() => (props.review.given_at
    ? word('review.givenAt', { when: formatDateTime(props.review.given_at, locale.value) })
    : word('review.askedAt', { when: formatDateTime(props.review.asked_at, locale.value) })));
/** Who did it, what of its kind the list has not said, when, and what was found. */
const line = computed(() => isolateFigures(inOneLine([
    `${word('review.madeBy')} ${props.review.made_by ? inLocale(props.review.made_by, 'name', locale.value) : t('workforce.parts.nobody')}`,
    ...['kind', 'why'].filter((key) => !props.without.includes(key)).map((key) => amidLine(saidIn(props.review[key], locale.value))), amidLine(when.value),
], locale.value)));
/** That an AI looked and who asked for the work themselves stands beside every such review. */
const remarks = computed(() => props.review.remarks.map((one) => saidIn(one, locale.value)));
const issues = computed(() => [...new Set(props.review.findings.map(({ issue }) => saidIn(issue, locale.value)))]);
</script>

<template>
  <OneLine :who="review.made_by" :name="review.order.title ?? word('review.noTitle')" :to="review.to">
    <template #under>
      <span>{{ line }}</span>
      <strong v-for="one in issues" :key="one">{{ one }}</strong>
      <p v-for="one in remarks" :key="one" class="whole">{{ one }}</p>
    </template>
    <template #end>
      <strong v-if="mine">{{ word('review.yours') }}</strong>
      <span v-else-if="review.reviewer || review.given_at">{{ word(review.given_at ? 'review.lookedBy' : review.state.code === 'waiting' ? 'review.waitsFor' : 'review.wasWith') }} <bdi>{{ inLocale(review.reviewer, 'name', locale) ?? t('workforce.parts.nobody') }}</bdi></span>
      <span v-else>{{ word('overview.nobodyAsked') }}</span>
      <StateMark v-if="!without.includes(review.verdict ? 'verdict' : 'state')" :told="told" />
    </template>
  </OneLine>
</template>

<style scoped>
.whole { flex: 0 0 100%; padding-inline-end: max(0px, 100% - 72ch); }
strong { font-weight: 500; color: var(--text); }
</style>
