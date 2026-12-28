<script setup>
/* A piece of work that is mine or waits for my word, with its office and what can be done with it right here. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import OrderRow from '../shared/OrderRow.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { inOffice } from '../../../lib/workforce/filters.js';
import { noteOf } from '../../../lib/workforce/work.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    order: { type: Object, required: true },
    /** Of `useWorkActs().offered`. The first stands out: it is what is asked. */
    acts: { type: Array, required: true },
    busy: { type: String, default: null },
    /** What the reader has to come to on the page of the work, in a word: `to_review`. It leads there and stands before every act. */
    leads: { type: String, default: null },
    /** In whose hands it is stands with it where that is not the reader. */
    own: { type: Boolean, default: false },
});
defineEmits(['act']);

const FEW = 3;
const router = useRouter();
const opens = useOpenable();
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.people.${key}`, values);
/** The page of the work names its office, whichever is open. */
const line = computed(() => ({ ...props.order, to: inOffice(props.order.to, props.order.office.id) }));
/** A page this reader may not open is no act of theirs. */
const lead = computed(() => (props.leads !== null && opens(line.value.to) !== null ? props.leads : null));
const about = computed(() => [inLocale(props.order.office, 'name', locale.value), props.order.accepted_at && word('mine.accepted', { when: formatDateTime(props.order.accepted_at, locale.value) })].filter(Boolean));
const [first, rest] = [computed(() => props.acts.slice(0, FEW)), computed(() => props.acts.slice(FEW))];
const title = computed(() => asWritten(inLocale(props.order, 'title', locale.value) ?? ''));
</script>

<template>
  <li class="mine">
    <ul class="mine__work"><OrderRow :order="line" :own="own" /></ul>
    <p v-if="order.note" class="mine__note"><bdi>{{ isolateFigures(noteOf(order, locale)) }}</bdi></p>
    <p class="mine__about"><bdi v-for="text in about" :key="text">{{ isolateFigures(text) }}</bdi></p>
    <div v-if="acts.length > 0 || lead !== null" class="mine__acts">
      <UiButton v-if="lead !== null" size="sm" variant="primary" :aria-label="`${t(`workforce.work.yours.act.${lead}`)}: ${title}`" @click="router.push(line.to)">{{ t(`workforce.work.yours.act.${lead}`) }}</UiButton>
      <UiButton v-for="(act, index) in first" :key="act" size="sm" :variant="index === 0 && lead === null ? 'primary' : 'secondary'" :loading="busy === `${act}-${order.id}`" :aria-label="`${word(`act.${act}`)}: ${title}`" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton>
      <details v-if="rest.length > 0"><summary>{{ word('act.more') }}</summary><div><UiButton v-for="act in rest" :key="act" size="sm" variant="ghost" :loading="busy === `${act}-${order.id}`" :aria-label="`${word(`act.${act}`)}: ${title}`" @click="$emit('act', act)">{{ word(`act.${act}`) }}</UiButton></div></details>
    </div>
  </li>
</template>

<style scoped>
.mine { display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4); border-radius: var(--radius-md); background: var(--surface); }
.mine__work { margin: 0; padding: 0; list-style: none; }
.mine__work :deep(.order) { padding-block: 0; }
.mine__note { max-width: 75ch; margin: 0; padding-inline-start: var(--space-3); border-inline-start: 3px solid var(--border-strong); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.mine__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.mine__acts { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); }
.mine__acts summary { display: inline-flex; align-items: center; min-height: 36px; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); cursor: pointer; }
.mine__acts details div { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block-start: var(--space-2); }
@media (pointer: coarse) { .mine__acts summary { min-height: 44px; } }
</style>
