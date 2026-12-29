<script setup>
/*
 * How its authority wants the file of this form laid out, version by version, for one that does not
 * take the formats made here.
 */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { usePublishedActs } from '../../../composables/usePublishedActs.js';
import { inLocale } from '../../../lib/bilingual.js';
import { periodsOf } from '../../../lib/filings.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The form as its own page reads it, with its `layouts`. */
    form: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const TONES = { approved: 'positive', retired: 'neutral', draft: 'warning' };

const { t, locale } = useI18n();
const acts = usePublishedActs('layouts');
const mayWrite = computed(() => useAuthStore().can('legal.manage_jurisdictions') && props.form.status !== 'retired');

const rows = computed(() => (props.form.layouts ?? []).map((row) => ({
    key: row.id,
    name: inLocale(row, 'title', locale.value),
    to: acts.page(row.id),
    about: [
        `${t(`legal.filing.layouts.kinds.${row.kind}`)}. ${t('legal.filing.versionOf', { n: row.version })}`,
        `${t('legal.filing.published.covers')}: ${periodsOf(row, { t, locale: locale.value })}`,
        row.test_only && t('legal.filing.published.invented'),
    ],
    state: inLocale(row, 'status_label', locale.value),
    tone: row.request_id === null ? TONES[row.status] : 'info',
})));
const describe = () => props.dialog.ask(acts.describeFor(props.form));
</script>

<template>
  <Sheet :title="t('legal.filing.layouts.title')" :notes="[t('legal.filing.layouts.subtitle')]">
    <template v-if="mayWrite && rows.length > 0" #acts><UiButton size="sm" @click="describe">{{ t('legal.filing.layouts.describe') }}</UiButton></template>
    <SheetPart>
    <RowList bare v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="t('legal.filing.layouts.none')">
      <UiButton v-if="mayWrite" size="sm" @click="describe">{{ t('legal.filing.layouts.describe') }}</UiButton>
    </NothingYet>
    </SheetPart>
  </Sheet>
</template>
