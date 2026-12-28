<script setup>
/*
 * A meeting: when its notice went out, who was there, how much of the company they held, and whether
 * that was enough. Where no approved rule says how much is enough, that is what it says.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import PageSection from '../../PageSection.vue';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { percentage, textOf } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ meeting: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const facts = computed(() => {
    const { meeting } = props;

    return [
        { key: 'held', label: t('legal.decision.meeting.held'), value: meeting.held_on ? formatDate(meeting.held_on, locale.value) : null },
        { key: 'notice', label: t('legal.decision.meeting.notice'), value: meeting.notice_on ? `${formatDate(meeting.notice_on, locale.value)} (${tn('legal.decision.meeting.days', meeting.notice_days)})` : t('legal.record.none'), sentence: true },
        { key: 'share', label: t('legal.decision.meeting.represented'), value: percentage(meeting.represented.percentage) ?? textOf(meeting.represented.because, locale.value) ?? t('legal.decision.meeting.notKnown') },
        // The answer, and beneath it why there is none where there is none.
        { key: 'quorum', label: t('legal.decision.meeting.quorum'), value: textOf(meeting.quorum, locale.value), note: textOf(meeting.quorum.because, locale.value), sentence: true },
        { key: 'in-time', label: t('legal.decision.meeting.inTime'), value: textOf(meeting.notice, locale.value), note: textOf(meeting.notice.because, locale.value), sentence: true },
    ];
});

const present = computed(() => props.meeting.attendance.map((one, at) => ({
    key: at,
    name: one.name ?? (one.holding?.masked ? t('legal.record.nameWithheld') : one.holding?.value.name),
    share: percentage(one.percentage),
    by: one.represented_by ? t('legal.decision.representedBy', { who: nameIn(one.represented_by) }) : null,
})));
</script>

<template>
  <PageSection :title="t('legal.decision.meeting.title')">
    <div class="meeting">
      <FactList :facts="facts" />
      <h3 class="meeting__title">{{ t('legal.decision.meeting.present') }}</h3>
      <ul v-if="present.length > 0" class="meeting__who">
        <li v-for="one in present" :key="one.key">
          <span><bdi>{{ one.name }}</bdi><span v-if="one.by" class="meeting__by">{{ one.by }}</span></span>
          <span v-if="one.share" class="num">{{ isolateFigures(one.share) }}</span>
        </li>
      </ul>
      <p v-else class="meeting__by">{{ t('legal.record.none') }}</p>
    </div>
  </PageSection>
</template>

<style scoped>
.meeting { padding: var(--space-2) var(--space-4) var(--space-3); background: var(--surface); border-radius: var(--radius-lg); }
.meeting__title { margin: var(--space-3) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.meeting__who { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.meeting__who li { display: flex; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-2); }
.meeting__who li + li { border-block-start: 1px solid var(--border); }
.meeting__by { display: block; margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
