<script setup>
/*
 * One invoice, credit note or supplier bill at its own address (T5 record).
 *
 * The record itself is `components/records/InvoiceRecord.vue`, which also stands beside the register when a row is
 * opened there. This page carries the address, the states of the request, and nothing else.
 */
import { computed, onMounted, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageBody from '../components/PageBody.vue';
import InBar from '../components/frame/InBar.vue';
import ScopePill from '../components/ScopePill.vue';
import InvoiceRecord from '../components/records/InvoiceRecord.vue';
import RecordAway from '../components/records/RecordAway.vue';
import PageComing from '../components/layout/PageComing.vue';
import { records } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { tabShown, useWindowName } from '../composables/useWindowName.js';
import { useI18n } from '../i18n/index.js';

const route = useRoute();
const { t } = useI18n();

const { data, state, error, load, blocked } = useResource(() => records.invoice(route.params.id));
const invoice = computed(() => data.value?.data ?? null);

useWindowName(() => [tabShown.value, invoice.value?.number ?? null, t('invoices.number')]);

onMounted(load);
watch(() => route.params.id, () => load());
</script>

<template>
    <PageBody>
        <InBar place="scope"><ScopePill /></InBar>

        <RecordAway v-if="blocked" kind="invoice" :state="state" :error="error" page back="/invoices" :list="t('invoices.title')" @retry="load" />
        <PageComing v-else-if="!invoice" state="loading" form="step" />
        <InvoiceRecord v-else :invoice="invoice" />
    </PageBody>
</template>
