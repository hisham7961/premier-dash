<script setup>
/* The pages of theirs that are read, how each answered last, and those that could not be read with the reason. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FirstFew from '../../FirstFew.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ rival: { type: Object, required: true } });
const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fields } = useRivalForms();
const dialog = useDialog(() => emit('changed'));
const word = (key, values) => t(`strategy.rivals.read.${key}`, values);
const mayManage = computed(() => auth.can('strategy.manage_watchlists') && ['suggested', 'confirmed'].includes(props.rival.state.value));
const isRead = (page) => page.state !== null && ['read', 'unchanged'].includes(page.state.value);

const rows = computed(() => props.rival.pages.map((page) => ({
    key: page.id, name: page.address, page,
    about: [
        `${labelOf(page.kind, locale.value)}. ${labelOf(page.found_by, locale.value)}.`,
        page.read_at ? word('at', { at: formatDateTime(page.read_at, locale.value) }) : word('never'),
        page.state && !isRead(page) ? { text: [labelOf(page.state, locale.value), sentenceOf(page.reason, locale.value)].filter(Boolean).join(': '), tone: 'danger' } : null,
    ],
})));
const add = () => dialog.ask(() => ({ title: word('add'), about: inLocale(props.rival, 'name', locale.value), body: word('addNote'), action: word('add'), fields: fields.page.value, send: (body) => center.post(`/rivals/${props.rival.id}/pages`, body) }));
const leave = computed(() => [{ key: 'leave', label: word('leave'), title: word('leaveTitle'), body: word('leaveNote'), danger: true }]);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <template v-if="mayManage && rows.length > 0" #actions><UiButton size="sm" @click="add">{{ word('add') }}</UiButton></template>
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: some }" :rows="rows" :most="8">
      <RowList :rows="some">
        <template v-if="mayManage" #acts="{ row }"><DecisionBar :acts="leave" :about="row.name" :act="() => center.delete(`/rivals/${rival.id}/pages/${row.page.id}`)" @done="emit('changed')" /></template>
      </RowList>
    </FirstFew>
    <NothingYet v-else :text="word('none')"><UiButton v-if="mayManage" size="sm" @click="add">{{ word('add') }}</UiButton></NothingYet>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>
