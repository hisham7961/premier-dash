<script setup>
/*
 * The decisions somebody is thinking about: what each one is, where, and whether it became a plan.
 *
 * Two to five of them can be ticked and set side by side.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DataTable from '../../components/DataTable.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScenarioForm from '../../components/legal/scenario/ScenarioForm.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { simulations as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { formatDate, formatList } from '../../lib/format.js';
import { inLanguage, nameIn } from '../../lib/legalRisk.js';
import { placeName } from '../../lib/legalPlaces.js';
import { aboutWhom, standingOf, STANDING_TONES } from '../../lib/legalScenario.js';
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

const columns = computed(() => [
    ...(rows.value.length > 1 ? [{ key: 'tick', label: t('legal.scenario.compareColumn'), width: '5.5rem' }] : []),
    { key: 'name', label: t('legal.scenario.one'), primary: true, prose: true },
    { key: 'about', label: t('legal.scenario.about'), prose: true },
    { key: 'standing', label: t('legal.scenario.stands') },
    { key: 'last', label: t('legal.scenario.lastWorkedOut'), nowrap: true },
]);

const about = (row) => aboutWhom(row, { t, locale: locale.value });
const to = (row) => ({ name: 'legal.scenario', params: { scenario: row.id } });

/* ── Side by side ──────────────────────────────────────────────────────────────────────── */

const limit = computed(() => kinds.data.value?.meta.comparison_limit ?? 5);
const ticked = ref([]);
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
      <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.scenario.none')" :body="t(mayWrite ? 'legal.scenario.noneNote' : 'legal.scenario.noneShared')" :retryable="false" />
      <PageSection v-else :title="t('legal.scenario.many')" framed>
        <template v-if="rows.length > 1" #actions>
          <span class="chosen" aria-live="polite">{{ ticked.length < 2 ? t('legal.scenario.chooseTwo') : isolateFigures(tn('legal.scenario.chosen', ticked.length)) }}</span>
          <UiButton size="sm" :disabled="ticked.length < 2" @click="compare">{{ t('legal.scenario.compare') }}</UiButton>
        </template>
        <DataTable :columns="columns" :rows="rows">
          <template #cell-tick="{ row }">
            <label class="tick">
              <input type="checkbox" :checked="ticked.includes(row.id)" :disabled="full && !ticked.includes(row.id)" @change="tick(row.id, $event.target.checked)" />
              <span class="sr-only">{{ t('legal.scenario.compareThis', { name: nameIn(row.name) }) }}</span>
            </label>
          </template>
          <template #cell-name="{ row }">
            <router-link :to="to(row)" class="name">{{ nameIn(row.name) }}</router-link>
            <span class="under">{{ words(row, 'scenario_type_label') }}</span>
          </template>
          <template #cell-about="{ row }">
            <span class="cell">
              <bdi v-if="about(row)">{{ about(row) }}</bdi>
              <span :class="{ under: about(row) }">{{ formatList(row.places.map((place) => nameIn(placeName(place, locale))), locale) }}</span>
            </span>
          </template>
          <template #cell-standing="{ row }">
            <StatusChip :tone="STANDING_TONES[standingOf(row)]" :label="t(`legal.scenario.standing.${standingOf(row)}`)" />
          </template>
          <template #cell-last="{ row }">
            <span class="cell">
              <bdi>{{ row.last_run_at ? formatDate(row.last_run_at, locale) : t('legal.scenario.never') }}</bdi>
              <span v-if="!row.is_mine" class="under">{{ t('legal.scenario.writtenBy', { name: nameIn(row.author) }) }}</span>
            </span>
          </template>
        </DataTable>
      </PageSection>
    </ResourceState>

    <p v-if="opens('/what-if')" class="other">
      {{ t('legal.scenario.financeOnly') }}
      <router-link to="/what-if">{{ t('legal.scenario.openWhatIf') }}</router-link>
    </p>

    <ScenarioForm v-if="mayWrite && kinds.data.value" :open="starting" :catalogue="kinds.data.value" @close="starting = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.name { font-weight: 500; color: var(--text); text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.cell { display: inline-block; }
.chosen { font-size: var(--type-1); color: var(--text-muted); }
.tick { display: inline-grid; place-items: center; min-width: 40px; min-height: 40px; cursor: pointer; }
.tick input { width: 18px; height: 18px; accent-color: var(--brand-500); }
.other { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.other a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
@media (max-width: 640px) { .cell { text-align: end; } }
</style>
