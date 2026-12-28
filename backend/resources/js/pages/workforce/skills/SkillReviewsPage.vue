<script setup>
/*
 * What waits to be reviewed, for whoever governs. Each skill is opened and read, and what was read is put on
 * together, with one note and one password. It holds for every office at once.
 */
import { computed, ref } from 'vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import SkillToReview from '../../../components/workforce/skills/SkillToReview.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { standingOf } from '../../../lib/workforce/skills.js';
import { useSkillActs } from '../../../composables/useSkillActs.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn } = useI18n();
const word = (key) => t(`workforce.skills.${key}`);
const library = useWorkforceResource((ask) => ask('/skills/reviews'));
const closed = (state) => (library.data.value?.data.skills ?? []).filter((one) => state.includes(standingOf(one)));
const waiting = computed(() => closed(['waiting', 'failed']));
const off = computed(() => closed(['off']));

/** By version: what was ticked in one is not ticked in the next. */
const keyOf = ({ key, version }) => `${key}@${version}`;
const ticked = ref([]);
const chosen = computed(() => [...waiting.value, ...off.value].filter((one) => ticked.value.includes(keyOf(one))));
const tick = (one, on) => { ticked.value = [...ticked.value.filter((key) => key !== keyOf(one)), ...(on ? [keyOf(one)] : [])]; };

const { dialog, putOn } = useSkillActs(() => library.load());
const REGIONS = [['waiting', waiting], ['off', off]];
</script>

<template>
  <WorkforcePage :title="word('pages.reviews')" :subtitle="word('review.subtitle')">
    <WorkforceRegion :title="word('review.waiting')" :resource="library" :is-empty="() => waiting.length === 0 && off.length === 0" :empty="word('review.none')">
      <template v-for="[key, list] in REGIONS" :key="key">
        <h3 v-if="key === 'off' && list.value.length > 0" class="off">{{ word('review.off') }}</h3>
        <ul v-if="list.value.length > 0" class="list">
          <SkillToReview v-for="one in list.value" :key="keyOf(one)" :skill="one" :ticked="ticked.includes(keyOf(one))" @tick="(on) => tick(one, on)" />
        </ul>
      </template>
    </WorkforceRegion>
    <div v-if="chosen.length > 0" class="bar" role="status">
      <span>{{ tn('workforce.skills.review.chosen', chosen.length) }}</span>
      <UiButton variant="primary" @click="putOn(chosen)">{{ word('acts.putOn') }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.list { list-style: none; margin: 0; padding: 0; background: var(--surface); border-radius: var(--radius-lg); }
.off { margin: var(--space-5) 0 var(--space-2); font-size: var(--type-2); }
.bar { position: sticky; inset-block-end: 0; z-index: 2; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-4); padding: var(--space-3) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
</style>
