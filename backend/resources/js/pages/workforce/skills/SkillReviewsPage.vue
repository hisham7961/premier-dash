<script setup>
/*
 * What waits to be reviewed, for whoever governs. Each skill is read beside the list and ticked under what was read, and what was
 * ticked is put on together, with one note and one password. It holds for every office at once.
 */
import { computed, ref } from 'vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import Piece from '../../../components/layout/Piece.vue';
import SkillRead from '../../../components/workforce/skills/SkillRead.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import UiIcon from '../../../components/UiIcon.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useSkillActs } from '../../../composables/useSkillActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.skills.${key}`);
const library = useWorkforceResource((ask) => ask('/skills/reviews'));
/** What waits stands before what somebody turned off. */
const held = computed(() => { const all = library.data.value?.data.skills ?? []; return ['waiting', 'failed', 'off'].flatMap((state) => all.filter((one) => standingOf(one) === state)); });
const open = useInAddress('open');
const nameOf = (one) => inLocale(one, 'name', locale.value);

/** By version: what was ticked in one is not ticked in the next. */
const keyOf = ({ key, version }) => `${key}@${version}`;
const ticked = ref([]);
const chosen = computed(() => held.value.filter((one) => ticked.value.includes(keyOf(one))));
const tick = (one, on) => { ticked.value = [...ticked.value.filter((key) => key !== keyOf(one)), ...(on ? [keyOf(one)] : [])]; };

const { dialog, putOn } = useSkillActs(() => library.load());
</script>

<template>
  <WorkforcePage :title="word('pages.reviews')" :subtitle="word('review.subtitle')">
    <WorkforceRegion :title="word('review.waiting')" plain quiet :resource="library" :is-empty="() => held.length === 0" :empty="word('review.none')">
      <ListAndReading v-model:chosen="open" :items="held" :label="word('review.waiting')" :key-of="(one) => one.key" :name-of="nameOf">
        <template #item="{ item }">
          <span class="row">
            <span class="row__name"><bdi>{{ nameOf(item) }}</bdi></span><span v-if="ticked.includes(keyOf(item))" class="row__ticked"><UiIcon name="check" :size="18" /><span class="sr-only">{{ word('review.tick') }}</span></span>
            <span class="row__purpose">{{ inLocale(item, 'purpose', locale) }}</span>
            <span v-if="item.why !== 'waits_for_review'" class="row__state"><StateMark of="skill" :state="standingOf(item)" /></span>
          </span>
        </template>
        <template #reading="{ item }"><SkillRead :key="keyOf(item)" :skill="item" :ticked="ticked.includes(keyOf(item))" @tick="(on) => tick(item, on)" /></template>
      </ListAndReading>
    </WorkforceRegion>
    <Piece v-if="chosen.length > 0" class="bar on-signal" hue="lime" role="status">
      <strong>{{ tn('workforce.skills.review.chosen', chosen.length) }}</strong>
      <UiButton variant="primary" @click="putOn(chosen)">{{ word('acts.putOn') }}</UiButton>
    </Piece>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); padding-block: var(--space-1); line-height: var(--leading-body); }
.row__name { font-weight: var(--weight-name); }
.row__ticked { color: var(--positive-text, currentcolor); }
.row__purpose { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-2); }
.row__state { grid-column: 1 / -1; }
.bar { position: sticky; inset-block-end: var(--space-3); z-index: 2; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--frame-gap); padding: var(--space-4) var(--space-5); }
.bar strong { font-size: var(--type-4); font-weight: var(--weight-lead); }
</style>
