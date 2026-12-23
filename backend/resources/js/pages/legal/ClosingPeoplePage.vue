<script setup>
/*
 * Who may prepare, review and approve the closing of each company, and what an owner let somebody do
 * for a time.
 *
 * Nothing is worked out here: the server says who holds which part and how, and to whom this reader
 * may give one.
 */
import { computed } from 'vue';
import ClosingTabs from '../../components/legal/closing/ClosingTabs.vue';
import DataTable from '../../components/DataTable.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import { closing as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { personOption } from '../../lib/closing.js';
import { formatDate, formatList } from '../../lib/format.js';
import { today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const PARTS = ['prepare', 'review', 'approve'];

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, slots) => t(`legal.closing.people.${key}`, slots);
const day = (value) => formatDate(value, locale.value);

const list = useCompanyResource((signal) => api.people(signal));
const answer = computed(() => list.data.value?.data ?? { companies: [], delegations: [], may_give: [] });
const meta = computed(() => list.data.value?.meta ?? { parts: [], approvers_of_a_sensitive_decision: 2 });
const dialog = useDialog(() => list.load());

/* ── Whether there are enough ──────────────────────────────────────────────────────────── */

const companies = computed(() => answer.value.companies);
const isShort = ({ approvers }) => approvers < meta.value.approvers_of_a_sensitive_decision;
const short = computed(() => companies.value.filter(isShort));
const enough = computed(() => {
    if (companies.value.length === 1) return tn('legal.closing.people.count', companies.value[0].approvers);

    return short.value.length > 0 ? tn('legal.closing.people.short', short.value.length) : word('enough');
});

const columns = computed(() => [
    { key: 'name', label: word('company'), primary: true, prose: true },
    ...PARTS.map((part) => ({ key: part, label: word(part), prose: true })),
]);
const tooFew = (row) => (row.approvers === 0 ? word('none') : tn('legal.closing.people.tooFew', row.approvers));

/* ── What was given for a time ─────────────────────────────────────────────────────────── */

const TONES = { counts: 'positive', begins_later: 'info' };
const isOver = ({ state }) => ['ran_out', 'taken_back'].includes(state);

function howItEnded({ state, ended }) {
    if (!ended) return null;

    return state === 'taken_back' && ended.by
        ? word('endedBy', { name: asWritten(ended.by), date: day(ended.at) })
        : word('ranOut', { date: day(ended.at) });
}

const rowOf = (grant) => ({
    key: grant.id,
    grant,
    name: grant.person.name,
    about: [
        word('what', { what: asWritten(inLocale(grant.permission, 'label', locale.value)), company: asWritten(grant.company.name) }),
        grant.until ? word('days', { from: day(grant.from), until: day(grant.until) }) : word('noEnd', { from: day(grant.from) }),
        word('by', { name: asWritten(grant.given_by), date: day(grant.given_at) }),
        !isOver(grant) && grant.needs.length > 0 && word('inert', { what: formatList(grant.needs.map((one) => asWritten(inLocale(one, 'label', locale.value))), locale.value) }),
        howItEnded(grant),
        inLocale(grant.ended, 'reason', locale.value),
    ],
    quote: grant.purpose,
    state: word(`state.${grant.state}`),
    tone: TONES[grant.state] ?? 'neutral',
});
const given = computed(() => answer.value.delegations.filter((grant) => !isOver(grant)).map(rowOf));
const over = computed(() => answer.value.delegations.filter(isOver).map(rowOf));

/* ── Giving, and taking back ───────────────────────────────────────────────────────────── */

const offers = computed(() => answer.value.may_give);
const theirs = (person) => offers.value.find(({ id }) => String(id) === String(person))?.for ?? {};
const nameOf = (id) => companies.value.find((company) => company.id === id)?.name;
/** The companies this person can be given that part for. */
const companiesFor = ({ person, permission }) => (theirs(person)[permission] ?? []).map((id) => ({ value: id, label: nameOf(id) }));

const give = () => ({
    title: word('give'),
    action: word('giveAct'),
    body: word('giveBody'),
    said: word('said'),
    fields: [
        { key: 'person', type: 'choice', label: word('person'), options: offers.value.map(personOption), required: true, wide: true },
        {
            key: 'permission', type: 'choice', label: word('part'), required: true, wide: true,
            options: ({ person }) => meta.value.parts
                .filter(({ key }) => person === '' || theirs(person)[key])
                .map((part) => ({ value: part.key, label: inLocale(part, 'label', locale.value) })),
        },
        // One company is no choice.
        { key: 'company_ids', type: 'several', label: word('companies'), options: companiesFor, required: true, when: (values) => companiesFor(values).length > 1 },
        { key: 'from', type: 'date', label: word('from'), start: today(), required: true },
        { key: 'until', type: 'date', label: word('until'), required: true },
        { key: 'purpose', type: 'long', label: word('purpose'), hint: word('purposeHint'), required: true },
    ],
    send: ({ person, ...body }) => api.give(person, { company_ids: companiesFor({ person, permission: body.permission }).map(({ value }) => value), ...body }),
});

const takeBack = (grant) => ({
    title: word('takeBack'),
    action: word('takeBack'),
    body: word('takeBackBody', { name: asWritten(grant.person.name), company: asWritten(grant.company.name) }),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: word('why'), required: true }],
    send: ({ reason }) => api.takeFrom(grant.person.id, grant.id, reason),
});
const mayTakeBack = computed(() => auth.can('admin.manage_users'));
</script>

<template>
  <LegalPage :title="word('title')" :subtitle="word('subtitle')">
    <template v-if="offers.length > 0" #actions><UiButton variant="primary" @click="dialog.ask(give())">{{ word('give') }}</UiButton></template>

    <ClosingTabs />
    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="companies.length === 0" :text="word('noCompany')" />
      <template v-else>
        <StandingLead :label="word('lead')" :standing="enough" :tone="short.length > 0 ? 'warning' : 'neutral'" :why="word('needs')" />

        <PageSection :title="word('byCompany')" framed>
          <DataTable :columns="columns" :rows="companies">
            <template #cell-name="{ row }"><bdi class="company">{{ row.name }}</bdi></template>
            <template v-for="part in PARTS" :key="part" #[`cell-${part}`]="{ row }">
              <span class="cell">
                <span v-for="(holder, at) in row.holders[part]" :key="at" class="who"><bdi>{{ holder.name }}</bdi> <span class="how">({{ word(`how.${holder.how}`) }})</span></span>
                <span v-if="row.holders[part].length === 0" class="how">{{ word('nobody') }}</span>
                <span v-if="part === 'approve' && isShort(row)" class="short">{{ tooFew(row) }}</span>
              </span>
            </template>
          </DataTable>
        </PageSection>

        <PageSection :title="word('given')" :subtitle="word('givenNote')">
          <NothingYet v-if="given.length === 0" :text="word('nothingGiven')" />
          <RowList v-else :rows="given">
            <template #acts="{ row: { grant } }">
              <UiButton v-if="mayTakeBack" variant="secondary" size="sm" @click="dialog.ask(takeBack(grant))">{{ word('takeBack') }}</UiButton>
            </template>
          </RowList>
          <details v-if="over.length > 0" class="over">
            <summary>{{ tn('legal.closing.people.over', over.length) }}</summary>
            <RowList :rows="over" />
          </details>
        </PageSection>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.company { font-weight: 600; color: var(--text); }
.cell { display: inline-block; }
.who { display: block; }
.how { font-size: 12.5px; color: var(--text-muted); }
.short { display: block; margin-block-start: 2px; font-size: 12.5px; font-weight: 600; line-height: 1.6; color: var(--warning-text); }
.over { margin-block-start: 12px; }
.over summary { width: fit-content; margin-block-end: 8px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); cursor: pointer; }
.over summary:hover { color: var(--text); }
@media (max-width: 640px) {
    .cell { text-align: end; }
}
</style>
