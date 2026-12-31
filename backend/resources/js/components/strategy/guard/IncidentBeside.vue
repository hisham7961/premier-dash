<script setup>
/* The incidents that may belong together with one: what may have led to it, and what may follow from it, the gravest first. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import SeverityChip from '../SeverityChip.vue';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { SEVERITIES } from '../../../lib/strategy/incidents.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    incident: { type: Object, required: true },
    /** What stands under its name where nothing was laid beside the incident itself. */
    note: { type: String, default: null },
});
const { t, locale } = useI18n();
const word = (key) => t(`strategy.guard.incident.${key}`);
const groups = computed(() => [...new Set(props.incident.connected.map(({ how }) => how))].sort().map((how) => ({
    how, rows: props.incident.connected.filter((one) => one.how === how).sort((one, other) => SEVERITIES.indexOf(one.severity) - SEVERITIES.indexOf(other.severity)),
})).map((group) => ({ ...group, all: group.rows.every(({ severity }) => severity === group.rows[0].severity) ? group.rows[0].severity : null })));
</script>

<template>
  <CenterRegion :title="word('connected')" :subtitle="note">
    <section v-for="group in groups" :key="group.how" class="beside">
      <h3>{{ inOneLine([word(group.how), group.all && t(`strategy.parts.severity.${group.all}`)].filter(Boolean), locale) }}</h3>
      <FirstFew v-slot="{ rows }" :rows="group.rows" :most="6">
        <ul><li v-for="row in rows" :key="row.id"><OpenableName :to="incidentAt(row.id)">{{ isolateFigures(sentenceOf(row.title, locale)) }}</OpenableName><SeverityChip v-if="!group.all" :severity="row.severity" /></li></ul>
      </FirstFew>
    </section>
  </CenterRegion>
</template>

<style scoped>
/* Alone it has the whole row: its incidents stand in two columns then, each with its gravity near its name. */
.beside { container-type: inline-size; }
@container (min-width: 56rem) { .beside ul { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-7); } }
.beside + .beside { margin-block-start: var(--space-4); }
.beside h3 { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.beside ul { margin: 0; padding: 0; list-style: none; }
.beside li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); min-height: 44px; padding-block: var(--space-2); font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
</style>
