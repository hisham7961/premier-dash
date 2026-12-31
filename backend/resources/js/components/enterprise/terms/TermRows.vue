<script setup>
/* Promises as rows: what each comes to stands first, then its name, whom it is with, and the day it ends. */
import DueDay from '../../legal/DueDay.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { useTermSays } from '../../../lib/enterprise/termSays.js';
import { away, toward } from '../../../lib/pointed.js';

defineProps({
    /** `[{ key, name, partner, to, gist, about, until, state, tone, over }]` */
    rows: { type: Array, required: true },
    near: { type: [Number, String], default: null },
});
const emit = defineEmits(['update:near']);
const { word } = useTermSays();
</script>

<template>
  <ul class="terms" v-on="away(() => { emit('update:near', null); })">
    <li v-for="row in rows" :key="row.key" :class="{ 'is-near': near === row.key }" v-on="toward(() => { emit('update:near', row.key); })">
      <div class="terms__gist">
        <p v-if="row.gist.figure" :class="{ terms__words: row.gist.isWords }">{{ row.gist.figure }}</p>
        <p v-if="row.gist.says" class="terms__says">{{ row.gist.says }}</p>
      </div>
      <div class="terms__of">
        <p class="terms__name"><OpenableName :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName></p>
        <p v-for="line in row.about" :key="line" class="terms__says" dir="auto">{{ line }}</p>
      </div>
      <div class="terms__end">
        <StatusChip v-if="row.state" :tone="row.tone" :label="row.state" />
        <DueDay v-if="row.until" :on="row.until" :soon="90" :over="row.over" />
        <span v-else-if="!row.over" class="terms__says">{{ word('noLastDay') }}</span>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.terms { margin: 0; padding: 0; list-style: none; }
.terms p { margin: 0; overflow-wrap: anywhere; }
.terms li { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr) minmax(0, 3fr); align-items: start; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-3); border-block-start: 1px solid var(--border); border-radius: var(--corner-mark); transition: background var(--time-quick); }
.terms li:first-child { border-block-start-color: transparent; }
.terms li.is-near { background: var(--up); }
.terms__gist p:first-child { font-variant-numeric: tabular-nums; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.terms__gist .terms__words { font-weight: var(--weight-name); }
.terms__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.terms .terms__says { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-2); }
.terms__end { display: grid; justify-items: end; gap: var(--space-1); font-size: var(--type-1); text-align: end; }
@media (max-width: 720px) {
    .terms li { grid-template-columns: minmax(0, 1fr) auto; padding-inline: 0; }
    .terms__gist { grid-column: 1; }
    .terms__of { grid-column: 1 / -1; grid-row: 2; }
}
</style>
