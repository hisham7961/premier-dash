<script setup>
/* A number in hand and the record it belongs to: asked and answered in one piece, whatever else of the money the reader may see. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ResourceState from '../../ResourceState.vue';
import SideLine from './SideLine.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ grips: { type: Object, default: () => ({}) }, /** It leads where the reader sees nothing else of the money. */ rank: { type: String, default: 'signal' } });
const { t } = useI18n();
const [route, router] = [useRoute(), useRouter()];
const word = (key) => t(`enterprise.ties.${key}`);
const typed = ref(String(route.query.number ?? ''));
const number = computed(() => String(route.query.number ?? '').trim());
const found = useEnterpriseResource((ask) => (number.value === '' ? Promise.resolve({ data: [] }) : ask('/money/find', { number: number.value })), { also: () => [number.value] });
const sides = computed(() => found.data.value?.data ?? []);
const search = () => router.replace({ path: route.path, query: { ...route.query, number: typed.value.trim() || undefined } });
</script>

<template>
  <Tile :rank="rank" :title="word('findTitle')" :wide="12" :grips="grips">
    <form class="find" role="search" @submit.prevent="search">
      <UiField :label="word('number')" for-id="money-number" :hint="word('numberHint')"><UiInput id="money-number" v-model="typed" dir="auto" maxlength="120" /></UiField>
      <UiButton type="submit" variant="primary">{{ word('find') }}</UiButton>
    </form>
    <ResourceState v-if="number !== ''" :resource="found" :rows="2">
      <p v-if="sides.length === 0" class="find__none" role="status">{{ word('notFound') }}</p>
      <ul v-else class="found" :aria-label="word('found')"><li v-for="side in sides" :key="`${side.kind.key}${side.origin}${side.key}`"><SideLine :side="side" /></li></ul>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.find { max-inline-size: 560px; display: grid; justify-items: start; gap: var(--space-4); margin-block-start: var(--space-3); }
.find > :first-child { inline-size: 100%; }
@media (max-width: 640px) { .find { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); } .find > :last-child { align-self: start; margin-block-start: calc(var(--type-1) * var(--leading-body) + var(--space-2)); } }
.find__none { margin: var(--space-5) 0 0; line-height: var(--leading-body); }
.found { list-style: none; margin: var(--space-5) 0 0; padding: 0; }
.found li { padding-block: var(--space-3); }
</style>
