<script setup>
/*
 * What was looked at in one answer, what had to come and what came beside each other. What was not right stands first and large,
 * what was right under it in one line each.
 */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import WhatStands from './WhatStands.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ points: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.trial.${key}`);
const wrong = computed(() => props.points.filter(({ right }) => !right));
const right = computed(() => props.points.filter((one) => one.right));
</script>

<template>
  <div class="points">
    <dl v-for="one in wrong" :key="one.at" class="points__wrong">
      <dt dir="auto">{{ one.what[locale] }}</dt>
      <dd><span>{{ word('expected') }}</span><strong><WhatStands :is="one.expected" :said="one.expected_said" /></strong></dd>
      <dd class="points__came"><span>{{ word('got') }}</span><strong><WhatStands :is="one.got" :said="one.got_said" :none="word('nothing')" /></strong></dd>
    </dl>
    <ul v-if="right.length > 0" class="points__right">
      <li v-for="one in right" :key="one.at"><UiIcon name="check" :size="14" /><span dir="auto">{{ one.what[locale] }}</span><strong><WhatStands :is="one.got" :said="one.got_said" :none="word('nothing')" /></strong><span class="sr-only">{{ word('isRight') }}</span></li>
    </ul>
  </div>
</template>

<style scoped>
.points { container-type: inline-size; display: grid; gap: var(--space-3); }
.points__wrong { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1) var(--space-2); margin: 0; }
.points__wrong dt { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-2); }
.points__wrong dd { display: grid; align-content: start; gap: var(--space-1); margin: 0; padding: var(--space-3) var(--space-4); border-radius: var(--corner-small); background: var(--up); }
.points__wrong dd > span { font-size: var(--type-0); color: var(--text-3); }
.points__wrong strong { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.points__wrong .points__came { background: color-mix(in srgb, var(--coral) 26%, transparent); }
.points__wrong .points__came > span { color: var(--text-2); }
.points__right { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.points__right li { display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(0, 1fr); align-items: baseline; gap: var(--space-3); padding-block: var(--space-1); color: var(--text-2); }
.points__right strong { font-weight: var(--weight-word); color: var(--text); text-align: end; }
@container (min-width: 46rem) { .points__wrong { grid-template-columns: 11rem repeat(2, minmax(0, 1fr)); } .points__wrong dt { grid-column: auto; align-self: center; } }
</style>
