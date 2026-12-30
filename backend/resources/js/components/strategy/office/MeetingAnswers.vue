<script setup>
/*
 * The six questions of the meeting as the way through it, and the answer of the open one beside them, with the name of whoever looks
 * after it. A point stands under the first question it answers; another one it answers too names that question and leads there. No model
 * is needed for any of them.
 */
import { computed, ref } from 'vue';
import BriefPoints from './BriefPoints.vue';
import NotKnown from './NotKnown.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import UiButton from '../../UiButton.vue';
import { briefAt } from '../../../lib/strategy/office.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    work: { type: Object, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key) => t(`strategy.office.office.${key}`);

const answers = computed(() => {
    const first = new Map();

    return props.meeting.answers.map((one) => {
        const said = one.facts.filter(({ key }) => first.has(key)), facts = one.facts.filter(({ key }) => !first.has(key));
        facts.forEach(({ key }) => first.set(key, one));
        const before = [...new Set(said.map(({ key }) => first.get(key)))].map((other) => ({ key: other.key, question: sentenceOf(other.question, locale.value), count: said.filter(({ key }) => first.get(key) === other).length }));

        return { ...one, facts, before, asks: sentenceOf(one.question, locale.value), voiceName: sentenceOf(one.voice_name, locale.value) };
    });
});
const chosen = ref('');
const open = computed(() => answers.value.find(({ key }) => key === chosen.value) ?? answers.value[0] ?? null);
</script>

<template>
  <div class="answers">
    <ul class="answers__asks" :aria-label="word('answers')">
      <li v-for="one in answers" :key="one.key">
        <button type="button" :aria-pressed="one.key === open.key" @click="chosen = one.key"><span>{{ one.asks }}</span><small>{{ one.voiceName }}</small></button>
      </li>
    </ul>
    <article v-if="open" class="answer" aria-live="polite">
      <h3 class="sr-only">{{ open.asks }}</h3>
      <p class="answer__said">{{ isolateFigures(sentenceOf(open.said, locale)) }}</p>
      <BriefPoints v-if="open.facts.length > 0" :key="open.key" :facts="open.facts" :evidence="meeting.brief.evidence" :work="work" :most="5" />
      <p v-for="other in open.before" :key="other.key" class="answer__more">{{ isolateFigures(tn('strategy.office.office.saidUnder', other.count, { n: formatNumber(other.count, { locale }) })) }} <UiButton size="sm" variant="ghost" @click="chosen = other.key">{{ other.question }}</UiButton></p>
      <NotKnown v-if="open.not_known" :not-known="open.not_known" />
      <p class="answer__more"><template v-if="open.more > 0">{{ isolateFigures(tn('strategy.office.office.more', open.more)) }}{{ ' ' }}</template><OpenableLink class="way" :to="briefAt(meeting.brief_id)">{{ word('inBrief') }}</OpenableLink></p>
    </article>
  </div>
</template>

<style scoped>
.answers { flex: 1 1 auto; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5) var(--space-6); }
.answers__asks { display: grid; gap: var(--space-1); margin: 0 calc(-1 * var(--space-3)); padding: 0; list-style: none; }
@media (max-width: 719px) { .answers__asks { grid-template-columns: 1fr 1fr; } }
.answers__asks button { display: grid; align-content: center; gap: var(--space-1); inline-size: 100%; block-size: 100%; min-block-size: 52px; padding: var(--space-2) var(--space-3); border: 0; border-radius: var(--corner-inner); background: transparent; color: var(--text-2); font: inherit; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-word); text-align: start; cursor: pointer; }
.answers__asks small { font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-2); }
.answers__asks button:hover, .answers__asks button[aria-pressed='true'] { background: var(--control); color: var(--text); }
.answers__asks button[aria-pressed='true'] { font-weight: var(--weight-lead); background: var(--control-lit, var(--control)); }
.answer { display: grid; align-content: start; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.answer__said { margin: 0; max-width: 40rem; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); text-wrap: balance; }
.answer__more { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.answer__more { display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-2); }
.way { font-weight: var(--weight-word); color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }
@media (min-width: 720px) { .answers { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); } .answers__asks { grid-auto-rows: minmax(52px, 1fr); max-block-size: 34rem; } .answers__asks button { font-size: var(--type-3); } }
</style>
