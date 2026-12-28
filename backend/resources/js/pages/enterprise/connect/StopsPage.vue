<script setup>
/*
 * What reads nothing now because somebody stopped it, and the stop itself: of one account, one provider, one area or
 * everything of the company. Whoever administers the platform stops a provider or everything for every company.
 */
import { computed } from 'vue';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { momentFrom } from '../../../lib/compliance.js';
import { opensPart } from '../../../lib/pages.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.stops.${key}`, values);
const api = useEnterpriseApi();
const center = useEnterpriseApi('center');
const auth = useAuthStore();
const told = useEnterpriseResource(async (ask) => {
    const [stops, accounts] = await Promise.all([ask('/reading-stops'), ask('/accounts')]);

    return { ...stops, accounts: accounts.data.filter(({ state, origin }) => origin !== 'file' && !['disconnected', 'retired'].includes(state)) };
});
const dialog = useDialog(told.load);
const mayStop = computed(() => opensPart(auth.pageOf('enterprise.stops'), 'stop'));
const mayEverywhere = computed(() => opensPart(auth.pageOf('enterprise.stops'), 'everywhere'));
const at = (moment) => formatDateTime(moment, locale.value);
const providers = computed(() => Object.values(Object.fromEntries((told.data.value?.accounts ?? []).map(({ provider }) => [provider.key, { value: provider.key, label: inLanguage(locale.value, provider.name, provider.name_ar) }]))));
const nameOf = (one) => one.account?.name ?? (one.area ? say(one.area, locale.value) : null) ?? (one.provider ? providers.value.find(({ value }) => value === one.provider)?.label ?? one.provider : null);
const about = (one) => [say(one.scope, locale.value), nameOf(one)].filter(Boolean).join(': ');
const rows = computed(() => told.data.value.data.map((one) => ({
    key: one.id, one, name: about(one), quote: one.why, about: [one.stopped_by ? word('by', { name: asWritten(one.stopped_by.name), at: at(one.stopped_at) }) : word('byNobody', { at: at(one.stopped_at) }), one.until ? word('untilAt', { at: at(one.until) }) : null].filter(Boolean),
})));
const everywhere = computed(() => told.data.value.everywhere.map((one, nth) => ({ key: nth, one, name: about(one), about: [word('byNobody', { at: at(one.since) }), one.until ? word('untilAt', { at: at(one.until) }) : null].filter(Boolean) })));
const before = computed(() => told.data.value.before.map((one) => ({ key: one.id, name: about(one), about: [one.stopped_by ? word('by', { name: asWritten(one.stopped_by.name), at: at(one.stopped_at) }) : null, word('lifted', { at: at(one.lifted_at), name: asWritten(one.lifted_by?.name), why: one.lifted_why ?? '' })].filter(Boolean), quote: one.why })));

const why = () => ({ key: 'why', type: 'long', label: t('enterprise.center.whyLabel'), hint: t('enterprise.center.whyHint'), required: true, wide: true });
const stop = () => dialog.ask({
    title: word('stopTitle'), body: word('confirm'), action: word('stop'), said: word('stopped'), danger: true,
    fields: [
        { key: 'scope', type: 'choice', label: word('what'), required: true, options: [...(told.data.value.accounts.length > 0 ? [{ value: 'account', label: word('account') }, { value: 'provider', label: word('provider') }] : []), { value: 'area', label: word('area') }, { value: 'company', label: word('everything') }] },
        { key: 'account_id', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'account', options: told.data.value.accounts.map((one) => ({ value: String(one.id), label: one.name })) },
        { key: 'provider', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'provider', options: providers.value },
        { key: 'area', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'area', options: (told.data.value.areas ?? []).map((one) => ({ value: one.code, label: say(one, locale.value) })) },
        { key: 'until', type: 'moment', label: t('enterprise.center.until'), hint: word('untilHint') }, why(),
    ],
    send: ({ until, ...body }) => api.post('/reading-stops', { ...body, ...(until ? { until: momentFrom(until) } : {}) }),
});
/** Of a provider this company need not have: all there are can be named. */
const stopEverywhere = () => dialog.ask(async () => {
    const { data } = await api.get('/connectors');

    return {
        title: word('stopEveryTitle'), body: word('confirmEvery'), action: word('stopEvery'), said: word('stoppedEvery'), danger: true,
        fields: [
            { key: 'scope', type: 'choice', label: word('what'), required: true, options: [{ value: 'provider', label: word('provider') }, { value: 'everything', label: word('every') }] },
            { key: 'provider', type: 'choice', label: word('which'), required: true, when: ({ scope }) => scope === 'provider', options: data.map((one) => ({ value: one.key, label: inLanguage(locale.value, one.name, one.name_ar) })) },
            { key: 'until', type: 'moment', label: t('enterprise.center.until'), hint: word('untilHint') }, why(),
        ],
        send: ({ scope, until, provider, why: because }) => center.put('/reading-stops', { why: because, ...(scope === 'provider' ? { provider } : {}), ...(until ? { until: momentFrom(until) } : {}) }),
    };
});
const goOnEverywhere = ({ one, name }) => dialog.ask({
    title: word('goOnEveryTitle'), body: `${name}. ${word('goOnEverySays')}`, action: word('goOn'), said: word('wentOnEvery'), fields: [],
    send: () => center.delete('/reading-stops', one.provider ? { provider: one.provider } : {}),
});
/** What is behind meanwhile is said before it goes on. */
const goOn = (one) => dialog.ask(async () => {
    const { data } = await api.get(`/reading-stops/${one.id}/look`);
    const said = data.filter(({ count }) => count > 0).map((one) => inLanguage(locale.value, one.label, one.label_ar));

    return { title: word('goOnTitle'), body: said.length > 0 ? said.join(' ') : null, action: word('goOn'), said: word('wentOn'), fields: [why()], send: (body) => api.post(`/reading-stops/${one.id}/end`, body) };
});
</script>

<template>
  <EnterprisePage :title="t('enterprise.center.pages.stops')" :subtitle="word('subtitle')">
    <template v-if="mayStop || mayEverywhere" #actions>
      <UiButton v-if="mayEverywhere" size="sm" variant="ghost" :loading="dialog.opening.value !== null" @click="stopEverywhere">{{ word('stopEvery') }}</UiButton>
      <UiButton v-if="mayStop" size="sm" variant="danger" @click="stop">{{ word('stop') }}</UiButton>
    </template>
    <ResourceState :resource="told" :rows="4">
      <AlertBanner v-if="everywhere.length > 0" tone="warning" :title="word('everywhere')" :body="mayEverywhere ? null : word('everywhereSays')">
        <RowList :rows="everywhere" bare><template v-if="mayEverywhere" #acts="{ row }"><UiButton size="sm" @click="goOnEverywhere(row)">{{ word('goOn') }}</UiButton></template></RowList>
      </AlertBanner>
      <PageSection :title="word('now')">
        <NothingYet v-if="rows.length === 0" :text="word('nothing')" />
        <RowList v-else :rows="rows"><template #acts="{ row }"><UiButton v-if="row.one.may.includes('let_go_on')" size="sm" @click="goOn(row.one)">{{ word('goOn') }}</UiButton></template></RowList>
      </PageSection>
      <PageSection v-if="before.length > 0" :title="word('before')"><RowList :rows="before" /></PageSection>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
