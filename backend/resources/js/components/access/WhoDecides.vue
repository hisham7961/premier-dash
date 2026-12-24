<script setup>
/*
 * Who may say yes today to what waits for a second person, permission by permission.
 *
 * Only an owner hands these out, and somebody may have one with their role, by name, for some
 * companies or through an engagement. It is only read here: a person's own rows are where it changes.
 */
import FirstFew from '../FirstFew.vue';
import { computed } from 'vue';
import PageSection from '../PageSection.vue';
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

const owners = computed(() => named(held.data.value.meta.owners));
const rows = computed(() => held.data.value.data.map((permission) => ({
    key: permission.key,
    name: inLocale(permission, 'label', locale.value),
    about: permission.people.length === 0
        ? [word('nobody')]
        : permission.people.map((one) => word(`from.${one.source}`, { name: asWritten(one.name), companies: companiesHeld(one, tn, locale.value) })),
})));
</script>

<template>
  <ResourceState :resource="held" :rows="4">
    <PageSection :title="word('title')" :subtitle="`${word('note')} ${word('owners', { names: owners })}`">
      <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5"><RowList :rows="shown" /></FirstFew>
    </PageSection>
  </ResourceState>
</template>
