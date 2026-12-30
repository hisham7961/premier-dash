<script setup>
/*
 * What was written down about this engagement, as the business reads it too. The days lead, with what the adviser did over the line and what
 * the business did about them under it, and the latest of each side in words. Below, each day faces the same two sides, and what happened
 * several times on one day is one line that opens on its times.
 */
import { computed, ref, watch } from 'vue';
import LoggedDays from '../../components/legal/portal/LoggedDays.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import { dayIn, formatDate, formatList, formatNumber, formatTime } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { logAbout, logSays } from '../../lib/advice.js';
import { glide } from '../../lib/motion.js';
import { myEngagement as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mine = useMyEngagement();
const asked = ref({ page: 1, per_page: 25 });
watch(mine.entityId, () => { asked.value = { ...asked.value, page: 1 }; }, { flush: 'sync' });
const log = mine.asks((entity, signal) => api.activity(entity, asked.value, signal), () => asked.value);

const SIDES = [['mine', 'orchid'], ['theirs', 'sky']];
const rows = computed(() => (log.data.value?.data ?? []).map((row) => ({
    ...row,
    side: row.by !== null && row.by === auth.user?.name ? 'mine' : 'theirs',
    day: dayIn(row.at),
    says: logSays(row, t),
    about: logAbout(row, { t, locale: locale.value }),
})));
/** The side of the adviser is one person. On the other it is somebody, or the platform by itself. */
const who = (row) => row.by ?? t('legal.frame.byItself');
const time = (row) => formatTime(row.at, locale.value);

/** The lines of a day by side. What is alike in all its words but the hour is one line with its hours. */
const days = computed(() => {
    const held = new Map();
    for (const row of rows.value) {
        if (!held.has(row.day)) held.set(row.day, { day: row.day, mine: [], theirs: [] });
        const side = held.get(row.day)[row.side];
        const same = side.find((one) => one.says === row.says && one.about === row.about && one.by === row.by);
        if (same) same.times.push(row); else side.push({ ...row, times: [row] });
    }

    return [...held.values()];
});
const counts = computed(() => days.value.map(({ day, ...sides }) => ({ day, ...Object.fromEntries(SIDES.map(([side]) => [side, sides[side].reduce((sum, { times }) => sum + times.length, 0)])) })));
const latest = computed(() => SIDES.map(([side, hue]) => ({ side, hue, row: rows.value.find((row) => row.side === side) })).filter(({ row }) => row));
const show = (day) => document.getElementById(`day-${day}`)?.scrollIntoView({ block: 'start', behavior: glide() });
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.log')" :mine="mine" :resource="log" form="lead">
    <NothingYet v-if="rows.length === 0" :text="t('legal.adviser.log.none')" :means="t('legal.portal.log')" />
    <template v-else>
      <Tile rank="lead" :title="t('legal.portal.logged.title')" :wide="12">
        <div class="lead">
          <div v-for="{ side, hue, row } in latest" :key="side" class="last" :class="[`last--${side}`, `hue-${hue}`]">
            <p class="last__side">{{ t(`legal.portal.sides.${side}`) }}</p>
            <p class="last__says">{{ row.says }}</p>
            <p v-if="row.about">{{ isolateFigures(row.about) }}</p>
            <p>{{ isolateFigures(formatDate(row.day, locale)) }}</p>
          </div>
          <LoggedDays :days="counts" :label="t('legal.portal.logged.title')" class="lead__days" @choose="show" />
        </div>
        <p class="kept">{{ t('legal.portal.log') }}</p>
      </Tile>

      <Tile :title="t('legal.portal.tabs.log')" :wide="12">
        <ol class="days">
          <li v-for="one in days" :id="`day-${one.day}`" :key="one.day" class="days__one">
            <h3>{{ isolateFigures(formatDate(one.day, locale)) }}</h3>
            <div v-for="[side, hue] in SIDES" :key="side" class="side" :class="`hue-${hue}`" role="group" :aria-label="t(`legal.portal.sides.${side}`)">
              <div v-for="row in one[side]" :key="row.id" class="line">
                <p class="line__says">{{ row.says }}</p>
                <p v-if="row.about">{{ isolateFigures(row.about) }}</p>
                <details v-if="row.times.length > 1" class="line__times">
                  <summary><bdi v-if="side === 'theirs'">{{ who(row) }}</bdi><span>{{ isolateFigures(tn('legal.portal.logged.times', row.times.length, { n: formatNumber(row.times.length, { locale }) })) }}</span></summary>
                  <p>{{ isolateFigures(formatList(row.times.map(time), locale)) }}</p>
                </details>
                <p v-else class="line__who"><bdi v-if="side === 'theirs'">{{ who(row) }}</bdi><bdi>{{ time(row) }}</bdi></p>
              </div>
            </div>
          </li>
        </ol>
        <TablePager v-if="log.data.value.meta.last_page > 1" :meta="log.data.value.meta" @page="asked = { ...asked, page: $event }" @per-page="asked = { page: 1, per_page: $event }" />
      </Tile>
    </template>
  </PortalFrame>
</template>

<style scoped>
.lead { container-type: inline-size; display: grid; gap: var(--space-4) var(--space-6); }
.lead p, .kept, .line p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.last .last__side { margin-block-end: var(--space-1); font-weight: var(--weight-name); color: var(--hue-ink); }
.last .last__says { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.kept { margin-block-start: var(--space-4); }
.days { container-type: inline-size; display: grid; margin: 0; padding: 0; list-style: none; }
.days__one { display: grid; gap: var(--space-3) var(--space-6); padding-block: var(--space-4); scroll-margin-block-start: var(--frame-bar); }
.days h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.side { display: grid; gap: var(--space-3); align-content: start; min-width: 0; }
.side:empty { display: none; }
.line { padding-inline-start: var(--space-3); border-inline-start: 3px solid var(--hue); }
.line .line__says { font-size: var(--type-2); color: var(--text); }
.line__who, .line__times summary { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.line__times summary { align-items: center; column-gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); cursor: pointer; }
.line__times summary span { font-weight: var(--weight-name); color: var(--text); }
@media (pointer: coarse) { .line__times summary { min-block-size: 44px; } }
@media (min-width: 900px) {
    .lead { grid-template-columns: minmax(0, 18rem) minmax(0, 1fr); align-items: start; }
    .lead__days { grid-area: 1 / 2 / span 2 / 3; }
    .last--theirs { align-self: end; }
}
@container (min-width: 720px) {
    .days__one { grid-template-columns: 9rem minmax(0, 2fr) minmax(0, 1fr); }
    .side { grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)); gap: var(--space-4) var(--space-5); }
    .side:empty { display: grid; }
}
</style>
