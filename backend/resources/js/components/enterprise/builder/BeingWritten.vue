<script setup>
/* What somebody is writing now: each paper by its name, where it came from, and whether proposed lines wait in it. */
import OpenableLink from '../../legal/OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    resource: { type: Object, required: true },
    /** `{ key, name, to, about, state, waits }` */
    papers: { type: Array, required: true },
    rank: { type: String, default: null },
    /** Said under them, where they lead the page. */
    note: { type: String, default: null },
    grips: { type: Object, default: null },
});
const { t } = useI18n();
</script>

<template>
  <Tile :title="t('enterprise.builder.list.writing')" :rank="rank" :wide="12" :grips="grips ?? undefined">
    <ResourceState :resource="resource" :rows="2">
      <ul class="papers">
        <li v-for="one in papers" :key="one.key">
          <h3><OpenableLink :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink></h3>
          <p v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</p>
          <p v-if="one.state">{{ one.state }}</p>
          <p v-if="one.waits" class="waits">{{ isolateFigures(one.waits) }}</p>
        </li>
      </ul>
    </ResourceState>
    <template v-if="note" #foot><p class="note">{{ note }}</p></template>
  </Tile>
</template>

<style scoped>
.papers { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.papers li { display: grid; gap: var(--space-1); }
.papers h3 { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.papers p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.papers .waits { font-weight: var(--weight-name); color: var(--amber-ink); }
</style>
