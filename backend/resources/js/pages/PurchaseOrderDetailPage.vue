<script setup>
/*
 * One purchase order at its own address (T5 record).
 *
 * The record itself is `components/records/PurchaseOrderRecord.vue`, which also stands beside the register when a row
 * is opened there. This page carries the address, the states of the request, and nothing else.
 */
import { computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import PurchaseOrderRecord from '../components/records/PurchaseOrderRecord.vue';
import RecordAway from '../components/records/RecordAway.vue';
import StateBlock from '../components/StateBlock.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const route = useRoute();
const { t } = useI18n();

const { data, state, error, load, blocked } = useResource(() => records.purchaseOrder(route.params.id));
const order = computed(() => data.value?.data ?? null);

useWindowName(() => [tabShown.value, order.value?.number ?? null, t('purchases.number')]);

onMounted(load);
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <InBar place="scope"><ScopePill /></InBar>

        <RecordAway v-if="blocked" kind="purchase" :state="state" :error="error" page back="/purchase-orders" :list="t('purchases.title')" @retry="load" />
        <StateBlock v-else-if="!order" state="loading" page :rows="5" />
        <PurchaseOrderRecord v-else :order="order" />
    </PageBody>
</template>
