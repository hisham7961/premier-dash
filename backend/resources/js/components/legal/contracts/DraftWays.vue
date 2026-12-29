<script setup>
/*
 * The drafts of contracts, a line each, with how far each is on its way: its words written, approved, signed. What is over is solid,
 * where it stands now is bright, what is still ahead is empty, and a refusal is coral. One that was put aside has left the way, and its
 * track is hatched. Under a name stands what still keeps it back. In a narrow place the track comes under the name.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named, titleOf } from '../../../lib/legalWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, tn, locale } = useI18n();

const STEPS = ['wayWritten', 'wayApproved', 'waySigned'];
const AT = {
    in_work: ['now', 'ahead', 'ahead'],
    refused: ['done', 'late', 'ahead'],
    awaiting_approval: ['done', 'now', 'ahead'],
    approved: ['done', 'done', 'now'],
    signed: ['done', 'done', 'done'],
    put_aside: ['left', 'left', 'left'],
};
const LOOKS = {
    done: { look: 'full', hue: 'teal' }, now: { look: 'full', hue: 'chalk' }, late: { look: 'full', hue: 'coral' }, ahead: { look: 'empty', hue: 'graphite' }, left: { look: 'unknown', hue: 'graphite' },
};
const number = (value) => formatNumber(value, { locale: locale.value });
const open = (row) => ({ name: 'legal.contractText', params: { text: row.id }, query: { entity: row.legal_entity_id } });
const about = (row) => [
    inLocale(row.contract_type_label, 'name', locale.value),
    row.template && t('legal.contractText.madeFrom', { title: named(inLocale(row.template, 'title', locale.value)), n: number(row.template.version) }),
    languages.value.size > 1 && inLocale(row.language_label, 'name', locale.value),
].filter(Boolean);
const still = (row) => [
    row.version_in_use !== null && row.version_in_use !== row.version && t('legal.contractText.says.stillUsed', { n: number(row.version_in_use) }),
    !['signed', 'put_aside'].includes(row.state) && row.open_places > 0 && tn('legal.contractText.openCount', row.open_places),
    row.by_model > 0 && tn('legal.contractText.modelCount', row.by_model),
].filter(Boolean);
/** The language of the drafts. Where they all have the same it is said once under them. */
const languages = computed(() => new Set(props.rows.map((row) => inLocale(row.language_label, 'name', locale.value))));
</script>

<template>
  <div class="ways">
    <p class="ways__steps" aria-hidden="true"><span /><span class="ways__names"><span v-for="step in STEPS" :key="step">{{ t(`legal.folder.${step}`) }}</span></span></p>
    <ul>
      <li v-for="row in rows" :key="row.id" class="way">
        <div class="way__is">
          <router-link :to="open(row)" class="way__name"><bdi>{{ titleOf(row, locale) ?? t('legal.document.nameWithheld') }}</bdi></router-link>
          <p v-for="line in about(row)" :key="line">{{ isolateFigures(line) }}</p>
        </div>
        <div class="way__at">
          <div class="way__track" aria-hidden="true"><Stretch v-for="(at, n) in AT[row.state]" :key="n" class="way__part" v-bind="LOOKS[at]" /></div>
          <p class="way__says">
            <strong>{{ inLocale(row.state_label, 'name', locale) }}</strong>
            <span v-for="line in still(row)" :key="line">{{ isolateFigures(line) }}</span>
            <span class="way__last"><bdi>{{ row.by_the_officer ? t('legal.officer.title') : row.written_by }}</bdi> {{ isolateFigures(formatDateTime(row.written_at, locale)) }}</span>
          </p>
        </div>
      </li>
    </ul>
    <p v-if="languages.size === 1" class="ways__all">{{ formatList([...languages], locale) }}</p>
  </div>
</template>

<style scoped>
.ways { container-type: inline-size; }
.ways ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.ways p { margin: 0; }
.ways__steps { display: none; }
.way { display: grid; gap: var(--space-2) var(--space-5); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.way__is, .way__at { min-width: 0; overflow-wrap: anywhere; }
.way__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.way__name:hover { text-decoration: underline; }
.way__track, .ways__names { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-1); }
.way__part { block-size: 28px; }
.way__says { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); padding-block-start: var(--space-2); }
.way__says strong { font-weight: var(--weight-name); color: var(--text); }
.way__last, .ways__all { color: var(--text-3); }
.ways__all { padding-block-start: var(--space-4); font-size: var(--type-1); }
@container (min-width: 40rem) {
    .way, .ways__steps { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); }
    .ways__steps { display: grid; gap: var(--space-5); padding-block-end: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
}
</style>
