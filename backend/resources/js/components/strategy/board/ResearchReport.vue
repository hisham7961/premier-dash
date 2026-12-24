<script setup>
/* What the research found in some days, as a file with its sources. It is kept where the reader's other files are, and closes with their right to it. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const { t } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key) => t(`strategy.board.report.${key}`);
const may = computed(() => auth.can('strategy.export') && auth.can('reports.export'));
const dialog = useDialog((made) => { if (made.some_are_withheld) useUiStore().toast(word('withheld'), 'info'); });

const ask = () => dialog.ask({
    title: word('title'), body: word('note'), action: word('make'), said: word('made'),
    fields: [
        { key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), required: true },
        { key: 'format', type: 'choice', label: word('format'), options: ['xlsx', 'csv', 'pdf'].map((value) => ({ value, label: word(value) })), start: 'xlsx', required: true },
    ],
    async send(body) {
        const { data } = await center.post('/research-report', body);
        await saveResponse(await exportsApi.download(tokenOf(data.download_url)), `research-${body.from}-${body.to}.${body.format}`);

        return data;
    },
});
</script>

<template>
  <span v-if="may">
    <UiButton @click="ask">{{ word('title') }}</UiButton>
    <LegalDialog :dialog="dialog" />
  </span>
</template>
