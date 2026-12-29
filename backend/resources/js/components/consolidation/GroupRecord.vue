<script setup>
/*
 * What a record of a group answered, or what stands in its place. One that is not there, or takes in
 * a company its reader does not hold, is said to be missing: asking again would find nothing either.
 */
import { computed } from 'vue';
import PageComing from '../layout/PageComing.vue';
import ResourceState from '../ResourceState.vue';
import StateBlock from '../StateBlock.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    resource: { type: Object, required: true },
    rows: { type: Number, default: 8 },
    /** The first window of the page, as `Gripping` draws it: what is coming then stands in that shape. */
    form: { type: String, default: null },
    reach: { type: Number, default: undefined },
});

const { t } = useI18n();
const isMissing = computed(() => props.resource.error.value?.status === 404);
</script>

<template>
  <StateBlock v-if="isMissing" state="empty" :title="t('consolidation.notHere')" :body="t('consolidation.notHereBody')" />
  <ResourceState v-else :resource="resource" :rows="rows">
    <slot />
    <template v-if="form" #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" :form="form" :reach="reach" @retry="again" /></template>
  </ResourceState>
</template>
