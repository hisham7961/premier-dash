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

/*
 * One target for each figure one is set on. A target for sales and a target for profit are two
 * answers, and the API never adds them.
 */
const targets = computed(() => {
    const each = props.target?.by_metric?.length ? props.target.by_metric : [props.target];
    return each.filter((one) => one?.metric_key || isAvailable(one?.target)).map(shown);
});

/*
 * A target can be set and its achievement still be unmeasurable — a missing exchange rate on a
 * multi-currency scope, a dataset never read from Odoo. The target itself is real and worth
 * showing, so the card shows it and states why the progress against it cannot be drawn, rather
 * than an empty bar at 0.00%.
 */
function shown(one) {
    const hasProgress = isAvailable(one.percent);
    // How far above or below an even run rate, in percent: nought is exactly on it.
    const pace = isAvailable(one.pace) ? one.pace.value : null;
    const sign = pace === null ? null : decimalSign(String(pace));

    return {
        ...one,
        hasProgress,
        reached: one.percent?.value ?? '0',
        why: hasProgress ? null : unavailableText(one.percent, t, locale.value),
        measuredBy: (locale.value === 'ar' ? one.metric_label_ar : one.metric_label) ?? null,
        others: (one.without_target ?? []).map((company) => company.name),
        tone: sign === null ? 'brand' : sign >= 0 ? 'positive' : Number(pace) >= -20 ? 'warning' : 'danger',
        paceText: sign === null
            ? null
            : `${formatPercent(String(pace).replace('-', ''), { locale: locale.value, decimals: 1 })} ${sign >= 0 ? t('targets.paceAhead') : t('targets.paceBehind')}`,
    };
}

const periodLabel = computed(() => {
    const period = props.target?.period;
    if (!period?.days_total) return null;
    return tn('targets.daysElapsed', period.days_total, { elapsed: period.days_elapsed, total: period.days_total });
});
</script>

<template>
    <UiCard :title="t('targets.title')">
        <template #actions>
            <button v-if="canManage" type="button" class="link" @click="$emit('edit')">{{ t('app.edit') }}</button>
        </template>

        <div v-if="targets.length" class="targets">
            <section v-for="one in targets" :key="one.metric_key" class="target">
                <h3 v-if="one.measuredBy" class="t-body-sm target__figure">{{ one.measuredBy }}</h3>

                <div class="target__row">
                    <div>
                        <p class="t-overline target__caption">{{ t('targets.achieved') }}</p>
                        <p class="t-metric target__value"><MoneyText :metric="one.achieved" /></p>
                    </div>
                    <div class="target__of">
                        <p class="t-overline target__caption">{{ t('targets.target') }}</p>
                        <p class="t-h3 target__secondary"><MoneyText :metric="one.target" /></p>
                    </div>
                </div>

                <ProgressBar v-if="one.hasProgress" :percent="one.reached" :tone="one.tone" :label="one.measuredBy ?? t('targets.title')" />

                <div class="target__footer">
                    <StatusChip v-if="one.hasProgress" :tone="one.tone" :label="formatPercent(one.reached, { locale })" />
                    <span v-else class="t-body-sm target__unmeasured">{{ one.why }}</span>
                    <span v-if="one.paceText" class="t-body-sm target__pace">{{ one.paceText }}</span>
                </div>

                <p v-if="one.others.length" class="t-body-sm target__others">
                    {{ t('targets.withoutTarget', { names: one.others.join(locale === 'ar' ? '، ' : ', ') }) }}
                </p>
            </section>

            <p v-if="periodLabel" class="t-body-sm target__others figures">{{ isolateFigures(periodLabel) }}</p>
        </div>

        <p v-else class="t-body-sm target__empty">{{ t('targets.empty') }}</p>
    </UiCard>
</template>

<style scoped>
.targets {
    display: flex;
    flex-direction: column;
    gap: var(--space-4);
}
.target + .target {
    padding-top: var(--space-5);
    border-top: 1px solid var(--border);
}
.target__figure {
    margin: 0;
    color: var(--text);
    font-weight: var(--weight-word);
}
.target__others {
    margin: 0;
    color: var(--text-muted);
}
.target {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
}
.target__row {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: var(--space-4);
    flex-wrap: wrap;
}
.target__caption {
    margin: 0 0 var(--space-1);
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
    gap: var(--space-3);
    flex-wrap: wrap;
}
.target__pace {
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
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    cursor: pointer;
    padding: var(--space-1);
}
</style>
