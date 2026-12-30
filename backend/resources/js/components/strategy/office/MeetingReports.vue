<script setup>
/* Reports of the reader's own that lie beside the meeting: finished ones, and the brief itself as a file. Each is opened where every file is. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    meeting: { type: Object, required: true },
    work: { type: Object, required: true },
});
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const opens = useOpenable();
const word = (key) => t(`strategy.office.office.${key}`);
const lay = (id) => center.post(`/office/meetings/${props.meeting.id}/reports`, { export_id: id });

const rows = computed(() => props.meeting.reports.map((one) => ({
    key: one.id, name: inLocale(one, 'name', locale.value), about: [formatDateTime(one.made_at, locale.value), one.format.toUpperCase()],
})));
const dialog = useDialog(() => emit('done'));
const add = () => dialog.ask(async () => {
    const { data } = await exportsApi.index();
    const there = new Set(props.meeting.reports.map(({ id }) => id));
    const finished = data.recent.filter(({ id, status }) => status === 'completed' && !there.has(id));
    if (finished.length === 0) return { title: word('addReport'), tells: [word('noneFinished')] };

    return {
        title: word('addReport'), action: word('addReport'), said: word('added'),
        fields: [{ key: 'export_id', type: 'choice', label: word('whichReport'), required: true, wide: true, options: finished.map((one) => ({ value: one.id, label: `${inLocale(one, 'name', locale.value)}, ${one.format.toUpperCase()}` })) }],
        send: (body) => lay(Number(body.export_id)),
    };
});
/** The brief as a file, and at once beside the meeting it was made in. */
const makeFile = () => props.work.takeAlong('pdf', async ({ id }) => {
    await lay(id);
    emit('done');
});
</script>

<template>
  <Tile :title="word('reports')" :wide="5">
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="word('noReports')" />
    <p v-if="meeting.reports_gone > 0" class="gone">{{ isolateFigures(tn('strategy.office.office.reportsGone', meeting.reports_gone)) }}</p>
    <OpenableLink v-if="rows.length > 0" class="way" to="/exports">{{ word('toReports') }}</OpenableLink>
    <div class="acts">
      <UiButton v-if="opens({ name: 'exports' })" size="sm" :loading="dialog.opening.value !== null" @click="add">{{ word('addReport') }}</UiButton>
      <UiButton v-if="work.mayTakeAlong.value" size="sm" :loading="work.fetching.value === 'pdf'" @click="makeFile">{{ word('makeFile') }}</UiButton>
    </div>
    <LegalDialog :dialog="dialog" />
  </Tile>
</template>

<style scoped>
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-3); }
.gone { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
