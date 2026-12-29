<script setup>
/*
 * The drafts of contracts by how far each is on its way: being written, with whoever approves it, words approved, signed. A draft is
 * a slip standing under its stage, so that what stays behind is seen without reading a column. In a narrow place the stages stand
 * under each other. A stage nothing stands at says so by being empty.
 */
import { computed } from 'vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, tn, locale } = useI18n();

const number = (value) => formatNumber(value, { locale: locale.value });
const stages = computed(() => {
    const by = new Map();
    for (const row of props.rows) by.set(row.state, [...(by.get(row.state) ?? []), row]);

    return ORDER.filter((state) => by.has(state)).map((state) => ({ state, name: inLocale(by.get(state)[0].state_label, 'name', locale.value), rows: by.get(state) }));
});
const open = (row) => ({ name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } });
const about = (row) => [
    inLocale(row.contract_type_label, 'name', locale.value),
    inLocale(row.language_label, 'name', locale.value),
    row.template && t('legal.contractText.madeFrom', { title: named(inLocale(row.template, 'title', locale.value)), n: number(row.template.version) }),
].filter(Boolean);
const still = (row) => [
    row.version_in_use !== null && row.version_in_use !== row.version && t('legal.contractText.says.stillUsed', { n: number(row.version_in_use) }),
    !['signed', 'put_aside'].includes(row.state) && row.open_places > 0 && tn('legal.contractText.openCount', row.open_places),
    row.by_model > 0 && tn('legal.contractText.modelCount', row.by_model),
].filter(Boolean);
</script>

<script>
/** The way of a draft, and after it the two it can leave by. */
const ORDER = ['in_work', 'refused', 'awaiting_approval', 'approved', 'signed', 'put_aside'];
</script>

<template>
  <ol class="stages">
    <li v-for="stage in stages" :key="stage.state" class="stage" :class="`is-${stage.state}`">
      <h3 class="stage__name">{{ stage.name }} <span class="stage__count">{{ number(stage.rows.length) }}</span></h3>
      <ul>
        <li v-for="row in stage.rows" :key="row.id" class="slip">
          <router-link :to="open(row)" class="slip__name"><bdi>{{ titleOf(row, locale) ?? t('legal.document.nameWithheld') }}</bdi></router-link>
          <p v-for="line in still(row)" :key="line" class="slip__lacks">{{ isolateFigures(line) }}</p>
          <p v-for="line in about(row)" :key="line">{{ isolateFigures(line) }}</p>
          <p class="slip__last"><bdi>{{ row.by_the_officer ? t('legal.officer.title') : row.written_by }}</bdi> {{ isolateFigures(formatDateTime(row.written_at, locale)) }}</p>
        </li>
      </ul>
    </li>
  </ol>
</template>

<style scoped>
.stages { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.stage { --stage: var(--rest-lit); min-width: 0; }
.stage.is-awaiting_approval, .stage.is-refused { --stage: var(--signal-ink); }
.stage.is-approved { --stage: var(--teal-hue); }
.stage.is-signed { --stage: var(--sky-hue); }
.stage__name { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-2); margin: 0 0 var(--space-3); padding-block-start: var(--space-3); border-block-start: 6px solid var(--stage); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.stage__count { font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.stage ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.slip { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.slip p { margin: 0; }
.slip__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.slip__name:hover { text-decoration: underline; }
.slip .slip__lacks { color: var(--text); }
.slip .slip__last { color: var(--text-3); }
@media (min-width: 760px) { .stages { grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); gap: var(--space-5); } }
</style>
