<script setup>
/*
 * The front page of a compliance workspace. It answers: what among what this company owes is past its day or
 * comes soon, and in which area does something want a hand.
 *
 * The days lead as one line with today on it: what is past stands behind today, what comes before it. Beside the line
 * are the ones that are past, by name, and under them the next to come. One sheet follows: the areas under what is
 * known of them, what the business is asked for by who asks, and the tools in its margin.
 *
 * `/legal/controls` and `/legal/technology` are the same page over two lists of modules, and the
 * server says which modules those are.
 *
 * Over every company the reader may open it is what is asked of each of them. What falls due and
 * which duties apply are worked out for one company at a time.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import AppliesHere from '../../components/legal/compliance/AppliesHere.vue';
import DayLine from '../../components/DayLine.vue';
import DueRows from '../../components/legal/compliance/DueRows.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LeftOut from '../../components/legal/LeftOut.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RequirementGroups from '../../components/legal/compliance/RequirementGroups.vue';
import RequirementsOfEvery from '../../components/legal/compliance/RequirementsOfEvery.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { isolateFigures } from '../../components/figureText.js';
import { compliance as api } from '../../api/endpoints.js';
import { useNarrow } from '../../composables/useNarrow.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { isTool, modulePlace, placeOfDue, said, whyNothingAsked } from '../../lib/compliance.js';
import { EVERY } from '../../lib/everyCompany.js';
import { formatNumber } from '../../lib/format.js';

const props = defineProps({ workspace: { type: String, required: true } });

const { t, tn, locale } = useI18n();
const { entity, entityId } = useLegalEntity();

const WITHIN = 90;
/** So many of what comes next are named beside the line; the rest open on a press. */
const NEXT = 3;
const router = useRouter();
const narrow = useNarrow();

const list = useLegalList(
    (whose, params, signal) => api.requirements(whose, { workspace: props.workspace, ...params }, signal),
    ['status'], ['place', 'activity', 'form'], { several: true },
);
const { resource: requirements, every } = list;
const { view, viewed } = useLegalView(['place', 'activity', 'form'], () => every.value);

/* Asked for no company, the modules are only named: whether one applies is a question about one company. */
const modules = useEntityResource((whose, signal) => api.modules(whose === EVERY ? null : whose, props.workspace, signal), () => null, { several: true });
const due = useEntityResource(
    (entity, signal) => api.due(entity, { within_days: WITHIN, workspace: props.workspace, ...view.value }, signal),
    () => JSON.stringify(view.value), { alone: true },
);

const all = computed(() => modules.data.value?.data.modules ?? []);
const duties = computed(() => all.value.filter((module) => !isTool(module)));
const tools = computed(() => all.value.filter(isTool));
const names = computed(() => Object.fromEntries(all.value.map((module) => [module.key, said(module, locale.value)])));

const asked = list.rows;
const items = computed(() => due.data.value?.data ?? []);
const facts = computed(() => due.data.value?.meta ?? {});
const late = computed(() => items.value.filter((item) => item.days_left < 0));
const ahead = computed(() => items.value.filter((item) => item.days_left >= 0));
const allNext = ref(false);
const next = computed(() => (allNext.value ? ahead.value : ahead.value.slice(0, NEXT)));
/** Each on the line of days by its own name; the line itself says how far off it is. */
const beads = computed(() => items.value.map((item) => ({ key: item.key, name: said(item, locale.value, 'title'), days: item.days_left })));
/** The line is as tall as what stands beside it, so that no stem hangs under an empty half. */
const tall = computed(() => (narrow.value ? 250 : Math.min(640, 430 + Math.max(0, late.value.length - 2) * 54)));
const several = computed(() => (new Set(items.value.map((item) => item.module)).size > 1 ? names.value : null));
const count = (n) => formatNumber(n, { locale: locale.value });
function far(days) {
    if (days === 0) return t('legal.compliance.due.today');

    return isolateFigures(tn(days < 0 ? 'legal.compliance.due.daysAgo' : 'legal.compliance.due.inDays', Math.abs(days), { n: count(Math.abs(days)) }));
}
const openDue = (key) => { const item = items.value.find((one) => one.key === key); if (item) router.push(placeOfDue(item, props.workspace, entityId.value)); };

const said90 = (key, n) => isolateFigures(tn(`legal.compliance.due.${key}`, n, { n: formatNumber(n, { locale: locale.value }), days: formatNumber(WITHIN, { locale: locale.value }) }));
const scope = computed(() => [
    items.value.length > 0 && said90('coming', (facts.value.count ?? 0) - (facts.value.overdue ?? 0)),
    facts.value.not_confirmed > 0 && said90('notConfirmed', facts.value.not_confirmed),
    facts.value.withheld > 0 && said90('withheld', facts.value.withheld),
].filter(Boolean));

const notes = computed(() => {
    const meta = modules.data.value?.meta ?? {};

    return [said(meta, locale.value, 'applicability_note'), said(meta, locale.value, 'absence_note')];
});
</script>

<template>
  <LegalPage :title="t(`legal.modules.${workspace}`)" :subtitle="t(`legal.compliance.about.${workspace}`)" entity several :follows="['place', 'activity', 'form']">
    <ResourceState v-if="!every" :resource="due" :rows="3">
      <template #coming="{ state, told }"><PageComing :state="state" :told="told" @retry="due.load()" /></template>
      <Tile v-if="items.length === 0" rank="lead" class="dates" :title="t('legal.compliance.due.title')">
        <p class="dates__none">{{ t('legal.compliance.due.none') }}</p>
        <ul class="dates__scope">
          <li>{{ t('legal.law.pair', { label: t('legal.compliance.due.passed'), value: count(facts.overdue ?? 0) }) }}</li>
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </Tile>
      <Gripping v-else form="step" :wide="7">
        <template #lead="{ grips }">
          <Tile rank="lead" class="dates" :title="t('legal.compliance.due.title')" :wide="12" :grips="grips">
            <DayLine class="dates__line" :items="beads" :label="t('legal.compliance.due.title')" :today="t('legal.compliance.due.today')" :write="far" :height="tall" @choose="openDue" />
            <ul class="dates__scope"><li v-for="line in scope" :key="line">{{ line }}</li></ul>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile class="past" :hue="late.length > 0 ? 'coral' : 'sky'" :title="t('legal.compliance.due.passed')" :grips="grips">
            <p class="past__count num">{{ count(facts.overdue ?? 0) }}</p>
            <DueRows v-if="late.length > 0" :items="late" :areas="several" :workspace="workspace" :entity="entityId" />
          </Tile>
        </template>
        <Tile v-if="ahead.length > 0" hue="amber" :title="t('legal.compliance.due.next')">
          <DueRows :items="next" :areas="several" :workspace="workspace" :entity="entityId" />
          <template v-if="ahead.length > NEXT" #foot>
            <UiButton size="sm" variant="ghost" @click="allNext = !allNext">{{ allNext ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: count(ahead.length) }) }}</UiButton>
          </template>
        </Tile>
      </Gripping>
      <LeftOut :meta="facts" />
    </ResourceState>

    <Sheet v-if="!every">
      <SheetPart :title="t('legal.compliance.duties')">
        <ResourceState :resource="modules" :rows="6">
          <AppliesHere :modules="duties" :workspace="workspace" :entity="entityId" :planned="entity.kind === 'planned'" />
          <ListNotes :notes="viewed ? [t('legal.compliance.wholeCompany')] : []" />
        </ResourceState>
      </SheetPart>
      <SheetPart :title="t('legal.compliance.asked')" :note="asked.length > 0 ? t('legal.compliance.askedApart') : null">
        <ResourceState :resource="requirements" :rows="3">
          <p v-if="asked.length === 0" class="none">{{ t(viewed ? 'legal.view.nothing' : `legal.compliance.requirement.${whyNothingAsked(duties, entity)}`) }}</p>
          <RequirementGroups
            v-else
            :requirements="asked"
            :words="requirements.data.value.meta.words"
            :modules="names"
            :workspace="workspace"
            :entity="entityId"
            :open="false"
          />
          <LeftOut :meta="list.meta.value" />
        </ResourceState>
      </SheetPart>
      <template v-if="tools.length > 0" #margin>
        <section class="tools" :aria-label="t('legal.compliance.tools')">
          <h3>{{ t('legal.compliance.tools') }}</h3>
          <ul>
            <li v-for="tool in tools" :key="tool.key">
              <router-link v-if="tool.permitted" :to="modulePlace(workspace, tool.key, entityId)" class="tools__name">{{ said(tool, locale) }}</router-link>
              <span v-else class="tools__name tools__name--closed">{{ said(tool, locale) }}</span>
              <span class="tools__about">{{ tool.permitted ? said(tool, locale, 'about') : t('legal.compliance.closed') }}</span>
            </li>
          </ul>
        </section>
      </template>
    </Sheet>

    <RequirementsOfEvery v-if="every" leads :asked="list" :modules="names" :workspace="workspace" />
    <Sheet v-if="every && duties.length > 0" :title="t('legal.compliance.registers')">
      <SheetPart>
      <ul class="registers">
        <li v-for="module in duties" :key="module.key">
          <router-link v-if="module.permitted" :to="modulePlace(workspace, module.key, EVERY)" class="tools__name">{{ said(module, locale) }}</router-link>
          <span v-else class="tools__name tools__name--closed">{{ said(module, locale) }}</span>
          <span class="tools__about">{{ module.permitted ? said(module, locale, 'about') : t('legal.compliance.closed') }}</span>
        </li>
      </ul>
      </SheetPart>
    </Sheet>
    <ListNotes v-if="every" :notes="[t('legal.compliance.oneByOne')]" />

    <ExplainNotes :notes="notes" :title="t('legal.compliance.howToRead')" />
  </LegalPage>
</template>

<style scoped>
.dates :deep(.tile__body) { display: flex; flex-direction: column; gap: var(--space-4); }
.dates__line { margin-block-start: auto; }
/* Whatever has no room for its name on the line is named beside it, on the blocks of what is past and what comes next. */
.dates__line :deep(.line__rest) { display: none; }
.dates__none { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.dates__scope { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.past__count { margin: 0 0 var(--space-4); font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.none { margin: 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.tools h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); }
.tools ul, .registers { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.tools li, .registers li { display: grid; gap: 0 var(--space-4); }
.tools__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
a.tools__name:hover { text-decoration: underline; }
.tools__name--closed { color: var(--text-2); }
.tools__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 820px) { .registers { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-5) var(--space-7); } }
</style>
