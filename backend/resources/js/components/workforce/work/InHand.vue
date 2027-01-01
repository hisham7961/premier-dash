<script setup>
/* What the reader does in this office: how much, the soonest of it, and the way to all. */
import MoreOf from '../ops/MoreOf.vue';
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import WorkRow from './WorkRow.vue';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ what, label, label_ar, total, rows }` of `yours` */
    group: { type: Object, required: true },
    hue: { type: String, required: true },
});
const { t, tn, locale } = useI18n();
const FIRST = 3;
const label = computed(() => inLocale(props.group, 'label', locale.value));
</script>

<template>
  <Tile :title="label" :hue="hue">
    <div class="hand">
      <strong class="num hand__many">{{ formatNumber(group.total, { locale }) }}</strong>
      <div class="hand__rows">
        <LineRows :label="label"><WorkRow v-for="row in group.rows.slice(0, FIRST)" :key="row.id" :row="row" own /></LineRows>
        <OpenableLink v-if="group.what === 'yours' && group.total > FIRST" class="hand__all" to="/workforce/work?as=list&who=me">{{ tn('workforce.work.yours.all', group.total) }}</OpenableLink>
        <MoreOf v-else :rows="group.rows.slice(0, FIRST)" :count="group.total" :all="{ path: '/workforce/my-work', query: { of: group.what } }" />
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.hand { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-5); align-items: start; }
.hand__many { font-size: var(--type-6); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.hand__all { display: inline-flex; align-items: center; min-height: 32px; color: inherit; font-size: var(--type-1); font-weight: var(--weight-name); text-decoration-line: underline; }
</style>
