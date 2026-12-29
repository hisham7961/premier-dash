<script setup>
/* The pages that name us, those with something to ask first. */
import { computed } from 'vue';
import PresenceList from './PresenceList.vue';
import RowsByKind from '../RowsByKind.vue';
import { formatList } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { ISSUES, MENTION_KINDS, calledOf, dayOf, figureOf, labelOf, ratingOf } from '../../../lib/strategy/presence.js';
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
const rowOf = (one) => {
    const names = calledOf(one.names, props.list.meta.value?.called, locale.value);

    return {
        key: one.id, name: one.title ?? one.host, to: props.to(one.id),
        about: [
            one.issue ? { text: `${labelOf(one.issue, locale.value)}. ${labelOf(one.strength, locale.value)}` } : null,
            [ratingOf(one.rating, { t, tn, locale: locale.value }), one.price ? word('price', { price: figureOf({ value: one.price.amount, currency: one.price.currency }, locale.value) }) : null, names.length > 0 ? t('strategy.presence.called', { names: formatList(names, locale.value) }) : null].filter(Boolean).join('. '),
            [inOneLine([labelOf(one.kind, locale.value), one.title ? one.host : null], locale.value), t('strategy.presence.seenOnce', { day: dayOf(one.last_seen_on, locale.value) }), one.state.value === 'open' ? null : labelOf(one.state, locale.value)].filter(Boolean).join('. '),
        ],
    };
};
const HUES = { possible_issue: 'amber', question: 'sky', fact: 'teal' };
/** What kind of statement it is stands once, at the head of its own: something to look into before what is only so. */
const kinds = computed(() => ['possible_issue', 'question', 'fact'].map((value) => {
    const some = props.list.rows.value.filter(({ nature }) => nature.value === value);

    return { key: value, name: some.length > 0 ? labelOf(some[0].nature, locale.value) : '', hue: HUES[value], open: value === 'question', rows: some.map(rowOf) };
}));
</script>

<template>
  <PresenceList :title="word('title')" :list="list" :filters="filters" :search="{ key: 'words', label: t('strategy.presence.words') }" :none="word('none')" :none-so="t('strategy.presence.findings.noneSo')">
    <RowsByKind lanes :kinds="kinds" />
  </PresenceList>
</template>
