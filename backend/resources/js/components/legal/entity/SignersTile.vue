<script setup>
/* Who may sign for a company today and up to what amount, from the decisions that gave them that. The way leads to the people. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import { amount, nameOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { partPath } from '../../../lib/entityParts.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ wide: { type: Number, default: 4 } });

const { t, locale } = useI18n();
const { entityId } = useEntityRecord();
const authorities = useAbout((entity, signal) => api.authorities(entity, {}, signal));
const rows = computed(() => (authorities.data.value?.data ?? []).filter(({ state }) => state === 'in_force').map((one) => ({
    key: one.act_id,
    name: one.masked ? t('legal.record.nameWithheld') : one.holder,
    how: [t(`legal.decision.gives.${one.kind}`), nameOf(one.signs_name, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
    limit: one.limit ? t('legal.folder.upTo', { amount: amount(one.limit.amount, one.limit.currency, locale.value) }) : null,
})));
</script>

<template>
  <Tile v-if="!authorities.blocked.value" :title="t('legal.decision.whoSigns')" :wide="wide" :to="partPath(entityId, 'people')" :loading="authorities.data.value === null">
    <ul v-if="rows.length > 0" class="signers">
      <li v-for="row in rows" :key="row.key"><b><bdi>{{ row.name }}</bdi></b><span>{{ row.how }}</span><span v-if="row.limit">{{ isolateFigures(row.limit) }}</span></li>
    </ul>
    <p v-else class="none">{{ t('legal.decision.nobodySigns') }}</p>
  </Tile>
</template>

<style scoped>
.signers { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.signers li { display: grid; min-width: 0; color: var(--text-2); }
.signers b { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
