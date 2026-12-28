<script setup>
/*
 * The label as it is sold in one market: which edition, in which languages, what it shows, and
 * whether it describes the product as it is made now.
 */
import { computed } from 'vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import { formatList } from '../../../lib/format.js';
import { languageName } from '../../../lib/countries.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    file: { type: Object, required: true },
    acts: { type: Object, required: true },
    opening: { type: String, default: null },
});
const { t, tn, locale } = useI18n();

const label = computed(() => props.file.label);
const elements = (face) => formatList(face.elements.map((key) => t(`legal.products.element.${key}`)), locale.value);

/** What the label's own review comes to. Each finding stands above, with the rule that made it. */
const notes = computed(() => [
    label.value.describes_the_current_formulation === false && t('legal.products.file.labelOld'),
    label.value.reviewed_against > 0 ? tn('legal.products.file.labelReviewed', label.value.reviewed_against) : t('legal.products.file.labelNoRule'),
].filter(Boolean));
</script>

<template>
  <PageSection :title="t('legal.products.file.label')" :subtitle="label.edition ? isolateFigures(t('legal.products.file.edition', { n: label.edition })) : null">
    <template v-if="acts.mayWrite" #actions>
      <UiButton size="sm" :loading="opening === 'label'" @click="acts.addLabel()">{{ t('legal.products.file.addLabel') }}</UiButton>
    </template>
    <NothingYet v-if="label.faces.length === 0" :text="t('legal.products.file.labelNone')" />
    <template v-else>
      <ul class="faces">
        <li v-for="face in label.faces" :key="face.id">
          <h3>{{ languageName(face.language, locale) }}</h3>
          <p v-if="face.elements.length > 0" class="faces__shows">{{ t('legal.products.file.shows') }}: {{ elements(face) }}</p>
          <blockquote v-if="face.text" dir="auto" :lang="face.language">{{ face.text }}</blockquote>
        </li>
      </ul>
      <ListNotes :notes="notes" />
    </template>
  </PageSection>
</template>

<style scoped>
.faces {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.faces li { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4); }
.faces li + li { border-block-start: 1px solid var(--border); }
.faces h3 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.faces__shows { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.faces blockquote {
    margin: 0;
    padding-inline-start: var(--space-3);
    border-inline-start: 2px solid var(--border-strong);
    font-size: var(--type-1);
    line-height: var(--leading-read);
    color: var(--text);
    white-space: pre-line;
}
</style>
