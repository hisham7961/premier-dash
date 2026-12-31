<script setup>
/* What is known of it besides: who may read it, on whose authority, under which other names. What never happened to it is one line. */
import { computed } from 'vue';
import RecordFacts from '../../records/RecordFacts.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ item: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key) => t(`workforce.memory.item.${key}`);
const facts = computed(() => [
    { key: 'visibility', label: word('visibility'), value: t(`workforce.memory.visibility.${props.item.visibility}`) },
    { key: 'needs', label: word('needs'), value: formatList(props.item.needs.map((one) => inLocale(one, 'name', locale.value) ?? one.key), locale.value) },
    { key: 'authority', label: word('authority'), value: wordOf(t, 'authority', props.item.authority) },
    { key: 'confidence', label: word('confidence'), value: props.item.confidence && t(`workforce.memory.confidence.${props.item.confidence}`) },
    { key: 'applies', label: word('appliesTo'), value: props.item.applies_to },
    { key: 'known', label: word('knownAs'), value: formatList(props.item.known_as.map(asWritten), locale.value) },
    { key: 'observed', label: word('observed'), value: props.item.valid_from && formatDate(props.item.observed_on, locale.value) },
]);
/** What never happened to it, in one line. */
const never = computed(() => [props.item.history.length < 2 && word('onlyOne'), props.item.made_from_it.length === 0 && word('madeNone'), props.item.use?.times === 0 && word('useNone')].filter(Boolean).join(' '));
</script>

<template>
  <Tile :title="word('about')">
    <div>
      <RecordFacts :facts="facts" />
      <p v-if="never" class="never">{{ never }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.never { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
