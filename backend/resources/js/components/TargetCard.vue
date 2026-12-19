<script setup>
/*
 * Target against achievement, with the pace reading that matters more than the raw percent:
 * 50% of a monthly target on day 13 of 31 is ahead, not behind, and the card says so.
 */
import { computed } from 'vue';
import UiCard from './UiCard.vue';
import MoneyText from './MoneyText.vue';
import ProgressBar from './ProgressBar.vue';
import StatusChip from './StatusChip.vue';
import { formatPercent, decimalSign } from '../lib/money.js';
import { isAvailable, unavailableText } from '../lib/metric.js';
import { useI18n } from '../i18n/index.js';
import { isolateFigures } from './figureText.js';

const props = defineProps({
    target: { type: Object, default: null },
    canManage: { type: Boolean, default: false },
});
defineEmits(['edit']);

const { t, tn, locale } = useI18n();

const hasTarget = computed(() => isAvailable(props.target?.target));

/*
 * A target can be set and its achievement still be unmeasurable — a missing exchange rate on a
 * multi-currency scope, a dataset never read from Odoo. This card used to answer that with
 * `?? '0'`, which drew an empty bar and a chip reading 0.00%: a reader looking at a target they
 * are in fact meeting would see a flat failure, and nothing on the card said the figure was
 * absent rather than nil. The target itself is real and still worth showing, so the card shows
 * it and states why the progress against it cannot be drawn.
 */
const hasProgress = computed(() => isAvailable(props.target?.percent));
const percent = computed(() => props.target?.percent?.value ?? '0');
const whyNoProgress = computed(() => unavailableText(props.target?.percent, t, locale.value));

const tone = computed(() => {
    const pace = props.target?.pace?.value;
    if (pace === null || pace === undefined) return 'brand';
    const sign = decimalSign(String(Number(pace) - 100));
    if (sign >= 0) return 'positive';
    return Number(pace) >= 80 ? 'warning' : 'danger';
});

/* Pace is expressed by the API as achieved ÷ expected-to-date × 100. Over 100 means ahead
   of an even run rate; the card states which, in words. */
const paceText = computed(() => {
    const pace = props.target?.pace?.value;
    if (pace === null || pace === undefined) return null;
    const delta = Number(pace) - 100;
    const formatted = formatPercent(String(Math.abs(delta)), { locale: locale.value, decimals: 1 });
    return `${formatted} ${delta >= 0 ? t('targets.paceAhead') : t('targets.paceBehind')}`;
});

const periodLabel = computed(() => {
    const period = props.target?.period;
    if (!period) return null;
    return tn('targets.daysElapsed', period.days_total, { elapsed: period.days_elapsed, total: period.days_total });
});
</script>

<template>
    <UiCard :title="t('targets.title')">
        <template #actions>
            <button v-if="canManage" type="button" class="link" @click="$emit('edit')">{{ t('app.edit') }}</button>
        </template>

        <div v-if="hasTarget" class="target">
            <div class="target__row">
                <div>
                    <p class="t-overline target__caption">{{ t('targets.achieved') }}</p>
                    <p class="t-metric target__value"><MoneyText :metric="target.achieved" /></p>
                </div>
                <div class="target__of">
                    <p class="t-overline target__caption">{{ t('targets.target') }}</p>
                    <p class="t-h3 target__secondary"><MoneyText :metric="target.target" /></p>
                </div>
            </div>

            <ProgressBar v-if="hasProgress" :percent="percent" :tone="tone" :label="t('targets.title')" />

            <div class="target__footer">
                <StatusChip v-if="hasProgress" :tone="tone" :label="formatPercent(percent, { locale })" />
                <span v-else class="t-body-sm target__unmeasured">{{ whyNoProgress }}</span>
                <span v-if="paceText" class="t-body-sm target__pace">{{ paceText }}</span>
                <span v-if="periodLabel" class="t-body-sm target__period figures">{{ isolateFigures(periodLabel) }}</span>
            </div>
        </div>

        <p v-else class="t-body-sm target__empty">{{ t('targets.empty') }}</p>
    </UiCard>
</template>

<style scoped>
.target {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.target__row {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
}
.target__caption {
    margin: 0 0 2px;
    color: var(--text-subtle);
}
.target__value {
    margin: 0;
    color: var(--text);
}
.target__secondary {
    margin: 0;
    color: var(--text-muted);
}
.target__of {
    text-align: end;
}
.target__unmeasured {
    color: var(--text-muted);
}
.target__footer {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.target__pace,
.target__period {
    color: var(--text-muted);
}
.target__empty {
    margin: 0;
    color: var(--text-subtle);
}
.link {
    border: 0;
    background: transparent;
    color: var(--brand-ink);
    font: inherit;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    padding: 4px;
}
</style>
