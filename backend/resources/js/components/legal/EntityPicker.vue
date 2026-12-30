<script setup>
/*
 * Which legal entity is being read, and whose books stand behind it.
 *
 * The second line is there because a legal entity and an Odoo company are different things: one
 * with no verified link has only the figures of its own books, or none at all, and a reader who is
 * not told that takes the page for a broken one.
 *
 * Where the page's list can be read over every company at once, that is the first choice. Where it
 * cannot, the choice stands there and says so, and a reader who came with it is told which company
 * they are looking at instead.
 */
import { computed, useId } from 'vue';
import { useRoute } from 'vue-router';
import BarField from '../frame/BarField.vue';
import UiSelect from '../UiSelect.vue';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useEveryEntity, useLegalEntity } from '../../composables/useLegalScope.js';
import { EVERY } from '../../lib/everyCompany.js';
import { booksAreKept, booksOf, readsOwnEntries } from '../../lib/legalEntities.js';
import { formatList } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { opensPage } from '../../lib/outsider.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';
import { usePageLine } from '../../composables/usePageLine.js';

const props = defineProps({
    /** The list of this page can be read over every company the reader may open. */
    several: { type: Boolean, default: false },
    /** The list of the companies is still on its way: the choice has its place. */
    coming: { type: Boolean, default: false },
});

const directory = useLegalEntityStore();
const { entity, entityId, choose } = useLegalEntity();
const over = useEveryEntity();
const ofEvery = computed(() => props.several && over.every.value);
const { t, locale } = useI18n();
const id = useId();

const auth = useAuthStore();
const route = useRoute();

/** An adviser moves between the entities whose engagement opens this page, whichever companies are behind them. */
const options = computed(() => (auth.isFromOutside
    ? auth.user.engagements.filter((one) => opensPage(one, route.name)).map((one) => ({ value: one.entity.id, label: inLocale(one.entity, 'name', locale.value) }))
    : [
        ...(over.offered.value ? [{ value: EVERY, label: t(props.several ? 'legal.frame.everyCompany' : 'legal.frame.everyCompanyNotHere'), disabled: !props.several }] : []),
        ...directory.rows.map((row) => ({ value: row.id, label: row.display_name || row.name })),
    ]));

/** Every company was asked for, and one is shown: because this page reads one, or because the reader may read no more. */
const instead = computed(() => (over.asked.value && !ofEvery.value && entity.value !== null
    ? t(props.several ? 'legal.frame.everyCompanyNotYours' : 'legal.frame.oneAtATime', { company: asWritten(entity.value.display_name || entity.value.name) })
    : null));

const books = computed(() => {
    if (entity.value === null) return null;
    if (entity.value.kind === 'planned') return t('legal.frame.planned');

    const names = booksOf(entity.value);
    if (names.length > 0) return t('legal.frame.books', { companies: formatList(names, locale.value) });

    if (booksAreKept(entity.value)) return t('legal.frame.closedBooks');

    return t(readsOwnEntries(entity.value) ? 'legal.frame.ownBooks' : 'legal.frame.noBooks');
});

const hint = computed(() => (ofEvery.value ? t('legal.frame.everyCompanyNote') : [instead.value, books.value].filter(Boolean).join(' ') || null));
/** That the books of an Odoo company stand behind it is how it usually is. */
const said = usePageLine('entity', hint, { last: () => !ofEvery.value && instead.value === null && entity.value !== null && entity.value.kind !== 'planned' && booksOf(entity.value).length > 0 });
</script>

<template>
  <BarField :label="t('legal.frame.entity')" :hint="said ? null : hint" :for-id="id" :coming="coming">
    <UiSelect :id="id" :model-value="ofEvery ? EVERY : entityId" :options="options" @update:model-value="choose($event)" />
  </BarField>
</template>
