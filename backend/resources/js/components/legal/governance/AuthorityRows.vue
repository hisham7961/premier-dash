<script setup>
/*
 * Who may sign for a company and who acts for it, from the decisions that gave them that.
 *
 * It is a record of what was decided. It opens nothing in this platform to anybody.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import OpeningRows from '../OpeningRows.vue';
import ResourceState from '../../ResourceState.vue';
import { amount, nameOf, textOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { entityId, catalogue } = useEntityRecord();

catalogue.ensureDecisions();
const authorities = useAbout((entity, signal) => api.authorities(entity, {}, signal));

const TONES = { in_force: 'positive', not_yet: 'info' };
const signs = (value) => nameOf(catalogue.decisionKinds.find(({ key }) => key === 'signatory_authority')?.fields
    .find(({ key }) => key === 'signs')?.choices.find(({ key }) => key === value), locale.value);

const rows = computed(() => (authorities.data.value?.data ?? []).map((one) => {
    const over = !['in_force', 'not_yet'].includes(one.state);
    const from = one.from ? formatDate(one.from, locale.value) : null;
    const to = one.to ? formatDate(one.to, locale.value) : null;

    return {
        key: one.act_id,
        name: one.masked ? t('legal.record.nameWithheld') : one.holder,
        about: [t(`legal.decision.gives.${one.kind}`), one.role].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        state: nameOf(one.state_name, locale.value),
        tone: TONES[one.state] ?? 'neutral',
        act: one.act_id,
        facts: [
            { key: 'scope', label: t('legal.decision.covers'), value: one.scope },
            { key: 'signs', label: t('legal.decision.signs'), value: one.signs ? signs(one.signs) : null },
            { key: 'with', label: t('legal.decision.jointly'), value: one.jointly_with },
            { key: 'limit', label: t('legal.decision.limit'), value: one.limit ? amount(one.limit.amount, one.limit.currency, locale.value) : null },
            { key: 'from', label: t('legal.decision.form.from'), value: from },
            { key: 'to', label: t('legal.decision.form.to'), value: to },
            { key: 'by', label: t('legal.decision.delegator'), value: one.delegator },
            // A term that ends one day has not ended for that reason yet.
            { key: 'why', label: t('legal.record.whyOver'), value: over && one.ended_because ? textOf(one.ended_because, locale.value) : null, sentence: true },
        ],
    };
}));
</script>

<template>
  <ResourceState :resource="authorities" :rows="2">
    <OpeningRows v-if="rows.length > 0" v-slot="{ row }" :rows="rows">
      <FactList :facts="row.facts" />
      <router-link class="authority__act" :to="{ name: 'legal.decision', params: { act: row.act }, query: { entity: entityId } }">{{ t('legal.decision.open') }}</router-link>
    </OpeningRows>
    <p v-else class="authority__none">{{ t('legal.decision.nobodySigns') }}</p>
  </ResourceState>
</template>

<style scoped>
.authority__act { display: inline-block; margin-block-start: 8px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.authority__none { margin: 0; padding: 12px 16px; border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
