<script setup>
/*
 * How one source is read, as one lane of days: it begins on the day of the last reading and is solid up to today; the day the next
 * reading is due stands on it as a post, so a reading that is late runs past it. A source that was never read is hatched from end
 * to end, because nothing happened; one that nobody watches has no post.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { dayOn, formatDateTime } from '../../../lib/format.js';
import { daysBetween } from '../../../lib/legalDuty.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ source: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const read = computed(() => props.source.last_succeeded_at ?? null);
const age = computed(() => (read.value ? Math.max(0, daysBetween(dayOn(read.value), today())) : null));
const every = computed(() => props.source.staleness_days ?? null);
/** As many days as the lane holds: a little more than the later of today and the day that is due. */
const most = computed(() => Math.max(7, age.value ?? 0, every.value ?? 0) * 1.12);
const share = (days) => `${Math.min(100, (days / most.value) * 100)}%`;
const isLate = computed(() => ['overdue', 'out_of_reach', 'withdrawn'].includes(props.source.health.code));
</script>

<template>
  <figure class="lane" :class="{ 'is-late': isLate }">
    <div class="lane__way" aria-hidden="true">
      <i v-if="age === null" class="lane__never hatched" />
      <i v-else class="lane__age" :style="{ inlineSize: `max(36px, ${share(age)})` }" />
      <i v-if="every !== null && age !== null" class="lane__due" :style="{ insetInlineStart: share(every) }" />
    </div>
    <figcaption>
      <dl class="lane__says">
        <div><dt>{{ t('legal.source.lastRead') }}</dt><dd><bdi>{{ source.last_checked_at ? formatDateTime(source.last_checked_at, locale) : t('legal.source.never') }}</bdi></dd></div>
        <div><dt>{{ t('legal.source.often') }}</dt><dd>{{ isolateFigures(every ? tn('legal.source.everyDays', every) : t('legal.source.everyUnset')) }}</dd></div>
      </dl>
    </figcaption>
  </figure>
</template>

<style scoped>
.lane { display: grid; gap: var(--space-3); margin: 0; }
.lane__way { position: relative; block-size: 36px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.lane__way i { position: absolute; inset-block: 0; border-radius: var(--corner-pill); }
.lane__age { inset-inline-start: 0; background: var(--sky); }
.is-late .lane__age { background: var(--coral); }
.lane__never { inset-inline: 0; }
.lane__way .lane__due { inset-block: -6px; inline-size: 3px; border-radius: var(--corner-mark); background: var(--text); }
.lane__says { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-6); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lane__says dt { color: var(--text-2); }
.lane__says dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.lane__says div:last-child { text-align: end; }
</style>
