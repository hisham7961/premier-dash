<script setup>
/*
 * Which legal entity is being read, and whose books stand behind it.
 *
 * The second line is there because a legal entity and an Odoo company are different things: one
 * with no verified link has no figures at all, and a reader who is not told that takes the page
 * for a broken one.
 */
import { computed, useId } from 'vue';
import UiField from '../UiField.vue';
import UiSelect from '../UiSelect.vue';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { booksAreKept, booksOf } from '../../lib/legalEntities.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const directory = useLegalEntityStore();
const { entity, entityId, choose } = useLegalEntity();
const { t, locale } = useI18n();
const id = useId();

const options = computed(() => directory.rows.map((row) => ({ value: row.id, label: row.display_name || row.name })));

const books = computed(() => {
    if (entity.value === null) return null;
    if (entity.value.kind === 'planned') return t('legal.frame.planned');

    const names = booksOf(entity.value);
    if (names.length > 0) return t('legal.frame.books', { companies: formatList(names, locale.value) });

    return t(booksAreKept(entity.value) ? 'legal.frame.closedBooks' : 'legal.frame.noBooks');
});
</script>

<template>
  <UiField :label="t('legal.frame.entity')" :hint="books" :for-id="id">
    <UiSelect :id="id" :model-value="entityId" :options="options" @update:model-value="choose(Number($event))" />
  </UiField>
</template>
