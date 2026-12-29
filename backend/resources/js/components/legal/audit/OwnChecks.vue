<script setup>
/*
 * The checks of the own books of a company that is not on Odoo. There is no run to wait for: they are
 * made of its entries each time this is opened, over the days chosen here.
 */
import { computed, watch } from 'vue';
import BookDays from '../entity/BookDays.vue';
import CheckCells from '../closing/CheckCells.vue';
import CheckList from '../closing/CheckList.vue';
import NothingYet from '../NothingYet.vue';
import OpenableLink from '../OpenableLink.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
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
    if (it.value.lines === 0) return { word: t('legal.books.checks.nothingBooked') };
    if (found.value > 0) return { word: many('found', found.value) };

    // A month nobody said anything of was not looked at, so what was found is no answer about it.
    return it.value.clean ? { word: t('legal.books.checks.clean') } : { word: t('legal.books.checks.notWhole') };
});
const itsBooks = computed(() => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'money' } }));
</script>

<template>
  <BookDays name="checks" :days="days" />
  <ResourceState v-if="days.refused.value.length === 0" :resource="made" :rows="6">
    <template v-if="it">
      <NothingYet v-if="it.why_not" :text="unavailableText(it.why_not, t, locale)" />
      <template v-else>
        <TileGrid>
          <Tile rank="lead" :wide="8" :title="t('legal.books.checks.lead')">
            <p class="stands big">{{ standing.word }}</p>
            <p v-if="missing" class="why">{{ isolateFigures(missing) }}</p>
            <CheckCells class="push" :findings="it.findings" :not-checked="it.not_checked" />
          </Tile>
          <Tile hue="sky" :wide="4" :title="t('legal.books.checks.over')">
            <p class="days"><bdi>{{ formatDateRange(it.from, it.to, locale) }}</bdi></p>
            <p class="why">{{ t('legal.books.checks.read') }}: {{ tn('legal.books.lines', it.lines) }}</p>
            <p class="push"><OpenableLink class="go" :to="itsBooks">{{ t('legal.books.checks.open') }}</OpenableLink></p>
          </Tile>
        </TileGrid>

        <Tile :title="t('legal.closing.checks.title')">
          <div class="checks">
            <CheckList :findings="it.findings" :not-checked="it.not_checked">
              <template #more="{ finding }"><p class="note note--after">{{ isolateFigures(inLocale(finding, 'remediation', locale)) }}</p></template>
            </CheckList>
          </div>
        </Tile>
        <p class="note">{{ t('legal.audit.notAnOpinion') }}</p>
      </template>
    </template>
  </ResourceState>
</template>

<style scoped>
.stands { margin: 0; font-size: var(--type-6); line-height: var(--leading-head); }
.why { margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.days { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.push { margin-block-start: auto; padding-block-start: var(--space-5); }
.checks { display: grid; gap: var(--space-3); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note--after { margin-block-start: var(--space-2); color: var(--text); }
.go { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 1000px) { .stands { font-size: var(--type-5); } }
</style>
