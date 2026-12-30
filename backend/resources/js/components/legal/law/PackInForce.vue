<script setup>
/* The rules of one subject that apply today, for a reader who is not shown how a version of it is made. */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import { legalPacks as api } from '../../../api/endpoints.js';
import { inLocale } from '../../../lib/bilingual.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ pack: { type: Number, required: true } });

const { t, locale } = useI18n();
const rules = useCompanyResource((signal) => api.rules(props.pack, signal), () => props.pack);
const rows = computed(() => (rules.data.value?.data ?? []).filter((rule) => rule.active_version).map(({ active_version: version, ...rule }) => ({
    key: rule.id,
    name: inLocale(rule, 'title', locale.value),
    to: { name: 'legal.rule', params: { version: version.id } },
    about: [daysCovered(version.effective_from, version.effective_to, { t, locale: locale.value })],
})));
</script>

<template>
  <ResourceState :resource="rules" :rows="4">
    <Tile :title="t('legal.place.rulesInForce')" class="flat">
      <RowList v-if="rows.length > 0" :rows="rows" />
      <NothingYet v-else :text="t('legal.place.noRuleNow')" />
    </Tile>
  </ResourceState>
</template>

<style scoped>.flat { --table-ground: transparent; --table-inset: 0px; }</style>
