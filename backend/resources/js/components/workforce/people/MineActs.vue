<script setup>
/* What can be done right here with a piece of work that is mine: where it leads first, then its acts, the less usual ones behind one press. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOffice } from '../../../lib/workforce/filters.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    order: { type: Object, required: true },
    /** Of `useWorkActs().offered`. */
    acts: { type: Array, required: true },
    busy: { type: String, default: null },
    /** What the reader has to come to on the page of the work, in a word: `to_review`. It leads there and stands before every act. */
    leads: { type: String, default: null },
    /** The one that comes first: what it asks is the act of the page. */
    prime: { type: Boolean, default: false },
});
defineEmits(['act']);

/** The first shows what can be done at once; a row under it its one act, and the others behind a press. */
const few = computed(() => (props.prime ? 3 : lead.value !== null ? 0 : 1));
const opens = useOpenable();
const router = useRouter();
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.act.${key}`);
const to = computed(() => inOffice(props.order.to, props.order.office.id));
/** A page this reader may not open is no act of theirs. */
const lead = computed(() => (props.leads !== null && opens(to.value) !== null ? props.leads : null));
const [first, rest] = [computed(() => props.acts.slice(0, few.value)), computed(() => props.acts.slice(few.value))];
const title = computed(() => asWritten(inLocale(props.order, 'title', locale.value) ?? ''));
</script>

<template>
  <div v-if="acts.length > 0 || lead !== null" class="acts">
    <UiButton v-if="lead !== null" :size="prime ? 'md' : 'sm'" :variant="prime ? 'primary' : 'secondary'" :aria-label="`${t(`workforce.work.yours.act.${lead}`)}: ${title}`" @click="router.push(to)">{{ t(`workforce.work.yours.act.${lead}`) }}</UiButton>
    <UiButton v-for="(act, index) in first" :key="act" :size="prime ? 'md' : 'sm'" :variant="prime && index === 0 && lead === null ? 'primary' : 'secondary'" :loading="busy === `${act}-${order.id}`" :aria-label="`${word(act)}: ${title}`" @click="$emit('act', act)">{{ word(act) }}</UiButton>
    <details v-if="rest.length > 0"><summary>{{ word('more') }}</summary><div><UiButton v-for="act in rest" :key="act" size="sm" variant="ghost" :loading="busy === `${act}-${order.id}`" :aria-label="`${word(act)}: ${title}`" @click="$emit('act', act)">{{ word(act) }}</UiButton></div></details>
  </div>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); }
.acts summary { display: inline-flex; align-items: center; min-height: 36px; padding-inline: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); cursor: pointer; }
.acts details div { display: flex; flex-wrap: wrap; gap: var(--space-2); padding-block-start: var(--space-2); }
@media (pointer: coarse) { .acts summary { min-height: 44px; } }
</style>
