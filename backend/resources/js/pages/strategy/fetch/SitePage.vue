<script setup>
/*
 * One site. Whether it is read and how its last visits went leads; beside it what it wants of us, with the acts that change how it stands. Then
 * its pages, and of its rules those that differ from every site; the usual ones lie behind a press.
 */
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import ActForm from '../../../components/legal/ActForm.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RowList from '../../../components/legal/RowList.vue';
import SiteRules from '../../../components/strategy/fetch/SiteRules.vue';
import SiteStanding from '../../../components/strategy/fetch/SiteStanding.vue';
import SiteVisits from '../../../components/strategy/fetch/SiteVisits.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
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
        { ...label('seconds_between'), isUsual: (site.seconds_between ?? null) === null, value: own(site.seconds_between, (n) => t('strategy.fetch.site.seconds', { n })) },
        { ...label('pages_a_day'), isUsual: (site.pages_a_day ?? null) === null, value: own(site.pages_a_day, (n) => n) },
        { ...label('keeps_wording'), isUsual: site.keeps_wording, value: yesNo(site.keeps_wording) },
        { ...label('keep_days'), isUsual: (site.keep_days ?? null) === null, value: own(site.keep_days, (n) => t('strategy.fetch.site.days', { n })) },
        { ...label('excerpt_length'), isUsual: (site.excerpt_length ?? null) === null, value: own(site.excerpt_length, (n) => t('strategy.fetch.site.characters', { n })) },
        { ...label('may_render'), isUsual: site.may_render, value: yesNo(site.may_render) },
        { ...label('with_subdomains'), isUsual: !site.with_subdomains, value: yesNo(site.with_subdomains) },
        { ...label('closed_paths'), sentence: false, value: site.closed_paths?.length ? site.closed_paths.join('  ') : null },
    ];
});

const ownRules = computed(() => facts.value.filter(({ isUsual }) => !isUsual));
const usualRules = computed(() => facts.value.filter(({ isUsual }) => isUsual));

const columns = computed(() => ['at', 'what', 'state', 'reason'].map((key) => ({ key, label: t(`strategy.fetch.visits.${key}`) })));
const visits = computed(() => one.value.visits.map((visit) => ({
    id: visit.id, at: at(visit.at), what: t(`strategy.fetch.visits.kinds.${visit.what}`), state: said(visit.state, locale.value),
    reason: said(visit.reason, locale.value) ?? (visit.status ? t('strategy.fetch.visits.status', { status: String(visit.status) }) : null),
})));
const pages = computed(() => one.value.read_pages.map((page) => ({
    key: page.id, name: page.title || page.address, to: `/strategy/sources/pages/${page.id}`,
    about: [page.title ? page.address : null, said(page.reason, locale.value) ?? said(page.state, locale.value), page.visited_at ? t('strategy.fetch.site.visitedAt', { date: at(page.visited_at) }) : null],
})));

/** A page or none and a few rules stand over each other beside the visits; more of either has a place of its own. */
const isShort = computed(() => pages.value.length < 2 && ownRules.value.filter(({ value }) => value).length < 4);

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
</script>

<template>
  <RecordState page :resource="site" :title="t('strategy.fetch.site.missing')" :body="t('strategy.fetch.site.missingBody')">
    <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed" form="step" :wide="8" :rows="[230, 140]" @retry="again" /></template>
    <StrategyPage v-if="one" :title="one.host" :subtitle="t('strategy.fetch.site.subtitle')">
      <Gripping form="step" stacked :wide="8" :rows="[230, 140]">
        <template #lead="{ grips }"><SiteVisits :site="one" :about="standing" :grips="grips" /></template>
        <template #beside="{ grips }"><SiteStanding :site="one" :busy="busy" :grips="grips" @reopen="reopen" @ask="open = $event" /></template>
        <Tile :title="t('strategy.fetch.site.pages')" :wide="4"><RowList v-if="pages.length > 0" bare :rows="pages" /><p v-else class="none">{{ t('strategy.fetch.site.noPages') }}</p></Tile>
        <Tile v-if="isShort" :title="t('strategy.fetch.site.rules')" :wide="4"><SiteRules :site="one" :own="ownRules" :usual="usualRules" /></Tile>
      </Gripping>
      <RefusalNote :reasons="refusals" />

      <CenterRegion v-if="!isShort" :title="t('strategy.fetch.site.rules')"><SiteRules :site="one" :own="ownRules" :usual="usualRules" /></CenterRegion>
      <FoldedPart v-if="visits.length > 0" :label="t('strategy.fetch.visits.each')" :says="tn('strategy.fetch.visits.counted', visits.length)"><DataTable :columns="columns" :rows="visits" /></FoldedPart>

      <ActForm v-if="open === 'rules'" open size="lg" :title="t('strategy.fetch.site.change')" :about="one.host" :action="t('app.save')" :fields="rules" :held="held" :send="keep" :said="t('strategy.fetch.saved')" @close="open = null" @done="done" />
      <ActForm
        v-else-if="open" open :danger="open === 'excluded'" :about="one.host" :title="t(`strategy.fetch.site.${open === 'excluded' ? 'exclude' : 'pause'}`)" :body="t(`strategy.fetch.site.${open}Note`)"
        :action="t(`strategy.fetch.site.${open === 'excluded' ? 'exclude' : 'pause'}`)" :fields="why" :send="(body) => stand({ ...body, standing: open })" @close="open = null" @done="done"
      />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
</style>
