<script setup>
/*
 * What an adviser asked the business for, each beside its answer: what came back first, then what is still waited for, by the day it is
 * needed, and folded what is over.
 */
import { computed } from 'vue';
import AskedAnswered from '../../components/legal/portal/AskedAnswered.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PortalFrame from '../../components/legal/portal/PortalFrame.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { inOneLine } from '../../lib/bilingual.js';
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
const LIVE = ['answered', 'open'];
/** Answered ones are the adviser's to read and close. What waits for the business comes after them, the nearest day first. */
const parts = computed(() => [
    { key: 'answered', rows: rows.value.filter(({ state }) => state === 'answered') },
    { key: 'waiting', rows: rows.value.filter(({ state }) => state === 'open').sort((a, b) => (a.needed_on ?? '9').localeCompare(b.needed_on ?? '9')) },
].filter((part) => part.rows.length > 0));
const over = computed(() => rows.value.filter(({ state }) => !LIVE.includes(state)));

/** What lies in the fold, by name while it is short. */
const overSays = computed(() => inOneLine(over.value.slice(0, 3).map(({ title }) => title), locale.value));
const raise = () => dialog.ask(raising({ t, locale: locale.value, entity: mine.entityId.value }));
const close = async (request) => { if (await act.run(() => api.close(mine.entityId.value, request.id))) requests.load(); };
</script>

<template>
  <PortalFrame :title="t('legal.portal.tabs.requests')" :mine="mine" :resource="requests">
    <template #actions>
      <UiButton variant="primary" :loading="dialog.opening.value !== null" @click="raise">{{ t('legal.portal.ask.title') }}</UiButton>
    </template>

    <NothingYet v-if="rows.length === 0" :text="t('legal.portal.requests.none')" />
    <Tile v-for="part in parts" :key="part.key" :rank="part.key === parts[0].key ? 'lead' : null" :title="t(`legal.portal.requests.${part.key}`)" :wide="12">
      <AskedAnswered :requests="part.rows" :leads="part.key === parts[0].key" named :entity="mine.entityId.value">
        <template #acts="{ request }">
          <UiButton v-if="request.may_close" size="sm" variant="ghost" :disabled="act.busy.value" @click="close(request)">{{ t('legal.portal.requests.close') }}</UiButton>
        </template>
      </AskedAnswered>
    </Tile>
    <component :is="parts.length > 0 ? FoldedPart : Tile" v-if="over.length > 0" :label="t('legal.portal.requests.over')" :title="parts.length > 0 ? null : t('legal.portal.requests.over')" :says="parts.length > 0 ? overSays : undefined" :wide="12">
      <AskedAnswered :requests="over" :entity="mine.entityId.value" />
    </component>
    <RefusalNote :reasons="act.refusals.value" />
    <LegalDialog :dialog="dialog" />
  </PortalFrame>
</template>
