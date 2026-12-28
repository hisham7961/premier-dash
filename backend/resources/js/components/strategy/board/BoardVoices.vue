<script setup>
/*
 * The eight voices, by the option they speak for, so that where they part is seen before anything is read: those with an
 * option first, then those with none. Each says what it answers for, why, and what it holds against the others. They are
 * rules over the same facts and are never called people.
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
    rests: (one.rests_on ?? []).map((key) => facts.value.get(key)).filter(Boolean),
})));
const sides = computed(() => {
    const names = [...new Set(voices.value.map((voice) => (voice.withheld ? null : voice.says)))];

    return names.map((says) => ({ says, isFor: voices.value.some((voice) => voice.says === says && voice.position === 'for'), voices: voices.value.filter((voice) => (voice.withheld ? null : voice.says) === says) }))
        .sort((one, other) => Number(other.isFor) - Number(one.isFor) || other.voices.length - one.voices.length);
});
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :withheld="session.voices_withheld">
    <NothingYet v-if="session.state !== 'heard'" :text="word('notHeard')" />
    <template v-else>
      <div class="agree">
        <StatusChip :tone="session.do_they_disagree ? 'warning' : 'neutral'" :label="word(session.do_they_disagree === null ? 'cannotTell' : session.do_they_disagree ? 'disagree' : 'agree')" />
        <SaidLines :said="session.agreement_note" />
      </div>
      <section v-for="side in sides" :key="side.says ?? ''" class="side" :class="{ 'side--for': side.isFor }">
        <h3>{{ side.says ? isolateFigures(side.says) : word('withheld') }}</h3>
        <div class="voices">
          <article v-for="voice in side.voices" :key="voice.voice" class="voice">
            <header><h4>{{ voice.title }}</h4><p>{{ voice.role }}</p></header>
            <div v-if="!voice.withheld" class="voice__why">
              <p v-if="voice.opposes" class="voice__against">{{ isolateFigures(voice.opposes) }}</p>
              <SaidLines :title="word('reasons')" :said="voice.reasons" />
              <SaidLines :title="word('challenges')" :said="voice.challenges" />
              <SaidLines :title="word('alternatives')" :said="voice.alternatives" />
            </div>
            <div class="voice__sure">
              <template v-if="!voice.withheld">
                <ConfidenceNote v-if="voice.confidence" :confidence="voice.confidence" />
                <details v-if="voice.rests.length > 0" class="voice__rests"><summary>{{ word('rests') }}</summary><SaidLines :said="voice.rests" /></details>
                <BoardWords v-if="voice.position && voice.position !== 'failed'" :session="session" :voice="voice.voice" @done="emit('done')" />
              </template>
              <p v-if="voice.assistant" class="voice__seat">{{ word('seat', { name: asWritten(voice.assistant) }) }}</p>
            </div>
          </article>
        </div>
      </section>
    </template>
  </CenterRegion>
</template>

<style scoped>
.agree { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-2); }
.side { container-type: inline-size; margin-block-start: var(--space-6); }
.side > h3 { margin: 0 0 var(--space-4); padding-block-end: var(--space-3); border-block-end: 1px solid var(--line); font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; color: var(--text-2); overflow-wrap: anywhere; }
.side--for > h3 { font-weight: 500; color: var(--text); }
.voices { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-6); }
.voice { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-6); }
.voice p { margin: 0; }
.voice h4 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; }
.voice header p, .voice__seat { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.voice__why, .voice__sure { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; justify-items: start; gap: var(--space-2); }
.voice__against { font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.voice__rests summary { min-height: 32px; font-size: var(--type-1); color: var(--text-3); cursor: pointer; }
@container (min-width: 56rem) { .voice { grid-template-columns: minmax(0, 3fr) minmax(0, 5fr) minmax(0, 3fr); } }
</style>
