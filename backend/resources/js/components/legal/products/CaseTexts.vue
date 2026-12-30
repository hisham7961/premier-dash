<script setup>
/*
 * What is to be said about a recall, and to whom. The four who can be told stand over the words, each with how far the words for them
 * came: approved, drafted, or not begun. Under them the words themselves, each with its next step. Nothing is sent from here.
 */
import { computed } from 'vue';
import ApprovalStep from '../ApprovalStep.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, calledBy, inLocale } from '../../../lib/bilingual.js';
import { languageName } from '../../../lib/countries.js';
import { formatDateTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    recall: { type: Object, required: true },
    audiences: { type: Array, required: true },
    mayWrite: { type: Boolean, default: false },
    mayApprove: { type: Boolean, default: false },
    wide: { type: Number, default: 12 },
    tall: { type: Number, default: 1 },
});
defineEmits(['add', 'ask', 'approve', 'withdraw']);
const { t, locale } = useI18n();

const here = (key, words) => t(`legal.products.recalls.${key}`, words);
const TONES = { approved: 'positive' };
const LOOKS = { approved: 'full', draft: 'open' };
const isReady = (audience, state) => props.recall.texts.some((text) => text.audience === audience && text.state === state);
const told = computed(() => props.audiences.map((audience) => {
    const state = ['approved', 'draft'].find((one) => isReady(audience, one)) ?? null;

    return { audience, look: LOOKS[state] ?? 'empty', says: state ? t(`legal.products.recalls.textState.${state}`) : here('unwritten') };
}));
const name = (text) => `${t(`legal.products.recalls.audience.${text.audience}`)} (${languageName(text.language, locale.value)})`;
</script>

<template>
  <Tile :title="here('texts')" :wide="wide" :tall="tall">
    <template v-if="mayWrite" #acts><UiButton size="sm" @click="$emit('add')">{{ here('addText') }}</UiButton></template>
    <ul class="told">
      <li v-for="one in told" :key="one.audience"><Stretch :look="one.look" hue="sky" class="told__bar" /><b>{{ t(`legal.products.recalls.audience.${one.audience}`) }}</b><span>{{ one.says }}</span></li>
    </ul>
    <ul class="texts">
      <li v-for="text in recall.texts" :key="text.id">
        <div class="texts__head"><h3>{{ name(text) }}</h3><StatusChip :tone="TONES[text.state] ?? 'neutral'" :label="t(`legal.products.recalls.textState.${text.state}`)" /></div>
        <blockquote dir="auto" :lang="text.language">{{ text.body }}</blockquote>
        <p v-if="text.approved_at" class="texts__by">{{ here('approvedBy', { who: asWritten(text.approved_by), on: formatDateTime(text.approved_at, locale) }) }}</p>
        <div v-if="text.state !== 'withdrawn'" class="texts__acts">
          <ApprovalStep v-if="text.state === 'draft'" :approval="text.approval" :may="mayApprove" :action="here('useApproval')" @ask="$emit('ask', text)" @carry-out="$emit('approve', text)" />
          <UiButton v-if="mayWrite" size="sm" variant="ghost" :aria-label="calledBy(here('withdrawText'), name(text))" @click="$emit('withdraw', text)">{{ here('withdrawText') }}</UiButton>
        </div>
      </li>
    </ul>
    <template #foot><p class="texts__by">{{ inLocale(recall, 'transmission_note', locale) }}</p></template>
  </Tile>
</template>

<style scoped>
.told { display: grid; grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr)); gap: var(--space-4); margin: 0 0 var(--space-5); padding: 0; list-style: none; }
.told li { display: grid; align-content: start; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.told b { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.told__bar { block-size: var(--space-4); margin-block-end: var(--space-2); }
.texts { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.texts > li { display: grid; gap: var(--space-2); }
.texts__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.texts h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.texts blockquote { margin: 0; max-width: 60ch; font-size: var(--type-3); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.texts__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.texts__by { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
