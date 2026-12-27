<script setup>
/* The letters of one exchange, in order: what they asked, what we answered, and what came back. */
import OpenableName from '../../OpenableName.vue';
import PageSection from '../../PageSection.vue';
import { subjectOf } from '../../../lib/legalWords.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const name = (one) => subjectOf({ ...one, masked: props.letter.masked }, locale.value);
</script>

<template>
  <PageSection v-if="letter.letters.length > 1" :title="t('legal.letter.thread.title')">
    <ul class="exchange">
      <li v-for="one in letter.letters" :key="one.id">
        <p v-if="one.id === letter.id" class="exchange__name" aria-current="page"><bdi v-if="name(one)">{{ name(one) }}</bdi><template v-else>{{ t('legal.letter.subjectWithheld') }}</template></p>
        <OpenableName v-else class="exchange__name" :to="{ name: 'legal.letter', params: { letter: one.id }, query: { entity: letter.legal_entity_id } }">
          <bdi v-if="name(one)">{{ name(one) }}</bdi><template v-else>{{ t('legal.letter.subjectWithheld') }}</template>
        </OpenableName>
        <div class="exchange__more">
          <div>{{ t(`legal.letter.direction.${one.direction}`) }}</div>
          <div>{{ words.label('letters', 'state_labels', one.state) }}</div>
          <div v-if="one.id === letter.id">{{ t('legal.letter.thread.here') }}</div>
        </div>
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.exchange { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.exchange li { padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.exchange li:last-child { border-block-end: 0; }
.exchange__name { display: block; margin: 0; font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
a.exchange__name { color: var(--brand-ink); }
.exchange__more { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
</style>
