<script setup>
/* The documents one closing rests on, and which step each is for. */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import FileChoice from '../FileChoice.vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiIcon from '../../UiIcon.vue';
import ResourceState from '../../ResourceState.vue';
import { isolateFigures } from '../../figureText.js';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { closing as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useDownload } from '../../../composables/useDownload.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { fileSize } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { fetching, download } = useDownload();

const list = useCompanyResource((signal) => api.documents(props.one.id, signal), () => props.one.id);
const steps = computed(() => props.one.readiness.checklist.items);
const step = (key) => (key ? inLocale(steps.value.find((item) => item.key === key), 'label', locale.value) ?? key : t('legal.closing.documents.anyStep'));

const rows = computed(() => (list.data.value?.data ?? []).map((row) => ({
    key: row.id,
    row,
    name: row.withheld ? t('legal.closing.documents.withheld') : row.name,
    about: [
        step(row.item_key),
        row.set_aside && t('legal.closing.documents.setAside'),
        row.awaits_a_scan && t('legal.closing.documents.waits'),
        !row.withheld && t('legal.closing.documents.about', { size: fileSize(row.bytes, locale.value), name: asWritten(row.attached_by), date: formatDate(row.attached_at, locale.value) }),
    ],
})));

/** The ending of its name, as files are told apart by. */
const kindOf = (name) => (/\.([a-z0-9]{1,5})$/i.exec(name ?? '')?.[1] ?? '').toUpperCase();

/* ── Attaching one ─────────────────────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
const attaching = ref(false);
const file = ref(null);
const chosen = ref('');
const options = computed(() => [{ value: '', label: t('legal.closing.documents.anyStep') }, ...steps.value.map((item) => ({ value: item.key, label: inLocale(item, 'label', locale.value) }))]);

function start() {
    forget();
    [file.value, chosen.value, attaching.value] = [null, '', true];
}

async function attach() {
    if (!await run(() => api.attach(props.one.id, file.value, chosen.value))) return;
    attaching.value = false;
    useUiStore().toast(t('legal.closing.documents.said'), 'success');
    list.load();
}

const remove = (row) => ({
    title: t('legal.closing.documents.removeTitle'),
    about: row.withheld ? t('legal.closing.documents.withheld') : row.name,
    action: t('legal.closing.documents.remove'),
    body: t('legal.closing.documents.removeBody'),
    danger: true,
    send: () => api.detach(row.id),
    after: () => list.load(),
});
</script>

<template>
  <TileGrid>
    <!-- Asked again after one was added or taken away, and no answer: what stood here before is not shown as how it is now. -->
    <ResourceState v-if="rows.length === 0 || !['ready', 'loading'].includes(list.state.value)" :resource="list" :rows="3">
      <Tile :wide="12" :title="t('legal.closing.documents.title')">
        <NothingYet :text="t('legal.closing.documents.none')"><UiButton v-if="one.may.work" variant="signal" size="sm" @click="start">{{ t('legal.closing.documents.attach') }}</UiButton></NothingYet>
      </Tile>
    </ResourceState>
    <template v-else>
      <!-- Each document is a paper of its own: what kind of file, for which step, and who brought it. -->
      <Tile v-for="row in rows" :key="row.key" class="paper" :wide="3" :level="3" :title="row.name">
        <span class="paper__kind" :class="row.row.withheld || row.row.set_aside || row.row.awaits_a_scan ? 'hatched' : 'is-open'" aria-hidden="true">{{ row.row.withheld ? '' : kindOf(row.row.name) }}</span>
        <p v-for="line in row.about.filter(Boolean)" :key="line" class="paper__line">{{ isolateFigures(line) }}</p>
        <template v-if="!row.row.withheld" #foot>
          <div class="paper__acts">
            <UiButton v-if="!row.row.set_aside && !row.row.awaits_a_scan" variant="secondary" size="sm" :loading="fetching === `document:${row.row.id}`" @click="download(() => api.document(row.row.id), row.row.name, `document:${row.row.id}`)">{{ t('legal.closing.documents.download') }}</UiButton>
            <UiButton v-if="one.may.work" variant="ghost" size="sm" @click="dialog.ask(remove(row.row))">{{ t('legal.closing.documents.remove') }}</UiButton>
          </div>
        </template>
      </Tile>
      <button v-if="one.may.work" type="button" class="paper__new" @click="start"><UiIcon name="plus" :size="26" />{{ t('legal.closing.documents.attach') }}</button>
    </template>

    <ActDialog :open="attaching" :title="t('legal.closing.documents.attach')" :action="t('legal.closing.documents.attach')" :missing="file === null" :busy="busy" :refusals="refusals" @close="attaching = false" @done="attach">
      <FileChoice v-model:file="file" required />
      <UiField :label="t('legal.closing.documents.step')" for-id="closing-step"><UiSelect id="closing-step" v-model="chosen" :options="options" /></UiField>
    </ActDialog>
  </TileGrid>
</template>

<style scoped>
.paper :deep(.tile__title) { font-size: var(--type-2); }
.paper__kind { display: grid; place-items: end start; inline-size: 74px; block-size: 92px; margin-block: var(--space-2) var(--space-3); padding: var(--space-2); border-radius: var(--corner-small) var(--corner-tile) var(--corner-small) var(--corner-small); font-size: var(--type-2); font-weight: var(--weight-lead); }
.paper__kind.is-open { background: var(--sky-hue); color: var(--sky-on); }
.paper__line { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.paper__line:first-of-type { font-weight: var(--weight-name); color: var(--text); }
.paper__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.paper__new { display: grid; place-content: center; justify-items: center; gap: var(--space-2); min-block-size: 200px; border: 2px dashed var(--rest-lit); border-radius: var(--corner-tile); background: none; color: var(--text-2); font: inherit; font-size: var(--type-2); font-weight: var(--weight-name); cursor: pointer; }
.paper__new:hover { border-color: var(--text); color: var(--text); }
@media (min-width: 1100px) { .paper__new { grid-column: span 3; } }
@media (max-width: 640px) { .paper__new { min-block-size: 96px; } }
</style>
