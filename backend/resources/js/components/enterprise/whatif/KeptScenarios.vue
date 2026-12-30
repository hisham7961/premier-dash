<script setup>
/* What was kept, by its question, and up to four of one question beside each other. */
import { computed, ref } from 'vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import UiButton from '../../UiButton.vue';
import ViewBlock from '../ViewBlock.vue';
import { formatDateRange } from '../../../lib/format.js';
import { mayCompare } from '../../../lib/enterprise/whatif.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { whatIfModels as api } from '../../../api/whatIfModels.js';

const props = defineProps({ scenarios: { type: Array, required: true }, companies: { type: String, required: true } });
const emit = defineEmits(['open']);
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const chosen = ref([]);
const compared = ref([]);
const isBusy = ref(false);
const rows = computed(() => props.scenarios.map((one) => ({
    ...one, about: `${sentenceOf(one.question, locale.value)} ${formatDateRange(one.starts_on, one.ends_on, locale.value)}. ${one.is_mine ? word('mine') : word('of', { name: one.author ?? '' })}.`,
})));
const choose = (id, on) => { chosen.value = on ? [...chosen.value, id] : chosen.value.filter((one) => one !== id); compared.value = []; };

async function compare() {
    isBusy.value = true;
    try {
        compared.value = (await api.compare(chosen.value, props.companies)).data.blocks;
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        isBusy.value = false;
    }
}
</script>

<template>
  <div class="kept">
  <p v-if="scenarios.length === 0" class="kept__none">{{ word('none') }}</p>
  <Sheet v-else :title="word('scenarios')" :notes="scenarios.length > 1 ? [word('compareHow')] : []">
    <template v-if="scenarios.length > 1" #acts><UiButton size="sm" :disabled="!mayCompare(chosen, scenarios)" :loading="isBusy" @click="compare">{{ word('compare') }}</UiButton></template>
    <SheetPart>
    <ul class="rows">
      <li v-for="one in rows" :key="one.id">
        <input v-if="scenarios.length > 1" type="checkbox" :checked="chosen.includes(one.id)" :disabled="!one.is_open" :aria-label="word('chosen', { name: one.name })" @change="choose(one.id, $event.target.checked)">
        <div>
          <button type="button" class="rows__name" @click="emit('open', one.id)"><bdi>{{ one.name }}</bdi></button>
          <p>{{ one.about }}</p>
        </div>
      </li>
    </ul>
    </SheetPart>
  </Sheet>
  <ViewBlock v-for="block in compared" :key="block.key" :block="block" />
  </div>
</template>

<style scoped>
.kept { display: flex; flex-direction: column; gap: var(--space-4); min-inline-size: 0; }
.kept__none { margin: 0; padding-inline: var(--space-4); font-size: var(--type-1); color: var(--text-3); }
.rows { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.rows li { display: flex; gap: var(--space-3); align-items: baseline; }
.rows p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.rows__name { padding: var(--space-1) 0; border: 0; background: none; font: inherit; font-weight: 500; color: var(--text); text-align: start; cursor: pointer; }
.rows__name:hover { text-decoration: underline; }
</style>
