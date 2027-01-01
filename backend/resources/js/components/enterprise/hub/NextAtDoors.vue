<script setup>
/*
 * What keeps messages from coming, or from being worked off: the first of it, with the step that ends it. On lime where
 * this reader can take the step here, in the hue of its matter where it is taken at the provider or by somebody else.
 * The others stand under it, each on a line with its share of the height, and can be pressed where something can be done.
 * Where nothing is in the way it says of each source when its last message came, the newest first.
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
const lasts = computed(() => props.doors.map(({ source, hook }) => ({ key: source.id, name: source.name, at: hook?.last_at })).filter((one) => one.at).sort((one, other) => (one.at < other.at ? 1 : -1)));
const look = computed(() => (first.value === null ? { hue: 'teal' } : first.value.isYours ?? Boolean(first.value.act) ? onSignal(true) : { hue: first.value.hue }));
</script>

<template>
  <Tile v-if="first || lasts.length > 0" v-bind="look" class="next" :title="word(first ? 'next.title' : 'last')" :wide="12" :grips="grips">
    <template v-if="first">
      <p v-if="first.n" class="next__n"><FigureText :value="first.n" kind="count" /></p>
      <p class="next__says" :class="{ 'next__says--under': first.n }">{{ isolateFigures(first.says) }}</p>
      <p v-if="first.note" class="next__note">{{ isolateFigures(first.note) }}</p>
      <div v-if="first.act" class="next__acts"><UiButton :variant="(first.isYours ?? true) ? 'primary' : 'secondary'" :aria-label="first.act.title ?? null" @click="first.act.run">{{ first.act.label }}</UiButton></div>
      <ul v-if="matters.length > 1" class="next__others">
        <li v-for="one in matters.slice(1)" :key="one.key">
          <button v-if="one.act" type="button" class="next__other" @click="one.act.run()"><b v-if="one.n" class="num">{{ one.n }}</b><span>{{ isolateFigures(one.says) }}</span></button>
          <span v-else class="next__other"><b v-if="one.n" class="num">{{ one.n }}</b><span>{{ isolateFigures(one.says) }}</span></span>
        </li>
      </ul>
    </template>
    <ul v-else class="next__others next__others--lasts">
      <li v-for="one in lasts" :key="one.key"><b>{{ isolateFigures(formatDateTime(one.at, locale)) }}</b><bdi>{{ one.name }}</bdi></li>
    </ul>
  </Tile>
</template>

<style scoped>
.next p { margin: 0; }
.next__n { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.next__says { margin-block-start: var(--space-2); max-inline-size: 24ch; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next__says--under { font-size: var(--type-3); }
.next p.next__note { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.next__acts { margin-block-start: var(--space-4); }
.next__others { flex: 1 1 auto; display: grid; grid-auto-rows: minmax(min-content, 1fr); margin: var(--space-5) 0 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next__others li { display: flex; align-items: center; padding-block: var(--space-3); border-block-start: 1px solid color-mix(in srgb, currentColor 26%, transparent); overflow-wrap: anywhere; }
.next__other { display: inline-flex; align-items: baseline; gap: var(--space-2); min-block-size: 32px; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; }
button.next__other { cursor: pointer; }
button.next__other:hover span { text-decoration: underline; }
.next__others b { font-size: var(--type-4); font-weight: var(--weight-figure); }
.next__others--lasts { margin-block-start: 0; }
.next__others--lasts li { flex-direction: column; align-items: flex-start; justify-content: center; gap: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); }
.next__others--lasts li:first-child { border-block-start: 0; }
.next__others--lasts b { font-size: var(--type-3); font-weight: var(--weight-lead); }
</style>
