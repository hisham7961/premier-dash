<script setup>
/* What the day after brings, on the hue of what comes: by the hour what begins by schedule and who does it, then what is due. */
import { computed } from 'vue';
import MoreOf from './MoreOf.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import WhoFace from '../shared/WhoFace.vue';
import { hereOf } from '../../../lib/workforce/gov.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** `{ schedules, due }` of `GET day` */
    ahead: { type: Object, required: true },
    /** How many are due in all, of which the first stand here. */
    due: { type: Number, default: 0 },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const rowOf = (one) => ({ key: `${one.schedule} ${one.at}`, who: one.who, name: saidIn(one.names, locale.value), by: one.who ? inLocale(one.who, 'name', locale.value) : t('workforce.ops.coming.summary'), to: `/workforce/schedules/${one.schedule}` });
const parts = computed(() => [
    ...[...Map.groupBy(props.ahead.schedules, ({ there }) => there.slice(11, 16))].map(([hour, some]) => ({ key: hour, hour, rows: some.map(rowOf) })),
    ...(props.ahead.due.length === 0 ? [] : [{ key: 'due', rows: props.ahead.due.map((one) => ({ key: one.order, who: one.who, name: one.title ?? t('workforce.ops.list.closed'), by: one.who ? inLocale(one.who, 'name', locale.value) : null, to: one.title ? hereOf(one.to) : null })) }]),
]);
</script>

<template>
  <Tile :title="title" :period="ahead.schedules.length > 0 ? t('workforce.ops.day.comes') : null" hue="sky" :grips="grips">
    <ul class="ahead">
      <li v-for="{ key, hour, rows } in parts" :key="key" class="ahead__part">
        <h3 :class="{ num: hour }"><time v-if="hour">{{ hour }}</time><template v-else>{{ t('workforce.ops.day.due') }}</template></h3>
        <ul>
          <li v-for="row in rows" :key="row.key" class="ahead__one">
            <WhoFace v-if="row.who" :who="row.who" :size="32" /><span v-else class="ahead__nobody" aria-hidden="true" />
            <p><OpenableName :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><bdi v-if="row.by" class="ahead__by">{{ row.by }}</bdi></p>
          </li>
        </ul>
      </li>
    </ul>
    <MoreOf :rows="ahead.due" :count="due" />
  </Tile>
</template>

<style scoped>
.ahead, .ahead ul { margin: 0; padding: 0; list-style: none; }
.ahead { display: grid; gap: var(--space-3); }
.ahead__part { display: grid; grid-template-columns: 4.5rem minmax(0, 1fr); gap: var(--space-2) var(--space-3); align-items: start; }
.ahead__part + .ahead__part { padding-block-start: var(--space-3); border-block-start: 1px solid var(--line); }
.ahead h3 { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.ahead h3:not(.num) { font-size: var(--type-2); }
.ahead ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: var(--space-2) var(--space-4); }
.ahead__one { display: flex; align-items: center; gap: var(--space-3); min-width: 0; min-block-size: 40px; }
.ahead__one p { display: grid; min-width: 0; margin: 0; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.ahead__by { font-weight: var(--weight-text); color: var(--text-2); }
.ahead__nobody { flex: none; inline-size: 32px; block-size: 32px; border: 1px dashed var(--edge); border-radius: var(--corner-pill); }
</style>
