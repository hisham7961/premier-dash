<script setup>
/* The few ways that fit now and need nothing said besides: a press on one asks for its plan. */
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** As `atOnce` gives them. */
    ways: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['use']);

const { t, locale } = useI18n();
</script>

<template>
  <Tile hue="sky" :wide="12" :title="t('workforce.chief.ask.ready')" :grips="grips">
    <ul class="ready">
      <li v-for="one in ways" :key="one.key">
        <button type="button" class="ready__one" @click="$emit('use', one)">
          <span class="ready__name">{{ inLocale(one, 'name', locale) }}</span>
          <span class="ready__says">{{ inLocale(one, 'purpose', locale) }}</span>
          <UiIcon class="ready__way mirror" name="chevron" :size="18" />
        </button>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.ready { display: grid; flex: 1 1 auto; align-content: space-around; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.ready__one { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-3); inline-size: 100%; min-block-size: 56px; padding: var(--space-2) 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
li + li > .ready__one { border-block-start: 1px solid var(--line); }
.ready__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.ready__says { grid-column: 1; font-size: var(--type-1); line-height: var(--leading-body); }
.ready__way { grid-column: 2; grid-row: 1 / span 2; transition: transform var(--time-quick) var(--spring); }
.ready__one:hover .ready__name { text-decoration: underline; text-underline-offset: 4px; }
</style>
