<script setup>
/*
 * The eight voices side by side: what each answers for, the option it speaks for and those it speaks against, why,
 * and what it holds against the others. They are rules over the same facts and are never called people.
 */
import { computed } from 'vue';
import BoardWords from './BoardWords.vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import NothingYet from '../../legal/NothingYet.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { optionName } from '../../../lib/strategy/board.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ session: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.voices.${key}`, values);
const named = (key) => asWritten(optionName(props.session.version, key) ?? key);
const facts = computed(() => new Map(props.session.facts.map((one) => [one.key, sentenceOf(one.said, locale.value)])));
const voices = computed(() => props.session.voices.map((one) => ({
    ...one, title: sentenceOf(one.name, locale.value), role: sentenceOf(one.answers_for, locale.value), assistant: saidIn(one.seat?.name, locale.value),
    says: one.position === 'for' ? word('for', { what: named(one.option) }) : one.position === 'failed' ? word('failed') : one.position ? word('abstains') : null,
    opposes: one.against?.length > 0 ? word('against', { what: formatList(one.against.map(named), locale.value) }) : null,
    tone: one.position === 'for' ? 'info' : one.position === 'failed' ? 'danger' : 'neutral',
    rests: (one.rests_on ?? []).map((key) => facts.value.get(key)).filter(Boolean),
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :withheld="session.voices_withheld">
    <NothingYet v-if="session.state !== 'heard'" :text="word('notHeard')" />
    <template v-else>
      <div class="agree">
        <StatusChip :tone="session.do_they_disagree ? 'warning' : 'neutral'" :label="word(session.do_they_disagree === null ? 'cannotTell' : session.do_they_disagree ? 'disagree' : 'agree')" />
        <SaidLines :said="session.agreement_note" />
      </div>
      <div class="voices">
        <article v-for="voice in voices" :key="voice.voice" class="voice">
          <header><h3>{{ voice.title }}</h3><p>{{ voice.role }}</p></header>
          <p v-if="voice.withheld" class="voice__none">{{ word('withheld') }}</p>
          <template v-else>
            <p class="voice__says">{{ isolateFigures(voice.says) }}</p>
            <p v-if="voice.opposes" class="voice__against">{{ isolateFigures(voice.opposes) }}</p>
            <SaidLines :title="word('reasons')" :said="voice.reasons" />
            <SaidLines :title="word('challenges')" :said="voice.challenges" />
            <SaidLines :title="word('alternatives')" :said="voice.alternatives" />
            <ConfidenceNote v-if="voice.confidence" :confidence="voice.confidence" />
            <details v-if="voice.rests.length > 0" class="voice__rests"><summary>{{ word('rests') }}</summary><SaidLines :said="voice.rests" /></details>
            <BoardWords v-if="voice.position && voice.position !== 'failed'" :session="session" :voice="voice.voice" @done="emit('done')" />
          </template>
          <p v-if="voice.assistant" class="voice__seat">{{ word('seat', { name: asWritten(voice.assistant) }) }}</p>
        </article>
      </div>
    </template>
  </CenterRegion>
</template>

<style scoped>
.agree { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-2); margin-block-end: var(--space-4); }
.voices { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 21rem), 1fr)); gap: var(--space-3); }
.voice { display: grid; align-content: start; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); padding: var(--space-4); background: var(--surface); border-radius: var(--radius-md); }
.voice p { margin: 0; }
.voice h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.voice header p, .voice__seat { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.voice__says { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); overflow-wrap: anywhere; }
.voice__against { font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
.voice__none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.voice__rests summary { min-height: 32px; font-size: var(--type-1); color: var(--text-muted); cursor: pointer; }
</style>
