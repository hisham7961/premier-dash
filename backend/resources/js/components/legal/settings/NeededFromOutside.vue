<script setup>
/*
 * What the center needs that no software supplies: an approved rule, a paid service, an authority's
 * connection, a qualified person. What is missing comes first, with the parts that wait for it.
 */
import FirstFew from '../../../components/FirstFew.vue';
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { NEED_TONES, needSentences, needsOfAll } from '../../../lib/legalNeeds.js';
import { said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalPartStore } from '../../../stores/legalParts.js';

const { t, locale } = useI18n();
const store = useLegalPartStore();
store.ensure();

const list = (parts) => formatList(parts.map((part) => inLocale(part, 'name', locale.value)), locale.value);
const rows = computed(() => needsOfAll(store.parts).map((need) => ({
    key: need.key,
    name: said(need.name, locale.value),
    about: [
        ...needSentences(need, t, locale.value),
        need.waiting.length > 0 ? t('legal.needs.waiting', { parts: list(need.waiting) }) : t('legal.needs.better', { parts: list(need.better) }),
    ],
    state: said(need.standing, locale.value),
    tone: NEED_TONES[need.standing.code],
})));
</script>

<template>
  <PageSection id="needs" :title="t('legal.needs.all')" :subtitle="t('legal.needs.intro')">
    <ResourceState :resource="store.resource" :rows="6"><FirstFew v-slot="{ rows: shown }" :rows="rows" :most="6"><RowList :rows="shown" /></FirstFew></ResourceState>
  </PageSection>
</template>
