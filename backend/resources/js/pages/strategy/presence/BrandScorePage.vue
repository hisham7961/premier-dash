<script setup>
/*
 * The digital brand score, of the company or of one brand: the value or why there is none, every part with its
 * weight and what it was worked out from, and its course for as long as it was worked out the same way.
 */
import { computed, ref } from 'vue';
import EvidenceDialog from '../../../components/strategy/EvidenceDialog.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ScoreCourse from '../../../components/strategy/presence/ScoreCourse.vue';
import ScoreRose from '../../../components/strategy/ScoreRose.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { dayOf } from '../../../lib/strategy/presence.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { pointsOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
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
/** Where none can be worked out now: the last that was, with its day. */
const last = computed(() => (now.value.score.value === null ? now.value.trend?.points.findLast(({ value }) => value !== null) ?? null : null));
const spans = computed(() => [30, 90, 365].map((value) => ({ value, label: word(`d${value}`) })));
const placeOf = (id) => {
    const place = known.value.find((one) => one.id === id);

    return place && { id, name: inLocale(place, 'name', locale.value) ?? place.host, to: place.kind.value === 'site' ? `/strategy/presence/${id}` : `/strategy/channels?channel=${id}` };
};
/** What a part was worked out from, and the sites and channels it was read on. */
const said = (part) => sentenceOf(part.missing ?? now.value.basis[part.key]?.said, locale.value);
const placesOf = (part) => (part.key === 'feedback'
    ? (part.value === null ? [] : [{ id: 'said', name: t('strategy.presence.pages.reputation'), to: '/strategy/reputation?kind=review' }])
    : (now.value.basis[part.key]?.places ?? []).map(placeOf).filter(Boolean));
const notes = computed(() => [
    last.value ? word('last', { value: pointsOf(last.value.value, locale.value), day: dayOf(last.value.on, locale.value) }) : null,
    now.value.brand ? word('ofABrand') : now.value.score.value !== null && now.value.trend ? t('strategy.parts.fresh.asOf', { day: dayOf(now.value.trend.points.at(-1)?.on, locale.value) }) : null, word('partsSubtitle'),
].filter(Boolean).map((one) => (one.endsWith('.') ? one : `${one}.`)));
/** What stops it stands first; where nothing does, the part that stands lowest. */
const holds = computed(() => {
    const { blockers, parts } = now.value.score;
    if (blockers?.length > 0) return sentencesOf(blockers, locale.value).map((one, at) => ({ key: at, kind: t('strategy.parts.score.blockers'), said: one, line: null, to: '/strategy/presence' }));
    const lowest = parts.filter(({ value }) => value !== null).sort((one, other) => Number(one.value) - Number(other.value))[0];

    return lowest ? [{ key: lowest.key, kind: word('lowest'), said: `${word(`names.${lowest.key}`)}: ${pointsOf(lowest.value, locale.value)}`, line: said(lowest), to: placesOf(lowest)[0]?.to ?? '/strategy/presence' }] : [];
});
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.brandScore')" :subtitle="word('subtitle')">
    <ResourceState :resource="score" :rows="6">
      <Gripping form="step" :rows="[200, 300]">
        <template #lead="{ grips }">
          <ScoreRose :title="word('title')" :period="whose" :score="{ ...now.score, blockers: [] }" :name-of="(key) => word(`names.${key}`)" :notes="notes" :grips="grips" :size="232">
            <template #part="{ part }">
              <small>{{ isolateFigures(said(part) ?? t('strategy.presence.notKnown')) }}</small>
              <small v-if="placesOf(part).length > 0" class="places"><OpenableLink v-for="one in placesOf(part)" :key="one.id" :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink></small>
            </template>
            <UiButton v-if="now.kept_id" size="sm" class="open" @click="evidence = `/presence/evidence?of=score&id=${now.kept_id}`">{{ word('evidence') }}</UiButton>
          </ScoreRose>
        </template>
        <template v-if="holds.length > 0" #beside="{ grips }">
          <NeedsYou :title="word('lowest')" :items="holds" :nothing="word('noCourse')" :grips="grips"><template #first="{ item }"><OpenableLink class="holds" :to="item.to">{{ isolateFigures(item.said) }}</OpenableLink><p v-if="item.line" class="holds__line">{{ isolateFigures(item.line) }}</p></template></NeedsYou>
        </template>
        <ScoreCourse v-if="now.trend" :trend="now.trend">
          <SegmentedTabs :options="spans" :model-value="days" :aria-label="word('span')" @update:model-value="days = $event" />
        </ScoreCourse>
      </Gripping>
    </ResourceState>
    <EvidenceDialog :path="evidence" :what="word('what')" @close="evidence = null" />
  </StrategyPage>
</template>

<style scoped>
.places { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.places a { color: var(--text-2); font-weight: var(--weight-word); }
.holds { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.holds:hover { text-decoration: underline; }
.holds__line { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.open { justify-self: start; }
</style>
