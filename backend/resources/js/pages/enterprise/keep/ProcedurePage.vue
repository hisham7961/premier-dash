<script setup>
/*
 * One procedure, policy, rule, lesson or guide. How is this done here, step by step, and is it done so? Its steps lead as a road: as full as the
 * cases followed it, with a way in coral around each step that was left out, hatched where no source tells of it. Beside it on lime what it wants
 * next, and under that what held when, where another day is asked for by pressing it. A version that does not hold yet shows only what it would
 * change; who answers for it and who may read it stand under them; what was before is folded, and what changes its readers or ends it waits
 * behind a word.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import DropMenu from '../../../components/ui/DropMenu.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HowFollowed from '../../../components/enterprise/keep/HowFollowed.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaysAgainst from '../../../components/enterprise/keep/SaysAgainst.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { useNarrow } from '../../../composables/useNarrow.js';
import WhatItSays from '../../../components/enterprise/keep/WhatItSays.vue';
import WhenItHeld from '../../../components/enterprise/keep/WhenItHeld.vue';
import { asWritten as named, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useApprovalForm } from '../../../components/enterprise/keep/useApprovalForm.js';
import { useApprovalsWay } from '../../../composables/useApprovalsWay.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useProcedureForm } from '../../../components/enterprise/keep/useProcedureForm.js';
import { stepSaid, wayOf } from '../../../lib/enterprise/written.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (on) => (on ? formatDate(on, locale.value) : null);
const number = (value) => formatNumber(value, { locale: locale.value });
const api = useEnterpriseApi();
const { scope } = useEnterpriseView();
const { params, query } = useRoute();
const at = `/procedures/${params.procedure}`;
const onDay = ref(query.on_day ?? '');
const read = useEnterpriseResource((ask) => ask(at, onDay.value ? { on_day: onDay.value } : {}));
const one = computed(() => read.data.value?.data ?? null);
const isOtherDay = computed(() => one.value.on_day !== one.value.today);
const by = (which) => one.value.versions.find(({ standing }) => standing === which) ?? null;
/** What held on the day that is shown, and what holds today. */
const held = computed(() => one.value.versions.find(({ id }) => id === one.value.holds) ?? null);
const now = computed(() => by('in_force'));
const draft = computed(() => by('draft'));
const waiting = computed(() => by('waiting'));
/** What does not hold yet: it leads where nothing holds, and otherwise says what it would change. */
const coming = computed(() => waiting.value ?? draft.value ?? by('to_come'));
const shown = computed(() => held.value ?? (now.value === null && !isOtherDay.value && !one.value.is_withheld ? coming.value : null));
const agreed = computed(() => one.value.versions.filter((its) => its.from !== null && ['in_force', 'to_come', 'replaced'].includes(its.standing)));
const way = computed(() => wayOf(now.value?.steps ?? [], one.value.followed));
const writer = (its) => (its.drafted_with === 'person' ? null : word(`draftedWith.${its.drafted_with}`, { name: its.drafted_by_name ?? word('somebody') }));

const leads = computed(() => {
    if (held.value) return word(isOtherDay.value ? 'heldOn' : 'holds', { n: held.value.version, day: day(one.value.on_day) });
    if (one.value.is_withheld) return word('withheldTitle', { day: day(one.value.on_day) });
    if (isOtherDay.value) return word('noneHeldOn', { day: day(one.value.on_day) });
    if (waiting.value) return word('notYet', { n: waiting.value.version });

    return draft.value ? word('draftOf', { n: draft.value.version }) : coming.value ? word('comesOn', { n: coming.value.version, day: day(coming.value.from) }) : word('noneHolds');
});
const rights = (its) => inOneLine(its.map(({ title }) => title[locale.value]), locale.value);
const facts = computed(() => [
    ['owner', word('owner'), one.value.owner], ['needs', word('needsRights'), rights(one.value.needs) || word('needsNothingMore')], ...(one.value.needs_then ? [['then', word('needsThen'), rights(one.value.needs_then) || word('needsNothingMore')]] : []),
    ['process', word('process'), one.value.process], ...(held.value ? [['by', word('approvedBy'), held.value.decided_by]] : []), ...(shown.value && !held.value ? [['author', word('author'), shown.value.written_by]] : []), ...(shown.value ? [['written', word('whyWritten'), shown.value.because], ['with', word('writtenWith'), writer(shown.value)]] : []),
]);
const others = computed(() => one.value.versions.filter((its) => ![held.value, shown.value, now.value ? coming.value : null].includes(its)).map((its) => ({
    key: its.id, its, name: word('versionNamed', { n: its.version, title: its.title }), quote: its.because, state: say(its.standing_title), tone: { waiting: 'warning', to_come: 'info', refused: 'danger', in_force: 'positive' }[its.standing] ?? 'neutral',
    about: [its.from ? word('span', { from: day(its.from), to: its.to ? day(its.to) : word('openEnd') }) : null, its.written_by ? word('writtenBy', { name: its.written_by }) : null, its.decided_by ? word('decidedBy', { name: its.decided_by }) : null, writer(its)],
})));

/* What it wants next: the yes that is waited for, then the day to look again, then a draft nobody was asked about, then the steps that are left out. */
const approvals = useApprovalsWay();
const mayKeep = computed(() => one.value.may_keep === true);
const mayRenew = computed(() => !waiting.value && !draft.value && !['due', 'left'].includes(wants.value?.key));
/* On a phone nothing waits and the steps are what is read: a new version stands with the other acts, on the row of the way back. */
const isPhone = useNarrow('row');
const isLeft = computed(() => one.value.followed.is_known && one.value.followed.otherwise.length > 0);
const asWritten = computed(() => (one.value.followed.is_known ? one.value.followed.counts.find(({ key }) => key === 'as_written') ?? null : null));
const wants = computed(() => {
    if (waiting.value) return { key: 'waiting', title: say(waiting.value.standing_title), look: onSignal(approvals.value !== null) };
    if (now.value?.is_due) return { key: 'due', title: day(now.value.review_on), look: onSignal(mayKeep.value) };
    if (draft.value) return { key: 'draft', title: now.value ? word('draftOf', { n: draft.value.version }) : say(draft.value.standing_title), look: onSignal(mayKeep.value) };
    if (isLeft.value) return { key: 'left', title: say(asWritten.value.title), look: onSignal(mayKeep.value) };

    return asWritten.value && one.value.followed.cases > 0 ? { key: 'kept', title: say(asWritten.value.title), look: { hue: 'teal' } } : null;
});

/** Where one piece stands beside the road and the road is long enough, who keeps it stands there as well and not under it. */
const isBeside = computed(() => (wants.value === null) === (agreed.value.length > 0) && (shown.value?.steps.length ?? 0) > 2);

const dialog = useDialog(() => read.load());
const askFor = useApprovalForm(dialog);
const ask = () => askFor(draft.value, one.value.today, (body) => api.post(`${at}/approval`, body), inOneLine([named(draft.value.title), word('version', { n: draft.value.version })], locale.value));
const writing = computed(() => ({ path: `/enterprise/excellence/procedures/${one.value.id}/writing`, query: { entity: scope.value?.id } }));
const { about } = useProcedureForm();
const change = () => dialog.ask(async () => {
    const { data: offered } = await api.get('/procedures/choices');
    const its = one.value;
    // What was asked for last is what is changed. A right the reader of this page does not hold is not offered, and is kept.
    const needs = its.needs_then ?? its.needs;
    const kept = needs.filter(({ value }) => !offered.rights.some((right) => right.value === value)).map(({ value }) => value);

    return {
        about: its.title, title: word('aboutTitle'), body: word('aboutMeans'), held: { owner_id: its.owner_id, area: its.area, needs: needs.map(({ value }) => value), process: its.process, keeps_months: its.keeps_months }, fields: about(offered),
        send: (body) => api.put(`${at}/about`, { needs: [], ...body, needs: [...kept, ...(body.needs ?? [])] }),
    };
});
const end = () => dialog.ask({ about: one.value.title, title: word('endProcedureTitle'), action: word('endDo'), body: word('endProcedureMeans'), danger: true, held: { last_day: one.value.today }, fields: [{ key: 'last_day', type: 'date', label: word('lastDay'), required: true }], send: (body) => api.post(`${at}/end`, body) });
const see = (value) => { onDay.value = value === one.value.today ? '' : value; read.load(); };
</script>

<template>
  <EnterprisePage :title="one ? one.title : word('pages.procedure')" :whose="one ? one.title : null" :subtitle="one ? inOneLine([`${say(one.kind_title)} ${number(one.number)}`, say(one.area_title)], locale) : null">
    <template v-if="one && mayKeep" #actions>
      <UiButton v-if="mayRenew && !isPhone" :to="writing">{{ word('newVersion') }}</UiButton>
      <DropMenu :label="calledBy(word('moreActs'), one.title)">
        <template #opener>{{ word('moreActs') }}<UiIcon name="down" :size="14" /></template>
        <RouterLink v-if="mayRenew && isPhone" :to="writing">{{ word('newVersion') }}</RouterLink>
        <button type="button" @click="change">{{ word('changeAbout') }}</button>
        <button v-if="now && now.to === null" type="button" @click="end">{{ word('endDo') }}</button>
      </DropMenu>
    </template>

    <ResourceState :resource="read" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[470]" @retry="again" /></template>
      <Gripping form="step" stacked :wide="wants || agreed.length > 0 ? 8 : 12" :rows="[wants ? 230 : 0, 0]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="leads" :wide="12" :grips="grips">
            <template v-if="isOtherDay" #acts><UiButton size="sm" @click="see(one.today)">{{ word('todayAgain') }}</UiButton></template>
            <p v-if="held && isOtherDay" class="then">{{ word('heldSays') }}</p>
            <WhatItSays v-if="shown" class="lead" :version="shown" :followed="one.followed" :holds="shown === now" />
            <p v-else class="none">{{ word(one.is_withheld ? 'withheldSays' : 'ruledNothing') }}</p>
            <p v-if="now && shown === now && !one.followed.is_known" class="foot"><b>{{ word('followedTitle') }}</b> {{ say(one.followed.why) }}</p>
          </Tile>
        </template>
        <template v-if="wants || agreed.length > 0" #beside="{ grips }">
          <Tile v-if="wants" v-bind="wants.look" class="waits" :title="wants.title" :wide="12" :grips="grips">
            <template v-if="wants.key === 'waiting'"><p class="waits__first">{{ now ? word('versionWaits', { n: waiting.version }) : word('askMeans') }}</p><p v-if="now?.is_due">{{ word('procedureDue') }}</p><div class="acts"><ApprovalsLink act /></div></template>
            <template v-else-if="wants.key === 'due'"><p class="waits__first">{{ word('procedureDue') }}</p><div v-if="mayKeep" class="acts"><UiButton v-if="draft" variant="primary" @click="ask">{{ word('askDo') }}</UiButton><UiButton v-else variant="primary" :to="writing">{{ word('newVersion') }}</UiButton></div></template>
            <template v-else-if="wants.key === 'draft'"><p class="waits__first">{{ word('draftSays') }}</p><p>{{ word('becauseLine', { text: draft.because }) }}</p><p v-if="writer(draft)">{{ writer(draft) }}</p><div v-if="mayKeep" class="acts"><UiButton variant="primary" @click="ask">{{ word('askDo') }}</UiButton><UiButton v-if="!now" variant="ghost" :to="writing">{{ word('changeDraft') }}</UiButton></div></template>
            <template v-else>
              <p class="waits__figure">{{ number(asWritten.count) }} <small>{{ word('ofCases', { n: number(one.followed.cases) }) }}</small></p>
              <div v-if="wants.key === 'left' && mayKeep" class="acts"><UiButton variant="primary" :to="writing">{{ word('improve') }}</UiButton></div>
            </template>
          </Tile>
          <Tile v-else :title="word('whenHeld')" :wide="12" :grips="grips"><WhenItHeld :versions="agreed" :today="one.today" :on="one.on_day" :holds="one.holds" @see="see" /></Tile>
        </template>
        <Tile v-if="isBeside" :title="word('whoKeepsIt')" :wide="12"><FactsOf class="facts" :facts="facts" /></Tile>
        <Tile v-else-if="wants && agreed.length > 0" :title="word('whenHeld')" :wide="12"><WhenItHeld :versions="agreed" :today="one.today" :on="one.on_day" :holds="one.holds" @see="see" /></Tile>
      </Gripping>

      <Tile v-if="coming && now" class="under" :title="word('whatChanges')" :period="coming.standing === 'to_come' ? word('comesOn', { n: coming.version, day: day(coming.from) }) : word('version', { n: coming.version })" :wide="12">
        <template v-if="draft && !waiting && mayKeep" #acts><UiButton size="sm" variant="secondary" :to="writing">{{ word('changeDraft') }}</UiButton><UiButton v-if="!['draft', 'due'].includes(wants?.key)" size="sm" variant="secondary" @click="ask">{{ word('askDo') }}</UiButton></template>
        <p v-if="wants?.key !== 'draft'" class="quiet">{{ inOneLine([word('becauseLine', { text: coming.because }), writer(coming)], locale) }}</p>
        <SaysAgainst :version="coming" :now="now" />
        <FoldedPart class="whole" :label="word('readIt')"><WhatItSays :version="coming" small /></FoldedPart>
      </Tile>
      <Tile v-if="one.followed.is_known" class="under" :title="word('followedTitle')" :period="word('casesOf', { n: number(one.followed.cases), from: day(one.followed.from), to: day(one.followed.to) })" :wide="12"><HowFollowed :followed="one.followed" :way="way" :said="stepSaid(one.versions)" /></Tile>
      <Tile v-if="!isBeside" class="under" :title="word('whoKeepsIt')" :wide="12"><FactsOf class="facts" :facts="facts" /></Tile>
      <FoldedPart v-if="others.length > 0" class="under" :label="word('otherVersions')">
        <RowList :rows="others" bare><template #within="{ row }"><FoldedPart :label="word('readIt')"><WhatItSays :version="row.its" small /></FoldedPart></template></RowList>
      </FoldedPart>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.lead { margin-block-start: var(--space-4); }
.none { margin: var(--space-3) 0 0; font-size: var(--type-4); line-height: var(--leading-body); }
.then { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.foot { margin: auto 0 0; padding-block-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.foot b { font-weight: var(--weight-name); color: var(--text); }
.waits p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.waits .waits__first { margin-block: var(--space-3) var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.waits .waits__figure { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.waits__figure small { font-size: var(--type-2); font-weight: 400; }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
.under { margin-block-start: var(--space-4); }
.quiet { margin: 0 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.whole { margin-block-start: var(--space-4); }
.facts { grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); margin-block-start: var(--space-2); }
</style>
