<script setup>
/*
 * Who may say yes today to what waits for a second person, permission by permission.
 *
 * Only an owner hands these out, and somebody may have one with their role, by name, for some
 * companies or through an engagement. It is only read here: a person's own rows are where it changes.
 */
import { computed } from 'vue';
import FirstFew from '../FirstFew.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import ResourceState from '../ResourceState.vue';
import RowList from '../legal/RowList.vue';
import { admin as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { companiesHeld } from '../../lib/companiesHeld.js';
import { formatList } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';
import { useResource } from '../../composables/useResource.js';

const { t, tn, locale } = useI18n();
const word = (key, slots) => t(`permissions.decides.${key}`, slots);
const named = (list) => formatList(list.map(({ name }) => asWritten(name)), locale.value);

const held = useResource((signal) => api.whoDecides(signal), { immediate: true });
defineExpose({ load: held.load });

/** How they came to it is said once over all who came to it the same way. Who has it for some companies has a line of their own. */
const heldBy = (people) => [...new Set(people.map((one) => (one.source === 'companies' ? one : one.source)))].map((way) => (typeof way === 'string'
    ? word(`through.${way}`, { names: named(people.filter((one) => one.source === way)) })
    : word('from.companies', { name: asWritten(way.name), companies: companiesHeld(way, tn, locale.value) })));

const owners = computed(() => named(held.data.value.meta.owners));
const rows = computed(() => held.data.value.data.map((permission) => ({
    key: permission.key,
    name: inLocale(permission, 'label', locale.value),
    about: permission.people.length === 0
        ? [word('nobody')]
        : heldBy(permission.people),
})));
</script>

<template>
  <ResourceState :resource="held" :rows="4">
    <Sheet :title="word('title')" :notes="[word('note'), word('owners', { names: owners })]">
      <SheetPart><FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5"><RowList class="decides" bare :rows="shown" /></FirstFew></SheetPart>
    </Sheet>
  </ResourceState>
</template>

<style scoped>
@media (min-width: 1100px) { .decides { columns: 2; column-gap: var(--space-6); } .decides > :deep(*) { break-inside: avoid; } }
</style>
