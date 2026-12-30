<script setup>
/*
 * Which activity has been researched in which country, as one board: a country a line, an activity a hole in it, in the same place
 * on every line. A hole is lit where a rule was approved, hatched where rules are written down and none is in force, and a bare ring
 * where nobody has read anything, so that what is missing is seen as the empty part of the board. What a line has is named at its
 * end; a line opens on every activity by name.
 */
import { computed, ref } from 'vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { COVERAGE_TONES } from '../../../lib/legalIndustries.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer's countries, each with its `activities` by their code. */
    places: { type: Array, required: true },
    activities: { type: Array, required: true },
    /** The one activity that is read, where one is chosen. */
    chosen: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const near = ref(null);
const nameOf = (one) => inLocale(one, 'label', locale.value);
const LOOKS = { rules_approved: 'lit', rules_recorded_and_not_in_force: 'open', no_rules_researched: 'none' };
const REASONS = Object.keys(LOOKS);
const reasonOf = (place, one) => place.activities[one.code].reason;
const word = (reason) => t(`legal.industries.reason.${reason}`);

/** The country with most behind it first, and the activities by the first country that has something about them: what is lit gathers. */
const weight = (reason) => REASONS.length - REASONS.indexOf(reason) - 1;
const heldFor = (place) => props.activities.reduce((sum, one) => sum + weight(reasonOf(place, one)), 0);
const inOrder = computed(() => {
    const byWeight = props.places.toSorted((a, b) => heldFor(b) - heldFor(a));
    const first = (one) => (byWeight.findIndex((place) => weight(reasonOf(place, one)) > 0) + byWeight.length + 1) % (byWeight.length + 1);

    return props.activities.map((one) => [one, first(one)]).sort((a, b) => a[1] - b[1]).map(([one]) => one);
});
const lines = computed(() => props.places.toSorted((a, b) => heldFor(b) - heldFor(a)).map((place) => {
    const by = (reason) => inOrder.value.filter((one) => reasonOf(place, one) === reason);
    const approved = by('rules_approved');

    return {
        ...place,
        name: inLocale(place, 'name', locale.value),
        approved,
        begun: by('rules_recorded_and_not_in_force'),
        none: by('no_rules_researched'),
        about: tn('legal.industries.coverage.forEverybody', place.rules_for_everybody),
        state: approved.length > 0 ? tn('legal.industries.coverage.approvedFor', approved.length) : t('legal.industries.coverage.noneApproved'),
    };
}));

const said = (one) => (one.recorded === 0 ? null : t('legal.industries.coverage.counts', {
    recorded: formatNumber(one.recorded, { locale: locale.value }),
    sourced: formatNumber(one.sourced, { locale: locale.value }),
    approved: formatNumber(one.approved, { locale: locale.value }),
}));
const pointed = computed(() => near.value ?? props.chosen);
</script>

<template>
  <div class="board" @pointerleave="near = null">
    <p class="board__key">
      <span v-for="reason in REASONS" :key="reason"><i class="hole" :class="`hole--${LOOKS[reason]}`" aria-hidden="true"><Stretch v-if="LOOKS[reason] === 'open'" look="open" :round="7" /></i>{{ word(reason) }}</span>
      <b v-if="pointed" class="board__near">{{ nameOf(pointed) }}</b>
    </p>
    <ul>
      <li v-for="line in lines" :key="line.id">
        <details>
          <summary>
            <b class="board__name"><bdi>{{ line.name }}</bdi></b>
            <span class="board__holes" aria-hidden="true">
              <i v-for="one in inOrder" :key="one.code" class="hole" :class="[`hole--${LOOKS[reasonOf(line, one)]}`, { 'hole--away': pointed && pointed.code !== one.code }]" :title="`${nameOf(one)}: ${word(reasonOf(line, one))}`" @pointerenter="near = one"><Stretch v-if="LOOKS[reasonOf(line, one)] === 'open'" look="open" :round="7" /></i>
            </span>
            <span class="board__says">
              <template v-if="chosen"><StatusChip :tone="COVERAGE_TONES[reasonOf(line, chosen)]" :label="word(reasonOf(line, chosen))" /><span v-if="said(line.activities[chosen.code])">{{ isolateFigures(said(line.activities[chosen.code])) }}</span></template>
              <span v-else-if="line.approved.length > 0" class="board__held"><bdi>{{ formatList(line.approved.map(nameOf), locale) }}</bdi></span>
              <span :class="{ 'sr-only': line.rules_for_everybody === 0 }">{{ isolateFigures(line.about) }}</span>
              <span v-if="!chosen" class="sr-only">{{ isolateFigures(line.state) }}</span>
            </span>
          </summary>
          <dl class="board__within">
            <div v-for="one in [...line.approved, ...line.begun]" :key="one.code">
              <dt>{{ nameOf(one) }}</dt>
              <dd><span>{{ isolateFigures(said(line.activities[one.code])) }}</span><StatusChip :tone="COVERAGE_TONES[reasonOf(line, one)]" :label="word(reasonOf(line, one))" /></dd>
            </div>
            <div v-if="line.none.length > 0" class="board__none">
              <dt>{{ word('no_rules_researched') }}</dt>
              <dd>{{ formatList(line.none.map(nameOf), locale) }}</dd>
            </div>
          </dl>
        </details>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.board { container-type: inline-size; margin-block-start: var(--space-5); font-size: var(--type-1); }
ul { margin: 0; padding: 0; list-style: none; }
.board__key { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-5); min-block-size: 24px; margin: 0 0 var(--space-2); padding-inline-start: var(--space-5); color: var(--text-2); }
.board__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.board__near { margin-inline-start: auto; font-weight: var(--weight-name); color: var(--text); }
summary { display: grid; grid-template-columns: 12px minmax(0, 11rem) auto minmax(0, 1fr); align-items: center; column-gap: var(--space-4); min-block-size: 44px; padding-block: var(--space-2); border-radius: var(--corner-small); cursor: pointer; }
summary:hover { background: var(--fill-b); }
.board__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.board__holes { display: inline-flex; }
.board__says { display: grid; justify-items: start; line-height: var(--leading-head); color: var(--text-2); }
.board__held { color: var(--text); }
.hole { box-sizing: border-box; display: inline-block; flex: none; inline-size: 20px; block-size: 20px; border: 3px solid transparent; background-clip: padding-box; border-radius: 50%; }
.hole--lit { background-color: var(--sky-lit, var(--sky)); }
.hole > .stretch { block-size: 100%; }
.hole--none::before { content: ''; display: block; box-sizing: border-box; inline-size: 14px; block-size: 14px; border: 1.5px solid var(--hatch); border-radius: 50%; }
.board__holes .hole--away { opacity: 0.35; }
.board__within { margin: 0; padding: var(--space-2) var(--space-5) var(--space-5); }
.board__within > div { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); padding-block: var(--space-2); }
.board__within dt { flex: 1 1 11rem; font-weight: var(--weight-name); }
.board__within dd { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; color: var(--text-2); }
.board__none dd { flex: 3 1 18rem; line-height: var(--leading-body); }
@container (max-width: 640px) {
    summary { grid-template-columns: 12px minmax(0, 1fr); row-gap: var(--space-1); padding-block: var(--space-3); }
    .board__holes, .board__says { grid-column: 2; }
    .board__within { padding-inline: var(--space-2); }
    .hole { inline-size: 18px; block-size: 18px; border-width: 2px; }
}
</style>
