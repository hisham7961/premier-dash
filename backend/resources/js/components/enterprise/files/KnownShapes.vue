<script setup>
/* The tables whose columns somebody explained once, each behind a line with what it holds. To have one asked about again is a decision with a name under it. */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.shapes.${key}`, more);
const center = useEnterpriseApi();
const shapes = useEnterpriseResource((ask) => ask('/files/shapes'));
const rows = computed(() => shapes.data.value?.data ?? []);
const dialog = useDialog(() => shapes.load());
const n = (value) => formatNumber(value, { locale: locale.value });

const end = (row) => dialog.ask({
    title: word('endTitle', { name: asWritten(row.name) }), about: inLanguage(locale.value, row.kind.name, row.kind.name_ar), body: word('endBody'), action: word('end'), said: word('ended'), send: () => center.delete(`/files/shapes/${row.id}`),
});
const by = (row) => word('by', { name: row.confirmed_by ?? '', day: formatDate(row.confirmed_at.slice(0, 10), locale.value) });
</script>

<template>
  <ResourceState :resource="shapes">
    <FoldedPart :label="word('title')" :says="rows.length === 0 ? word('none') : tn('enterprise.files.shapes.many', rows.length, { n: n(rows.length) })">
      <p class="note">{{ word('note') }}</p>
      <ul class="shapes">
        <li v-for="row in rows" :key="row.id">
          <div class="shape__what">
            <h4><bdi>{{ row.name }}</bdi></h4>
            <p>{{ inLanguage(locale, row.kind.name, row.kind.name_ar) }}</p>
            <p>{{ isolateFigures(inOneLine([row.version > 1 ? word('version', { n: row.version }) : null, by(row)], locale)) }}</p>
          </div>
          <ul class="columns" :aria-label="calledBy(t('enterprise.files.shape.title'), row.name)"><li v-for="column in row.columns" :key="column"><bdi>{{ column }}</bdi></li></ul>
          <UiButton size="sm" variant="ghost" :aria-label="calledBy(word('end'), row.name)" @click="end(row)">{{ word('end') }}</UiButton>
        </li>
      </ul>
    </FoldedPart>
  </ResourceState>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.note { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.shapes { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.shapes > li { display: grid; grid-template-columns: minmax(0, 18rem) minmax(0, 1fr) auto; align-items: start; gap: var(--space-2) var(--space-5); }
.shape__what { min-inline-size: 0; overflow-wrap: anywhere; }
.shape__what h4 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.shape__what p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.columns { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin: 0; padding: 0; list-style: none; direction: ltr; }
.columns li { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--up); font-size: var(--type-1); line-height: var(--leading-head); overflow-wrap: anywhere; }
@media (max-width: 900px) { .shapes > li { grid-template-columns: minmax(0, 1fr); justify-items: start; } }
</style>
