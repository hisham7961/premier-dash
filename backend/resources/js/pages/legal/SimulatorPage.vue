<script setup>
/*
 * The decisions somebody is weighing. Where each has come on its way to being the plan leads, as beads on three threads;
 * beside it, on the signal, stands the one its author can move on with here, and under that what is the plan already.
 *
 * Two to five of them can be ticked and set side by side: from the first tick what was chosen stands at the foot of the
 * window with the way there.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScenarioForm from '../../components/legal/scenario/ScenarioForm.vue';
import ScenarioRoads from '../../components/legal/scenario/ScenarioRoads.vue';
import Sheet from '../../components/layout/Sheet.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiIcon from '../../components/UiIcon.vue';
import { simulations as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useQuietColumns } from '../../composables/useQuietColumns.js';
import { useResource } from '../../composables/useResource.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { inLanguage, nameIn, today } from '../../lib/legalRisk.js';
import { placeName } from '../../lib/legalPlaces.js';
import { aboutWhom, restated, standingOf, STANDING_TONES, supposedAtOnce } from '../../lib/legalScenario.js';
import { useAuthStore } from '../../stores/auth.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const router = useRouter();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));

const scenarios = useCompanyResource((signal) => api.list(signal));
const kinds = useResource((signal) => api.kinds(signal), { immediate: true });
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const rows = computed(() => scenarios.data.value?.data ?? []);
const near = ref(null);

const about = (row) => aboutWhom(row, { t, locale: locale.value });
const to = (row) => ({ name: 'legal.scenario', params: { scenario: row.id } });
const supposed = (row) => supposedAtOnce(row, kinds.data.value, { t, tn, locale: locale.value });
const stands = (row) => t(`legal.scenario.standing.${standingOf(row)}`);
const last = (row) => (row.last_run_at ? formatDate(row.last_run_at, locale.value) : t('legal.scenario.never'));

const { columns, same, isUsual } = useQuietColumns(() => [
    ...(rows.value.length > 1 ? [{ key: 'tick', label: t('legal.scenario.compareColumn'), width: '5.5rem', pick: true }] : []),
    { key: 'name', label: t('legal.scenario.one'), primary: true, prose: true },
    { key: 'about', label: t('legal.scenario.about'), prose: true },
    { key: 'standing', label: t('legal.scenario.stands'), of: stands, usual: true },
    { key: 'last', label: t('legal.scenario.lastWorkedOut'), nowrap: true, of: last },
], () => rows.value);

/* ── What its author can move on with, and what is the plan ────────────────────────────── */

/** What was agreed to is one step from the plan; then what has to be asked again. */
const waiting = computed(() => (mayWrite.value ? ['approved', 'blocked'].flatMap((stage) => rows.value.filter((row) => row.may_edit && standingOf(row) === stage)) : []));
const first = computed(() => waiting.value[0] ?? null);
const isAgreed = computed(() => first.value !== null && standingOf(first.value) === 'approved');
const plans = computed(() => rows.value.filter((row) => standingOf(row) === 'adopted'));
const decided = ({ adoption: { decided_by: by, decided_at: at } }) => isolateFigures([by && nameIn(by), at && formatDateTime(at, locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));

const moving = useAct();
const moveOn = () => moving.run(async () => {
    const row = first.value;
    if (isAgreed.value) await api.adopt(row.id, { approval_id: row.adoption.approval_id });
    else await api.save(restated(row, { asOf: today() }));
    await scenarios.load();
});

/* ── Side by side ──────────────────────────────────────────────────────────────────────── */

const limit = computed(() => kinds.data.value?.meta.comparison_limit ?? 5);
const ticked = ref([]);
const chosen = computed(() => ticked.value.map((id) => rows.value.find((row) => row.id === id)).filter(Boolean));
const full = computed(() => ticked.value.length >= limit.value);

function tick(id, on) {
    ticked.value = on ? [...ticked.value, id] : ticked.value.filter((one) => one !== id);
}
const compare = () => router.push({ name: 'legal.scenarioCompare', params: { scenarios: ticked.value.join(',') } });

const starting = ref(false);
const opened = (scenario) => router.push(to(scenario));
</script>

<template>
  <LegalPage :title="t('legal.scenario.title')" :subtitle="t('legal.scenario.subtitle')">
    <template v-if="mayWrite" #actions>
      <UiButton variant="primary" :disabled="!kinds.isReady.value" @click="starting = true">{{ t('legal.scenario.start') }}</UiButton>
    </template>

    <ResourceState :resource="scenarios">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :wide="8" @retry="again" /></template>
      <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.scenario.none')" :body="t(mayWrite ? 'legal.scenario.noneNote' : 'legal.scenario.noneShared')" :retryable="false" />
      <template v-else>
        <Gripping form="step" :wide="8" class="weighed">
          <template #lead="{ grips }">
            <Tile rank="lead" class="weighed__lead" :title="t('legal.scenario.many')" :wide="12" :grips="grips"><ScenarioRoads v-model:near="near" :rows="rows" :to="to" /></Tile>
          </template>
          <template v-if="first" #beside="{ grips }">
            <Tile rank="signal" :title="stands(first)" :grips="grips">
              <p class="next__name"><router-link :to="to(first)">{{ nameIn(first.name) }}</router-link></p>
              <p class="next__says">{{ isolateFigures(isAgreed ? decided(first) : inLanguage(locale, first.problems[0]?.en, first.problems[0]?.ar) ?? '') }}</p>
              <p v-if="!isAgreed" class="next__says">{{ t('legal.scenario.askTodayNote') }}</p>
              <div class="next__act"><UiButton variant="primary" :loading="moving.busy.value" @click="moveOn">{{ t(isAgreed ? 'legal.scenario.plan.adopt' : 'legal.scenario.askToday') }}</UiButton></div>
              <RefusalNote :reasons="moving.refusals.value" />
            </Tile>
          </template>
          <template v-if="plans.length > 0" #default>
            <Tile hue="teal" :title="t('legal.scenario.standing.adopted')">
              <ul class="plans">
                <li v-for="row in plans" :key="row.id"><router-link :to="to(row)">{{ nameIn(row.name) }}</router-link><span>{{ decided(row) }}</span></li>
              </ul>
            </Tile>
          </template>
        </Gripping>

        <Sheet :title="t('legal.scenario.many')" quiet>
          <DataTable :columns="columns" :rows="rows" :row-to="to" @pointerover="near = Number($event.target.closest?.('[data-scenario]')?.dataset.scenario) || null" @pointerleave="near = null">
            <template #cell-tick="{ row }">
              <label class="tick" @click.stop>
                <input type="checkbox" :checked="ticked.includes(row.id)" :disabled="full && !ticked.includes(row.id)" @change="tick(row.id, $event.target.checked)" />
                <span class="sr-only">{{ t('legal.scenario.compareThis', { name: nameIn(row.name) }) }}</span>
              </label>
            </template>
            <template #cell-name="{ row }">
              <router-link :to="to(row)" class="name" :class="{ 'is-near': near === row.id }" :data-scenario="row.id" @click.stop>{{ nameIn(row.name) }}</router-link>
              <span class="under">{{ words(row, 'scenario_type_label') }}</span>
              <span v-if="supposed(row)" class="under">{{ isolateFigures(supposed(row)) }}</span>
            </template>
            <template #cell-about="{ row }">
              <span class="cell">
                <bdi v-if="about(row)">{{ about(row) }}</bdi>
                <span :class="{ under: about(row) }">{{ formatList(row.places.map((place) => nameIn(placeName(place, locale))), locale) }}</span>
                <span v-if="!row.is_mine" class="under">{{ t('legal.scenario.writtenBy', { name: nameIn(row.author) }) }}</span>
              </span>
            </template>
            <template #cell-standing="{ row }">
              <span v-if="isUsual('standing', row)" class="sr-only">{{ stands(row) }}</span>
              <StatusChip v-else :tone="STANDING_TONES[standingOf(row)]" :label="stands(row)" />
            </template>
            <template #cell-last="{ row }"><bdi>{{ last(row) }}</bdi></template>
          </DataTable>
          <template #foot><ListNotes :notes="[...same, ...(rows.length > 1 && ticked.length === 0 ? [t('legal.scenario.chooseTwo')] : [])]" /></template>
        </Sheet>

        <div v-if="chosen.length > 0" class="bench" role="group" :aria-label="t('legal.scenario.side.title')">
          <p class="bench__says" aria-live="polite">{{ ticked.length < 2 ? t('legal.scenario.chooseTwo') : isolateFigures(tn('legal.scenario.chosen', ticked.length)) }}</p>
          <ul class="bench__names">
            <li v-for="row in chosen" :key="row.id"><button type="button" @click="tick(row.id, false)"><bdi>{{ nameIn(row.name) }}</bdi><UiIcon name="close" :size="14" /><span class="sr-only">{{ t('legal.compliance.remove') }}</span></button></li>
          </ul>
          <UiButton variant="primary" :disabled="ticked.length < 2" @click="compare">{{ t('legal.scenario.compare') }}</UiButton>
        </div>
      </template>
    </ResourceState>

    <p v-if="opens('/what-if')" class="other">
      {{ t('legal.scenario.financeOnly') }}
      <router-link to="/what-if">{{ t('legal.scenario.openWhatIf') }}</router-link>
    </p>

    <ScenarioForm v-if="mayWrite && kinds.data.value" :open="starting" :catalogue="kinds.data.value" @close="starting = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.weighed__lead :deep(.tile__body > .roads) { flex: 1 1 auto; }
.next__name { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next__name a { color: inherit; text-decoration: none; }
.next__name a:hover { text-decoration: underline; }
.next__says { max-width: 44ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.next__act { margin-block-start: var(--space-4); }
.plans { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.plans li { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.plans a { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-underline-offset: 4px; }

.name { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
.name:hover, .name.is-near { text-decoration: underline; text-underline-offset: 4px; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.cell { display: inline-block; }
.tick { display: inline-grid; place-items: center; min-width: 44px; min-height: 44px; cursor: pointer; }

/* What was chosen to be set side by side, at the foot of the window from the first tick on. */
.bench { position: sticky; inset-block-end: var(--space-3); z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); padding-inline: var(--space-5) var(--space-3); border-radius: var(--corner-tile); background: var(--float); box-shadow: var(--e3); }
.bench__says { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.bench__names { flex: 1 1 16rem; display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.bench__names button { display: flex; align-items: center; gap: var(--space-2); min-block-size: 40px; padding-inline: var(--space-4) var(--space-3); border: 0; border-radius: var(--corner-pill); background: var(--up); font: inherit; font-size: var(--type-1); color: var(--text); text-align: start; cursor: pointer; }
.other { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.other a { font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
@media (max-width: 640px) {
    .cell { text-align: end; }
    /* In a hand: one row of names that runs on sideways, and the way under the thumb. */
    .bench { flex-wrap: nowrap; padding-inline: var(--space-3); }
    .bench__says { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
    .bench__names { flex: 1 1 0; flex-wrap: nowrap; min-width: 0; overflow-x: auto; scrollbar-width: none; }
    .bench__names button { white-space: nowrap; }
}
</style>
