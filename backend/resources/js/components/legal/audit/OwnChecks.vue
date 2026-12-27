<script setup>
/*
 * The checks of the own books of a company that is not on Odoo. There is no run to wait for: they are
 * made of its entries each time this is opened, over the days chosen here.
 */
import { computed, watch } from 'vue';
import BookDays from '../entity/BookDays.vue';
import CheckList from '../closing/CheckList.vue';
import FactList from '../FactList.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StandingLead from '../StandingLead.vue';
import { isolateFigures } from '../../figureText.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { useBookDays } from '../../../composables/useBookDays.js';
import { useEntityResource, useLegalEntity } from '../../../composables/useLegalScope.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateRange, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { unavailableText } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { entityId } = useLegalEntity();
const days = useBookDays((entity, over, signal) => api.booksChecked(entity, over, signal));
watch(entityId, days.forget, { flush: 'sync' });

const made = useEntityResource(days.load, days.asked);
const it = computed(() => made.data.value?.data ?? null);
const many = (key, n) => tn(`legal.books.checks.${key}`, n, { n: formatNumber(n, { locale: locale.value }) });

const found = computed(() => it.value.findings.filter(({ status }) => status !== 'clean').length);
const missing = computed(() => {
    const why = it.value.months_missing ?? (it.value.lines > 0 && !it.value.clean ? it.value.completeness : null);

    return why ? inLanguage(locale.value, why.en, why.ar) : null;
});
const standing = computed(() => {
    if (it.value.lines === 0) return { word: t('legal.books.checks.nothingBooked'), tone: 'neutral' };
    if (found.value > 0) return { word: many('found', found.value), tone: 'warning' };

    // A month nobody said anything of was not looked at, so what was found is no answer about it.
    return it.value.clean ? { word: t('legal.books.checks.clean'), tone: 'positive' } : { word: t('legal.books.checks.notWhole'), tone: 'warning' };
});
const facts = computed(() => [
    { key: 'days', label: t('legal.books.checks.over'), value: formatDateRange(it.value.from, it.value.to, locale.value) },
    { key: 'read', label: t('legal.books.checks.read'), value: tn('legal.books.lines', it.value.lines) },
]);
const itsBooks = computed(() => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'money' } }));
</script>

<template>
  <BookDays name="checks" :days="days" />
  <ResourceState v-if="days.refused.value.length === 0" :resource="made" :rows="6">
    <template v-if="it">
      <NothingYet v-if="it.why_not" :text="unavailableText(it.why_not, t, locale)" />
      <template v-else>
        <StandingLead :label="t('legal.books.checks.lead')" :standing="standing.word" :tone="standing.tone" :why="missing">
          <template #answer><OpenableLink class="go" :to="itsBooks">{{ t('legal.books.checks.open') }}</OpenableLink></template>
          <FactList :facts="facts" />
        </StandingLead>

        <p class="note">{{ t('legal.audit.notAnOpinion') }}</p>

        <PageSection :title="t('legal.closing.checks.title')">
          <div class="checks">
            <CheckList :findings="it.findings" :not-checked="it.not_checked">
              <template #more="{ finding }"><p class="note note--after">{{ isolateFigures(inLocale(finding, 'remediation', locale)) }}</p></template>
            </CheckList>
          </div>
        </PageSection>
      </template>
    </template>
  </ResourceState>
</template>

<style scoped>
.checks { display: grid; gap: var(--space-3); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note--after { margin-block-start: var(--space-2); color: var(--text); }
.go { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
