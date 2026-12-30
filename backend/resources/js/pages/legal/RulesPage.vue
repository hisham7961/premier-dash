<script setup>
/*
 * The rules of every place: which law is held for which place, and what somebody is preparing that is not law yet.
 *
 * The whole record is one sheet, a subject a row and a place a column, and each version is opened where the two meet. What is being
 * prepared rises into its foot: the first of them on the signal with what it waits for, the others beside it.
 */
import { computed, ref } from 'vue';
import BringPack from '../../components/legal/law/BringPack.vue';
import DotCount from '../../components/layout/DotCount.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import LawGrid from '../../components/legal/law/LawGrid.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import Tile from '../../components/layout/Tile.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { isolateFigures } from '../../components/figureText.js';
import { legalPacks as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { counted, inOneLine, said } from '../../lib/legalDuty.js';
import { versionLine } from '../../lib/legalLaw.js';
import { daysCovered } from '../../lib/legalSources.js';
import { theUsual } from '../../lib/sameForAll.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useLegalView } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayKeep = computed(() => auth.can('legal.manage_jurisdictions'));
const words = computed(() => ({ t, locale: locale.value }));
const n = (value) => formatNumber(value, { locale: locale.value });

const { view, viewed } = useLegalView(['place']);
const asked = () => JSON.stringify(view.value);
/** What is being prepared is the business's own work, and an adviser is asked about a version by itself. */
const inHand = auth.isFromOutside ? null : useCompanyResource((signal) => api.inHand(view.value, signal), asked);
const packs = useCompanyResource((signal) => api.list({ ...view.value, begun: 1 }, signal), asked);

const placeOf = (row) => row.place ?? row.jurisdiction;
const nameOf = (row) => inLocale(placeOf(row), 'name', locale.value);

/* ── Being prepared ────────────────────────────────────────────────────────────────────── */

const hand = computed(() => inHand?.data.value?.data ?? []);
const left = computed(() => (inHand?.data.value?.meta.total ?? 0) - hand.value.length);
const handAddress = (row) => ({ name: 'legal.pack', params: { pack: row.pack.id }, query: { version: row.version.id } });
/** What the version itself waits for once every rule is ready, and until then what its rules do. */
const waitsFor = (row) => (row.waiting.length > 0
    ? row.waiting.map((one) => t('legal.law.waitsTimes', { what: said(one, locale.value), rules: tn('legal.law.rules', one.count) }))
    : [row.next ? said(row.next, locale.value) : t('legal.law.nothingWaits')]);

/* ── On record ─────────────────────────────────────────────────────────────────────────── */

const held = computed(() => packs.data.value?.data ?? []);
const inForce = computed(() => held.value.filter(({ standing }) => standing.code === 'in_force'));
const places = computed(() => new Set(held.value.map((row) => placeOf(row).id)).size);
const subjects = computed(() => new Set(held.value.map(({ topic }) => topic)).size);

/** The days nearly every version holds for are said once under the sheet, and a cell writes them where they are others. */
const daysOf = ({ effective_from: from, effective_to: until }) => (from ? daysCovered(from, until, words.value) : t('legal.law.noDay'));
const usualDays = computed(() => theUsual(inForce.value.filter(({ version }) => version).map(({ version }) => daysOf(version))));
/** The name nearly every version carries stands in the same line, and a cell writes its own where it is another. */
const usualVersion = computed(() => theUsual(inForce.value.filter(({ version }) => version).map(({ version }) => version.version_label)));
const cellOf = (key, row, version, state, isOpen, to) => ({
    key, state, isOpen, to,
    subject: row.topic ?? row.pack.topic, subjectName: said(row.topic_name ?? row.pack.topic_name, locale.value),
    place: placeOf(row).id, placeName: nameOf(row),
    name: inOneLine([inLocale(row.pack ?? row, 'title', locale.value), (row.pack ?? row).test_only && t('legal.law.invented')], locale.value),
    version: version ? asWritten(version.version_label) : state,
    isUsual: Boolean(version) && !isOpen && version.version_label === usualVersion.value,
    day: version && !isOpen && daysOf(version) !== usualDays.value ? daysOf(version) : null,
});
const cells = computed(() => [
    ...held.value.map((row) => cellOf(`pack ${row.id}`, row, row.version, said(row.standing, locale.value), row.standing.code !== 'in_force', { name: 'legal.pack', params: { pack: row.id } })),
    ...hand.value.filter(({ pack, version }) => held.value.find(({ id }) => id === pack.id)?.version?.id !== version.id).map((row) => cellOf(`hand ${row.version.id}`, row, row.version, said(row.version.worded, locale.value), true, handAddress(row))),
]);
const readAs = computed(() => [
    (usualVersion.value || usualDays.value) && t('legal.frame.sameForMost', { name: t('legal.law.version'), value: inOneLine([usualVersion.value && asWritten(usualVersion.value), usualDays.value], locale.value) }),
    cells.value.some(({ isOpen }) => isOpen) && t('legal.law.gridOpen'),
    t('legal.law.gridEmpty'),
]);

const bringing = ref(false);
</script>

<template>
  <LegalPage :title="t('legal.law.title')" :subtitle="t('legal.law.subtitle')" :follows="['place']">
    <ResourceState :resource="packs" :rows="8">
      <StateBlock v-if="held.length === 0 && !viewed && inHand?.state.value === 'ready' && hand.length === 0" state="empty" leads :body="t('legal.law.nothingOnRecord')">
        <UiButton v-if="mayKeep" @click="bringing = true">{{ t('legal.law.bringIn') }}</UiButton>
        <OpenableLink :to="{ name: 'legal.jurisdictions' }">{{ t('legal.law.toPlaces') }}</OpenableLink>
      </StateBlock>
      <LeadArea
        v-else
        form="bay" :reach="560" :rows="[200, 0]" :label="t('legal.law.onRecord')" :metric="counted(inForce.length)" kind="count" :finding="t('legal.law.inForceNow')"
        :facts="held.length > 0 ? [{ key: 'places', label: t('legal.place.title'), metric: counted(places), kind: 'count', to: { name: 'legal.jurisdictions' } }, { key: 'subjects', label: t('legal.law.subjects'), metric: counted(subjects), kind: 'count' }] : []"
      >
        <template v-if="mayKeep" #acts><UiButton size="sm" variant="secondary" @click="bringing = true">{{ t('legal.law.bringIn') }}</UiButton></template>
        <LawGrid v-if="held.length > 0" :label="t('legal.law.onRecord')" :cells="cells" />
        <NothingYet v-else :text="t(viewed ? 'legal.view.nothing' : 'legal.law.nothingOnRecord')" />
        <template v-if="held.length > 0" #foot><ListNotes :notes="readAs" /></template>

        <template v-if="inHand" #beside="{ grips }">
          <div class="hand">
            <ResourceState :resource="inHand" :rows="3">
              <Tile v-if="hand.length > 0" rank="signal" :grips="grips" :title="t('legal.law.inHand')" :period="n(inHand.data.value.meta.total)">
                <div v-for="(row, at) in hand" :key="row.version.id" class="one" :class="{ 'one--first': at === 0 }">
                  <p class="one__name"><OpenableName :to="handAddress(row)"><bdi>{{ inLocale(row.pack, 'title', locale) }}</bdi></OpenableName></p>
                  <p class="one__of">{{ inOneLine([nameOf(row), versionLine(row.version, words), said(row.version.worded, locale), row.pack.test_only && t('legal.law.invented')], locale) }}</p>
                  <div class="one__done">
                    <DotCount v-if="row.rules > 0" :count="row.rules_done" :of="row.rules" :lines="1" />
                    <span>{{ isolateFigures(row.rules > 0 ? tn('legal.law.readyOf', row.rules, { n: n(row.rules_done), total: n(row.rules) }) : t('legal.place.noRules')) }}</span>
                    <span v-if="row.proposed_by_a_model > 0">{{ isolateFigures(tn('legal.place.byModel', row.proposed_by_a_model)) }}</span>
                  </div>
                  <ul :aria-label="t('legal.law.waitsFor')"><li v-for="line in waitsFor(row)" :key="line">{{ isolateFigures(line) }}</li></ul>
                </div>
                <p class="means">{{ inOneLine([t('legal.law.inHandMeans'), left > 0 && tn('legal.law.moreInHand', left)], ' ') }}</p>
              </Tile>
              <Tile v-else :grips="grips" :title="t('legal.law.inHand')"><p class="none">{{ t(viewed ? 'legal.view.nothing' : 'legal.law.nothingInHand') }}</p></Tile>
            </ResourceState>
          </div>
        </template>
      </LeadArea>
    </ResourceState>

    <p v-if="!auth.isFromOutside" class="onward"><OpenableLink :to="{ name: 'legal.jurisdictions' }">{{ t('legal.law.toPlaces') }}</OpenableLink></p>
    <ReportLink report="legal_rules" />
    <ExplainNotes :title="t('legal.law.howTitle')" :notes="[t('legal.law.howShips'), t('legal.law.howApproved'), t('legal.law.howModel')]" />
    <BringPack :open="bringing" @close="bringing = false" />
  </LegalPage>
</template>

<style scoped>
.hand { display: grid; }
.one + .one { margin-block-start: var(--space-5); }
.one + .means { padding-block-start: var(--space-4); }
.one { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.one p { margin: 0; }
.one__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.one--first .one__name { font-size: var(--type-4); font-weight: var(--weight-lead); }
.one a { color: inherit; text-decoration-color: color-mix(in srgb, currentcolor 40%, transparent); text-underline-offset: 4px; }
.one__done { display: grid; margin-block: var(--space-1); font-weight: var(--weight-name); }
.one ul { display: grid; gap: var(--space-1); margin: 0; padding-inline-start: var(--space-4); }
.means { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.none { margin: 0; line-height: var(--leading-body); color: var(--text-2); }
.onward { margin: 0; font-size: var(--type-1); }
.onward a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
</style>
