<script setup>
/*
 * All that can be asked for, by the matter it is about: closed, a matter tells the names of its ways; opened, it takes the whole width and
 * each of them says what it answers, what it ends in, who decides, what it has to know and its parts.
 */
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { byMatter } from '../../../lib/workforce/ways.js';
import { computed } from 'vue';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The rows of `GET playbooks`. */
    ways: { type: Array, required: true },
    may: { type: Boolean, default: false },
});
defineEmits(['use']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.chief.ask.${key}`);
const own = (one, key) => inLocale(one, key, locale.value);
const matters = computed(() => byMatter(props.ways));
const names = (group) => formatList(group.ways.map((one) => own(one, 'name')), locale.value);
const needs = (one) => one.takes.filter(({ needed }) => needed).map(({ key }) => t(`workforce.chief.understood.takes.${key}`));
</script>

<template>
  <div class="matters">
    <details v-for="group in matters" :key="group.key" class="matter" :class="`hue-${group.hue}`">
      <summary>
        <span class="matter__dots" aria-hidden="true"><i v-for="one in group.ways" :key="one.key" /></span>
        <span class="matter__name">{{ word(`matter.${group.key}`) }}</span>
        <span class="matter__ways">{{ names(group) }}</span>
      </summary>
      <ul class="ways">
        <li v-for="one in group.ways" :key="one.key">
          <h3>{{ own(one, 'name') }}</h3>
          <p v-if="one.fits === false" class="ways__not">{{ word('doesNotFit') }}</p>
          <p class="ways__purpose">{{ own(one, 'purpose') }}</p>
          <p><strong>{{ word('endsIn') }}</strong> {{ own(one, 'result') }}</p>
          <p><strong>{{ t('workforce.chief.understood.decides') }}</strong> {{ own(one.decides, 'text') }}</p>
          <p v-if="needs(one).length > 0"><strong>{{ word('takes') }}</strong> {{ formatList(needs(one), locale) }}</p>
          <p><strong>{{ isolateFigures(tn('workforce.chief.plan.parts', one.steps.length)) }}</strong> {{ formatList(one.steps.map((step) => asWritten(own(step, 'title'))), locale) }}</p>
          <UiButton v-if="may" size="sm" @click="$emit('use', one)">{{ word('use') }}</UiButton>
        </li>
      </ul>
    </details>
  </div>
</template>

<style scoped>
.matters { display: grid; grid-auto-flow: dense; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
@media (min-width: 680px) { .matters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1100px) { .matters { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.matter { --control-ground: var(--up); min-width: 0; background: var(--tile); border-radius: var(--corner-tile); }
.matter[open] { grid-column: 1 / -1; }
.matter:not([open]) > summary { block-size: 100%; }
.matter summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: start; gap: var(--space-1) var(--space-3); padding: var(--space-4) var(--space-5); border-radius: inherit; cursor: pointer; list-style: none; }
.matter summary::-webkit-details-marker, .matter summary::before { display: none; }
.matter__name { grid-row: 1; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
/* As many dots as it holds ways. */
.matter__dots { grid-row: 1; grid-column: 2; display: flex; align-items: center; gap: var(--space-1); }
.matter__dots i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.matter__ways { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.matter[open] .matter__ways { display: none; }
.matter summary:hover .matter__name { text-decoration: underline; text-underline-offset: 4px; }
.ways { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(280px, 100%), 1fr)); gap: var(--space-5); margin: 0; padding: var(--space-2) var(--space-5) var(--space-5); list-style: none; }
.ways li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); min-width: 0; }
.ways h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.ways p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.ways .ways__purpose { color: var(--text); }
.ways .ways__not { color: var(--watch); }
.ways strong { display: block; font-weight: var(--weight-text); color: var(--text-3); }
@media (max-width: 640px) { .matter summary { padding: var(--space-4); } .ways { padding: 0 var(--space-4) var(--space-4); } }
</style>
