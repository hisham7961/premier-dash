<script setup>
/*
 * What the tax settings of a company said about its registration before what they say now, a line each.
 *
 * A line may be a number that was put right and not a registration that ended. Nobody recorded which,
 * so the page that shows these says both.
 */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, company?, number, from, until, stated_by, replaced_at }`. */
    registrations: { type: Array, required: true },
});

const { t, locale } = useI18n();
const day = (on) => formatDate(on, locale.value);

const rows = computed(() => props.registrations.map((one) => ({
    key: one.key,
    name: one.company ?? null,
    about: [
        one.number ? t('legal.taxRegister.number', { number: asWritten(one.number) }) : t('legal.taxRegister.noNumber'),
        one.from && one.until ? formatDateRange(one.from, one.until, locale.value) : one.from && t('legal.taxRegister.since', { on: day(one.from) }),
        one.replaced_at && t(one.stated_by ? 'legal.taxRegister.before.by' : 'legal.taxRegister.before.replaced', { name: asWritten(one.stated_by), on: day(one.replaced_at) }),
    ],
})));
</script>

<template><RowList :rows="rows" /></template>
