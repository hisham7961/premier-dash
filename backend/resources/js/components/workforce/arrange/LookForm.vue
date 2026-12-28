<script setup>
/* The figure on one side, the choice on the other, and saving it. What is chosen is worn at once and holds when it is saved. */
import { computed, ref, watch } from 'vue';
import FigureStage from './FigureStage.vue';
import LookChoice from '../shared/LookChoice.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { useUnsaved } from '../../../composables/useUnsaved.js';

const props = defineProps({
    look: { type: Object, default: null },
    being: { type: String, default: 'ai' },
    name: { type: String, default: null },
    /** Where and for whom it holds, in a sentence. */
    note: { type: String, default: null },
    save: { type: Function, required: true },
});

const { t } = useI18n();
const word = (key) => t(`workforce.arrange.look.${key}`);
const FIRST = { cast: 'w01', cloth: 'navy', accent: 'white' };
const { busy, refusals, run } = useAct();
/** Nothing is supposed: a look nobody chose, or not in full, is shown as the first figure and is not said to be theirs. */
const heldBy = (look) => ({ ...FIRST, ...Object.fromEntries(Object.entries(look ?? {}).filter(([, value]) => value)) });
const chosen = ref(heldBy(props.look));
const plain = ({ cast, cloth, accent } = {}) => `${cast} ${cloth} ${accent}`;
const isChanged = computed(() => plain(chosen.value) !== plain(props.look ?? {}));
watch(() => props.look, (look) => { chosen.value = heldBy(look); });
useUnsaved(() => isChanged.value && plain(chosen.value) !== plain(heldBy(props.look)));

async function send() {
    if (await run(() => props.save({ ...chosen.value }))) useUiStore().toast(word('saved'));
}
</script>

<template>
  <div class="dress">
    <FigureStage :look="chosen" :being="being" :name="name" />
    <form class="dress__choice" @submit.prevent="send">
      <LookChoice v-model="chosen" :legend="word('legend')" :being="being" />
      <p v-if="note" class="dress__note">{{ note }}</p>
      <RefusalNote :reasons="refusals" />
      <div class="dress__acts">
        <UiButton type="submit" variant="primary" :loading="busy">{{ word('save') }}</UiButton>
        <UiButton v-if="isChanged && look" @click="chosen = heldBy(look)">{{ word('back') }}</UiButton>
      </div>
    </form>
  </div>
</template>

<style scoped>
.dress { display: grid; grid-template-columns: minmax(260px, 400px) minmax(0, 1fr); gap: var(--space-2); align-items: stretch; }
.dress__choice { display: flex; flex-direction: column; gap: var(--space-5); min-width: 0; padding: var(--space-5); background: var(--surface); border-radius: var(--corner-tile); }
.dress__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.dress__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; }
@media (max-width: 860px) { .dress { grid-template-columns: minmax(0, 1fr); } }
</style>
