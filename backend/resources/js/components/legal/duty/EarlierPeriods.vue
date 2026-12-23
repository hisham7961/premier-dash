<script setup>
/*
 * How far back somebody looked for what earlier periods asked for, and what came of it.
 *
 * Nothing recorded is neither done nor missed, and what nobody can tell of then is counted beside it.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';

const props = defineProps({
    earlier: { type: Object, required: true },
    /** Where those duties are listed. */
    to: { type: [Object, String], required: true },
});

const { t, tn, locale } = useI18n();
const day = (on) => formatDate(on, locale.value);
const looked = computed(() => ({
    looked: t('legal.duty.earlier.looked', { on: day(props.earlier.looked_at), from: day(props.earlier.from) }),
    failed: t('legal.duty.earlier.failed'),
    not_yet: t('legal.duty.earlier.notYet'),
}[props.earlier.state]));
</script>

<template>
  <PageSection :title="t('legal.duty.earlier.title')" :subtitle="isolateFigures(looked)">
    <div class="earlier">
      <p v-if="earlier.nothing_recorded > 0">
        <strong>{{ isolateFigures(tn('legal.duty.earlier.recorded', earlier.nothing_recorded)) }}</strong>
        {{ t('legal.duty.earlier.means') }}
        <router-link :to="to">{{ t('legal.duty.earlier.show') }}</router-link>
      </p>
      <p v-else-if="earlier.state === 'looked'">{{ t('legal.duty.earlier.none') }}</p>
      <template v-if="earlier.gaps.length > 0">
        <p v-if="earlier.could_not_tell > 0">{{ isolateFigures(tn('legal.duty.earlier.couldNotTell', earlier.could_not_tell)) }}</p>
        <p v-else>{{ t('legal.duty.earlier.notLookedAt') }}</p>
        <ul class="earlier__list"><li v-for="gap in earlier.gaps" :key="gap.en">{{ isolateFigures(said(gap, locale)) }}</li></ul>
      </template>
    </div>
  </PageSection>
</template>

<style scoped>
.earlier { display: grid; gap: 8px; max-width: 50rem; font-size: 14px; line-height: 1.8; }
.earlier p { margin: 0; }
.earlier a { font-weight: 600; color: var(--brand-ink); }
.earlier__list { display: grid; gap: 4px; margin: 0; padding-inline-start: 1.2rem; }
</style>
