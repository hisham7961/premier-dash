<script setup>
/* The parts of a record of a product that hold nothing yet, a line each in one quiet piece, with the act that fills them. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ key, name, says, acts: [{ key, label, do }] }` */
    parts: { type: Array, required: true },
    /** The form being fetched, by name. */
    opening: { type: String, default: null },
});
const { t } = useI18n();
</script>

<template>
  <Tile rank="quiet" :title="t('legal.products.one.notYet')" :wide="12">
    <dl class="lacks">
      <div v-for="part in parts" :key="part.key">
        <dt>{{ part.name }}</dt>
        <dd>{{ part.says }}</dd>
        <dd v-if="part.acts?.length" class="lacks__acts"><UiButton v-for="act in part.acts" :key="act.key" size="sm" :loading="opening === act.key" @click="act.do()">{{ act.label }}</UiButton></dd>
      </div>
    </dl>
  </Tile>
</template>

<style scoped>
.lacks { display: grid; gap: var(--space-3); margin: 0; }
.lacks > div { display: grid; grid-template-columns: 10rem minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-4); }
.lacks dt { font-weight: var(--weight-name); }
.lacks dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.lacks .lacks__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
@media (max-width: 720px) { .lacks > div { grid-template-columns: minmax(0, 1fr); justify-items: start; } }
</style>
