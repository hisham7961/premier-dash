<script setup>
/* One template in the list: the sheet it is written on, its name, and from where it is and when it was changed. */
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** A row of `GET studio/templates`. */ one: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.templates.${key}`, values);
const own = (row, what = 'name') => inLocale(row, what, locale.value);
const about = (one) => [one.department ? own(one.department) : null, word('version', { n: one.version }), word('changed', { when: formatDate(one.changed_at, locale.value) })].filter(Boolean).join(t('workforce.academy.list.sep'));
</script>

<template>
  <span class="row">
    <span class="row__sheet" aria-hidden="true"><i v-for="n in 4" :key="n" /></span>
    <span class="row__words"><strong>{{ own(one, 'title') }}</strong><small>{{ isolateFigures(about(one)) }}</small></span>
  </span>
</template>

<style scoped>
.row { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-3); line-height: var(--leading-body); }
.row__sheet { display: grid; align-content: start; gap: var(--space-1); inline-size: 36px; block-size: 46px; padding: var(--space-2); border-radius: var(--corner-small); background: var(--orchid); }
.row__sheet i { block-size: 3px; border-radius: var(--corner-mark); background: rgb(0 0 0 / 42%); }
.row__sheet i:nth-child(1) { inline-size: 60%; } .row__sheet i:nth-child(3) { inline-size: 80%; } .row__sheet i:nth-child(4) { inline-size: 45%; }
.row__words { display: grid; min-width: 0; overflow-wrap: anywhere; }
.row strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.row small { font-size: var(--type-1); color: var(--text-3); }
</style>
