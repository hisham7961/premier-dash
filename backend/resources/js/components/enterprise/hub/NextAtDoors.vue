<script setup>
/*
 * What keeps messages from coming, or from being worked off: the first of it, with the step that ends it. On lime where
 * this reader can take the step here, in the hue of its matter where it is taken at the provider or by somebody else.
 * Where nothing is in the way it says when a message last came.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    doors: { type: Array, required: true },
    days: { type: Number, required: true },
    /** How many messages of those that were read are set aside, and whether this reader may have them worked off. */
    aside: { type: Number, default: 0 },
    mayAgain: Boolean,
    actsOf: { type: Function, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['aside']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.hub.messages.${key}`, values);
const actOf = (door, key) => props.actsOf(door).find((one) => one.key === key) ?? null;

const matters = computed(() => {
    const waits = props.doors.find(({ hook }) => hook?.state.code === 'waits');
    const away = props.doors.reduce((sum, { hook }) => sum + (hook?.refused ?? []).reduce((all, { times }) => all + times, 0), 0);
    const quiet = props.doors.find(({ hook }) => hook?.is_quiet);
    const could = props.doors.find(({ may }) => may.includes('make'));

    return [
        waits ? { key: 'waits', says: word('next.waits', { source: asWritten(waits.source.name) }), note: word('next.waitsNote'), act: actOf(waits, 'secret'), hue: 'amber' } : null,
        props.aside > 0 ? { key: 'aside', n: props.aside, says: tn('enterprise.hub.messages.next.aside', props.aside), act: { label: t('enterprise.hub.health.showAside'), run: () => emit('aside') }, isYours: props.mayAgain, hue: 'coral' } : null,
        away > 0 ? { key: 'away', n: away, says: tn('enterprise.hub.messages.next.away', away), note: word('next.awayNote', { n: props.days }), hue: 'amber' } : null,
        quiet ? { key: 'quiet', says: word('next.quiet', { source: asWritten(quiet.source.name) }), hue: 'amber' } : null,
        could ? { key: 'could', says: word('next.could', { source: asWritten(could.source.name) }), note: word('next.couldNote'), act: actOf(could, 'make'), hue: 'graphite' } : null,
    ].filter(Boolean);
});
const first = computed(() => matters.value[0] ?? null);
const last = computed(() => props.doors.map(({ source, hook }) => ({ name: source.name, at: hook?.last_at })).filter((one) => one.at).sort((one, other) => (one.at < other.at ? 1 : -1))[0] ?? null);
const look = computed(() => (first.value === null ? { hue: 'teal' } : first.value.isYours ?? Boolean(first.value.act) ? onSignal(true) : { hue: first.value.hue }));
</script>

<template>
  <Tile v-if="first || last" v-bind="look" class="next" :title="word(first ? 'next.title' : 'last')" :wide="12" :grips="grips">
    <template v-if="first">
      <p v-if="first.n" class="next__n"><FigureText :value="first.n" kind="count" /></p>
      <p class="next__says" :class="{ 'next__says--under': first.n }">{{ isolateFigures(first.says) }}</p>
      <p v-if="first.note" class="next__note">{{ isolateFigures(first.note) }}</p>
      <div v-if="first.act" class="next__acts"><UiButton :variant="(first.isYours ?? true) ? 'primary' : 'secondary'" :aria-label="first.act.title ?? null" @click="first.act.run">{{ first.act.label }}</UiButton></div>
      <ul v-if="matters.length > 1" class="next__others">
        <li v-for="one in matters.slice(1)" :key="one.key"><b v-if="one.n" class="num">{{ one.n }}</b><span>{{ isolateFigures(one.says) }}</span></li>
      </ul>
    </template>
    <template v-else><p class="next__says">{{ isolateFigures(formatDateTime(last.at, locale)) }}</p><p class="next__note"><bdi>{{ last.name }}</bdi></p></template>
  </Tile>
</template>

<style scoped>
.next p { margin: 0; }
.next__n { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.next__says { margin-block-start: var(--space-2); max-inline-size: 24ch; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next__says--under { font-size: var(--type-3); }
.next p.next__note { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.next__acts { margin-block-start: var(--space-4); }
.next__others { display: grid; gap: var(--space-2); margin: auto 0 0; padding: var(--space-5) 0 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.next__others li { display: flex; align-items: baseline; gap: var(--space-2); }
.next__others b { font-size: var(--type-3); font-weight: var(--weight-figure); }
</style>
