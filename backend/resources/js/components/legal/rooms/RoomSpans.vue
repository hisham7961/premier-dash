<script setup>
/*
 * The rooms laid along the days: each from the day it opens to its last, with today through them all, so that it is seen who can
 * read our papers now and until when. What stands open is whole, what nobody released yet is hatched, what is over is quiet, and
 * each says in words what its band shows. In a narrow place the band lies under the words.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import Stretch from '../../marks/Stretch.vue';
import { companyOf } from '../../../lib/everyCompany.js';
import { daysBetween } from '../../../lib/legalDuty.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { hasDaysLeft } from '../../../lib/dataRoom.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    rooms: { type: Array, required: true },
    today: { type: String, required: true },
    /** `(room) => address` */
    open: { type: Function, required: true },
    /** `(room) => word` how it stands. */
    says: { type: Function, required: true },
    /** They are of several companies, and each names its own. */
    several: { type: Boolean, default: false },
});
const { t, locale } = useI18n();

const first = computed(() => [props.today, ...props.rooms.map(({ from }) => from)].sort()[0]);
const last = computed(() => [props.today, ...props.rooms.map(({ until }) => until)].sort().at(-1));
const whole = computed(() => Math.max(1, daysBetween(first.value, last.value)));
const at = (day) => (daysBetween(first.value, day) / whole.value) * 100;

const LOOKS = { open: ['full', 'sky'], not_begun: ['open', 'sky'], preparing: ['open', 'amber'], over: ['rest', 'graphite'], ended: ['rest', 'graphite'] };
const bands = computed(() => props.rooms.map((room) => {
    const [look, hue] = LOOKS[room.state] ?? LOOKS.over;
    return { room, look, hue, place: { insetInlineStart: `${at(room.from)}%`, inlineSize: `max(12px, ${at(room.until) - at(room.from)}%)` } };
}));
const day = (value) => formatDate(value, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <ol class="rooms">
    <li v-for="{ room, look, hue, place } in bands" :key="room.id" :class="{ 'is-past': look === 'rest' }">
      <div class="rooms__who">
        <router-link :to="open(room)" class="rooms__name"><bdi>{{ room.name }}</bdi></router-link>
        <span><bdi>{{ room.recipient }}</bdi></span>
        <span v-if="several"><bdi>{{ companyOf(room, locale) }}</bdi></span>
      </div>
      <div class="rooms__way" aria-hidden="true">
        <Stretch class="rooms__band" :look="look" :hue="hue" :style="place" />
        <i class="rooms__now" :style="{ insetInlineStart: `${at(today)}%` }" />
      </div>
      <dl class="rooms__facts">
        <div><dt class="sr-only">{{ t('legal.room.state') }}</dt><dd><b>{{ says(room) }}</b></dd></div>
        <div><dt>{{ t('legal.room.until') }}</dt><dd>{{ day(room.until) }} <DaysAway v-if="hasDaysLeft(room)" :on="room.until" :soon="3" /></dd></div>
        <div><dt>{{ t('legal.room.papers') }}</dt><dd>{{ number(room.papers) }}</dd></div>
        <div><dt>{{ t('legal.room.linksOpen') }}</dt><dd>{{ number(room.links_standing) }}</dd></div>
      </dl>
    </li>
  </ol>
</template>

<style scoped>
.rooms { container-type: inline-size; display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.rooms li { display: grid; gap: var(--space-2) var(--space-5); min-width: 0; }
.rooms__who { display: grid; align-content: center; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rooms__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.rooms__name:hover { text-decoration: underline; }
.rooms__way { position: relative; block-size: 44px; align-self: center; }
.rooms__band { position: absolute; inset-block: 6px; block-size: 32px; }
.rooms__now { position: absolute; inset-block: 0; inline-size: 4px; margin-inline-start: -2px; border-radius: var(--corner-pill); background: var(--signal-ink); box-shadow: 0 0 0 2px var(--fill-b); }
.rooms__facts { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rooms__facts > div { display: flex; gap: var(--space-1); }
.rooms__facts dt { color: var(--text-3); }
.rooms__facts dd { margin: 0; }
.rooms__facts b { font-weight: var(--weight-name); }
.is-past { color: var(--text-3); }
@container (min-width: 44rem) {
    .rooms li { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); }
    .rooms__who { grid-row: span 2; }
}
</style>
