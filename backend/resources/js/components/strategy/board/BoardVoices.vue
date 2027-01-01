<script setup>
/*
 * The eight voices, beside the option each speaks for, so that where they part is seen before anything is read: those with an option first,
 * then those with none. A voice opens what it answers for, why, and what it holds against the others. They are rules over the same facts and
 * are never called people. `short` is the first look at them beside the answer: who speaks for what, and the way to their reasons.
 */
import { computed, ref, useId } from 'vue';
import BoardWords from './BoardWords.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { optionName } from '../../../lib/strategy/board.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    session: { type: Object, required: true },
    short: { type: Boolean, default: false },
    /** From `Gripping`, where it stands beside the answer. */
    grips: { type: Object, default: null },
});
const emit = defineEmits(['done', 'read']);
const { t, locale } = useI18n();
const id = useId();
const word = (key, values) => t(`strategy.board.voices.${key}`, values);
const named = (key) => asWritten(optionName(props.session.version, key) ?? key);
/** The first one that speaks for an option is open from the start. */
const open = ref(props.session.voices.find(({ position }) => position === 'for')?.voice ?? null);
const facts = computed(() => new Map(props.session.facts.map((one) => [one.key, sentenceOf(one.said, locale.value)])));
const voices = computed(() => props.session.voices.map((one) => ({
    ...one, title: sentenceOf(one.name, locale.value), role: sentenceOf(one.answers_for, locale.value), assistant: saidIn(one.seat?.name, locale.value),
    says: one.position === 'for' ? word('for', { what: named(one.option) }) : one.position === 'failed' ? word('failed') : one.position ? word('abstains') : null,
    opposes: one.against?.length > 0 ? word('against', { what: formatList(one.against.map(named), locale.value) }) : null,
    rests: (one.rests_on ?? []).map((key) => facts.value.get(key)).filter(Boolean),
})));
const HUES = ['azure', 'violet', 'orchid'];
const sides = computed(() => {
    const names = [...new Set(voices.value.map((voice) => (voice.withheld ? null : voice.says)))];

    return names.map((says) => ({ says: says ?? word('withheld'), isFor: voices.value.some((voice) => voice.says === says && voice.position === 'for'), voices: voices.value.filter((voice) => (voice.withheld ? null : voice.says) === says) }))
        .sort((one, other) => Number(other.isFor) - Number(one.isFor) || other.voices.length - one.voices.length)
        .map((side, at, all) => ({ ...side, hue: side.isFor ? HUES[at % HUES.length] : null, wide: all.length === 1 ? 12 : all.length % 2 === 0 || at < all.length - 1 ? 6 : 12 }));
});
const agrees = computed(() => word(props.session.do_they_disagree === null ? 'cannotTell' : props.session.do_they_disagree ? 'disagree' : 'agree'));
</script>

<template>
  <Tile v-if="session.state !== 'heard'" :title="word('title')"><NothingYet :text="word('notHeard')" /></Tile>
  <Tile v-else-if="short" :title="word('title')" hue="orchid" :wide="5" :grips="grips ?? {}">
    <p class="aside">{{ agrees }}</p>
    <SaidLines :said="session.agreement_note" />
    <dl class="sides"><div v-for="side in sides" :key="side.says"><dt :class="{ 'is-for': side.isFor }">{{ isolateFigures(side.says) }}</dt><dd><span v-for="voice in side.voices" :key="voice.voice">{{ voice.title }}</span></dd></div></dl>
    <UiButton size="sm" @click="emit('read')">{{ word('read') }}</UiButton>
  </Tile>
  <template v-else>
    <div class="agree"><StatusChip :tone="session.do_they_disagree ? 'warning' : 'neutral'" :label="agrees" /><p>{{ word('subtitle') }}</p><SaidLines :said="session.agreement_note" /></div>
    <TileGrid>
      <Tile v-for="side in sides" :key="side.says" :title="side.says" :hue="side.hue" :wide="side.wide">
        <div class="voices">
          <article v-for="voice in side.voices" :key="voice.voice" class="voice">
            <button v-if="!voice.withheld" type="button" :aria-expanded="open === voice.voice" :aria-controls="`${id}-${voice.voice}`" @click="open = open === voice.voice ? null : voice.voice"><span><strong>{{ voice.title }}</strong><small>{{ voice.role }}</small></span><UiIcon name="chevron" :size="16" /></button>
            <p v-else class="voice__shut"><strong>{{ voice.title }}</strong><small>{{ voice.role }}</small></p>
            <p v-if="voice.opposes" class="voice__against">{{ isolateFigures(voice.opposes) }}</p>
            <OpensUnder v-if="!voice.withheld" :id="`${id}-${voice.voice}`" :open="open === voice.voice">
              <div class="voice__why">
                <SaidLines :title="word('reasons')" :said="voice.reasons" />
                <SaidLines :title="word('challenges')" :said="voice.challenges" />
                <SaidLines :title="word('alternatives')" :said="voice.alternatives" />
                <SaidLines v-if="voice.rests.length > 0" :title="word('rests')" :said="voice.rests" />
                <ConfidenceNote v-if="voice.confidence" :confidence="voice.confidence" />
                <BoardWords v-if="voice.position && voice.position !== 'failed'" :session="session" :voice="voice.voice" @done="emit('done')" />
                <small v-if="voice.assistant">{{ word('seat', { name: asWritten(voice.assistant) }) }}</small>
              </div>
            </OpensUnder>
          </article>
        </div>
      </Tile>
    </TileGrid>
  </template>
</template>

<style scoped>
.agree { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-1); padding-inline: var(--space-5); }
.agree p { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.sides { flex: 1 1 auto; display: grid; align-content: space-evenly; gap: var(--space-4); margin: var(--space-3) 0; }
.sides dt { font-size: var(--type-2); line-height: var(--leading-head); overflow-wrap: anywhere; }
.sides dt.is-for { font-size: var(--type-3); font-weight: var(--weight-lead); }
.sides dd { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: var(--space-2) 0 0; }
.sides dd span { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); box-shadow: inset 0 0 0 1px color-mix(in srgb, currentColor 45%, transparent); font-size: var(--type-1); }
.voices { display: grid; grid-template-columns: minmax(0, 1fr); }
.voice { padding-block: var(--space-1); border-block-start: 1px solid color-mix(in srgb, currentColor 18%, transparent); }
.voice:first-child { border: 0; }
.voice button { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); inline-size: 100%; min-block-size: 48px; padding: var(--space-1) 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.voice button:hover strong { text-decoration: underline; }
.voice button > :deep(svg) { flex: none; rotate: 90deg; }
.voice button[aria-expanded='true'] > :deep(svg) { rotate: -90deg; }
.voice strong { display: block; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.voice small { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.voice p { margin: 0; }
.voice__against { padding-block-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); }
.voice__why { display: grid; justify-items: start; gap: var(--space-3); padding-block: var(--space-1) var(--space-4); }
.voice__why :deep(.said), .voice__why :deep(.said__title) { color: inherit; }
</style>
