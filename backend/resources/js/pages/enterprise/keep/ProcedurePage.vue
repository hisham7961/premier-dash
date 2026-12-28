<script setup>
/* One procedure: what holds today or held on a day, its draft, how often it was followed, and its other versions. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import HowFollowed from '../../../components/enterprise/keep/HowFollowed.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import WhatItSays from '../../../components/enterprise/keep/WhatItSays.vue';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useApprovalForm } from '../../../components/enterprise/keep/useApprovalForm.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useProcedureForm } from '../../../components/enterprise/keep/useProcedureForm.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const { params, query } = useRoute();
const at = `/procedures/${params.procedure}`;
const onDay = ref(query.on_day ?? '');
const read = useEnterpriseResource((ask) => ask(at, onDay.value ? { on_day: onDay.value } : {}));
const one = computed(() => read.data.value?.data ?? null);
const held = computed(() => one.value.versions.find(({ id }) => id === one.value.holds) ?? null);
const isOtherDay = computed(() => one.value.on_day !== one.value.today);
const by = (which) => one.value.versions.find(({ standing }) => standing === which) ?? null;
const draft = computed(() => by('draft'));
const waiting = computed(() => by('waiting'));
const rights = (its) => its.map(({ title }) => title[locale.value]).join(locale.value === 'ar' ? '، ' : ', ');
const facts = computed(() => [
    ['number', word('number'), String(one.value.number)], ['kind', word('kind'), say(one.value.kind_title)], ['owner', word('owner'), one.value.owner], ['area', word('area'), say(one.value.area_title)], ['process', word('process'), one.value.process],
    ['needs', word('needsRights'), rights(one.value.needs)],
    ...(one.value.needs_then ? [['then', word('needsThen'), rights(one.value.needs_then) || word('needsNothingMore')]] : []),
    ...(held.value ? [['since', word('since'), day(held.value.from)], ['until', word('until'), day(held.value.to)], ['review', word('reviewOn'), day(held.value.review_on)], ['by', word('approvedBy'), held.value.decided_by]] : []),
]);
const others = computed(() => one.value.versions.filter((its) => its !== held.value && its !== draft.value).map((its) => ({
    key: its.id, its, name: word('versionNamed', { n: its.version, title: its.title }), quote: its.because, state: say(its.standing_title), tone: { waiting: 'warning', to_come: 'info', refused: 'danger', in_force: 'positive' }[its.standing] ?? 'neutral',
    about: [its.from ? word('span', { from: day(its.from), to: its.to ? day(its.to) : word('openEnd') }) : null, its.written_by ? word('writtenBy', { name: its.written_by }) : null, its.decided_by ? word('decidedBy', { name: its.decided_by }) : null],
})));
const writer = (its) => (its.drafted_with === 'person' ? null : word(`draftedWith.${its.drafted_with}`, { name: its.drafted_by_name ?? word('somebody') }));

const dialog = useDialog(() => read.load());
const askFor = useApprovalForm(dialog);
const ask = () => askFor(draft.value, one.value.today, (body) => api.post(`${at}/approval`, body));
const writing = computed(() => ({ path: `/enterprise/excellence/procedures/${one.value.id}/writing`, query: { entity: scope.value?.id } }));
const { about } = useProcedureForm();
const change = () => dialog.ask(async () => {
    const { data: offered } = await api.get('/procedures/choices');
    const its = one.value;
    // What was asked for last is what is changed. A right the reader of this page does not hold is not offered, and is kept.
    const needs = its.needs_then ?? its.needs;
    const kept = needs.filter(({ value }) => !offered.rights.some((right) => right.value === value)).map(({ value }) => value);

    return {
        title: word('aboutTitle'), body: word('aboutMeans'), held: { owner_id: its.owner_id, area: its.area, needs: needs.map(({ value }) => value), process: its.process, keeps_months: its.keeps_months }, fields: about(offered),
        send: (body) => api.put(`${at}/about`, { needs: [], ...body, needs: [...kept, ...(body.needs ?? [])] }),
    };
});
const end = () => dialog.ask({ title: word('endProcedureTitle'), action: word('endDo'), body: word('endProcedureMeans'), danger: true, held: { last_day: one.value.today }, fields: [{ key: 'last_day', type: 'date', label: word('lastDay'), required: true }], send: (body) => api.post(`${at}/end`, body) });
const see = (value) => { onDay.value = value; read.load(); };
</script>

<template>
  <ResourceState v-if="one === null" :resource="read" page />
  <EnterprisePage v-else :title="one.title" :whose="one.title">
    <template v-if="one.may_keep" #actions>
      <UiButton v-if="!waiting" :to="writing">{{ word(draft ? 'changeDraft' : 'newVersion') }}</UiButton>
      <UiButton v-if="draft" variant="primary" @click="ask">{{ word('askDo') }}</UiButton>
    </template>
    <AlertBanner v-if="waiting" tone="info">{{ word('versionWaits', { n: waiting.version }) }} <ApprovalsLink /></AlertBanner>
    <AlertBanner v-if="held?.is_due" tone="warning" :body="word('procedureDue')" />
    <FactsOf :facts="facts" />

    <PageSection :title="held ? word(isOtherDay ? 'heldOn' : 'holds', { n: held.version, day: day(one.on_day) }) : word(one.is_withheld ? 'withheldTitle' : isOtherDay ? 'noneHeldOn' : 'noneHolds', { day: day(one.on_day) })" :subtitle="isOtherDay && held ? word('heldSays') : null">
      <template #actions><UiField :label="word('onDay')" for-id="procedure-day"><UiInput id="procedure-day" type="date" :model-value="onDay || one.today" @update:model-value="see" /></UiField></template>
      <WhatItSays v-if="held" :version="held" />
      <NothingYet v-else :text="word(one.is_withheld ? 'withheldSays' : 'ruledNothing')" />
    </PageSection>

    <PageSection v-if="draft" :title="word('draftOf', { n: draft.version })" :subtitle="word('draftSays')">
      <p class="quiet">{{ word('becauseLine', { text: draft.because }) }} {{ writer(draft) }}</p>
      <FoldedPart :label="draft.title"><WhatItSays :version="draft" /></FoldedPart>
    </PageSection>

    <PageSection :title="word('followedTitle')" :subtitle="word('followedSays')">
      <template v-if="one.may_keep && one.followed.is_known && one.followed.otherwise.length > 0 && !waiting" #actions><UiButton size="sm" variant="secondary" :to="writing">{{ word('improve') }}</UiButton></template>
      <HowFollowed :followed="one.followed" />
    </PageSection>

    <FoldedPart v-if="others.length > 0" :label="word('otherVersions')">
      <RowList :rows="others" bare><template #within="{ row }"><FoldedPart :label="word('readIt')"><WhatItSays :version="row.its" /></FoldedPart></template></RowList>
    </FoldedPart>
    <div v-if="one.may_keep" class="acts"><UiButton size="sm" variant="ghost" @click="change">{{ word('changeAbout') }}</UiButton><UiButton v-if="by('in_force') && by('in_force').to === null" size="sm" variant="danger-quiet" @click="end">{{ word('endDo') }}</UiButton></div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.quiet { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
