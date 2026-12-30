<script setup>
/*
 * What stands behind a company's existence, and which changes of standing a decision on record
 * already names. A reason that holds for every one of them is said once.
 */
import { computed } from 'vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import { formatList } from '../../../lib/format.js';
import { legal as api } from '../../../api/endpoints.js';
import { useAbout } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ grips: { type: Object, default: () => ({}) } });

const { t, locale } = useI18n();
const standing = useAbout((entity, signal) => api.governanceStanding(entity, signal));

const existence = computed(() => standing.data.value.data.existence);
const problem = (key) => t(`legal.governance.problem.${key}`, {}, key);
const status = (key) => t(`legal.governance.entityStatus.${key}`);

/** Each reason once, with the moves it stands in the way of. */
const moves = computed(() => {
    const all = Object.entries(standing.data.value.data.lifecycle);
    const open = all.filter(([, move]) => move.ready).map(([key]) => status(key));
    const byReason = new Map();
    for (const [key, move] of all.filter(([, one]) => !one.ready)) {
        const why = move.problems.map(problem).join(' ');
        byReason.set(why, [...(byReason.get(why) ?? []), status(key)]);
    }

    return { open, held: [...byReason].map(([why, names]) => ({ why, names, all: names.length === all.length })) };
});
</script>

<template>
  <Tile :title="t('legal.governance.standing')" :wide="12" :grips="grips" :hue="standing.data.value ? (existence.supported ? 'teal' : 'amber') : null">
    <ResourceState :resource="standing" :rows="2">
      <div class="standing">
        <p class="standing__lead">{{ t(existence.supported ? 'legal.governance.existenceSupported' : 'legal.governance.existenceUnsupported') }}</p>
        <ul v-if="existence.problems.length > 0" class="standing__why"><li v-for="one in existence.problems" :key="one">{{ problem(one) }}</li></ul>
        <h3 class="standing__title">{{ t('legal.governance.moves') }}</h3>
        <p v-if="moves.open.length > 0" class="standing__line"><strong>{{ formatList(moves.open, locale) }}</strong> {{ t('legal.governance.moveReady') }}</p>
        <p v-for="one in moves.held" :key="one.why" class="standing__line">
          <strong v-if="!one.all">{{ formatList(one.names, locale) }}</strong>
          {{ one.why }}
        </p>
      </div>
    </ResourceState>
  </Tile>
</template>

<style scoped>
.standing__lead { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.standing { font-size: var(--type-1); line-height: var(--leading-body); }
.standing__why { margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.standing__title { margin: var(--space-3) 0 var(--space-1); padding-block-start: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); }
.standing__line { margin: 0; }
</style>
