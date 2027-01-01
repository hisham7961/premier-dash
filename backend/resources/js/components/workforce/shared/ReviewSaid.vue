<script setup>
/*
 * One review in whole: the verdict and why it was asked for, who looked and by which method, what was found
 * and what became of it, and whatever has to stand beside it. That an AI looked is said each time.
 */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import StateMark from './StateMark.vue';
import WhoLine from './WhoLine.vue';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line as `GET quality/reviews` tells it. */
    review: { type: Object, required: true },
    /** Among others: in short, with the way to its own page. */
    leads: { type: Boolean, default: false },
    /** The verdict, who looked, when, what was found and the note stand beside it already. */
    rest: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.review.${key}`, values);
const isGiven = computed(() => props.review.verdict !== null);
const told = computed(() => (isGiven.value ? markOf('verdict', props.review.verdict) : markOf('review', props.review.state)));
const at = (moment) => formatDateTime(moment, locale.value);
/** Where it leads to its own page, only what the reader of the work asks of it stands here. */
const IN_SHORT = ['method', 'qualification', 'given', 'asked'];
const facts = computed(() => [
    { key: 'kind', label: word('kind'), value: saidIn(props.review.kind, locale.value), sentence: true },
    { key: 'why', label: word('askedFor'), value: saidIn(props.review.why, locale.value), sentence: true },
    { key: 'level', label: word('level'), value: saidIn(props.review.level, locale.value), sentence: true },
    { key: 'method', label: word('method'), value: saidIn(props.review.method, locale.value), sentence: true },
    { key: 'qualification', label: word('qualification'), value: props.review.qualification },
    { key: 'asked', label: word('asked'), value: at(props.review.asked_at) },
    { key: 'given', label: word('given'), value: props.review.given_at ? at(props.review.given_at) : null },
].filter(({ key }) => !(props.rest && isGiven.value && key === 'given')).filter(({ key }) => !props.leads || (IN_SHORT.includes(key) && (key !== 'asked' || !isGiven.value))));
const remarks = computed(() => props.review.remarks.map((one) => saidIn(one, locale.value)));
const aside = computed(() => (props.review.set_aside === null ? null : word('setAside', {
    checks: formatList(props.review.set_aside.checks.map((one) => inLocale(one, 'name', locale.value)), locale.value),
    who: inLocale(props.review.set_aside.by, 'name', locale.value) ?? t('workforce.parts.nobody'), when: at(props.review.set_aside.at),
})));
</script>

<template>
  <article class="said">
    <p v-if="!rest" class="said__head"><StateMark :told="told" /><StateMark v-if="review.severity && review.severity.code !== 'note'" :told="markOf('severity', review.severity)" /></p>
    <div v-if="!rest || review.answers_to" class="said__who">
      <div v-if="!rest"><span class="said__label">{{ word(isGiven ? 'lookedBy' : review.state.code === 'waiting' ? 'waitsFor' : 'wasWith') }}</span><WhoLine :who="review.reviewer" :size="32" /></div>
      <div v-if="review.answers_to"><span class="said__label">{{ word('answersTo') }}</span><WhoLine :who="review.answers_to" :size="32" /></div>
    </div>
    <SaidLines v-if="remarks.length > 0" :said="remarks" />
    <blockquote v-if="review.note && !rest" class="said__note" dir="auto">{{ review.note }}</blockquote>
    <div v-if="review.findings.length > 0 && !rest" class="said__found">
      <h4>{{ word('findings') }}</h4>
      <ul>
        <li v-for="(one, index) in review.findings" :key="index">
          <StateMark :told="markOf('severity', one.severity)" />
          <div><strong>{{ saidIn(one.issue, locale) }}</strong><p v-if="one.said" dir="auto">{{ one.said }}</p><OpenableLink v-if="one.order" class="said__way" :to="one.order.to">{{ word('findingTask') }}</OpenableLink><p v-else-if="one.not_given">{{ word('noTask') }} {{ saidIn(one.not_given, locale) }}</p></div>
        </li>
      </ul>
    </div>
    <div v-if="aside" class="said__aside"><p>{{ isolateFigures(aside) }}</p><p v-if="review.set_aside.why" dir="auto">{{ review.set_aside.why }}</p></div>
    <FactList :facts="facts" />
    <OpenableLink v-if="leads" class="said__way" :to="review.to">{{ word('open') }}</OpenableLink>
  </article>
</template>

<style scoped>
.said { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.said p { margin: 0; }
.said__head { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-2); }
.said__who { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.said__who > div { display: grid; gap: var(--space-1); min-width: 0; }
.said__label { font-size: var(--type-0); color: var(--text-muted); }
.said__note { margin: 0; padding-inline-start: var(--space-3); border-inline-start: 2px solid var(--border-strong); font-size: var(--type-1); line-height: var(--leading-body); white-space: pre-line; overflow-wrap: anywhere; }
.said__found h4 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.said__found ul { display: grid; gap: var(--space-2); list-style: none; margin: 0; padding: 0; }
.said__found li { display: grid; grid-template-columns: minmax(6.5rem, auto) minmax(0, 1fr); align-items: start; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.said__found p { overflow-wrap: anywhere; }
.said__aside { padding: var(--space-3) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); background: var(--warning-tint); color: var(--warning-text); border-radius: var(--radius-sm); }
.said__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 520px) { .said__found li { grid-template-columns: minmax(0, 1fr); } }
</style>
