<script setup>
/*
 * Two sources that say different things of one matter, side by side. Nothing is preferred here: whoever
 * decides presses the side that is right, and the other stays on record as what it was.
 */
import { computed, ref } from 'vue';
import EvidenceList from '../EvidenceList.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import ResourceState from '../../ResourceState.vue';
import StandingChip from '../StandingChip.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiModal from '../../UiModal.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { sidesOf } from '../../../lib/strategy/know.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow, useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ facts: { type: Array, required: true } });
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const opened = useOpened('fact');
const { busy, refusals, run } = useAct();
const word = (key, more) => t(`strategy.know.conflicts.${key}`, more);

const matters = computed(() => sidesOf(props.facts).map(({ place, facts }) => ({
    place,
    title: know.wordsOf(facts[0]).title,
    sides: facts.map((one) => {
        const words = know.wordsOf(one);

        return {
            id: one.id, state: one.state, standing: one.standing, says: words.text ?? t('strategy.parts.notKnown'), notes: words.notes,
            from: formatFacts([know.nameOf('origins', one.origin), one.stated_by?.name ? asWritten(one.stated_by.name) : null, formatDate(one.last_found_on, locale.value)], locale.value),
            found: sentenceOf(one.found_as, locale.value),
        };
    }),
})));

/** One that waits is confirmed and takes the place of the other. One that holds stays, and what contradicts it is refused. */
async function isRight(matter, side) {
    const waiting = matter.sides.filter((one) => one.state === 'proposed');
    const decisions = side.state === 'proposed' ? [{ id: side.id, is_so: true }] : waiting.map(({ id }) => ({ id, is_so: false }));
    if (!await run(() => api.post('/facts/decisions', { decisions }))) return;

    useUiStore().toast(word('decided'), 'success');
    emit('changed');
}

const looked = ref(null);
const evidence = useStrategyResource((ask) => ask(`/facts/${looked.value.id}`), { ready: () => looked.value !== null, also: () => looked.value?.id });
</script>

<template>
  <div class="matters">
    <RefusalNote :reasons="refusals" />
    <article v-for="matter in matters" :key="matter.place" class="matter">
      <h3><bdi>{{ matter.title }}</bdi></h3>
      <ul class="sides">
        <li v-for="side in matter.sides" :key="side.id" :class="{ 'is-held': side.state === 'confirmed' }">
          <p class="side__says"><bdi>{{ side.says }}</bdi></p>
          <p v-for="note in side.notes" :key="note" class="side__note">{{ isolateFigures(note) }}</p>
          <div class="side__chips"><StandingChip :standing="side.standing" /><StatusChip :tone="side.state === 'confirmed' ? 'positive' : 'warning'" :label="know.nameOf('fact_states', side.state)" /></div>
          <p class="side__note">{{ isolateFigures(side.from) }}</p>
          <p v-if="side.found" class="side__note">{{ isolateFigures(side.found) }}</p>
          <div class="side__acts">
            <UiButton v-if="know.may.value.profile" size="sm" variant="primary" :disabled="busy" :aria-label="word('rightOf', { says: side.says })" @click="isRight(matter, side)">{{ word('right') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: side.says })" @click="looked = side">{{ t('strategy.parts.evidence.open') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="word('openOf', { says: side.says })" @click="opened.open(side.id)">{{ word('open') }}</UiButton>
          </div>
        </li>
      </ul>
    </article>
    <UiModal :open="looked !== null" :title="t('strategy.parts.evidence.openOf', { what: looked?.says ?? '' })" size="lg" @close="looked = null">
      <ResourceState v-if="looked !== null" :resource="evidence"><EvidenceList :evidence="evidence.data.value.data.evidence" /></ResourceState>
    </UiModal>
  </div>
</template>

<style scoped>
.matters { display: grid; gap: var(--space-4); container-type: inline-size; }
.matter { padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.matter h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.sides { display: grid; gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
/* The sides stand on the ground of their matter; a thread at the start of each says how it stands: whole where it is confirmed, dashed where it waits. */
.sides li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-width: 0; padding-inline-start: var(--space-4); border-inline-start: 2px dashed var(--watch); }
.sides .is-held { border-inline-start: 2px solid var(--teal-hue); }
.side__says { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-lead); color: var(--text); overflow-wrap: anywhere; }
.side__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.side__chips, .side__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.side__acts { margin-block-start: auto; padding-block-start: var(--space-3); }
@container (min-width: 40rem) { .sides { grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); } }
</style>
