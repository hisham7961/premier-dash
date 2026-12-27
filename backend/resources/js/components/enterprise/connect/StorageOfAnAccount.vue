<script setup>
/* The storages a provider puts the reports of one account in, each with its whole name, and what a person says of it. Nothing stands here where the provider names none. */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The number of the account, and `GET accounts/{account}/life` of it. */
    account: { type: Number, required: true }, life: { type: Object, required: true },
});
const emit = defineEmits(['decided']);
const TONE = { asked: 'warning', approved: 'positive' };
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.reports.${key}`, values);
const api = useEnterpriseApi();
const dialog = useDialog(() => emit('decided'));
const at = (moment) => formatDateTime(moment, locale.value);
const mayDecide = computed(() => props.life.may.includes('decide_storage'));
const rows = computed(() => (props.life.storages ?? []).map((one) => ({
    key: one.id, one, name: one.host, state: inLanguage(locale.value, one.says, one.says_ar), tone: TONE[one.state] ?? 'neutral',
    about: [one.seen_at ? word('met', { at: at(one.seen_at) }) : null, one.decided_by ? word('decided', { name: asWritten(one.decided_by), at: at(one.decided_at) }) : null],
})));
const waiting = computed(() => rows.value.find(({ one }) => one.state === 'asked')?.one ?? null);

// The name goes along: nobody says yes to another one than they saw.
const decide = (one, how) => dialog.ask({
    title: word(`${how}Title`), body: word(`${how}Says`, { host: one.host }), action: word(how), said: word({ approve: 'approved', refuse: 'refused', takeBack: 'takenBack' }[how]), danger: how === 'takeBack', fields: [],
    send: () => api.put(`/accounts/${props.account}/storages/${one.id}`, { approve: how === 'approve', host: one.host }),
});
</script>

<template>
  <PageSection v-if="rows.length > 0" :title="word('title')" :subtitle="word('says')">
    <AlertBanner v-if="waiting" tone="warning" icon="!" :title="word('waits')" :body="word('waitsSays', { host: waiting.host })" />
    <RowList :rows="rows">
      <template v-if="mayDecide" #acts="{ row }">
        <UiButton v-if="row.one.state !== 'approved'" size="sm" :variant="row.one.state === 'asked' ? 'primary' : 'ghost'" @click="decide(row.one, 'approve')">{{ word('approve') }}</UiButton>
        <UiButton v-if="row.one.state === 'asked'" size="sm" variant="ghost" @click="decide(row.one, 'refuse')">{{ word('refuse') }}</UiButton>
        <UiButton v-if="row.one.state === 'approved'" size="sm" variant="ghost" @click="decide(row.one, 'takeBack')">{{ word('takeBack') }}</UiButton>
      </template>
    </RowList>
    <LegalDialog :dialog="dialog" />
  </PageSection>
</template>
