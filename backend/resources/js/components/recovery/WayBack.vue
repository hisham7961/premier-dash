<script setup>
/*
 * One recovery along its hours: when it was opened, from when its link opens anything, and by when it has to be done. What is held is
 * hatched, for nobody gets in then and whose account it is can still stop it; what runs is a current. A second person who has not agreed
 * yet holds it all. The day it is now stands on the line as long as the recovery does. Time runs from left to right in both languages.
 *
 *     <WayBack :recovery="row" />        `{ state, is_open, opened_at, usable_from, stands_until, ended_at }` as the server gives it
 */
import { computed } from 'vue';
import { formatDateTime } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    recovery: { type: Object, required: true },
    /** Nothing it had made opens anything any more, so nothing is said of when that would. */
    gone: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const time = (moment) => (moment ? new Date(moment).getTime() : null);

const at = computed(() => {
    const { opened_at: opened, usable_from: from, stands_until: until, ended_at: ended, is_open: isOpen, state } = props.recovery;
    const [start, end] = [time(opened), time(isOpen ? until : ended ?? until)];
    const place = (moment) => Math.min(100, Math.max(0, ((moment - start) / Math.max(1, end - start)) * 100));
    const now = Date.now();

    return {
        from: from ? place(time(from)) : 0,
        now: isOpen && now > start && now < end ? place(now) : null,
        runs: isOpen ? !props.gone && state?.code !== 'waiting' : state?.code === 'finished',
    };
});
const points = computed(() => {
    const { opened_at: opened, usable_from: from, stands_until: until, ended_at: ended, is_open: isOpen, state } = props.recovery;

    return [
        { key: 'opened', name: t('recovery.openedAt'), at: opened },
        isOpen && !props.gone ? { key: 'from', name: t('recovery.worksFrom'), at: from } : null,
        isOpen ? { key: 'until', name: t(state?.code === 'waiting' ? 'recovery.one.agreeBy' : 'recovery.one.standsUntil'), at: until } : { key: 'ended', name: t('recovery.ended'), at: ended },
    ].filter((one) => one?.at);
});
</script>

<template>
  <div class="back">
    <div class="back__line" aria-hidden="true">
      <i class="back__held" :style="{ inlineSize: at.runs ? `${at.from}%` : '100%' }" />
      <i v-if="at.runs" class="back__runs" :style="{ insetInlineStart: `${at.from}%` }" />
      <i v-if="at.from > 0 && at.from < 100" class="back__gate" :style="{ insetInlineStart: `${at.from}%` }" />
      <b v-if="at.now !== null" class="back__now" :style="{ insetInlineStart: `${at.now}%` }" />
    </div>
    <dl class="back__points">
      <div v-for="one in points" :key="one.key"><dt>{{ one.name }}</dt><dd class="datetime"><bdi>{{ formatDateTime(one.at, locale) }}</bdi></dd></div>
    </dl>
  </div>
</template>

<style scoped>
.back { display: grid; gap: var(--space-3); }
/* Time runs from left to right in both languages, and what is written under it stands in the same order. */
.back__line { position: relative; direction: ltr; block-size: 26px; }
.back__held, .back__runs { position: absolute; inset-block: 0; border-radius: var(--corner-pill); }
.back__held { box-sizing: border-box; inset-inline-start: 0; border: 1.5px dashed var(--edge); background: repeating-linear-gradient(45deg, var(--body) 0 2px, transparent 2px 9px); }
.back__runs { inset-inline-end: 0; background: linear-gradient(to right, var(--teal-hue), var(--aqua-hue)); }
.back__gate { position: absolute; inset-block: -6px; --thick: 8px; inline-size: var(--thick); margin-inline-start: calc(var(--thick) / -2); border-radius: var(--corner-pill); background: var(--text); }
.back__now { position: absolute; inset-block-start: 50%; --round: 18px; inline-size: var(--round); block-size: var(--round); margin: calc(var(--round) / -2); border-radius: var(--corner-pill); background: var(--now); box-shadow: 0 0 0 5px color-mix(in srgb, var(--now) 30%, transparent); }
.back__points { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-4); direction: ltr; margin: 0; }
.back__points div { direction: initial; min-inline-size: 0; }
html[dir='rtl'] .back__points div { direction: rtl; }
.back__points dt { color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.back__points dd { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); }
/* Under each other they are read as lines of the page, from the side the page is read from. */
@media (max-width: 640px) { .back__points { display: grid; } html[dir='rtl'] .back__points { direction: rtl; } }
</style>
