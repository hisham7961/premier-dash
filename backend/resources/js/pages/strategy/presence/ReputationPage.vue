<script setup>
/* Public pages of others that name us. A fact, a possible issue and a question are told apart, each with the strength of its signs, and nobody is accused. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MentionRecord from '../../../components/strategy/presence/MentionRecord.vue';
import MentionList from '../../../components/strategy/presence/MentionList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatBucket, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { labelOf } from '../../../lib/strategy/presence.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpened } from '../../../composables/useKnow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const opened = useOpened('mention');
const dialog = useDialog();
const word = (key, values) => t(`strategy.presence.mentions.${key}`, values);
const count = (n) => formatNumber(n, { locale: locale.value });
const list = useStrategyList((ask, params) => ask('/presence/mentions', params), ['state', 'issue', 'kind', 'words']);

const concerns = computed(() => (list.meta.value?.recurring ?? []).map((one) => word('concernOn', {
    label: labelOf(one, locale.value), pages: tn('strategy.presence.mentions.pagesOf', one.pages), sites: tn('strategy.presence.mentions.sitesOf', one.sites),
})));
const columns = computed(() => [{ key: 'month', label: word('month'), primary: true }, { key: 'pages', label: word('found'), numeric: true }, { key: 'to_ask', label: word('toAsk'), numeric: true }]);
const months = computed(() => {
    const all = (list.meta.value?.months ?? []).map((one) => ({ ...one, id: one.month }));

    return all.some(({ pages }) => pages > 0) ? all.reverse() : [];
});
const name = () => dialog.ask({
    title: word('addTitle'), body: word('addBody'), action: word('read'), said: word('added'),
    fields: [{ key: 'address', type: 'text', label: word('address'), hint: word('addressHint'), required: true, wide: true }],
    send: (body) => center.post('/presence/mentions', body),
});
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.reputation')" :subtitle="word('subtitle')">
    <template v-if="auth.can('strategy.manage_watchlists') && opened.id.value === null" #actions><UiButton variant="primary" @click="name">{{ word('add') }}</UiButton></template>
    <MentionRecord v-if="opened.id.value" :id="opened.id.value" :key="opened.id.value" @back="opened.close(); list.resource.load()" />
    <template v-else>
      <CenterRegion v-if="concerns.length > 0" :title="word('recurring')">
        <ul class="concerns"><li v-for="one in concerns" :key="one">{{ isolateFigures(one) }}</li></ul>
      </CenterRegion>
      <MentionList :list="list" :to="opened.at" />
      <FoldedPart v-if="months.length > 0" :label="word('months')">
        <p class="note">{{ word('monthsNote') }}</p>
        <DataTable :columns="columns" :rows="months">
          <template #cell-month="{ row }">{{ formatBucket(`${row.month}-01`, 'month', locale) }}</template>
          <template #cell-pages="{ row }">{{ count(row.pages) }}</template>
          <template #cell-to_ask="{ row }">{{ count(row.to_ask) }}</template>
        </DataTable>
      </FoldedPart>
    </template>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.concerns { margin: 0; list-style: disc; padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
