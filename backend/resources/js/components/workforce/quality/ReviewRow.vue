<script setup>
/* One review in a list: which work, whose it is, who looks at it and what they said. It opens on its own page. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line as the server tells a review. */
    review: { type: Object, required: true },
    /** It waits for whoever reads this. */
    mine: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.${key}`, values);
const told = computed(() => (props.review.verdict ? markOf('verdict', props.review.verdict) : markOf('review', props.review.state)));
const when = computed(() => (props.review.given_at
    ? word('review.givenAt', { when: formatDateTime(props.review.given_at, locale.value) })
    : word('review.askedAt', { when: formatDateTime(props.review.asked_at, locale.value) })));
/** That an AI looked and who asked for the work themselves stands beside every such review. */
const remarks = computed(() => props.review.remarks.map((one) => saidIn(one, locale.value)));
const issues = computed(() => [...new Set(props.review.findings.map(({ issue }) => saidIn(issue, locale.value)))]);
</script>

<template>
  <li class="row">
    <div class="row__what">
      <p class="row__title"><OpenableName :to="review.to"><bdi>{{ review.order.title ?? word('review.noTitle') }}</bdi></OpenableName></p>
      <p class="row__about"><span>{{ saidIn(review.kind, locale) }}</span><span>{{ saidIn(review.why, locale) }}</span><span>{{ isolateFigures(when) }}</span></p>
      <p v-if="issues.length > 0" class="row__about"><strong v-for="one in issues" :key="one">{{ one }}</strong></p>
      <p v-for="one in remarks" :key="one" class="row__about">{{ one }}</p>
    </div>
    <div class="row__who"><span class="row__label">{{ word('review.madeBy') }}</span><WhoLine :who="review.made_by" :size="28" /></div>
    <div class="row__who"><span class="row__label">{{ word(review.given_at ? 'review.lookedBy' : 'review.waitsFor') }}</span><WhoLine :who="review.reviewer" :size="28" /></div>
    <div class="row__state"><StateMark :told="told" /><strong v-if="mine" class="row__mine">{{ word('review.yours') }}</strong></div>
  </li>
</template>

<style scoped>
.row { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 1.2fr) minmax(0, 1.2fr) minmax(8.5rem, auto); align-items: start; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); border-block-end: 1px solid var(--border); }
.row:last-child { border-block-end: 0; }
.row p { margin: 0; }
.row__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; overflow-wrap: anywhere; }
.row__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.row__who { display: grid; gap: var(--space-1); min-width: 0; }
.row__label { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-muted); }
.row__state { display: grid; justify-items: start; gap: var(--space-1); }
.row__mine { font-size: var(--type-1); color: var(--brand-ink); }
@media (max-width: 900px) {
    .row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .row__what, .row__state { grid-column: 1 / -1; }
    .row__state { display: flex; align-items: center; gap: var(--space-3); }
}
@media (max-width: 520px) { .row { grid-template-columns: minmax(0, 1fr); } }
</style>
