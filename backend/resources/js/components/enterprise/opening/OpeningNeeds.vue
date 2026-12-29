<script setup>
/*
 * What asks for somebody, on the one block of lime: the first of it large, the others as lines under it, each a way to where it is
 * dealt with. Beyond the first few the rest unfold. `ways` in its place: what would make the figures known, as acts.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import ToneMark from '../ToneMark.vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const FIRST = 3;
const props = defineProps({ block: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const opens = useOpenable();
const isAll = ref(false);
const words = (one) => isolateFigures(sentenceOf(one, locale.value));
const all = computed(() => (props.block.kind === 'leads'
    ? props.block.leads.filter(({ link }) => opens(link)).map(({ title, says, link }) => ({ said: words(title), more: words(says), link }))
    : props.block.sentences.map(({ said, link, tone }) => ({ said: words(said), link, tone }))));
const first = computed(() => all.value[0] ?? null);
const others = computed(() => all.value.slice(1, isAll.value ? undefined : 1 + FIRST));
const hidden = computed(() => all.value.length - 1 - FIRST);
</script>

<template>
  <Tile :title="words(block.title)" rank="signal" :wide="12" :to="first?.link" :grips="grips">
    <template v-if="first">
      <p class="needs-of__first" :class="{ 'needs-of__first--long': first.said.length > 90 }"><ToneMark v-if="first.tone" :tone="first.tone" class="needs-of__tone" /><OpenableName :to="first.link">{{ first.said }}</OpenableName></p>
      <p v-if="first.more" class="needs-of__more">{{ first.more }}</p>
      <ul v-if="others.length > 0" class="needs-of__others">
        <li v-for="(one, at) in others" :key="at"><ToneMark v-if="one.tone" :tone="one.tone" class="needs-of__tone" /><OpenableName :to="one.link">{{ one.said }}</OpenableName></li>
      </ul>
      <button v-if="hidden > 0" type="button" class="needs-of__all" :aria-expanded="isAll ? 'true' : 'false'" @click="isAll = !isAll">{{ isAll ? t('app.less') : tn('enterprise.ground.others', hidden, { n: formatNumber(hidden, { locale }) }) }}</button>
    </template>
    <p v-else class="needs-of__more">{{ t('enterprise.ground.noLeads') }}</p>
    <p v-if="block.says" class="needs-of__says">{{ words(block.says) }}</p>
  </Tile>
</template>

<style scoped>
/* On a coloured block the mark is told by its shape and its word, in the ink of the block. */
.needs-of__tone { margin-inline-end: var(--space-1); color: inherit; vertical-align: middle; }
.needs-of__first { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.needs-of__first--long { font-size: var(--type-2); line-height: var(--leading-body); }
.needs-of__first :deep(a), .needs-of__others :deep(a) { color: inherit; text-decoration: none; }
.needs-of__first :deep(a:hover), .needs-of__others :deep(a:hover) { text-decoration: underline; }
.needs-of__more { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.needs-of__others { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.needs-of__others li { padding-block-start: var(--space-2); border-block-start: 1px solid color-mix(in srgb, currentColor 18%, transparent); overflow-wrap: anywhere; }
.needs-of__all { align-self: flex-start; min-block-size: 36px; margin-block-start: var(--space-1); padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: underline; text-underline-offset: 0.3em; cursor: pointer; }
.needs-of__says { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-0); line-height: var(--leading-body); }
</style>
