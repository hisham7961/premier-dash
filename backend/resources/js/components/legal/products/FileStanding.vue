<script setup>
/*
 * How one product stands in one market, why, and what the answer rests on.
 *
 * A limit on importing it comes first: a registered product that may not be brought in is not one
 * that may be sold. Nor does a registration say that everything else the market asks for is there.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import StandingLead from '../StandingLead.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { stateTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({ file: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const status = computed(() => props.file.status);
const answer = computed(() => (props.file.supports_selling === 'not_yet'
    ? isolateFigures(tn('legal.products.file.selling.not_yet', props.file.requirements.outstanding))
    : t(`legal.products.file.selling.${props.file.supports_selling}`)));
const limits = computed(() => props.file.restrictions.filter((row) => row.in_force));
const caveats = computed(() => status.value.caveats.map((row) => inLocale(row, 'text', locale.value)));

const facts = computed(() => {
    const { classification, research } = props.file;

    return [
        {
            key: 'holder', label: t('legal.products.file.holder'),
            value: props.file.parties_withheld && status.value.holder_is_recorded ? t('legal.shared.withheld') : status.value.holder_name,
        },
        { key: 'until', label: t('legal.products.file.until'), value: status.value.expires_on ? formatDate(status.value.expires_on, locale.value) : null },
        {
            key: 'class', label: t('legal.products.file.class'), value: classification ? `${classification.scheme} ${classification.code}` : t('legal.shared.notRecorded'),
            note: classification?.source ? t('legal.products.file.classSource', { source: asWritten(classification.source) }) : null,
        },
        {
            key: 'research', label: t('legal.products.file.research'), sentence: true, value: t(`legal.products.file.researchState.${research.state}`),
            note: inLocale(research, 'note', locale.value),
        },
    ];
});
</script>

<template>
  <ul v-if="limits.length > 0" class="limits">
    <li v-for="row in limits" :key="row.id">
      <strong>{{ t(`legal.products.file.limitKind.${row.kind}`) }}</strong>
      <bdi>{{ inLocale(row, 'summary', locale) }}</bdi>
    </li>
  </ul>
  <StandingLead
    :label="t('legal.products.file.standing')"
    :standing="t(`legal.products.state.${status.status}`)"
    :tone="stateTone(status.status)"
    :why="inLocale(status, 'reason', locale)"
    :notes="caveats"
  >
    <template #answer>
      <p class="supports" :class="{ 'supports--no': file.supports_selling !== 'yes' }">{{ answer }}</p>
    </template>
    <FactList :facts="facts" />
  </StandingLead>
</template>

<style scoped>
.limits { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.limits li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 2px 12px;
    padding: 12px 16px;
    border: 1px solid color-mix(in srgb, var(--warning) 40%, transparent);
    border-radius: var(--radius-lg);
    background: var(--warning-tint);
    font-size: 14px;
    line-height: 1.7;
    color: var(--text);
}
.supports { margin: 12px 0 0; font-size: 14px; font-weight: 600; color: var(--positive-text); }
.supports--no { color: var(--text); }
</style>
