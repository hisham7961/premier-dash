<script setup>
/*
 * How one product stands in one market, why, what the answer rests on, and what is sold of it here.
 *
 * A limit on importing it comes first: a registered product that may not be brought in is not one
 * that may be sold. Nor does a registration say that everything else the market asks for is there.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import StandingLead from '../StandingLead.vue';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { stateTone } from '../../../lib/legalProducts.js';
import { soldHere, tradeFacts } from '../../../lib/productTrade.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ file: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const status = computed(() => props.file.status);
/* Whether it may be sold is what the page is opened for, so it comes before the reason. */
const answer = computed(() => (props.file.supports_selling === 'not_yet'
    ? tn('legal.products.file.selling.not_yet', props.file.requirements.outstanding)
    : t(`legal.products.file.selling.${props.file.supports_selling}`)));
const limits = computed(() => props.file.restrictions.filter((row) => row.in_force));
const reasons = computed(() => [
    inLocale(status.value, 'reason', locale.value),
    ...status.value.caveats.map((row) => inLocale(row, 'text', locale.value)),
].filter(Boolean));

const facts = computed(() => {
    const { research } = props.file;
    const classes = props.file.classifications.filter(({ standing }) => standing === 'now').map(({ scheme, code }) => asWritten(`${scheme} ${code}`));

    return [
        {
            key: 'holder', label: t('legal.products.file.holder'),
            value: props.file.parties_withheld && status.value.holder_is_recorded ? t('legal.shared.withheld') : status.value.holder_name,
        },
        { key: 'until', label: t('legal.products.file.until'), value: status.value.expires_on ? formatDate(status.value.expires_on, locale.value) : null },
        {
            key: 'class', label: t('legal.products.file.class'),
            value: classes.length > 0 ? inOneLine(classes, locale.value) : t('legal.shared.notRecorded'),
        },
        {
            key: 'research', label: t('legal.products.file.research'), sentence: true, value: t(`legal.products.file.researchState.${research.state}`),
            note: inLocale(research, 'note', locale.value),
        },
        ...tradeFacts(props.file, { t, locale: locale.value }),
    ];
});
const sold = computed(() => soldHere(props.file, { t, locale: locale.value }));
</script>

<template>
  <ul v-if="limits.length > 0 || sold" class="limits">
    <li v-for="row in limits" :key="row.id">
      <strong>{{ t(`legal.products.file.limitKind.${row.kind}`) }}</strong>
      <bdi>{{ inLocale(row, 'summary', locale) }}</bdi>
    </li>
    <li v-if="sold">
      <strong>{{ sold.title }}</strong>
      <span>{{ sold.why }}</span>
    </li>
  </ul>
  <StandingLead
    :label="t('legal.products.file.standing')"
    :standing="t(`legal.products.state.${status.status}`)"
    :tone="stateTone(status.status)"
    :why="answer"
    :notes="reasons"
  >
    <FactList :facts="facts" />
  </StandingLead>
</template>

<style scoped>
.limits { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.limits li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    padding: var(--space-3) var(--space-4);
    border: 1px solid color-mix(in srgb, var(--warning) 40%, transparent);
    border-radius: var(--radius-lg);
    background: var(--warning-tint);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text);
}
</style>
