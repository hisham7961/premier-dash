<script setup>
/* The exercises of one skill: the question with the mark of its last answer, in words and with its reason where that was not right, and opened what has to come and how that was worked out. */
import UiIcon from '../../UiIcon.vue';
import WhatStands from './WhatStands.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ exercises: { type: Array, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.academy.employee.${key}`);
const ICONS = { right: 'check', wrong: 'close', not_run: 'unknown' };
</script>

<template>
  <ul class="tasks">
    <li v-for="one in exercises" :id="`ex-${one.key}`" :key="one.key">
      <details>
        <summary>
          <span class="tasks__mark" :class="`tasks__mark--${one.last?.state.key ?? 'none'}`"><UiIcon v-if="ICONS[one.last?.state.key]" :name="ICONS[one.last.state.key]" :size="12" /><span v-if="!one.last || one.last.state.key === 'right'" class="sr-only">{{ one.last?.state[locale] ?? word('last.none') }}</span></span>
          <span class="tasks__is"><span class="tasks__title" dir="auto">{{ isolateFigures(one.title[locale]) }}</span><span class="tasks__about">{{ one.kind[locale] }}<template v-if="one.is_of_the_office">{{ t('workforce.academy.list.sep') }}{{ word('ofOffice') }}</template></span><span v-if="one.last && one.last.state.key !== 'right'" class="tasks__fell">{{ one.last.state[locale] }}<template v-if="one.last.why">: {{ isolateFigures(one.last.why[locale]) }}</template></span></span>
          <UiIcon name="down" :size="16" class="tasks__open" />
        </summary>
        <div class="tasks__in">
          <p v-if="one.last?.why && one.last.state.key === 'right'">{{ one.last.why[locale] }}</p>
          <p class="tasks__label">{{ word('expects') }}</p>
          <dl><div v-for="point in one.expects" :key="point.at"><dt>{{ point.what[locale] }}</dt><dd><WhatStands :is="point.is" :said="point.said" /></dd></div></dl>
          <p class="tasks__label">{{ word('reckoning') }}</p>
          <p dir="auto">{{ isolateFigures(one.reckoning[locale]) }}</p>
        </div>
      </details>
    </li>
  </ul>
</template>

<style scoped>
.tasks { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.tasks summary { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: start; gap: var(--space-3); min-block-size: 44px; padding: var(--space-2) 0; cursor: pointer; list-style: none; }
.tasks summary::before, .tasks summary::-webkit-details-marker { display: none; }
.tasks__mark { display: grid; place-items: center; inline-size: 26px; block-size: 16px; margin-block-start: var(--space-1); border-radius: var(--corner-mark); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.tasks__mark--right { background: var(--teal); box-shadow: none; color: var(--on-signal); }
.tasks__mark--wrong { background: var(--coral); box-shadow: none; color: var(--on-signal); }
.tasks__is { display: grid; min-width: 0; line-height: var(--leading-body); }
.tasks__title { font-size: var(--type-2); }
.tasks__about { font-size: var(--type-0); color: var(--text-3); }
.tasks__fell { font-size: var(--type-1); color: var(--text-2); }
.tasks__open { margin-block-start: var(--space-1); color: var(--text-3); transition: rotate var(--time-quick) var(--spring); }
.tasks details[open] .tasks__open { rotate: 180deg; }
.tasks summary:hover .tasks__title { text-decoration: underline; }
.tasks__in { display: grid; grid-template-columns: 26px minmax(0, 1fr); gap: var(--space-1) var(--space-3); padding-block-end: var(--space-3); }
.tasks__in > * { grid-column: 2; }
.tasks__in p { margin: 0; max-inline-size: 72ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.tasks__in .tasks__label { color: var(--text-3); font-size: var(--type-0); }
.tasks dl { display: grid; gap: var(--space-1); margin: 0; }
.tasks dl div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.tasks dt { color: var(--text-2); }
.tasks dd { margin: 0; font-weight: var(--weight-word); }
</style>
