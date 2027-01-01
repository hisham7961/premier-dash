<script setup>
/*
 * The storages a provider puts the reports of one account in, each with its whole name, and what a person says of it. The one a
 * reading waits for stands on lime where this reader decides it. Nothing stands here where the provider names none.
 */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime } from '../../../lib/format.js';
import { asWritten } from '../../../lib/bilingual.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The number of the account, and `GET accounts/{account}/life` of it. */
    account: { type: Number, required: true }, life: { type: Object, required: true },
    /** `waiting`: the one a reading waits for alone, as a piece beside what leads. `others`: all but that one. */
    only: { type: String, default: null }, grips: { type: Object, default: () => ({}) },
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
/** When a reading met the one that waits, and who decided of it before. */
const met = computed(() => rows.value.find(({ one }) => one === waiting.value)?.about.filter(Boolean) ?? []);
const listed = computed(() => (props.only === 'others' ? rows.value.filter(({ one }) => one !== waiting.value) : rows.value));

// The name goes along: nobody says yes to another one than they saw.
const decide = (one, how) => dialog.ask({
    title: word(`${how}Title`), about: one.host, body: word(`${how}Says`, { host: one.host }), action: word(how), said: word({ approve: 'approved', refuse: 'refused', takeBack: 'takenBack' }[how]), danger: how === 'takeBack', fields: [],
    send: () => api.put(`/accounts/${props.account}/storages/${one.id}`, { approve: how === 'approve', host: one.host }),
});
</script>

<template>
  <Tile v-if="only === 'waiting' && waiting" v-bind="onSignal(mayDecide)" :title="word('waits')" :wide="12" :grips="grips">
    <p class="host"><bdi>{{ waiting.host }}</bdi></p>
    <p class="says">{{ isolateFigures(word('waitsSays', { host: waiting.host })) }}</p>
    <p v-for="one in met" :key="one" class="says">{{ isolateFigures(one) }}</p>
    <div v-if="mayDecide" class="do">
      <UiButton variant="primary" @click="decide(waiting, 'approve')">{{ word('approve') }}</UiButton>
      <UiButton variant="ghost" @click="decide(waiting, 'refuse')">{{ word('refuse') }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </Tile>
  <Tile v-else-if="only !== 'waiting' && listed.length > 0" :title="word('title')" :wide="12">
    <p class="says">{{ word('says') }}</p>
    <p v-if="waiting && only === null" class="says"><b>{{ word('waits') }}</b><br>{{ isolateFigures(word('waitsSays', { host: waiting.host })) }}</p>
    <RowList :rows="listed">
      <template v-if="mayDecide" #acts="{ row }">
        <UiButton v-if="row.one.state !== 'approved'" size="sm" :variant="row.one.state === 'asked' ? 'primary' : 'ghost'" @click="decide(row.one, 'approve')">{{ word('approve') }}</UiButton>
        <UiButton v-if="row.one.state === 'asked'" size="sm" variant="ghost" @click="decide(row.one, 'refuse')">{{ word('refuse') }}</UiButton>
        <UiButton v-if="row.one.state === 'approved'" size="sm" variant="ghost" @click="decide(row.one, 'takeBack')">{{ word('takeBack') }}</UiButton>
      </template>
    </RowList>
    <LegalDialog :dialog="dialog" />
  </Tile>
</template>

<style scoped>
.host { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.says { margin: var(--space-2) 0 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-4); }
</style>
