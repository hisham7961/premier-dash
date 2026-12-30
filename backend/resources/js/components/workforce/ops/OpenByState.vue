<script setup>
/*
 * What is still open, by where it stands: what is late first, then what waits for a person, then what goes on by itself. A state is said once,
 * over those that stand in it, with whoever has them beside it. What wants nobody is folded.
 */
import { computed } from 'vue';
import DueDay from '../shared/DueDay.vue';
import FigureText from '../../ui/FigureText.vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import StateMark from '../shared/StateMark.vue';
import UiIcon from '../../UiIcon.vue';
import WhoFace from '../shared/WhoFace.vue';
import { hereOf } from '../../../lib/workforce/gov.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `open` of `GET day` */
    rows: { type: Array, required: true },
});
const { t, locale } = useI18n();
/** What waits for a person, that first which holds up most. Any other state goes on by itself. */
const HANDS = ['failed', 'blocked', 'needs_approval', 'needs_answer', 'paused', 'stopping'];
const place = (key) => (key === 'late' ? -1 : HANDS.includes(key) ? HANDS.indexOf(key) : HANDS.length);
const groups = computed(() => [...Map.groupBy(props.rows, (row) => (row.is_overdue ? 'late' : row.stage))]
    .map(([key, some]) => ({ key, some, wants: place(key) < HANDS.length, faces: [...new Map(some.filter(({ who }) => who).map(({ who }) => [who.id, who])).values()] }))
    .sort((one, other) => place(one.key) - place(other.key) || one.some.length - other.some.length));
const parts = computed(() => [['hands', true], ['itself', false]].map(([key, wants]) => ({ key, groups: groups.value.filter((one) => one.wants === wants) })).filter(({ groups: some }) => some.length > 0));
</script>

<template>
  <div class="open">
    <div v-for="part in parts" :key="part.key" :class="`open__${part.key}`">
      <details v-for="{ key, some, wants, faces } in part.groups" :key="key" class="open__state" :open="wants || groups.length === 1">
      <summary>
        <h3><span v-if="key === 'late'" class="open__late"><UiIcon name="alert" :size="16" />{{ t('workforce.ops.counts.work.late') }}</span><StateMark v-else of="order" :state="key" /></h3>
        <strong class="num"><FigureText :metric="{ value: some.length, state: 'ok' }" kind="count" /></strong>
        <span class="open__faces" aria-hidden="true"><WhoFace v-for="who in faces.slice(0, 8)" :key="who.id" :who="who" :size="28" /></span>
      </summary>
      <LineRows :two="!wants">
        <OneLine v-for="row in some" :key="row.order" :who="row.who ?? null" :name="row.title ?? t('workforce.ops.list.closed')" :to="row.title ? hereOf(row.to) : null">
          <template v-if="row.who" #under><bdi>{{ inLocale(row.who, 'name', locale) }}</bdi></template>
          <template #end><DueDay v-if="row.due_on" :on="row.due_on" :late="row.is_overdue" /><StateMark v-if="key === 'late'" of="order" :state="row.stage" /></template>
        </OneLine>
      </LineRows>
    </details>
    </div>
  </div>
</template>

<style scoped>
.open { container-type: inline-size; }
.open__state { margin-block-end: var(--space-2); }
@container (min-width: 800px) { .open__hands { columns: 2; column-gap: var(--space-5); } .open__hands > .open__state { break-inside: avoid; } }
summary { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); min-block-size: 44px; padding-inline: var(--space-3); border-radius: var(--corner-pill); background: var(--fill, var(--surface-sunken)); cursor: pointer; list-style: none; }
summary::-webkit-details-marker { display: none; }
summary h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
summary strong { font-size: var(--type-3); font-weight: var(--weight-figure); }
.open__late { display: inline-flex; align-items: center; gap: var(--space-2); color: var(--critical); }
.open__faces { display: flex; gap: var(--space-2); margin-inline-start: auto; }
[open] > summary .open__faces { display: none; }
@media (max-width: 640px) { .open__faces { display: none; } }
</style>
