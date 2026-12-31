<script setup>
/*
 * Whether they are followed, why, and what may be decided about them. Joining two records is one of these acts. Where the matter is settled
 * its acts stand with the others at the head of the page (`shows="acts"`), and under it only what else is to be known (`shows="notes"`).
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import { formatFacts } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { labelOf, PARTY_TONES } from '../../../lib/strategy/rivals.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ rival: { type: Object, required: true }, shows: { type: String, default: 'all' }, menu: { type: Boolean, default: false } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.rivals.standing.${key}`, values);
const name = computed(() => inLocale(props.rival, 'name', locale.value));
const state = computed(() => props.rival.state.value);

const acts = computed(() => {
    if (!auth.can('strategy.evaluate_sources') || state.value === 'merged') return [];
    const twins = props.rival.may_be_the_same.map(({ id, name: called, domain }) => ({ value: id, label: formatFacts([called, domain], locale.value) }));

    return [
        state.value === 'confirmed' ? null : { key: 'confirm', label: word('confirm'), main: true },
        ['suggested', 'confirmed'].includes(state.value) ? { key: 'exclude', label: word('exclude'), title: word('excludeTitle', { name: name.value }), body: word('excludeNote'), reason: true } : null,
        state.value === 'suggested' ? { key: 'reject', label: word('reject'), title: word('rejectTitle', { name: name.value }), body: word('rejectNote'), reason: true, danger: true } : null,
        twins.length > 0 ? { key: 'merge', label: word('merge'), title: word('mergeTitle', { name: name.value }), body: word('mergeNote'), reason: true, danger: true, fields: [{ key: 'into', type: 'choice', label: word('into'), required: true, options: twins }] } : null,
    ].filter(Boolean);
});
/** Why they are followed is not said twice where it is the reason for their kind as well. */
const because = computed(() => (props.rival.state_because && !(props.shows === 'notes' && props.rival.state_because === props.rival.kind.said_because) ? props.rival.state_because : null));
const hasNotes = computed(() => because.value || props.rival.our_company || props.rival.may_be_the_same.length > 0);
const act = (decision, { reason, into }) => center.post(`/rivals/${props.rival.id}/decision`, { decision, ...(reason ? { because: reason } : {}), ...(into ? { into: Number(into) } : {}) });
</script>

<template>
  <DecisionBar v-if="shows === 'acts'" :acts="acts" :act="act" :menu="menu" @done="emit('done', $event)"><template v-if="$slots.more" #more><slot name="more" /></template></DecisionBar>
  <section v-else-if="shows === 'all' || hasNotes" class="stands">
    <StatusChip v-if="shows === 'all'" :tone="PARTY_TONES[state]" :label="labelOf(rival.state, locale)" />
    <p v-if="because"><bdi>{{ because }}</bdi></p>
    <p v-if="rival.our_company">{{ word('ourCompany', { name: inLocale(rival.our_company, 'name', locale) }) }}</p>
    <p v-if="rival.may_be_the_same.length > 0">
      {{ word('twins') }}
      <template v-for="(twin, at) in rival.may_be_the_same" :key="twin.id"><template v-if="at > 0">{{ locale === 'ar' ? '، ' : ', ' }}</template><OpenableLink :to="`/strategy/competitors/${twin.id}`"><bdi>{{ twin.name }}</bdi></OpenableLink></template>
    </p>
    <DecisionBar v-if="shows === 'all'" :acts="acts" :act="act" @done="emit('done', $event)" />
  </section>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
</style>
