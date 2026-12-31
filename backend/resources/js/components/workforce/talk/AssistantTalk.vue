<script setup>
/*
 * The assistant of the reader, met face to face: its picture, and beside it the talk, which it begins itself. While it is not
 * at work the way there stands in the place of the talk, with where on it the assistant is now.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import Stations from '../../marks/Stations.vue';
import TalkWith from '../shared/TalkWith.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { numberOf } from '../../../lib/workforce/talk.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    assistant: { type: Object, required: true },
    /** It can be spoken with. */
    isReady: { type: Boolean, default: false },
    /** A language model may put what it finds into words. */
    speaksFreely: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
/** In a hand the name stands beside the picture, so that the questions and the box to write in come sooner. */
const isInHand = useNarrow('row');
const word = (key) => t(`workforce.talk.assistant.${key}`);
const said = (key) => asWritten(inLocale(props.assistant, key, locale.value));

const WAY = ['draft', 'testing', 'in_review', 'approved', 'active'];
const at = computed(() => WAY.indexOf(props.assistant.state));
const stops = computed(() => WAY.map((state, n) => ({ key: state, name: t(`workforce.parts.states.deployment.${state}`), state: n < at.value ? 'done' : n === at.value ? 'now' : 'ahead' })));
</script>

<template>
  <Tile rank="lead" :title="said('title')" :period="said('department')" :grips="grips">
    <div class="meet">
      <div class="meet__who">
        <WhoFace class="meet__face" :who="assistant" :size="isInHand ? 88 : 148" />
        <p><OpenableName :to="assistant.to"><bdi>{{ said('name') }}</bdi></OpenableName></p>
        <StateMark v-if="assistant.state && assistant.state !== 'active' && (isReady || at < 0)" of="deployment" :state="assistant.state" />
      </div>
      <TalkWith v-if="isReady" class="meet__talk" :employee="numberOf(assistant.id)" alone plain bare />
      <div v-else class="meet__early">
        <p>{{ word(at < 0 ? 'resting' : 'notReady') }}</p>
        <Stations v-if="at >= 0" :items="stops" hue="sky" :label="word('way')" />
      </div>
    </div>
    <template v-if="isReady && !speaksFreely" #foot><p class="meet__records">{{ word('records') }}</p></template>
  </Tile>
</template>

<style scoped>
.meet { container: meet / inline-size; display: grid; grid-template-columns: 148px minmax(0, 1fr); gap: var(--space-5) var(--space-6); flex: 1 1 auto; }
.meet p { margin: 0; overflow-wrap: anywhere; }
.meet__who { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-inline-size: 0; }
.meet__who p { margin-block-start: var(--space-2); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.meet__early { display: grid; gap: var(--space-6); align-content: space-between; min-block-size: 100%; }
.meet__early > p { max-inline-size: 38ch; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.meet__records { margin: 0; max-inline-size: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) {
    .meet { grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
    .meet__who { grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-1) var(--space-4); }
    .meet__who :deep(.meet__face) { grid-row: span 2; }
    .meet__who p { margin-block-start: 0; }
    .meet__who p:last-child { grid-row: span 2; }
    .meet__early > p { font-size: var(--type-4); }
}
</style>
