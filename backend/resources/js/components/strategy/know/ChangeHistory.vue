<script setup>
/* What became of a row of a register: each change with who made it, when and why. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatDateTime, formatFacts, formatList } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';

const props = defineProps({
    /** `[{ what, changes: { column: { from, to } }, because, by, at }]` */
    changes: { type: Array, required: true },
});
const { t, locale } = useI18n();
const know = useKnow();

/** The codes that have a name in the lists of the server. */
const LISTS = { audience: ['audiences'], looked_every: ['how_often'], role: ['roles', 'asset_roles'], kind: ['offer_kinds', 'asset_kinds'], period_unit: ['periods'], activity: ['activities'] };

const isNothing = (value) => value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0);

function written(column, value) {
    if (isNothing(value)) return t('strategy.know.history.nothing');
    if (typeof value === 'boolean') return t(value ? 'app.yes' : 'app.no');
    if (column === 'country') return countryName(value, locale.value);
    if (column === 'language') return languageName(value, locale.value);
    if (Array.isArray(value)) return formatList(value, locale.value);
    if (typeof value === 'object') return sentenceOf(value, locale.value) ?? t('strategy.know.history.other');

    return LISTS[column]?.map((list) => know.nameOf(list, value)).find(Boolean) ?? asWritten(String(value));
}

const rows = computed(() => props.changes.map((one, index) => ({
    key: index, name: know.nameOf('changes', one.what) ?? one.what,
    about: [
        // A number of another record says nothing to a reader, and what became of it is on its own page.
        ...Object.entries(one.changes ?? {}).filter(([column]) => !/_id$|^needs$|^proof/.test(column)).map(([column, { from, to }]) => t(isNothing(from) ? 'strategy.know.history.set' : 'strategy.know.history.changed', {
            column: t(`strategy.know.history.columns.${column}`), from: written(column, from), to: written(column, to),
        })),
        formatFacts([one.by?.name ? asWritten(one.by.name) : null, one.at ? formatDateTime(one.at, locale.value) : null], locale.value),
    ],
    quote: one.because,
})));
</script>

<template>
  <p v-if="rows.length === 0" class="none">{{ t('strategy.know.history.none') }}</p>
  <FirstFew v-else v-slot="{ rows: shown }" :rows="rows" :most="5"><RowList :rows="shown" /></FirstFew>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
