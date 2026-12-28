<script setup>
/*
 * How far the first complete reading of one Odoo account has come, what of it does not arrive and why,
 * and which alerts wait for it.
 *
 * An alert that is held back says nothing by itself, so a quiet list would read as a quiet business.
 */
import { computed } from 'vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import { formatDate, formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `first_reading` of `GET /admin/sync/status`. */
    reading: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const said = (pair) => (locale.value === 'ar' ? pair?.ar : pair?.en) ?? '';
const missing = computed(() => props.reading.missing ?? []);
/** What does not come by waiting for it, and what failed at least once and may still come. */
const inTheWay = computed(() => missing.value.filter((one) => one.state !== 'on_its_way' || one.failures > 0));
const toCome = computed(() => missing.value.filter((one) => one.state === 'on_its_way' && one.failures === 0));
const alerts = computed(() => (props.reading.waiting_alerts ?? []).map((alert) => (locale.value === 'ar' ? alert.name_ar : alert.name)));

const subtitle = computed(() => {
    const { state, arrived, datasets, ended_at: endedAt } = props.reading;

    if (state === 'not_begun') return t('admin.sync.first.notBegun');
    if (state === 'under_way') return t('admin.sync.first.underWay', { arrived, datasets });

    return tn('admin.sync.first.endedWithout', missing.value.length, { date: formatDate(endedAt, locale.value) });
});

</script>

<template>
    <Sheet v-if="reading.state !== 'ended' || missing.length" :title="t('admin.sync.first.title')"><SheetPart>
        <p class="line line--first">{{ subtitle }}</p>
        <progress
            v-if="reading.state === 'under_way'"
            class="bar"
            :max="reading.datasets"
            :value="reading.arrived"
            :aria-label="t('admin.sync.first.title')"
        />

        <ul v-if="inTheWay.length" class="rows">
            <li v-for="one in inTheWay" :key="one.dataset">
                <span class="rows__name">{{ said(one.name) }}</span>
                <span class="rows__state" :class="{ 'rows__state--bad': one.state !== 'on_its_way' }">{{ t(`admin.sync.first.${one.state}`, {}, one.state) }}</span>
                <p v-if="one.reason">{{ said(one.reason.title) }} {{ said(one.reason.fix) }}</p>
            </li>
        </ul>

        <p v-if="reading.state === 'under_way' && toCome.length" class="line">
            {{ t('admin.sync.first.toCome', { names: formatList(toCome.map((one) => said(one.name)), locale) }) }}
        </p>

        <template v-if="alerts.length">
            <p class="line line--head">{{ t('admin.sync.first.waiting') }}</p>
            <p class="line">{{ formatList(alerts, locale) }}</p>
            <p class="line line--muted">
                {{ t(reading.state === 'ended' ? 'admin.sync.first.waitingWithout' : 'admin.sync.first.waitingWhy') }}
            </p>
        </template>
    </SheetPart></Sheet>
</template>

<style scoped>
.bar { inline-size: 100%; }
.rows { list-style: none; margin: var(--space-2) 0 0; padding: 0; }
.rows li {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: var(--space-1) var(--space-3);
    padding-block: var(--space-2);
}
.rows__name { font-weight: 500; }
.rows p { flex-basis: 100%; margin: 0; font-size: var(--type-1); color: var(--text-3); max-inline-size: 72ch; }
.rows__state { font-size: var(--type-1); color: var(--text-3); }
.rows__state--bad { color: var(--critical); }
.line { margin: var(--space-2) 0 0; font-size: var(--type-1); max-inline-size: 90ch; }
.line--head { font-weight: 500; }
.line + .line { margin-block-start: var(--space-1); }
.line--muted { color: var(--text-3); }
.line.line--first { margin: 0 0 var(--space-2); font-size: var(--type-2); }
</style>
