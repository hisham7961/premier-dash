<script setup>
/*
 * The employees of the office as one picture of a team: every portrait with its name, together with those who are at the same thing now.
 * That word stands once over them. Who waits for a person stands first, who is free or off last. A portrait leads to its page.
 */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import OpenableName from '../../OpenableName.vue';
import WhoFace from '../shared/WhoFace.vue';
import { STATES } from '../../../lib/workforce/states.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The figures of `GET now` that are employees. */
    team: { type: Array, required: true },
});
const { locale } = useI18n();
const ORDER = ['danger', 'warning', 'info', 'positive', 'neutral'];
const rank = (state) => ORDER.indexOf((STATES.figure[state] ?? STATES.figure.unknown)[0]);
const groups = computed(() => [...Map.groupBy(props.team, ({ state }) => state)].map(([state, some]) => ({ state, some })).sort((one, other) => rank(one.state) - rank(other.state) || other.some.length - one.some.length));
</script>

<template>
  <ul class="team">
    <li v-for="{ state, some } in groups" :key="state" class="team__part" :style="{ '--many': some.length }">
      <h3><StateMark of="figure" :state="state" /></h3>
      <ul>
        <li v-for="who in some" :key="who.id"><WhoFace :who="who" :size="72" /><OpenableName :to="who.to"><bdi>{{ inLocale(who, 'name', locale) }}</bdi></OpenableName></li>
      </ul>
    </li>
  </ul>
</template>

<style scoped>
.team, .team ul { margin: 0; padding: 0; list-style: none; }
.team { display: flex; flex-wrap: wrap; gap: var(--space-5) var(--space-6); }
.team h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-word); }
.team ul { display: flex; flex-wrap: wrap; gap: var(--space-3); }
.team ul li { display: grid; justify-items: center; gap: var(--space-2); inline-size: 72px; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-name); text-align: center; overflow-wrap: anywhere; }
@media (max-width: 640px) {
    .team { gap: var(--space-4); }
    .team ul { gap: var(--space-2); }
    .team ul li { inline-size: 56px; }
    .team ul :deep(.face) { inline-size: 56px !important; block-size: 56px !important; }
}
</style>
