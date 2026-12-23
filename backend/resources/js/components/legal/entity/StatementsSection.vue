<script setup>
/*
 * The profit and loss, the balance sheet and the trial balance of a company that is not on Odoo, out
 * of the entries of its own books, each time it is opened.
 *
 * One that would count a month nobody has said anything of is not drawn, and says which months those
 * are. How far they are known to be complete stands above it. It is no close: nobody signed it, and it changes with the next entry.
 */
import { computed, ref, watch } from 'vue';
import BookDays from './BookDays.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import StatusChip from '../../StatusChip.vue';
import StatementTable from '../../StatementTable.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf } from '../../../lib/entityWords.js';
import { TONES } from '../../../lib/ownBooks.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { unavailableText } from '../../../lib/metric.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useBookDays } from '../../../composables/useBookDays.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { entityId } = useEntityRecord();
const which = ref('profit_and_loss');
const days = useBookDays((entity, over, signal) => api.statement(entity, which.value, over, signal));
watch(entityId, days.forget, { flush: 'sync' });

const drawn = useAbout(days.load, () => `${which.value} ${days.asked()}`);
const it = computed(() => drawn.data.value?.data ?? null);

/** Every statement there is, in the words of the report of the same name. They stay while another is asked for. */
const kinds = ref([]);
watch(() => drawn.data.value, (answer) => { if (answer) kinds.value = answer.meta.statements; });
const tabs = computed(() => kinds.value.map((one) => ({ value: one.key, label: inLanguage(locale.value, one.en, one.ar) })));
const named = computed(() => tabs.value.find(({ value }) => value === which.value)?.label ?? '');
</script>

<template>
  <PageSection :title="t('legal.books.statements.title')" :subtitle="t('legal.books.statements.body')">
    <div v-if="tabs.length > 0" class="choices">
      <SegmentedTabs v-model="which" :options="tabs" :aria-label="t('legal.books.statements.which')" />
      <BookDays name="statement" :days="days" :at-the-end="which === 'balance_sheet'" />
    </div>
    <ResourceState v-if="days.refused.value.length === 0" :resource="drawn" :rows="6">
      <template v-if="it">
        <p v-if="it.why_not" class="none">{{ isolateFigures(unavailableText(it.why_not, t, locale)) }}</p>
        <p v-else-if="it.rows.length === 0" class="none">{{ t('legal.books.statements.none') }}</p>
        <template v-else>
        <p v-if="it.completeness && it.completeness.state !== 'approved'" class="standing"><StatusChip :tone="TONES[it.completeness.state]" :label="nameOf(it.completeness.state_name, locale)" /> <span>{{ inLanguage(locale, it.completeness.en, it.completeness.ar) }}</span></p>
        <div class="sheet"><StatementTable :columns="it.columns" :rows="it.rows" :caption="named" /></div>
        </template>
      </template>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.choices { display: grid; justify-items: start; gap: 12px; margin-block-end: 12px; }
.none { margin: 0; padding: 12px 16px; border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.standing { display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px; margin: 0 0 10px; font-size: 13.5px; line-height: 1.7; color: var(--text); }
.sheet { overflow: hidden; border: 1px solid var(--border); border-radius: var(--radius-lg); background: var(--surface); }
</style>
