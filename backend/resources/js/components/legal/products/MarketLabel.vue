<script setup>
/*
 * The label as it is sold in one market, drawn as one: a plate for each language printed on it, its words as they stand there and under
 * them what it shows. What a rule finds against it stands with what the market asks, so here is only what its review comes to.
 */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { languageName } from '../../../lib/countries.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    opening: { type: String, default: null },
    wide: { type: Number, default: 5 },
});
const { t, tn, locale } = useI18n();

const label = computed(() => props.file.label);
const elements = (face) => formatList(face.elements.map((key) => t(`legal.products.element.${key}`)), locale.value);

const notes = computed(() => [
    label.value.describes_the_current_formulation === false && t('legal.products.file.labelOld'),
    label.value.reviewed_against > 0 ? tn('legal.products.file.labelReviewed', label.value.reviewed_against) : t('legal.products.file.labelNoRule'),
].filter(Boolean));
</script>

<template>
  <Tile :title="t('legal.products.file.label')" :period="label.edition ? t('legal.products.file.edition', { n: label.edition }) : null" :wide="wide">
    <template v-if="acts.mayWrite" #acts><UiButton size="sm" :loading="opening === 'label'" @click="acts.addLabel()">{{ t('legal.products.file.addLabel') }}</UiButton></template>
    <ul class="faces">
      <li v-for="face in label.faces" :key="face.id">
        <h3>{{ languageName(face.language, locale) }}</h3>
        <blockquote v-if="face.text" dir="auto" :lang="face.language">{{ face.text }}</blockquote>
        <p v-if="face.elements.length > 0">{{ t('legal.products.file.shows') }}: {{ elements(face) }}</p>
      </li>
    </ul>
    <template #foot><ListNotes :notes="notes" /></template>
  </Tile>
</template>

<style scoped>
.faces { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.faces li { display: grid; align-content: start; gap: var(--space-3); padding: var(--space-4) var(--space-5) var(--space-5); border: 2px solid var(--text); border-radius: var(--corner-inner); }
.faces h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.faces blockquote { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); white-space: pre-line; overflow-wrap: anywhere; }
.faces p { margin: 0; padding-block-start: var(--space-3); border-block-start: 1px solid var(--text); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
