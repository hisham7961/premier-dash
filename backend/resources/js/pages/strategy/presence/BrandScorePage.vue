<script setup>
/*
 * The digital brand score, of the company or of one brand: the value in the middle of its parts, or, where none can be worked out now, the last
 * one that was with its day over them. Every part has its weight and what it was worked out from, and the course is drawn for as long as it was
 * worked out the same way.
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
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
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
    now.value.brand ? word('ofABrand') : now.value.score.value !== null && now.value.trend?.points.length > 0 ? t('strategy.parts.fresh.asOf', { day: dayOf(now.value.trend.points.at(-1)?.on, locale.value) }) : null, word('partsSubtitle'),
].filter(Boolean).map((one) => (one.endsWith('.') ? one : `${one}.`)));
/** The sites that turn everybody away: what stops the score is an open finding of the gravest kind on one of them. */
const stopped = computed(() => (places.data.value?.data.sites ?? []).filter((one) => one.worst === 'critical' && (!now.value.brand || one.brand === now.value.brand)));
/** What stops it stands first, with the sites it is about by their names; where nothing does, the part that stands lowest. */
const holds = computed(() => {
    const { blockers, parts } = now.value.score;
    if (blockers?.length > 0) {
        const [only, ...others] = stopped.value, to = only && others.length === 0 ? placeOf(only.id).to : '/strategy/presence';

        return sentencesOf(blockers, locale.value).map((one, at) => ({ key: at, kind: t('strategy.parts.score.blockers'), title: one, note: at === 0 ? inOneLine(stopped.value.map(({ host }) => host), locale.value) : null, to }));
    }
    const lowest = parts.filter(({ value }) => value !== null).sort((one, other) => Number(one.value) - Number(other.value))[0];

    return lowest ? [{ key: lowest.key, kind: word('lowest'), title: `${word(`names.${lowest.key}`)}: ${pointsOf(lowest.value, locale.value)}`, note: said(lowest), to: placesOf(lowest)[0]?.to ?? '/strategy/presence' }] : [];
});
</script>

<template>
  <StrategyPage :title="t('strategy.presence.pages.brandScore')" :subtitle="word('subtitle')">
    <ResourceState :resource="score" :rows="6">
      <Gripping form="step" :rows="[132, 340]">
        <template #lead="{ grips }">
          <ScoreRose :title="word('title')" :period="whose" :score="{ ...now.score, blockers: [] }" :name-of="(key) => word(`names.${key}`)" :notes="notes" :grips="grips" :size="300">
            <template v-if="last" #before><p class="last"><b class="num">{{ pointsOf(last.value, locale) }}</b> <span>{{ isolateFigures(word('lastSays', { day: dayOf(last.on, locale) })) }}</span></p></template>
            <template #part="{ part }">
              <small>{{ isolateFigures(said(part) ?? t('strategy.presence.notKnown')) }}</small>
              <small v-if="placesOf(part).length > 0" class="places"><OpenableLink v-for="one in placesOf(part)" :key="one.id" :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink></small>
            </template>
            <UiButton v-if="now.kept_id" size="sm" class="open" @click="evidence = `/presence/evidence?of=score&id=${now.kept_id}`">{{ word('evidence') }}</UiButton>
          </ScoreRose>
        </template>
        <template v-if="holds.length > 0" #beside="{ grips }">
          <NeedsYou :title="word('lowest')" :items="holds" :nothing="word('noCourse')" unsure :grips="grips">
            <template v-if="holds.length > 1" #first><ul class="holds"><li v-for="one in holds.slice(1)" :key="one.key">{{ isolateFigures(one.title) }}</li></ul></template>
          </NeedsYou>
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
.last { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-3); font-size: var(--type-3); font-weight: var(--weight-word); line-height: var(--leading-head); }
.last b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.holds { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.open { justify-self: start; margin-block-start: var(--space-3); }
</style>
