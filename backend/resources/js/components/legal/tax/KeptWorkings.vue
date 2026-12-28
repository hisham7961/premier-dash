<script setup>
/* The workings somebody kept, latest first as they come: each opens by its name, with who kept it and when. */
import ResourceState from '../../ResourceState.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** From `useResource()`. */
    resource: { type: Object, required: true },
    /** `{ key, name, to, note }` */
    rows: { type: Array, required: true },
});

const { t } = useI18n();
</script>

<template>
  <Tile :title="t('legal.taxWork.working.kept')" hue="sky">
    <ResourceState :resource="resource" :rows="2">
      <p v-if="rows.length === 0" class="none">{{ t('legal.taxWork.working.keptNone') }}</p>
      <ul v-else class="kept">
        <li v-for="row in rows" :key="row.key"><OpenableName :to="row.to">{{ isolateFigures(row.name) }}</OpenableName><span>{{ isolateFigures(row.note) }}</span></li>
      </ul>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); }
.kept { display: grid; gap: var(--space-3); max-block-size: 20rem; margin: 0; padding: 0; overflow: auto; list-style: none; }
.kept li { display: grid; font-size: var(--type-1); line-height: var(--leading-body); }
.kept a { font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; }
</style>
