<script setup>
/*
 * One country the business answers to, and what it asks of it there: why it answers to it, how many of its activities have been
 * researched there, a dot for each, and then the requirements. What an activity brings stands before what is asked of everybody.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import RequirementRows from './RequirementRows.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { GROUPS } from '../../../lib/legalIndustries.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** One of the answer's `jurisdictions`. */
    place: { type: Object, required: true },
    requirements: { type: Array, required: true },
    /** The activities of the business that rules know by name. */
    known: { type: Array, required: true },
    /** Every activity the platform knows by name. */
    activities: { type: Array, required: true },
    wide: { type: Number, default: 6 },
});

const { t, tn, locale } = useI18n();
const why = computed(() => formatList((props.place.reached_through.length > 0 ? props.place.reached_through : ['here']).map((way) => t(`legal.industries.reached.${way}`)), locale.value));
const researched = computed(() => props.known.filter((one) => one.coverage.some((row) => row.jurisdiction_id === props.place.id && row.coverage === 'rules_approved')).length);
const groups = computed(() => GROUPS.map((key) => ({ key, rows: props.requirements.filter((row) => row.group === key) })).filter(({ rows }) => rows.length > 0));
</script>

<template>
  <Tile :title="inLocale(place, 'name', locale)" :period="why" :wide="wide">
    <dl class="held">
      <div v-if="known.length > 0">
        <dt>{{ t('legal.industries.activitiesCovered') }}</dt>
        <dd><DotCount :count="researched" :of="known.length" :lines="2" hue="sky" /><span>{{ isolateFigures(t('legal.industries.of', { n: formatNumber(researched, { locale }), total: formatNumber(known.length, { locale }) })) }}</span></dd>
      </div>
      <div>
        <dt class="sr-only">{{ t('legal.industries.rulesForAll') }}</dt>
        <dd>{{ isolateFigures(tn('legal.industries.coverage.forEverybody', place.rules_for_everybody)) }}</dd>
      </div>
    </dl>
    <section v-for="group in groups" class="asks" :key="group.key">
      <h3>{{ t(`legal.industries.group.${group.key}`) }}</h3>
      <RequirementRows :requirements="group.rows" :activities="activities" />
    </section>
  </Tile>
</template>

<style scoped>
.held { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-2) var(--space-5); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.held dd { display: flex; align-items: center; gap: var(--space-3); margin: 0; }
.held dt { margin-block-end: var(--space-1); }
.asks { --table-inset: 0px; --table-ground: none; margin-block-start: var(--space-5); }
h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
</style>
