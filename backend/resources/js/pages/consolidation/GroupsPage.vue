<script setup>
/*
 * The groups whose companies are added up together: each a piece of its own that opens it, with how many companies are in it and whose they are.
 * The first is the one that leads. A group that was put away stands quiet behind the others, once somebody asks for it.
 */
import { computed, reactive } from 'vue';
import GroupResult from '../../components/consolidation/GroupResult.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import PageComing from '../../components/layout/PageComing.vue';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { companyOptions } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useDialog } from '../../composables/useDialog.js';
import { useResource } from '../../composables/useResource.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { useRouter } from 'vue-router';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
/** A company is one block of its own colour; the head stands first, in ink. */
const HUES = ['azure', 'violet', 'aqua', 'orchid', 'sky', 'petrol'];
const { asked, set } = useAddressFilters(['archived']);
const withPutAway = computed(() => asked.value.archived === '1');

// Every group at once, and the page hides the ones put away: how many there are is worth saying.
const listed = useResource((signal) => api.groups({ archived: 1 }, signal), { immediate: true });
const groups = computed(() => listed.data.value?.data ?? []);
const putAway = computed(() => groups.value.filter((group) => group.archived_at).length);
const number = (n) => formatNumber(n, { locale: locale.value });
/** The groups whose latest report has a result: there the result leads and the companies stand beside it. */
const came = reactive({});

const rows = computed(() => groups.value.filter((group) => withPutAway.value || !group.archived_at).map((group) => ({
    key: group.id,
    name: asWritten(inLocale(group, 'name', locale.value)),
    to: { name: 'consolidation.group', params: { group: group.id } },
    count: group.company_count,
    companies: group.companies.map((company) => ({ key: company.id, name: asWritten(company.name), currency: company.currency, isHead: company.id === group.head?.id })).sort((a, b) => Number(b.isHead) - Number(a.isHead)),
    /** The head of a group can be a company this reader does not hold. */
    head: group.head && !group.companies.some(({ id }) => id === group.head.id) ? t('consolidation.groups.head', { company: asWritten(group.head.name) }) : null,
    part: group.holds_all ? null : tn('consolidation.partOfIt', group.company_count, { held: number(group.companies.length), n: number(group.company_count) }),
    isPutAway: Boolean(group.archived_at),
})).sort((a, b) => Number(a.isPutAway) - Number(b.isPutAway)));

const dialog = useDialog(({ data }) => router.push({ name: 'consolidation.group', params: { group: data.id } }));
const mayPrepare = computed(() => auth.can('finance.prepare_consolidation'));
/** Where there is no group yet the one act stands under the sentence that says so, and nowhere else. */
const isBare = computed(() => listed.data.value !== null && rows.value.length === 0);

const open = () => dialog.ask(async () => {
    const companies = companyOptions((await api.options()).data.companies, t);

    return {
        title: t('consolidation.groups.new'),
        action: t('consolidation.groups.open'),
        body: t('consolidation.groups.newBody'),
        fields: [
            { key: 'name', type: 'text', label: t('consolidation.groups.name'), required: true },
            { key: 'name_ar', type: 'text', label: t('consolidation.groups.nameArabic'), hint: t('consolidation.groups.nameArabicHint') },
            { key: 'head_company_id', type: 'choice', label: t('consolidation.groups.headLabel'), hint: t('consolidation.groups.headHint'), required: true, wide: true, options: companies },
            { key: 'company_ids', type: 'several', label: t('consolidation.groups.companies'), hint: t('consolidation.groups.companiesHint'), required: true, options: companies },
        ],
        send: (body) => api.open({ ...body, head_company_id: Number(body.head_company_id) }),
        said: t('consolidation.groups.opened'),
    };
}, 'open');
</script>

<template>
  <PageBody>
    <PageHeader :title="t('nav.consolidation')" :purpose="t('consolidation.groups.subtitle')" :show-scope="false">
      <template #actions>
        <UiButton v-if="mayPrepare && !isBare" variant="primary" size="sm" :loading="dialog.opening.value === 'open'" @click="open">{{ t('consolidation.groups.new') }}</UiButton>
      </template>
    </PageHeader>

    <ResourceState :resource="listed">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="whole" @retry="again" /></template>
      <TileGrid v-if="rows.length > 0">
        <Tile
          v-for="(group, n) in rows" :key="group.key" :title="group.name" :to="group.to" :rank="n === 0 && !group.isPutAway ? 'lead' : null"
          :wide="rows.length === 1 ? 12 : n === 0 && rows.length % 2 === 1 ? 12 : 6" :class="{ 'is-away': group.isPutAway }"
        >
          <div class="group" :class="{ 'has-result': came[group.key] }">
          <GroupResult v-if="!group.isPutAway" :group="group.key" @known="(is) => (came[group.key] = is)" />
          <div class="group__whose">
          <p class="count"><b class="big num">{{ number(group.count) }}</b><span>{{ tn('consolidation.groups.companiesIn', group.count) }}</span></p>
          <ul class="whose">
            <li v-for="(company, at) in group.companies" :key="company.key" :class="{ 'is-head': company.isHead }" :style="company.isHead ? null : { background: `var(--${HUES[at % HUES.length]}-fill)`, color: `var(--${HUES[at % HUES.length]}-on)` }"><b><bdi>{{ company.name }}</bdi></b><span>{{ company.isHead ? `${t('consolidation.overview.head')} · ` : '' }}<bdi>{{ company.currency }}</bdi></span></li>
          </ul>
          </div>
          </div>
          <template v-if="group.isPutAway || group.head || group.part" #foot><p class="aside">{{ [group.isPutAway ? t('consolidation.groups.isPutAway') : null, group.head, group.part].filter(Boolean).join(' · ') }}</p></template>
        </Tile>
      </TileGrid>
      <NothingYet v-else :text="t(mayPrepare ? 'consolidation.groups.none' : 'consolidation.groups.noneToSee')">
        <UiButton v-if="mayPrepare" size="sm" @click="open">{{ t('consolidation.groups.new') }}</UiButton>
      </NothingYet>
      <p v-if="putAway > 0" class="more">
        <button type="button" class="more__button" :aria-pressed="withPutAway" @click="set({ archived: withPutAway ? null : '1' })">
          {{ withPutAway ? t('consolidation.groups.hidePutAway') : tn('consolidation.groups.showPutAway', putAway, { n: number(putAway) }) }}
        </button>
      </p>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </PageBody>
</template>

<style scoped>
/* What the group came to leads where a report says it; whose it is stands beside it, smaller. */
.group { display: grid; gap: var(--space-5) var(--space-7); min-inline-size: 0; }
.group__whose { min-inline-size: 0; }
.has-result .count b { font-size: var(--type-5); }
.has-result .whose { margin-block-start: var(--space-3); }
.has-result .whose li { min-block-size: 132px; }
@media (min-width: 1000px) { .tile--row .has-result { grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); align-items: end; } }
.count { display: flex; align-items: baseline; gap: var(--space-3); margin: 0; }
.count b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.count span { font-size: var(--type-2); color: var(--text-2); }
.whose { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.whose li { display: grid; flex: 1 1 13rem; align-content: space-between; gap: var(--space-4); min-block-size: 148px; padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); }
.whose .is-head { background: var(--bone); color: var(--on-bone); }
.whose b { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.whose span { font-size: var(--type-1); }
.aside { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.is-away { opacity: 0.7; }
.more { margin: var(--space-3) var(--space-2) 0; }
.more__button { min-block-size: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; }
.more__button:hover { text-decoration: underline; }
</style>
