<script setup>
/*
 * What is said of a result in a review: the verdict to be given, where it is this reader's; whom it waits for and why it is not theirs;
 * or the verdict that was given, as the largest word, with who looked, when, what was found and the note.
 */
import { computed } from 'vue';
import GiveReview from './GiveReview.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import WhoLine from '../shared/WhoLine.vue';
import { inOneLine, saidIn } from '../../../lib/bilingual.js';
import { markOf } from '../../../lib/workforce/quality.js';
import { onSignal } from '../../../lib/signal.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ review: { type: Object, required: true }, grips: { type: [String, Object, Boolean], default: undefined } });
defineEmits(['given']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.quality.review.${key}`);
const waits = computed(() => props.review.state.code === 'waiting');
const isYours = computed(() => waits.value && props.review.may.includes('give'));
/** Whoever may judge here need not be the one it was asked of: then that one is named too. */
const reader = `u${useAuthStore().user?.id}`;
const isOfAnother = computed(() => isYours.value && props.review.reviewer?.id !== reader);
const wasWith = computed(() => !waits.value && !props.review.verdict && props.review.reviewer);
const HUES = { accepted: 'teal', returned: 'amber', refused: 'coral' };
const look = computed(() => (isYours.value ? onSignal(true) : { hue: waits.value ? 'sky' : HUES[props.review.verdict?.code] ?? 'graphite' }));
const told = computed(() => (props.review.verdict ? markOf('verdict', props.review.verdict) : markOf('review', props.review.state)));
const whyNot = computed(() => props.review.why_not.map((one) => ({ text: one.en, text_ar: one.ar })));
</script>

<template>
  <Tile v-bind="look" :title="isYours ? t('workforce.quality.give.title') : word('verdict')" :grips="grips">
    <div class="verdict">
      <template v-if="isYours"><p>{{ t('workforce.quality.give.how') }}</p><div v-if="isOfAnother" class="verdict__asked"><span>{{ word('waitsFor') }}</span><WhoLine :who="review.reviewer" :size="32" /></div><GiveReview :review="review" @given="$emit('given')" @changed="$emit('given')" /></template>
      <template v-else>
        <p class="verdict__state" :class="{ 'verdict__state--given': review.verdict }"><StateMark :told="told" /></p>
        <div v-if="waits || review.verdict" class="verdict__who"><WhoLine :who="review.reviewer" :size="44" /><SinceWhen :on="waits ? review.asked_at : review.given_at" /></div>
        <div v-else-if="wasWith" class="verdict__asked"><span>{{ word('wasWith') }}</span><WhoLine :who="review.reviewer" :size="32" /></div>
        <blockquote v-if="review.note" dir="auto">{{ review.note }}</blockquote>
        <ul v-if="review.findings.length > 0" class="verdict__found" :aria-label="word('findings')">
          <li v-for="(one, index) in review.findings" :key="index">
            <strong>{{ inOneLine([saidIn(one.issue, locale), saidIn(one.severity, locale)], locale) }}</strong><p v-if="one.said" dir="auto">{{ one.said }}</p>
            <OpenableLink v-if="one.order" :to="one.order.to">{{ word('findingTask') }}</OpenableLink><p v-else-if="one.not_given">{{ word('noTask') }} {{ saidIn(one.not_given, locale) }}</p>
          </li>
        </ul>
        <SaidLines v-if="waits && whyNot.length > 0" :title="word('notYours')" :said="whyNot" />
      </template>
      <div class="verdict__ways"><OpenableLink :to="review.order.to">{{ word('toWork') }}</OpenableLink><OpenableLink :to="review.result.to">{{ word('toResult') }}</OpenableLink></div>
    </div>
  </Tile>
</template>

<style scoped>
.verdict { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; flex: 1 1 auto; font-size: var(--type-1); line-height: var(--leading-body); }
.verdict p { margin: 0; }
.verdict__state :deep(.chip) { white-space: normal; padding: 0; min-height: 0; border: 0; color: inherit; background: none; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.verdict__state--given :deep(.chip) { font-size: var(--type-6); }
.verdict__state--given :deep(svg) { inline-size: var(--space-5); block-size: var(--space-5); }
.verdict__who { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.verdict__asked { display: grid; gap: var(--space-1); }
.verdict blockquote { margin: 0; font-size: var(--type-3); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.verdict__found { display: grid; gap: var(--space-3); list-style: none; margin: 0; padding: 0; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.verdict__found p { font-size: var(--type-3); }
.verdict__found strong { font-weight: var(--weight-name); }
.verdict__ways { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin-block-start: auto; }
.verdict a { display: inline-flex; align-items: center; min-height: 40px; color: inherit; font-weight: var(--weight-name); }
</style>
