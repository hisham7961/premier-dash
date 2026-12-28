<script setup>
/*
 * Rules that are in force on a text nobody has held beside the original.
 *
 * They were put in force before that was asked for, and nothing switches them off: the reader is told
 * which they are, and the page of each text's source is where the comparison is written down.
 */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import OptionalSection from '../OptionalSection.vue';
import RowList from '../RowList.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.uncompared(props.within, signal), () => JSON.stringify(props.within));

const rows = computed(() => (found.data.value?.data ?? []).map((text) => ({
    key: text.id,
    name: inLocale(text.source, 'name', locale.value),
    to: { name: 'legal.source', params: { source: text.source.id } },
    about: [
        inOneLine([asWritten(text.version_label), inLocale(text.place, 'name', locale.value), said(text.trust_tier, locale.value)], locale.value),
        said(text.verification, locale.value),
    ],
    rules: text.rules,
})));
</script>

<template>
  <OptionalSection :title="t('legal.source.uncompared')" :subtitle="t('legal.source.uncomparedIntro')" :resource="found" :count="rows.length">
    <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5">
      <RowList :rows="shown">
        <template #within="{ row }">
          <ul class="rest" :aria-label="t('legal.source.restOnIt')">
            <li v-for="rule in row.rules" :key="rule.version_id">
              <OpenableName :to="{ name: 'legal.rule', params: { version: rule.version_id } }"><bdi>{{ inLocale(rule, 'title', locale) }}</bdi></OpenableName>
            </li>
          </ul>
        </template>
      </RowList>
    </FirstFew>
  </OptionalSection>
</template>

<style scoped>
.rest { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.rest a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
