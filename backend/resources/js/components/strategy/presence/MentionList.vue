<script setup>
/* The pages that name us, those with something to ask first. */
import { computed } from 'vue';
import PresenceList from './PresenceList.vue';
import RowList from '../../legal/RowList.vue';
import { ISSUES, MENTION_KINDS, NATURE_TONES, calledOf, dayOf, figureOf, labelOf, ratingOf } from '../../../lib/strategy/presence.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    list: { type: Object, required: true },
    /** `(id) => address` of one of them. */
    to: { type: Function, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.mentions.${key}`, values);
const any = { value: '', label: t('strategy.presence.any') };
const filters = computed(() => [
    { key: 'state', label: t('strategy.presence.state'), options: [any, ...['open', 'looked_at', 'set_aside'].map((value) => ({ value, label: word(value) }))] },
    { key: 'issue', label: word('issue'), options: [any, { value: 'any', label: word('anyIssue') }, { value: 'none', label: word('noIssue') }, ...ISSUES.map((value) => ({ value, label: word(`issues.${value}`) }))] },
    { key: 'kind', label: t('strategy.presence.kind'), more: true, options: [any, ...MENTION_KINDS.map((value) => ({ value, label: word(`kinds.${value}`) }))] },
]);
const rows = computed(() => props.list.rows.value.map((one) => {
    const names = calledOf(one.names, props.list.meta.value?.called, locale.value);

    return {
        key: one.id, name: one.title ?? one.host, to: props.to(one.id), state: labelOf(one.nature, locale.value), tone: NATURE_TONES[one.nature.value],
        about: [
            [labelOf(one.kind, locale.value), one.title ? one.host : null].filter(Boolean).join('. '),
            one.issue ? `${labelOf(one.issue, locale.value)}. ${labelOf(one.strength, locale.value)}` : null,
            ratingOf(one.rating, { t, tn, locale: locale.value }),
            one.price ? word('price', { price: figureOf({ value: one.price.amount, currency: one.price.currency }, locale.value) }) : null,
            names.length > 0 ? t('strategy.presence.called', { names: formatList(names, locale.value) }) : null,
            one.state.value === 'open' ? t('strategy.presence.seenOnce', { day: dayOf(one.last_seen_on, locale.value) }) : labelOf(one.state, locale.value),
        ],
    };
}));
</script>

<template>
  <PresenceList :title="word('title')" :list="list" :filters="filters" :search="{ key: 'words', label: t('strategy.presence.words') }" :none="word('none')" :none-so="t('strategy.presence.findings.noneSo')">
    <RowList :rows="rows" />
  </PresenceList>
</template>
