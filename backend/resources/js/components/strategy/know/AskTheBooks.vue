<script setup>
/* Reading again what the records of the company say about it, and what they could not say. */
import { ref } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const api = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, more) => t(`strategy.know.look.${key}`, more);
const n = (value) => formatNumber(value, { locale: locale.value });

const found = ref(null);
async function look() {
    found.value = null;
    if (await run(async () => { found.value = (await api.post('/profile/look', {})).data; })) emit('done');
}
</script>

<template>
  <div class="look">
    <div class="look__ask"><p>{{ word('note') }}</p><UiButton :loading="busy" @click="look">{{ word('act') }}</UiButton></div>
    <p v-if="busy" class="look__waits" role="status">{{ word('waits') }}</p>
    <RefusalNote :reasons="refusals" />
    <div v-if="found" class="look__found" role="status">
      <p>{{ isolateFigures(word(found.new > 0 ? 'found' : 'nothingNew', { new: n(found.new), known: n(found.known) })) }}</p>
      <SaidLines :said="found.could_not" :title="word('couldNot')" />
    </div>
  </div>
</template>

<style scoped>
.look { display: grid; align-content: center; gap: var(--space-3); padding: var(--space-5) var(--space-6); background: var(--tile); border-radius: var(--corner-tile); }
.look__ask { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-4); }
.look p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.look__ask p { max-width: 40rem; }
.look__found { display: grid; gap: var(--space-2); }
.look__found > p { color: var(--text); }
@media (max-width: 40rem) { .look { padding: var(--space-5) var(--space-4); } }
</style>
