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
import UiButton from '../../UiButton.vue';
import { entityRecord as api, exportsApi } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf } from '../../../lib/entityWords.js';
import { TONES } from '../../../lib/ownBooks.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { unavailableText } from '../../../lib/metric.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useBookDays } from '../../../composables/useBookDays.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';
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
const auth = useAuthStore();
const ui = useUiStore();
const mayTake = computed(() => auth.can('reports.export') && auth.canAt('books.export', entityId.value));
const taking = ref(null);
/** The same days as on the screen. The file says as well how far its months are known to be complete. */
async function take(format) {
    taking.value = format;
    try {
        const { from, to } = it.value;
        const made = await api.exportStatement(entityId.value, which.value, { from, to, format });
        const file = await exportsApi.download(tokenOf(made.data.download_url));
        await saveResponse({ blob: () => file.blob() }, `${which.value.replaceAll('_', '-')}-${to}.${format}`);
    } catch (error) {
        ui.toast(refusalsOf(error, t, locale.value).join(' '), 'danger');
    } finally {
        taking.value = null;
    }
}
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
        <div v-if="mayTake" class="take">
          <UiButton v-for="format in ['xlsx', 'csv', 'pdf']" :key="format" size="sm" variant="ghost" :loading="taking === format" @click="take(format)">{{ t('legal.books.statements.exportAs', { format: t(`legal.audit.file.${format}`) }) }}</UiButton>
        </div>
        </template>
      </template>
    </ResourceState>
  </PageSection>
</template>

<style scoped>
.choices { display: grid; justify-items: start; gap: var(--space-3); margin-block-end: var(--space-3); }
.none { margin: 0; padding: var(--space-3) var(--space-4); border: 1px dashed var(--border-control); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.standing { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.take { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.sheet { overflow: hidden; border-radius: var(--radius-lg); background: var(--surface); }
</style>
