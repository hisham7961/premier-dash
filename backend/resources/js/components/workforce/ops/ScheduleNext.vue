<script setup>
/* When a schedule comes next, on the hue of how it stands; or what keeps it from coming, since when and why, with the one act that brings it on where this reader may do it. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import WaysOut from '../shared/WaysOut.vue';
import { formatBucket, formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nextOf, partsOf } from '../../../lib/workforce/alongTheDay.js';
import { onSignal } from '../../../lib/signal.js';
import { standsAs, todayIn, whyOf } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    schedule: { type: Object, required: true },
    opening: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['act']);

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
const stands = computed(() => standsAs(props.schedule));
const act = computed(() => ['turn_on', 'go_on'].find((one) => props.schedule.may.includes(one)) ?? null);
const isDue = computed(() => nextOf([props.schedule]).due.length > 0);
const ground = computed(() => {
    if (act.value) return onSignal(true);

    return { hue: { on: isDue.value ? 'amber' : 'sky', paused: 'amber', stopped: 'coral' }[stands.value] ?? 'graphite' };
});
const title = computed(() => (stands.value !== 'on' ? t(`workforce.parts.states.schedule.${stands.value}`) : isDue.value ? t('workforce.ops.health.dueOne') : word('next')));
const next = computed(() => {
    if (!props.schedule.next_there) return null;
    const { day, hour } = partsOf(props.schedule.next_there);

    return { hour, weekday: new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(`${day}T00:00:00Z`)), date: day === todayIn(props.schedule.zone) ? t('workforce.ops.day.today') : formatBucket(day, 'day', locale.value, { long: true }) };
});
const why = computed(() => whyOf(props.schedule, locale.value));
</script>

<template>
  <Tile v-bind="ground" :title="title" :grips="grips">
    <div class="next">
      <template v-if="next">
        <p class="next__hour num">{{ next.hour }}</p>
        <p class="next__day">{{ next.weekday }}<span>{{ isolateFigures(next.date) }}</span></p>
      </template>
      <p v-if="why" class="next__why" :class="{ 'is-first': !next }">{{ isolateFigures(why) }}</p>
      <p v-if="schedule.paused?.since">{{ isolateFigures(word('pausedSince', { when: formatDateTime(schedule.paused.since, locale, schedule.zone) })) }}</p>
      <WaysOut :ways="schedule.ways" />
      <template v-if="act">
        <p>{{ t(`workforce.ops.acts.${act}Body`) }}</p>
        <UiButton class="next__act" variant="primary" :loading="opening === `${act} ${schedule.id}`" @click="$emit('act', act)">{{ t(`workforce.ops.acts.${act}`) }}</UiButton>
      </template>
      <p v-else-if="!next && !why">{{ word('noTime', { state: t(`workforce.parts.states.schedule.${stands}`) }) }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.next { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-3); }
.next p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.next .next__hour { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.next .next__day { display: grid; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.next__day span { font-size: var(--type-2); font-weight: var(--weight-text); }
.next .next__why.is-first { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.next__act { margin-block-start: auto; }
</style>
