<script setup>
/* What an adviser asked the business for, and what they were answered. */
import { computed } from 'vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import RequestRows from '../../components/legal/advisors/RequestRows.vue';
import UiButton from '../../components/UiButton.vue';
import { myEngagement as api } from '../../api/endpoints.js';
import { raising } from '../../components/legal/portal/raising.js';
import { useAct } from '../../composables/useAct.js';
import { useDialog } from '../../composables/useDialog.js';
import { useMyEngagement } from '../../composables/useMyEngagement.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const mine = useMyEngagement();
const requests = mine.asks((entity, signal) => api.requests(entity, signal));
const dialog = useDialog(() => requests.load());
const act = useAct();

const rows = computed(() => requests.data.value?.data ?? []);
/** Answered ones are the adviser's to read and close. What waits for the business comes after them. */
const parts = computed(() => [
    { key: 'answered', rows: rows.value.filter(({ state }) => state === 'answered') },
    { key: 'waiting', rows: rows.value.filter(({ state }) => state === 'open') },
    { key: 'over', rows: rows.value.filter(({ state }) => !['answered', 'open'].includes(state)) },
].filter((part) => part.rows.length > 0));

const raise = () => dialog.ask(raising({ t, locale: locale.value, entity: mine.entityId.value }));
const close = async (request) => { if (await act.run(() => api.close(mine.entityId.value, request.id))) requests.load(); };
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.requests')" :mine="mine" :resource="requests">
    <template #actions>
      <UiButton variant="primary" :loading="dialog.opening.value !== null" @click="raise">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <NothingYet v-if="rows.length === 0" :text="t('legal.portal.requests.none')" />
    <PageSection v-for="part in parts" :key="part.key" :title="t(`legal.portal.requests.${part.key}`)">
      <RequestRows :requests="part.rows" :entity="mine.entityId.value" own>
        <template #acts="{ request }">
          <UiButton v-if="request.may_close" size="sm" variant="ghost" :disabled="act.busy.value" @click="close(request)">{{ t('legal.portal.requests.close') }}</UiButton>
        </template>
      </RequestRows>
    </PageSection>
    <RefusalNote :reasons="act.refusals.value" />
    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>
