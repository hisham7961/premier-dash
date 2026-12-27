<script setup>
/* One matter with everybody who saw it: what each of them says and from when, why it stands where it does, and what may be done with it. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import StateBlock from '../../../components/StateBlock.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate, formatDateTime, formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { SEVERITY_TONES } from '../../../lib/legalRisk.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.tower.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const { alert } = useRoute().params;
const { scope } = useEnterpriseView();
const api = useEnterpriseApi();
const read = useEnterpriseResource((ask) => ask(`/tower/alerts/${alert}`));
const one = computed(() => read.data.value?.data ?? null);
/** Closed here and gone from the list: there is nothing left to read again. */
const isGone = ref(false);
const dialog = useDialog(({ data } = {}) => (data === null ? (isGone.value = true) : read.load()));
const all = computed(() => `/enterprise?view=tower.alerts&entity=${scope.value.id}`);

const facts = computed(() => [
    ['who', word('who'), one.value.who ?? word('nobody')], ['since', word('since'), day(one.value.since)], ['due', word('due'), day(one.value.due)],
    ['areas', word('areas'), formatList(one.value.areas.map(say), locale.value)], ['sure', word('sure'), say(one.value.sure)],
]);
const told = computed(() => one.value.told.map((its) => ({
    key: its.key, name: say(its.from), to: its.link, state: say(its.severity_said), tone: SEVERITY_TONES[its.severity] ?? 'neutral',
    about: [say(its.title), say(its.says), its.until ? `${word('putOffUntil')} ${day(its.until)}` : null, its.as_of ? word('read', { when: formatDateTime(its.as_of, locale.value) }) : null].filter(Boolean),
})));

const why = { key: 'why', type: 'long', label: word('why'), required: true, wide: true };
const putOff = () => dialog.ask({
    title: word('putOff'), action: word('putOff'), body: word(one.value.severity === 'critical' ? 'putOffStays' : 'putOffMeans'), said: word('done.putOff'),
    fields: [{ key: 'until', type: 'date', label: word('until'), hint: word('untilHint', { day: day(one.value.last_day) }), required: true }, why], send: (body) => api.post(`/tower/alerts/${alert}/put-off`, body),
});
const close = () => dialog.ask({
    title: word('close'), action: word('close'), body: word('closeMeans'), said: word('done.close'),
    fields: [{ key: 'verdict', type: 'choice', label: word('verdict'), required: true, options: one.value.verdicts.map(({ key, said }) => ({ value: key, label: say(said) })) }, why], send: (body) => api.post(`/tower/alerts/${alert}/close`, body),
});
const busy = ref(false);
async function press(act) {
    busy.value = true;

    try {
        await api.post(`/tower/alerts/${alert}/${act}`);
        useUiStore().toast(word(`done.${act}`), 'success');
        await read.load();
    } catch (error) {
        useUiStore().toast(error.message, 'danger');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
  <EnterprisePage v-if="isGone" :title="word('pages.alert')">
    <StateBlock state="empty" :title="word('gone')"><OpenableLink class="way" :to="all">{{ word('toAll') }}</OpenableLink></StateBlock>
  </EnterprisePage>
  <ResourceState v-else-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="say(one.title)" :subtitle="say(one.says)" :whose="inLocale(one.company, 'name', locale)">
    <template #actions>
      <UiButton v-if="one.may.close" variant="secondary" @click="close">{{ word('close') }}</UiButton>
      <UiButton v-if="one.may.put_off" variant="secondary" @click="putOff">{{ word('putOff') }}</UiButton>
      <UiButton v-if="one.may.wake" variant="secondary" :loading="busy" @click="press('wake')">{{ word('wake') }}</UiButton>
      <UiButton v-if="one.may.take" variant="primary" :loading="busy" @click="press('take')">{{ word('take') }}</UiButton>
    </template>
    <div class="stands">
      <StatusChip :label="say(one.severity_said)" :tone="SEVERITY_TONES[one.severity] ?? 'neutral'" />
      <StatusChip :label="say(one.state_said)" tone="neutral" />
      <OpenableLink v-if="one.link" class="way" :to="one.link">{{ word('openThere') }}</OpenableLink>
    </div>
    <AlertBanner v-if="one.may.closed_where" tone="info">{{ word('endsElsewhere') }}</AlertBanner>
    <dl v-if="one.worth" class="worth"><dt>{{ word('worth') }}</dt><dd><ViewFigure :metric="one.worth" /></dd></dl>
    <FactsOf :facts="facts" />
    <PageSection :title="word('seenBy')" :subtitle="told.length > 1 ? word('seenBySays') : null"><RowList :rows="told" /></PageSection>
    <PageSection :title="word('whyHere')">
      <p v-if="one.rank.first" class="quiet">{{ word('alwaysFirst') }}</p>
      <SaidLines :said="one.rank.why" />
      <ScoreCard :title="word('version', { version: one.rank.version })" :score="one.rank.score" :name-of="(key) => say(one.rank.names[key]) ?? key" />
    </PageSection>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
.worth { margin: 0; }
dt { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-4); font-weight: 500; }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
