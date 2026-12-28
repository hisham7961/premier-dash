<script setup>
/* The weights behind the scores of the tower: what counts how much, who changed it and why, and other weights to be approved. */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { strategy } from '../../../api/strategy.js';
import { requestAt } from '../../../lib/strategy/board.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.tower.${key}`, values);
const { scope } = useEnterpriseView();
/** They are kept where all scores of a company are, so they are read and proposed there. */
const read = useEnterpriseResource((ask, signal) => strategy.get(scope.value, '/score-models', {}, signal));
const scores = computed(() => (read.data.value?.data ?? []).filter(({ key }) => key.startsWith('tower.')));
const mayPropose = computed(() => useAuthStore().can('strategy.administer'));
const dialog = useDialog(() => read.load());

const parts = (one) => one.parts.map((part) => ({ key: part.key, name: word('partWeight', { part: inLocale(part, 'name', locale.value), weight: part.weight }) }));
const changes = (one) => one.history.map((its) => word('changed', { version: its.version, by: its.by ?? word('somebody'), when: formatDate(its.since, locale.value), why: its.because }));
const propose = (one) => dialog.ask({
    title: word('propose'), action: word('propose'), body: word('proposeMeans'), said: word('proposed'),
    held: { ...Object.fromEntries(one.parts.map(({ key, weight }) => [`w:${key}`, weight])), least_coverage: one.least_coverage },
    fields: [
        ...one.parts.map((part) => ({ key: `w:${part.key}`, type: 'number', label: inLocale(part, 'name', locale.value), required: true })),
        { key: 'least_coverage', type: 'number', label: word('leastField'), required: true }, { key: 'because', type: 'long', label: word('why'), required: true, wide: true },
    ],
    send: (body) => strategy.draft(scope.value.id, `score-models/${one.key}/proposals`, {
        weights: Object.fromEntries(one.parts.map(({ key }) => [key, body[`w:${key}`]])), least_coverage: body.least_coverage, because: body.because,
    }),
});
</script>

<template>
  <ResourceState v-if="read.data.value === null" :resource="read" page />
  <EnterprisePage v-else :title="word('pages.weights')" :subtitle="word('weightsSay')">
    <StateBlock v-if="scores.length === 0" state="empty" :title="word('noScores')" />
    <PageSection v-for="one in scores" :key="one.key" :title="inLocale(one, 'name', locale)" :subtitle="`${word('version', { version: one.version })}. ${word('least', { percent: `${one.least_coverage}%` })}`">
      <template v-if="mayPropose && one.proposal === null" #actions><UiButton size="sm" variant="secondary" @click="propose(one)">{{ word('propose') }}</UiButton></template>
      <AlertBanner v-if="one.proposal" tone="info">
        {{ word('waits', { by: one.proposal.by ?? word('somebody') }) }}
        <OpenableLink v-if="one.proposal.approval_id" :to="`${requestAt(one.proposal.approval_id)}?entity=${scope.id}`">{{ word('openRequest') }}</OpenableLink>
      </AlertBanner>
      <RowList :rows="parts(one)" bare />
      <p v-for="line in changes(one)" :key="line" class="quiet">{{ line }}</p>
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
