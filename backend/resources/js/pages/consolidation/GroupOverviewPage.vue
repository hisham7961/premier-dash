<script setup>
/*
 * A group at a glance: whether a formal consolidation can be asked for and what it waits for, what
 * governs it today, what waits for somebody, its latest reports, and whose books are in it.
 */
import { computed } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupReasons from '../../components/consolidation/GroupReasons.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ReportsTable from '../../components/consolidation/ReportsTable.vue';
import RowList from '../../components/legal/RowList.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { companyOptions, GOVERNS, inSentence, PAPER_PAGES, said, STATUS_TONES } from '../../lib/consolidation.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useReportAsking } from '../../composables/useReportAsking.js';
import { useI18n } from '../../i18n/index.js';
import { useRouter } from 'vue-router';

const { t, tn, locale } = useI18n();
const router = useRouter();
const { id, group, may, reload } = useGroup();
const { dialog: asking, askForReport } = useReportAsking();
const dialog = useDialog(() => reload());

const word = (key, params) => t(`consolidation.overview.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });
const at = (page) => `/finance/consolidation/${id.value}/${page}`;
const isOpen = computed(() => !group.value.archived_at);
const prepares = computed(() => isOpen.value && may.value.prepare);
const asks = computed(() => isOpen.value && may.value.see_figures && group.value.companies.length > 0);

/* ── What is there to ask for ── */
const formal = computed(() => group.value.can_be_asked.formal);
const statement = computed(() => {
    if (formal.value === null) return word('partReady');
    if (!isOpen.value) return word('closed');

    return formal.value.ready ? word('ready') : tn('consolidation.overview.waits', formal.value.missing.length, { n: number(formal.value.missing.length) });
});

const governing = computed(() => Object.entries(GOVERNS).map(([kind, what]) => {
    const paper = group.value.governs[what];

    return {
        key: kind,
        name: t(`consolidation.tabs.${kind}`),
        to: at(kind),
        about: [paper
            ? word('inForce', { version: number(paper.number), from: formatDate(paper.effective_from, locale.value), name: asWritten(paper.decided_by) })
            : word(`none.${kind}`)],
    };
}));

/* ── What waits for somebody ── */
const waiting = computed(() => {
    const hand = group.value.in_hand;
    if (hand === null || !isOpen.value) return [];

    const papers = Object.entries(GOVERNS).filter(([, what]) => hand[what]).map(([kind, what]) => {
        const paper = hand[what];

        return {
            key: kind,
            name: word('version', { what: t(`consolidation.tabs.${kind}`), n: number(paper.number) }),
            to: { name: PAPER_PAGES[kind], params: { group: id.value, paper: paper.id } },
            about: [word('writtenBy', { name: asWritten(paper.prepared_by), on: formatDate(paper.prepared_at, locale.value) })],
            state: said(paper.status, locale.value),
            tone: STATUS_TONES[paper.status.code],
        };
    });
    const figures = may.value.see_figures;

    return [
        ...group.value.one_company_twice.filter(({ verdict }) => verdict === null).map(({ company, other, signs }) => ({
            key: `twice-${company.id}-${other.id}`,
            name: word('twice', { company: asWritten(company.name), other: asWritten(other.name) }),
            to: at('structures'),
            about: [word('twiceBody', { signs: formatList(signs.map((sign) => inSentence(sign, locale.value)), locale.value) })],
        })),
        ...papers,
        ...(figures && hand.entries > 0 ? [{
            key: 'entries',
            name: tn('consolidation.overview.entries', hand.entries, { n: number(hand.entries) }),
            to: at('entries'),
            about: [hand.entries_waiting > 0 ? tn('consolidation.overview.entriesWaiting', hand.entries_waiting, { n: number(hand.entries_waiting) }) : null],
        }] : []),
        ...(figures && hand.matches_to_check > 0 ? [{
            key: 'matches',
            name: tn('consolidation.overview.matches', hand.matches_to_check, { n: number(hand.matches_to_check) }),
            to: at('matches'),
            about: [word('matchesBody')],
        }] : []),
    ];
});

/* ── The companies ── */
const companies = computed(() => group.value.companies.map((company) => ({
    key: company.id,
    name: company.name,
    about: [formatList([company.currency, company.connection ? asWritten(company.connection.name) : null], locale.value)],
    state: company.id === group.value.head?.id ? word('head') : null,
    tone: 'neutral',
    plain: company.name,
    isHead: company.id === group.value.head?.id,
})));

const addCompany = () => dialog.ask(async () => {
    const inIt = new Set(group.value.companies.map((company) => company.id));
    const left = (await api.options()).data.companies.filter((company) => !inIt.has(company.id));

    return {
        title: word('add'),
        action: word('addAction'),
        body: left.length > 0 ? null : word('noneLeft'),
        fields: [{ key: 'company', type: 'choice', label: word('company'), required: true, wide: true, options: companyOptions(left, t) }],
        send: ({ company }) => api.addCompany(id.value, Number(company)),
        said: word('added'),
    };
}, 'add');

const removeCompany = ({ key, plain }) => dialog.ask({
    title: word('removeTitle', { company: asWritten(plain) }),
    action: word('remove'),
    body: word('removeBody'),
    danger: true,
    send: () => api.removeCompany(id.value, key),
    said: word('removed'),
});

const rename = () => dialog.ask({
    title: word('rename'),
    action: t('app.save'),
    held: { name: group.value.name, name_ar: group.value.name_ar_given },
    fields: [
        { key: 'name', type: 'text', label: t('consolidation.groups.name'), required: true },
        { key: 'name_ar', type: 'text', label: t('consolidation.groups.nameArabic'), hint: t('consolidation.groups.nameArabicHint') },
    ],
    send: (body) => api.rename(id.value, body),
});

const putAway = () => dialog.ask({
    title: word('putAwayTitle', { group: asWritten(inLocale(group.value, 'name', locale.value)) }),
    action: word('putAway'),
    body: word('putAwayBody'),
    danger: true,
    send: () => api.putAway(id.value),
    said: word('putAwayDone'),
    after: () => router.push({ name: 'consolidation' }),
});

const lacks = computed(() => formatList((may.value.lacks ?? []).map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value));
</script>

<template>
  <GroupPage :subtitle="group.head ? t('consolidation.groups.head', { company: asWritten(group.head.name) }) : null">
    <template #actions>
      <UiButton v-if="asks" variant="primary" size="sm" :loading="asking.opening.value === 'report'" @click="askForReport">{{ t('consolidation.ask.title') }}</UiButton>
    </template>

    <AlertBanner v-if="!may.see_figures" tone="info" :title="word('noFigures')" :body="word('noFiguresBody', { keys: lacks })" />

    <LeadFigure :label="t(formal === null ? 'consolidation.overview.leadPart' : 'consolidation.overview.lead')" :statement="statement">
      <template #answer>
        <p v-if="formal === null" class="said">{{ isolateFigures(tn('consolidation.partOfIt', group.company_count, { held: number(group.companies.length), n: number(group.company_count) })) }} {{ word('partBody') }}</p>
        <p v-else-if="formal.ready" class="said">{{ word('readyBody') }}</p>
        <GroupReasons v-else-if="isOpen" :reasons="formal.missing" class="missing" />
      </template>
      <template v-if="group.governs" #default><RowList :rows="governing" bare /></template>
    </LeadFigure>

    <PageSection v-if="waiting.length > 0" :title="word('waiting')"><RowList :rows="waiting" /></PageSection>

    <PageSection :title="word('reports')" :framed="group.reports.length > 0">
      <template v-if="group.reports.length > 0" #actions><router-link :to="at('reports')" class="all">{{ word('allReports') }}</router-link></template>
      <ReportsTable v-if="group.reports.length > 0" :reports="group.reports" />
      <NothingYet v-else :text="word('noReports')" />
    </PageSection>

    <PageSection :title="word('companies')" :subtitle="word('companiesBody')">
      <template v-if="prepares" #actions><UiButton size="sm" :loading="dialog.opening.value === 'add'" @click="addCompany">{{ word('add') }}</UiButton></template>
      <RowList :rows="companies">
        <template v-if="prepares" #acts="{ row }">
          <UiButton v-if="!row.isHead" size="sm" variant="ghost" :aria-label="word('removeTitle', { company: row.plain })" @click="removeCompany(row)">{{ word('remove') }}</UiButton>
        </template>
      </RowList>
    </PageSection>

    <footer class="foot">
      <p v-if="group.opened_by">{{ isolateFigures(word('openedBy', { name: asWritten(group.opened_by), on: formatDate(group.opened_at, locale) })) }}</p>
      <template v-if="prepares">
        <UiButton size="sm" variant="ghost" @click="rename">{{ word('rename') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="putAway">{{ word('putAway') }}</UiButton>
      </template>
    </footer>

    <LegalDialog :dialog="dialog" />
    <LegalDialog :dialog="asking" />
  </GroupPage>
</template>

<style scoped>
.said { margin: var(--space-2) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.missing { margin-block-start: var(--space-2); }
.all { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding-block-start: var(--space-3); border-block-start: 1px solid var(--border); font-size: var(--type-1); color: var(--text-muted); }
.foot p { flex: 1 1 14rem; margin: 0; }
</style>
