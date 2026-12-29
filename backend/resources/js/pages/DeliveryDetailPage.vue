<script setup>
/*
 * One movement of goods at its own address (T5 record).
 *
 * The record itself is `components/records/DeliveryRecord.vue`, which also stands beside the register when a row is
 * opened there. This page carries the address, the states of the request, and nothing else.
 */
import { computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import DeliveryRecord from '../components/records/DeliveryRecord.vue';
import RecordAway from '../components/records/RecordAway.vue';
import StateBlock from '../components/StateBlock.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const route = useRoute();
const { t } = useI18n();

const { data, state, error, load, blocked } = useResource(() => records.delivery(route.params.id));
const shipment = computed(() => data.value?.data ?? null);

/*
 * What kind of movement it is, not "Reference": among open windows "OUT01/00143, Reference" says only that the mark is
 * a mark. Odoo's own word for the kind is on the record already, so the window and the page agree.
 */
useWindowName(() => [
    tabShown.value,
    shipment.value?.number ?? null,
    shipment.value?.kind ? t(`deliveries.kinds.${shipment.value.kind}`, {}, t('deliveries.number')) : t('deliveries.number'),
]);

onMounted(load);
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <InBar place="scope"><ScopePill /></InBar>

        <RecordAway v-if="blocked" kind="delivery" :state="state" :error="error" page back="/deliveries" :list="t('deliveries.title')" @retry="load" />
        <StateBlock v-else-if="!shipment" state="loading" page :rows="4" />
        <DeliveryRecord v-else :shipment="shipment" />
    </PageBody>
</template>
