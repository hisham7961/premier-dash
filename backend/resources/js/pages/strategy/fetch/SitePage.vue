<script setup>
/* One site: whether it is read, under which rules, how it answered last, and what was read of it. */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import ActForm from '../../../components/legal/ActForm.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const center = useStrategyApi();
const route = useRoute();
const id = computed((before) => route.params.host ?? before);
const site = useStrategyResource((ask) => ask(`/sources/sites/${id.value}`), { also: () => id.value });
const one = computed(() => site.data.value?.data ?? null);
const { busy, refusals, run } = useAct();

const at = (value) => (value ? formatDateTime(value, locale.value) : null);
const yesNo = (value) => t(value ? 'strategy.fetch.site.yes' : 'strategy.fetch.site.no');
const own = (value, words) => (value === null || value === undefined ? t('strategy.fetch.site.asEverywhere') : words(formatNumber(value, { locale: locale.value })));

const standing = computed(() => {
    const { because, standing_since: since } = one.value;

    return [because && said(because, locale.value), since && t('strategy.fetch.site.since', { date: formatDate(since, locale.value) })].filter(Boolean).join('. ');
});
const facts = computed(() => {
    const label = (key) => ({ key, label: t(`strategy.fetch.site.fields.${key}`), sentence: true });
    const site = one.value;

    return [
        { ...label('kind'), value: said(site.kind, locale.value) },
        { ...label('publisher'), value: site.publisher },
        { ...label('licence'), value: site.licence },
        { ...label('robots'), value: t(`strategy.fetch.site.robots.${site.robots}`) },
        { ...label('last_success'), label: t('strategy.fetch.lastSuccess'), value: at(site.last_success_at) ?? t('strategy.fetch.neverYet') },
        { ...label('last_error'), label: t('strategy.fetch.lastError'), value: at(site.last_error_at), note: said(site.last_error, locale.value) },
        { ...label('rests_until'), value: at(site.rests_until) },
        { ...label('seconds_between'), value: own(site.seconds_between, (n) => t('strategy.fetch.site.seconds', { n })) },
        { ...label('pages_a_day'), value: own(site.pages_a_day, (n) => n) },
        { ...label('keeps_wording'), value: yesNo(site.keeps_wording) },
        { ...label('keep_days'), value: own(site.keep_days, (n) => t('strategy.fetch.site.days', { n })) },
        { ...label('excerpt_length'), value: own(site.excerpt_length, (n) => t('strategy.fetch.site.characters', { n })) },
        { ...label('may_render'), value: yesNo(site.may_render) },
        { ...label('with_subdomains'), value: yesNo(site.with_subdomains) },
        { ...label('closed_paths'), sentence: false, value: site.closed_paths?.length ? site.closed_paths.join('  ') : null },
    ];
});

const columns = computed(() => ['at', 'what', 'state', 'reason'].map((key) => ({ key, label: t(`strategy.fetch.visits.${key}`) })));
const visits = computed(() => one.value.visits.map((visit) => ({
    id: visit.id, at: at(visit.at), what: t(`strategy.fetch.visits.kinds.${visit.what}`), state: said(visit.state, locale.value),
    reason: said(visit.reason, locale.value) ?? (visit.status ? t('strategy.fetch.visits.status', { status: String(visit.status) }) : null),
})));
const pages = computed(() => one.value.read_pages.map((page) => ({
    key: page.id, name: page.title || page.address, to: `/strategy/sources/pages/${page.id}`,
    about: [page.title ? page.address : null, said(page.reason, locale.value) ?? said(page.state, locale.value), page.visited_at ? t('strategy.fetch.site.visitedAt', { date: at(page.visited_at) }) : null],
})));

const choices = (all) => all.map((each) => ({ value: each.code, label: said(each, locale.value) }));
/** `pause`, `exclude` or `rules`. */
const open = ref(null);
const why = computed(() => [{ key: 'because', type: 'choice', label: t('strategy.fetch.site.because'), required: true, options: choices(one.value.reasons) }]);
const field = (key, type, more = {}) => ({ key, type, label: t(`strategy.fetch.site.fields.${key}`), ...more });
const usual = computed(() => ({ hint: t('strategy.fetch.site.emptyIsUsual'), rest: true }));
const rules = computed(() => [
    field('kind', 'choice', { required: true, options: choices(one.value.kinds) }),
    field('publisher', 'text'),
    field('licence', 'text', { rest: true }),
    field('terms_address', 'text', { placeholder: 'https://', rest: true }),
    field('seconds_between', 'number', usual.value),
    field('pages_a_day', 'number', usual.value),
    field('keep_days', 'number', usual.value),
    field('excerpt_length', 'number', usual.value),
    field('keeps_wording', 'yes_no', { required: true }),
    field('may_render', 'yes_no', { required: true }),
    field('with_subdomains', 'yes_no', { required: true }),
    field('closed_paths', 'words', { hint: t('strategy.fetch.site.closedPathsHint'), wide: true }),
]);
const held = computed(() => ({ ...one.value, kind: one.value.kind.code, closed_paths: one.value.closed_paths ?? [] }));

const stand = (body) => center.put(`/sources/sites/${id.value}/standing`, body);
const keep = (body) => center.patch(`/sources/sites/${id.value}`, { ...body, closed_paths: body.closed_paths ?? [] });
const reopen = async () => { if (await run(() => stand({ standing: 'open' }))) await site.load(); };
const done = () => { open.value = null; site.load(); };
const TONES = { open: 'positive', paused: 'warning', excluded: 'neutral' };
</script>

<template>
  <RecordState page :resource="site" :title="t('strategy.fetch.site.missing')" :body="t('strategy.fetch.site.missingBody')">
    <StrategyPage v-if="one" :title="one.host" :subtitle="t('strategy.fetch.site.subtitle')">
      <template #actions><UiButton @click="open = 'rules'">{{ t('strategy.fetch.site.change') }}</UiButton></template>

      <section class="standing">
        <StatusChip :tone="TONES[one.standing.code]" :label="said(one.standing, locale)" />
        <p>{{ standing }}</p>
        <UiButton v-if="one.standing.code !== 'open'" size="sm" :loading="busy" @click="reopen">{{ t('strategy.fetch.site.open') }}</UiButton>
        <UiButton v-if="one.standing.code === 'open'" size="sm" @click="open = 'paused'">{{ t('strategy.fetch.site.pause') }}</UiButton>
        <UiButton v-if="one.standing.code !== 'excluded'" size="sm" variant="danger-quiet" @click="open = 'excluded'">{{ t('strategy.fetch.site.exclude') }}</UiButton>
      </section>
      <RefusalNote :reasons="refusals" />

      <PageSection :title="t('strategy.fetch.site.rules')">
        <FactList :facts="facts" />
        <a v-if="one.terms_address" class="terms" :href="one.terms_address" target="_blank" rel="noopener noreferrer">{{ t('strategy.fetch.site.terms') }}</a>
        <ul v-if="one.limits.length > 0" class="limits"><li v-for="limit in one.limits" :key="limit.code">{{ said(limit, locale) }}</li></ul>
      </PageSection>

      <PageSection :title="t('strategy.fetch.site.pages')">
        <RowList v-if="pages.length > 0" :rows="pages" />
        <NothingYet v-else :text="t('strategy.fetch.site.noPages')" />
      </PageSection>

      <PageSection framed :title="t('strategy.fetch.visits.title')" :subtitle="t('strategy.fetch.visits.subtitle')">
        <DataTable :columns="columns" :rows="visits" :state="visits.length === 0 ? 'empty' : 'ready'" :empty-text="t('strategy.fetch.visits.none')" />
      </PageSection>

      <ActForm v-if="open === 'rules'" open size="lg" :title="t('strategy.fetch.site.change')" :about="one.host" :action="t('app.save')" :fields="rules" :held="held" :send="keep" :said="t('strategy.fetch.saved')" @close="open = null" @done="done" />
      <ActForm
        v-else-if="open" open :danger="open === 'excluded'" :about="one.host" :title="t(`strategy.fetch.site.${open === 'excluded' ? 'exclude' : 'pause'}`)" :body="t(`strategy.fetch.site.${open}Note`)"
        :action="t(`strategy.fetch.site.${open === 'excluded' ? 'exclude' : 'pause'}`)" :fields="why" :send="(body) => stand({ ...body, standing: open })" @close="open = null" @done="done"
      />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.standing { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.standing p { flex: 1 1 220px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.terms { display: inline-block; padding-block: var(--space-2); font-size: var(--type-1); }
.limits { margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-3); }
</style>
