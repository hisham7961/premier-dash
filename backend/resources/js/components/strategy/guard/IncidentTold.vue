<script setup>
/* Which guardian found it and what it watches, how often it was found, when it is over and how old the data are: what is asked once. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { guardianAt } from '../../../lib/strategy/guard.js';
import { isLive } from '../../../lib/strategy/incidents.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const facts = computed(() => {
    const one = props.incident;

    return [
        { key: 'guardian', label: word('guardian'), value: said(one.guardian_name), to: guardianAt(one.guardian), note: said(one.objective) },
        { key: 'holder', label: word('holder'), value: one.holder?.name ?? word('nobody'), sentence: one.holder === null, note: one.escalated_at ? word('escalated', { day: formatDate(one.escalated_at, locale.value) }) : null },
        { key: 'urgency', label: word('urgency'), value: said(one.urgency_said), sentence: true },
        { key: 'seen', label: word('seen'), value: tn('strategy.guard.incident.seenTimes', one.seen_times, { last: formatDate(one.last_seen_at, locale.value) }), sentence: true },
        { key: 'closes', label: word('closes'), value: ['settled', 'closed'].includes(one.state) ? null : said(one.closes), sentence: true },
        { key: 'data', label: word('dataAsOf'), value: one.data_as_of ? formatDateTime(one.data_as_of, locale.value) : t('strategy.parts.notKnown'), sentence: true },
        // Of one that is over the verdict stands beside what was found.
        { key: 'verdict', label: word('verdict'), value: one.verdict && isLive(one) ? t(`strategy.guard.verdicts.${one.verdict}`) : null, sentence: true },
    ];
});
</script>

<template>
  <FactList :facts="facts" />
</template>
