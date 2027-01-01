<script setup>
/*
 * Every version of a law along the days it covers: whole where it applies, hatched where it is being prepared, an outline where another took
 * its place. Pressing one opens it under the drawing.
 */
import { computed } from 'vue';
import HoldsAlong from '../advisors/HoldsAlong.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { dayOn } from '../../../lib/format.js';
import { daysCovered } from '../../../lib/legalSources.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    versions: { type: Array, required: true },
    /** The one that is open on the page. */
    shown: { type: Number, default: null },
    /** `(version) => address` of the page with that version open. Without it the list is only read. */
    addressOf: { type: Function, default: null },
});
const { t, tn, locale } = useI18n();
const isOver = (one) => Boolean(one.withdrawn_at || one.superseded_by_id || one.status === 'superseded');
/** One that another replaced covers nothing past the day the other begins, though its own law named no last day. */
const endOf = (one) => one.effective_to ?? (one.withdrawn_at ? dayOn(one.withdrawn_at) : null) ?? props.versions.find(({ id }) => id === one.superseded_by_id)?.effective_from ?? null;
const items = computed(() => props.versions.map((one) => ({
    key: one.id,
    name: asWritten(one.version_label),
    to: props.addressOf?.(one) ?? null,
    isOpen: props.addressOf !== null && one.id === props.shown,
    under: inOneLine([
        one.rule_versions_count > 0 ? tn('legal.law.rules', one.rule_versions_count) : t('legal.law.noRulesInIt'),
        one.id !== props.shown && one.path?.next && said(one.path.next, locale.value),
    ], ' '),
    from: one.effective_from,
    until: isOver(one) ? endOf(one) ?? today() : one.effective_to,
    looks: one.is_active ? 'standing' : isOver(one) ? 'over' : 'not_begun',
    says: one.withdrawn_at ? t('legal.law.withdrawn') : said(one.worded, locale.value),
    days: one.effective_from ? daysCovered(one.effective_from, one.effective_to, { t, locale: locale.value }) : t('legal.law.noDay'),
})));
</script>

<template><HoldsAlong :items="items" :today="today()" :label="t('legal.source.versions')" hue="teal" brief /></template>
