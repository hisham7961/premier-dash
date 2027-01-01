<script setup>
/*
 * A group at a glance: what it came to in its latest report and where that went, what waits for somebody before the next one, what governs
 * it today, whose books are in it and how much of each it owns, and which months were added up.
 *
 * Where there is no report with figures yet, or its reader may not see them, the page leads with what can be asked for.
 */
import { computed, watch } from 'vue';
import Falls from '../../components/current/Falls.vue';
import GroupGoverns from '../../components/consolidation/GroupGoverns.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupReasons from '../../components/consolidation/GroupReasons.vue';
import HeldCompanies from '../../components/consolidation/HeldCompanies.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import DotCount from '../../components/layout/DotCount.vue';
import NeedsYou from '../../components/layout/NeedsYou.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableName from '../../components/OpenableName.vue';
import ReportPeriods from '../../components/consolidation/ReportPeriods.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import UiButton from '../../components/UiButton.vue';
import UiIcon from '../../components/UiIcon.vue';
import StateBlock from '../../components/StateBlock.vue';
import { isolateFigures } from '../../components/figureText.js';
import Tile from '../../components/layout/Tile.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { amidLine, asWritten, calledBy, inLocale } from '../../lib/bilingual.js';
import { asCell, companyOptions, GOVERNS, inSentence, PAPER_PAGES, said } from '../../lib/consolidation.js';
import { formatDate, formatDateRange, formatFacts, formatList, formatNumber } from '../../lib/format.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useGroupFalls } from '../../composables/useGroupFalls.js';
import { useReportAsking } from '../../composables/useReportAsking.js';
import { useResource } from '../../composables/useResource.js';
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

/* ── What it came to in the latest report that has figures ── */
const latest = computed(() => (may.value.see_figures ? group.value.reports.find(({ state }) => state.code === 'completed') ?? null : null));
const opened = useResource((signal) => api.report(id.value, latest.value.id, signal));
watch(() => latest.value?.id, (now) => { if (now) opened.load(); }, { immediate: true });
const report = computed(() => opened.data.value?.data ?? null);
const leads = computed(() => latest.value !== null);
/** Where its figures do not come, that is said in their place, and they can be asked for again. */
const isMissing = computed(() => leads.value && report.value === null && !['idle', 'loading'].includes(opened.state.value));
const { falls, words } = useGroupFalls(report);
const totalOf = (what) => report.value?.totals?.find((total) => total.what.code === what);
const facts = computed(() => ['income', 'net_worth'].map(totalOf).filter(Boolean).map((total) => ({ key: total.what.code, label: said(total.what, locale.value), metric: total.all })));
const finding = computed(() => formatFacts([said(latest.value.kind, locale.value), latest.value.is_complete ? null : amidLine(t('consolidation.report.incomplete'))], locale.value));

/* ── What there is to ask for ── */
const formal = computed(() => group.value.can_be_asked.formal);
const statement = computed(() => {
    if (formal.value === null) return word('partReady');
    if (!isOpen.value) return word('closed');

    return formal.value.ready ? word('ready') : tn('consolidation.overview.waits', formal.value.missing.length, { n: number(formal.value.missing.length) });
});

/* ── What waits for somebody ── */
const counted = (value) => ({ metric: { state: 'ok', value: String(value) }, kind: 'count' });
const waiting = computed(() => {
    const hand = group.value.in_hand;
    if (hand === null || !isOpen.value) return [];

    const papers = Object.entries(GOVERNS).filter(([, what]) => hand[what]).map(([kind, what]) => {
        const paper = hand[what];

        return {
            key: kind, icon: 'invoices',
            kind: word('version', { what: t(`consolidation.tabs.${kind}`), n: number(paper.number) }),
            title: said(paper.status, locale.value),
            to: { name: PAPER_PAGES[kind], params: { group: id.value, paper: paper.id } },
            note: word('writtenBy', { name: asWritten(paper.prepared_by), on: formatDate(paper.prepared_at, locale.value) }),
        };
    });
    const figures = may.value.see_figures;

    return [
        ...group.value.one_company_twice.filter(({ verdict }) => verdict === null).map(({ company, other, signs }) => ({
            key: `twice-${company.id}-${other.id}`, icon: 'alert',
            kind: word('twiceIs'),
            title: word('twice', { company: asWritten(company.name), other: asWritten(other.name) }),
            to: at('structures'),
            note: word('twiceBody', { signs: formatList(signs.map((sign) => inSentence(sign, locale.value)), locale.value) }),
        })),
        ...(figures && hand.matches_to_check > 0 ? [{
            key: 'matches', icon: 'reconcile',
            kind: t('consolidation.tabs.matches'),
            figure: counted(hand.matches_to_check),
            title: tn('consolidation.overview.matchesLeft', hand.matches_to_check),
            to: at('matches'),
            note: word('matchesBody'),
        }] : []),
        ...(figures && hand.entries > 0 ? [{
            key: 'entries', icon: 'invoices',
            kind: t('consolidation.tabs.entries'),
            figure: counted(hand.entries),
            title: tn('consolidation.overview.entriesLeft', hand.entries),
            to: at('entries'),
            note: hand.entries_waiting > 0 ? tn('consolidation.overview.entriesWaiting', hand.entries_waiting, { n: number(hand.entries_waiting) }) : null,
        }] : []),
        ...papers,
    ];
});
/* "Nothing waits" is said where everything that may wait was looked at. What this reader is not told is another thing. */
const untold = computed(() => {
    if (!isOpen.value || waiting.value.length > 0) return null;
    if (group.value.in_hand === null) return 'waitsForWhole';
    return may.value.see_figures ? null : 'waitsWithAmounts';
});
const first = computed(() => (waiting.value.length > 0 ? { label: waiting.value[0].kind, to: waiting.value[0].to } : null));

/* ── The companies, and how much of each the group owns ── */
/** The shares stand in the structure in force, for whoever holds the whole group. */
const structure = useResource((signal) => api.paper(id.value, 'structures', group.value.governs.structure.id, signal));
watch(() => group.value.governs?.structure?.id, (now) => { if (now && group.value.holds_all) structure.load(); }, { immediate: true });
const members = computed(() => new Map((structure.data.value?.data.members ?? []).map((member) => [member.company.id, member])));
const companies = computed(() => group.value.companies.map((company) => {
    const member = members.value.get(company.id);
    const isHead = company.id === group.value.head?.id;

    return {
        key: company.id, name: company.name, plain: company.name, isHead,
        mark: formatFacts([company.currency, company.connection ? asWritten(company.connection.name) : null], locale.value),
        share: isHead ? '100' : member?.ownership ?? (members.value.size > 0 ? null : undefined),
        says: isHead || !member ? [] : [formatFacts([asCell(member.control, locale.value), said(member.method, locale.value)], locale.value)],
    };
}).sort((a, b) => Number(b.isHead) - Number(a.isHead)));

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

const keysLacking = computed(() => formatList((may.value.lacks ?? []).map((one) => asWritten(inLocale(one, 'name', locale.value))), locale.value));
</script>

<template>
  <GroupPage :subtitle="group.head ? t('consolidation.groups.head', { company: asWritten(group.head.name) }) : null">
    <template #actions>
      <UiButton v-if="asks" variant="primary" size="sm" :loading="asking.opening.value === 'report'" @click="askForReport">{{ t('consolidation.ask.title') }}</UiButton>
    </template>

    <LeadArea
      class="result" form="step" :rows="[250, 236]" :aria-busy="leads && report === null && !isMissing ? 'true' : null"
      :label="leads ? words.result : t(formal === null ? 'consolidation.overview.leadPart' : 'consolidation.overview.lead')"
      :period="leads ? formatDateRange(latest.period.from, latest.period.to, locale) : null"
      :metric="leads ? totalOf('result')?.all : null" :statement="leads ? (report === null ? (isMissing ? '–' : '…') : null) : statement"
      :finding="leads ? finding : null" :facts="leads ? facts : []"
    >
      <Falls v-if="leads && falls" v-bind="falls" :label="t('consolidation.report.falls')" :height="318" :most="124" :start="110" />
      <StateBlock v-else-if="isMissing" :state="opened.state.value" @retry="opened.load()" />
      <div v-else-if="!leads" class="can">
        <p v-if="!may.see_figures">{{ word('noFiguresBody', { keys: keysLacking }) }}</p>
        <p v-if="formal === null">{{ isolateFigures(tn('consolidation.partOfIt', group.company_count, { held: number(group.companies.length), n: number(group.company_count) })) }} {{ word('partBody') }}</p>
        <p v-else-if="formal.ready">{{ word('readyBody') }}</p>
        <GroupReasons v-else-if="isOpen" :reasons="formal.missing" />
      </div>
      <template v-if="leads" #foot>
        <div class="leads">
        <!-- What the next one waits for: said where it is asked whether there can be one. -->
        <div v-if="formal && !formal.ready && isOpen" class="can"><p><b>{{ statement }}</b></p><GroupReasons :reasons="formal.missing" /></div>
        <p v-else-if="formal?.ready && isOpen" class="ready"><UiIcon name="done" :size="18" />{{ word('lead') }}: {{ statement }}</p>
        <p v-else-if="formal === null" class="ready">{{ isolateFigures(tn('consolidation.partOfIt', group.company_count, { held: number(group.companies.length), n: number(group.company_count) })) }} {{ word('partBody') }}</p>
        <OpenableName v-if="report" class="leads__on" :to="{ name: 'consolidation.report', params: { group: id, report: latest.id } }">{{ word('openReport') }}<UiIcon name="chevron" class="mirror" :size="15" /></OpenableName>
        </div>
      </template>

      <template #beside="{ grips }">
        <Tile v-if="untold" :wide="12" :title="word('waiting')" :grips="grips"><p class="untold">{{ word(untold) }}</p></Tile>
        <NeedsYou v-else :title="word('waiting')" :items="waiting" :nothing="word('nothingWaits')" :grips="grips" :more="first">
          <template v-if="waiting.length > 1 || waiting[0]?.figure" #first="{ item: now }">
            <DotCount v-if="now.figure" class="also__dots" :count="Number(now.figure.metric.value)" :lines="4" />
            <ul v-if="waiting.length > 1" class="also">
              <li v-for="item in waiting.slice(1)" :key="item.key"><OpenableName :to="item.to">{{ item.kind }}</OpenableName><b><bdi>{{ item.figure ? number(item.figure.metric.value) : item.title }}</bdi></b><small v-if="item.note">{{ item.note }}</small></li>
            </ul>
          </template>
        </NeedsYou>
      </template>
      <template v-if="group.governs" #others><GroupGoverns /></template>
    </LeadArea>

    <Sheet :title="word('companies')">
      <template v-if="prepares" #acts><UiButton size="sm" :loading="dialog.opening.value === 'add'" @click="addCompany">{{ word('add') }}</UiButton></template>
      <SheetPart>
        <HeldCompanies :label="word('companies')" :items="companies" thin>
          <template v-if="prepares" #acts="{ item }">
            <UiButton v-if="!item.isHead" size="sm" variant="ghost" :aria-label="calledBy(word('remove'), word('removeTitle', { company: item.plain }), item.plain)" @click="removeCompany(item)">{{ word('remove') }}</UiButton>
          </template>
        </HeldCompanies>
      </SheetPart>
    </Sheet>

    <Sheet :title="word('reports')">
      <template v-if="group.reports.length > 0" #acts><router-link :to="at('reports')" class="all">{{ word('allReports') }}<UiIcon name="chevron" class="mirror" :size="15" /></router-link></template>
      <SheetPart>
        <ReportPeriods v-if="group.reports.length > 0" :reports="group.reports" :label="word('reports')" />
        <NothingYet v-else :text="word('noReports')" />
      </SheetPart>
    </Sheet>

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
/* In a hand two figures of eight digits stand beside each other. */
@media (max-width: 640px) { .result :deep(.area__facts) { column-gap: var(--space-4); } }
.can { display: grid; gap: var(--space-3); max-inline-size: 62ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.can p { margin: 0; }
.leads { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); }
.leads :deep(.leads__on) { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; padding-inline: var(--space-5); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); font-weight: var(--weight-word); text-decoration: none; }
.ready { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.also__dots { margin-block: var(--space-4); }
.also { display: grid; margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.also li { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); padding-block: var(--space-1); }
.also small { flex-basis: 100%; font-size: var(--type-1); }
.untold { margin: 0; }
.also :deep(a) { color: inherit; font-weight: var(--weight-word); text-decoration: none; }
.also :deep(a:hover) { text-decoration: underline; }
.all { display: inline-flex; align-items: center; gap: var(--space-1); min-block-size: 36px; color: inherit; font-size: var(--type-1); font-weight: var(--weight-word); text-decoration: none; }
.all:hover { text-decoration: underline; }
.foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); padding-inline: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.foot p { flex: 1 1 14rem; margin: 0; }
</style>
