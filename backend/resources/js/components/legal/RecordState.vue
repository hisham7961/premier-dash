<script setup>
/*
 * One record opened by its address, or why it is not on this page.
 *
 * Another legal person's record is not found, and saying "error" would send the reader to report a
 * fault. One whose company they have since lost is refused in the server's own words.
 */
import { computed, inject, onScopeDispose, watch } from 'vue';
import PageBody from '../PageBody.vue';
import ResourceState from '../ResourceState.vue';
import StateBlock from '../StateBlock.vue';
import { inLanguage } from '../../lib/legalWords.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    /** What to say when it is not here. */
    title: { type: String, required: true },
    body: { type: String, required: true },
    /** Nothing but the record is on the page. */
    page: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const directory = useLegalEntityStore();

const missing = computed(() => props.resource.error.value?.status === 404
    || (directory.state === 'ready' && directory.entity === null));
const withheld = computed(() => {
    const said = props.resource.error.value?.payload?.data;

    return said?.withheld ? inLanguage(locale.value, said.reason, said.reason_ar) : null;
});

/* A page of one record that has none has no name to head it with either: what is wrong is all it says, and stands as its title. */
const head = inject('record.head', null);
const alone = computed(() => Boolean(head?.kind && (missing.value || withheld.value)));
let give = null;
watch(alone, (is) => {
    give?.();
    give = is ? head.take() : null;
    head?.none?.(is);
}, { immediate: true });
onScopeDispose(() => give?.());
</script>

<template>
  <StateBlock v-if="missing" :page="page || alone" state="empty" :title="title" :body="body" :retryable="false" />
  <StateBlock v-else-if="withheld" :page="page || alone" state="forbidden" :title="t('legal.document.file.withheld')" :body="withheld" />
  <ResourceState v-else :page="page" :resource="resource" :rows="6">
    <!-- The shape of what comes keeps the margin the page itself will have. -->
    <template v-if="$slots.coming" #coming="it"><PageBody v-if="page"><slot name="coming" v-bind="it" /></PageBody><slot v-else name="coming" v-bind="it" /></template>
    <slot />
  </ResourceState>
</template>
