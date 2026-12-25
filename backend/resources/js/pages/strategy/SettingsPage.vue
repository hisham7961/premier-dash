<script setup>
/*
 * Where the strategic center works and who may do what in it: the switch for all of it and for each
 * company, the permissions in the words they are given in, and the way to what is set elsewhere.
 *
 * It is read while the center is off, because here is where it is turned on.
 */
import { computed, ref, useId } from 'vue';
import ActDialog from '../../components/legal/ActDialog.vue';
import DataTable from '../../components/DataTable.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import StrategyPage from '../../components/strategy/StrategyPage.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { strategy } from '../../api/strategy.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useStrategyResource } from '../../composables/useStrategyView.js';
import { useAuthStore } from '../../stores/auth.js';
import { useStrategyStore } from '../../stores/strategy.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const store = useStrategyStore();
const ui = useUiStore();
const opens = useOpenable();
const reasonId = useId();

const center = useStrategyResource((ask) => ask('/switch'));
const rights = useStrategyResource((ask) => ask('/settings'));

const now = computed(() => center.data.value?.data ?? null);
const standing = computed(() => {
    const { is_on: isOn, since, by } = now.value;
    const said = { date: formatDate(since, locale.value), name: asWritten(by) };
    if (!since) return t('strategy.web.settings.centerOff');
    if (isOn) return t(by ? 'strategy.web.settings.centerOnBy' : 'strategy.web.settings.centerOn', said);

    return t(by ? 'strategy.web.settings.centerOffBy' : 'strategy.web.settings.centerOffSince', said);
});

const columns = computed(() => ['company', 'state', 'since', 'by', 'because'].map((key) => ({ key, label: t(`strategy.web.settings.${key}`), nothing: (row) => !row[key] })).concat([{ key: 'act', label: '' }]));
const rows = computed(() => (now.value?.companies ?? []).map((one) => ({
    ...one,
    company: inLocale(one, 'name', locale.value),
    since: one.since ? formatDate(one.since, locale.value) : null,
    because: one.reason,
    state: one.is_on ? (one.is_paused ? 'paused' : 'on') : 'off',
})));

/** What is about to be turned: `{ on, company }`, with no company for the whole center. */
const turning = ref(null);
const reason = ref('');
const { busy, refusals, run, forget } = useAct();

function ask(on, company = null) {
    forget();
    reason.value = '';
    turning.value = { on, company };
}

const asked = computed(() => {
    if (turning.value === null) return null;
    const { on, company } = turning.value;
    const way = on ? 'turnOn' : 'turnOff';

    return {
        title: company === null ? t(`strategy.web.settings.${way}Title`) : t(`strategy.web.settings.${way}For`, { company: asWritten(company.company) }),
        body: t(`strategy.web.settings.${way}${company === null ? '' : 'For'}Body`),
        action: t(`strategy.web.settings.${way}`),
    };
});

async function turn() {
    const { on, company } = turning.value;
    const body = { on, reason: reason.value.trim() || null };
    if (!await run(() => (company === null ? strategy.turnCenter(body) : strategy.turnCompany(company.id, body)))) return;
    turning.value = null;
    ui.toast(t(on ? 'strategy.web.settings.turnedOn' : 'strategy.web.settings.turnedOff'));
    // Which pages somebody has follows from it, here and in the menu.
    await Promise.all([center.load(), store.reload(), auth.reread().catch(() => {})]);
}

const permissions = computed(() => (rights.data.value?.data?.permissions ?? []).map((one) => ({
    key: one.key, name: inLocale(one, 'name', locale.value), does: inLocale(one, 'does', locale.value), isSensitive: one.is_sensitive,
})));

const LINKS = { users: '/admin/users', companies: '/admin/companies', budget: '/strategy/budget', sources: '/strategy/sources', ai: '/admin/ai', legal: '/legal' };
const links = computed(() => Object.entries(LINKS).filter(([, to]) => opens(to) !== null));
</script>

<template>
  <StrategyPage :title="t('strategy.web.settings.title')" :subtitle="t('strategy.web.settings.subtitle')">
    <ResourceState :resource="center">
      <PageSection :title="t('strategy.web.settings.center')" :subtitle="t('strategy.web.settings.centerNote')">
        <div class="whole">
          <StatusChip :tone="now.is_on ? 'positive' : 'neutral'" :label="t(now.is_on ? 'strategy.web.settings.on' : 'strategy.web.settings.off')" />
          <p class="whole__since">{{ standing }}</p>
          <UiButton :variant="now.is_on ? 'secondary' : 'primary'" @click="ask(!now.is_on)">{{ t(now.is_on ? 'strategy.web.settings.turnOff' : 'strategy.web.settings.turnOn') }}</UiButton>
          <p v-if="now.reason" class="whole__why"><bdi>{{ now.reason }}</bdi></p>
        </div>
      </PageSection>

      <PageSection framed :title="t('strategy.web.settings.companies')" :subtitle="t(now.is_on ? 'strategy.web.settings.companiesNote' : 'strategy.web.settings.waitsForCenter')">
        <DataTable :columns="columns" :rows="rows" :state="rows.length === 0 ? 'empty' : 'ready'" :empty-text="t('strategy.web.settings.noCompany')">
          <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
          <template #cell-state="{ row }"><StatusChip :tone="row.state === 'on' ? 'positive' : row.state === 'paused' ? 'warning' : 'neutral'" :label="t(`strategy.web.settings.${row.state}`)" /></template>
          <template #cell-act="{ row }">
            <UiButton v-if="now.is_on || row.is_on" class="turn" size="sm" @click="ask(!row.is_on, row)">{{ t(row.is_on ? 'strategy.web.settings.turnOff' : 'strategy.web.settings.turnOn') }}</UiButton>
          </template>
        </DataTable>
      </PageSection>
    </ResourceState>

    <PageSection :title="t('strategy.web.settings.permissions')" :subtitle="t('strategy.web.settings.permissionsNote')">
      <ResourceState :resource="rights">
        <dl class="rights">
          <div v-for="one in permissions" :key="one.key" class="rights__one">
            <dt>{{ one.name }}<StatusChip v-if="one.isSensitive" tone="warning" :label="t('strategy.web.settings.sensitive')" /></dt>
            <dd>{{ one.does }}</dd>
          </div>
        </dl>
      </ResourceState>
    </PageSection>

    <PageSection v-if="links.length > 0" :title="t('strategy.web.settings.elsewhere')">
      <ul class="links"><li v-for="[key, to] in links" :key="key"><OpenableLink :to="to">{{ t(`strategy.web.settings.links.${key}`) }}</OpenableLink></li></ul>
    </PageSection>

    <ActDialog
      v-if="asked" open :title="asked.title" :body="asked.body" :action="asked.action" :danger="!turning.on" :busy="busy" :refusals="refusals"
      @close="turning = null" @done="turn"
    >
      <UiField :label="t('strategy.web.settings.reason')" :hint="t('strategy.web.settings.reasonHint')" :for-id="reasonId"><UiTextArea :id="reasonId" v-model="reason" /></UiField>
    </ActDialog>
  </StrategyPage>
</template>

<style scoped>
.turn { white-space: nowrap; }
.whole { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
.whole__since { flex: 1 1 240px; margin: 0; color: var(--text-muted); font-size: 14px; overflow-wrap: anywhere; }
/* What somebody wrote stands on a line of its own, in the direction it was written in. */
.whole__why { flex: 1 1 100%; margin: 0; max-width: 46rem; font-size: 14px; line-height: 1.6; color: var(--text-muted); overflow-wrap: anywhere; }
.rights { margin: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr)); gap: 0 32px; }
.rights__one { padding: 12px 0; border-block-start: 1px solid var(--border); }
.rights dt { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; color: var(--text); font-size: 14.5px; font-weight: 600; }
.rights dd { margin: 4px 0 0; color: var(--text-muted); font-size: 13.5px; line-height: 1.6; }
.links { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 4px 24px; }
.links a { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 600; }
</style>
