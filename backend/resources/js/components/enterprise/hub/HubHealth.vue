<script setup>
/*
 * Is what comes in worked off? Where a person is needed it says for what and leads to it: on lime where the reader may play
 * again, in the hue of its matter where somebody else has to. While all of it runs it is one teal line.
 */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ state, minutes, turned_away, aside, held_back }`, as the server tells it. */
    health: { type: Object, required: true },
    /** The same over every company, for whoever runs the center. */
    everywhere: { type: Object, default: null },
    /** Of whom it is told, where that is more than the company in view: then nothing of one company is led to. */
    of: { type: String, default: null },
    mayAgain: Boolean,
    /** Where the messages stand that are turned away. */
    messages: { type: Object, default: null },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['show']);
const { t, tn } = useI18n();
const word = (key, values) => t(`enterprise.hub.health.${key}`, values);
const labelOf = (one) => (one.state === 'aside' ? tn('enterprise.hub.health.aside', one.aside) : word(one.state, { n: one.minutes }));
const restOf = (one) => [one.state !== 'turned_away' && one.turned_away > 0 ? word('turned_away') : null, one.state === 'behind' && one.aside > 0 ? tn('enterprise.hub.health.aside', one.aside) : null, one.held_back > 0 ? tn('enterprise.hub.health.held', one.held_back) : null].filter(Boolean);
const look = computed(() => ({ fine: { hue: 'teal' }, nothing_yet: {}, behind: { hue: 'coral' }, turned_away: { hue: 'amber' } })[props.health.state] ?? (props.mayAgain ? onSignal(true) : { hue: 'amber' }));
const said = (one) => [labelOf(one), ...restOf(one)].join(' ');
const everywhereSays = computed(() => (said(props.everywhere) === said(props.health) ? word('same') : isolateFigures(`${word('everywhere')}: ${said(props.everywhere)}`)));
/** What a list of those alone can be asked for. */
const ways = computed(() => (props.of ? [] : [props.health.aside > 0 ? { key: 'set_aside', name: word('showAside') } : null, props.health.held_back > 0 ? { key: 'held_back', name: word('showHeld') } : null]).filter(Boolean));
</script>

<template>
  <Tile v-bind="look" class="health" :title="of ?? word('title')" :wide="12" :grips="grips">
    <p class="health__says">{{ isolateFigures(labelOf(health)) }}</p>
    <p v-for="one in restOf(health)" :key="one" class="health__rest">{{ isolateFigures(one) }}</p>
    <p v-if="everywhere" class="health__rest">{{ everywhereSays }}</p>
    <div v-if="ways.length > 0 || (health.turned_away > 0 && messages)" class="health__acts">
      <UiButton v-for="(one, at) in ways" :key="one.key" size="sm" :variant="at === 0 && health.state === 'aside' ? 'primary' : 'secondary'" @click="emit('show', one.key)">{{ one.name }}</UiButton>
      <UiButton v-if="health.turned_away > 0 && messages" size="sm" variant="secondary" :to="messages">{{ word('showDoors') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.health p { margin: 0; }
.health__says { margin-block-start: var(--space-2); max-inline-size: 24ch; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.health__rest { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.health__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
