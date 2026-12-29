<script setup>
/*
 * One order at its own address (T5 record).
 *
 * The record itself is `components/records/OrderRecord.vue`, which also stands beside the register when a row is
 * opened there. One part for both, so that the two readings of one order can never drift apart: what this page
 * carries is the address, the way back to the register, and the states of the request.
 *
 * It puts no name into the command bar. The bar then says what the register is called, which is where the reader is;
 * the record says what it is, where the reader is looking. The two were one word in two places before.
 */
import { computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import OrderRecord from '../components/records/OrderRecord.vue';
import RecordAway from '../components/records/RecordAway.vue';
import StateBlock from '../components/StateBlock.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const route = useRoute();
const { t } = useI18n();

const terminology = useTerminologyStore();
terminology.load();

const { data, state, error, load, blocked } = useResource(() => records.order(route.params.id));
const order = computed(() => data.value?.data ?? null);

/* A document number says little among open windows, so what it is follows it. */
useWindowName(() => [tabShown.value, order.value?.number ?? null, terminology.term('order', t('orders.number'))]);

onMounted(load);
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <!-- Whose records these are stays where it stands on every other page: switching it makes this one another
             company's document, and the server answers that for itself. -->
        <InBar place="scope"><ScopePill /></InBar>

        <RecordAway v-if="blocked" kind="order" :state="state" :error="error" page back="/orders" :list="terminology.term('orders', t('orders.title'))" @retry="load" />
        <StateBlock v-else-if="!order" state="loading" page :rows="5" />
        <OrderRecord v-else :order="order" />
    </PageBody>
</template>
