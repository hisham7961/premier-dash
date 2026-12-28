<script setup>
/*
 * The digital brand score, of the company or of one brand: the value or why there is none, every part with its
 * weight and what it was worked out from, and its course for as long as it was worked out the same way.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import EvidenceDialog from '../../../components/strategy/EvidenceDialog.vue';
import ScoreCard from '../../../components/strategy/ScoreCard.vue';
import ScoreCourse from '../../../components/strategy/presence/ScoreCourse.vue';
import ScoreParts from '../../../components/strategy/presence/ScoreParts.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { dayOf } from '../../../lib/strategy/presence.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.score.${key}`, values);
const days = ref(90);
const evidence = ref(null);
const score = useStrategyResource((ask) => ask('/presence/score', { days: days.value }), { also: () => days.value });
/** Where a part was read: the sites and channels by their names. */
const places = useStrategyResource((ask) => ask('/presence'));
const now = computed(() => score.data.value?.data ?? null);
const brand = computed(() => now.value?.brands.find(({ key }) => key === now.value.brand) ?? null);
const whose = computed(() => (brand.value ? inLocale(brand.value, 'name', locale.value) : word('company')));
const known = computed(() => [...(places.data.value?.data.sites ?? []), ...(places.data.value?.data.channels ?? [])]);
/** The parts stand below with what each rests on, and are not said twice. */
const lead = computed(() => ({ ...now.value.score, parts: [] }));
/** Where none can be worked out now: the last that was, with its day. */
const last = computed(() => (now.value.score.value === null ? now.value.trend?.points.findLast(({ value }) => value !== null) ?? null : null));
const spans = computed(() => [30, 90, 365].map((value) => ({ value, label: word(`d${value}`) })));
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.brandScore')" :subtitle="word('subtitle')">
    <CenterRegion :title="word('title')" :resource="score" :rows="6">
      <ScoreCard :title="whose" :score="lead" :name-of="(key) => key" :as-of="now.score.value === null ? null : now.trend?.points.at(-1)?.on ?? null">
        <p v-if="last" class="note">{{ isolateFigures(word('last', { value: pointsOf(last.value, locale), day: dayOf(last.on, locale) })) }}</p>
        <p v-if="now.brand" class="note">{{ word('ofABrand') }}</p>
        <UiButton v-if="now.kept_id" size="sm" class="open" @click="evidence = `/presence/evidence?of=score&id=${now.kept_id}`">{{ word('evidence') }}</UiButton>
      </ScoreCard>
      <ScoreParts :parts="now.score.parts" :basis="now.basis" :places="known" />
      <ScoreCourse v-if="now.trend" :trend="now.trend">
        <SegmentedTabs :options="spans" :model-value="days" :aria-label="word('span')" @update:model-value="days = $event" />
      </ScoreCourse>
    </CenterRegion>
    <EvidenceDialog :path="evidence" :what="word('what')" @close="evidence = null" />
  </StrategyPage>
</template>

<style scoped>
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.open { justify-self: start; }
</style>
