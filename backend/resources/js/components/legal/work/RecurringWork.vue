<script setup>
/* Work that comes round: when each turn is, who does it, and what became of the last one. */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import ActForm from '../ActForm.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkOn from './WorkOn.vue';
import { legalWork as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { heldOf, recurringFields, turnOf } from '../../../lib/legalWork.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    /** The one entity the page is narrowed to, or an empty string for all of them. */
    entity: { type: String, default: '' },
    mayWrite: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const directory = useLegalEntityStore();

const list = useCompanyResource((signal) => api.recurring(props.entity ? { entity: props.entity } : {}, signal), () => props.entity);
const rows = computed(() => list.data.value?.data ?? []);
const cadences = computed(() => list.data.value?.meta.cadences ?? []);
const whose = computed(() => props.entity === '' && directory.rows.length > 1);

/** Nothing set up is worth a line only to whoever could set something up. */
const drawn = computed(() => rows.value.length > 0 || (props.mayWrite && directory.rows.length > 0) || !['idle', 'loading', 'ready'].includes(list.state.value));

const lineFor = (row) => inOneLine([
    turnOf(row, { t, locale: locale.value }),
    row.assignee && t('legal.inbox.recurring.holder', { name: asWritten(row.assignee.name) }),
    whose.value && asWritten(inLocale(row.entity, 'name', locale.value)),
], locale.value);

function lastOf({ last }) {
    if (!last?.outcome) return null;

    return [
        t('legal.inbox.recurring.last', { date: formatDate(last.at, locale.value), outcome: said(last.why ?? last.outcome, locale.value) }),
        last.late_since && t('legal.inbox.recurring.late', { date: formatDate(last.late_since, locale.value) }),
    ].filter(Boolean).join(' ');
}

/* ── Setting one up, and changing it ───────────────────────────────────────────────────── */

const writing = ref(null);
/** Whose it is. Chosen before anything else, because it decides who may be given the work. */
const owner = ref('');
const people = useResource((signal) => api.holders({ kind: 'general', entity: owner.value }, signal));
watch(owner, (id) => { if (id) people.load(); });

function open(row = null) {
    owner.value = String(row?.entity.id ?? (props.entity || directory.entity?.id || directory.rows[0]?.id || ''));
    writing.value = { row };
}

const changing = computed(() => writing.value?.row ?? null);
const held = computed(() => (changing.value ? heldOf(changing.value) : {}));
const fields = computed(() => recurringFields(
    { cadences: cadences.value, people: people.data.value?.data ?? [], changing: changing.value !== null },
    { t, locale: locale.value, said },
));
const owners = computed(() => directory.rows.map((row) => ({ value: String(row.id), label: row.display_name || inLocale(row, 'name', locale.value) })));

const write = (body) => (changing.value
    // The company it is narrowed to is not asked about here, and is not lost by changing the rest.
    ? api.changeRecurring(changing.value.id, { ...body, company_id: changing.value.company?.id ?? null })
    : api.addRecurring({ ...body, entity_id: Number(owner.value) }));

/* ── Taking it away ────────────────────────────────────────────────────────────────────── */

const removing = ref(null);
const { busy, refusals, run, forget } = useAct();
const ask = (row) => { forget(); removing.value = row; };

async function remove() {
    if (!await run(() => api.removeRecurring(removing.value.id))) return;
    useUiStore().toast(t('legal.inbox.recurring.removed'), 'success');
    removing.value = null;
    list.load();
}
</script>

<template>
  <PageSection v-if="drawn" :title="t('legal.inbox.recurring.title')" :subtitle="rows.length > 0 ? t('legal.inbox.recurring.subtitle') : null" :framed="rows.length > 0">
    <template v-if="mayWrite" #actions>
      <UiButton size="sm" @click="open()">{{ t('legal.inbox.recurring.add') }}</UiButton>
    </template>
    <ResourceState :resource="list" :rows="2">
      <p v-if="rows.length === 0" class="nothing">{{ t('legal.inbox.recurring.none') }}</p>
      <ul v-else class="round">
        <li v-for="row in rows" :key="row.id">
          <div class="round__what">
            <p class="round__title"><bdi>{{ row.title }}</bdi></p>
            <p>{{ isolateFigures(lineFor(row)) }}</p>
            <p v-if="row.detail" class="round__quiet"><bdi>{{ row.detail }}</bdi></p>
            <p v-if="lastOf(row)" class="round__quiet">{{ isolateFigures(lastOf(row)) }}</p>
            <WorkOn v-if="row.work" :work="[row.work]" bare @changed="list.load()" />
          </div>
          <p v-if="row.enabled && row.next_on" class="round__next">{{ isolateFigures(t('legal.inbox.recurring.next', { date: formatDate(row.next_on, locale) })) }}</p>
          <p v-else-if="!row.enabled" class="round__next"><StatusChip tone="neutral" :label="t('legal.inbox.recurring.off')" /></p>
          <div v-if="mayWrite" class="round__acts">
            <UiButton size="sm" variant="ghost" :aria-label="t('legal.inbox.recurring.changeOf', { what: row.title })" @click="open(row)">{{ t('legal.inbox.recurring.change') }}</UiButton>
            <UiButton size="sm" variant="ghost" :aria-label="t('legal.inbox.recurring.removeOf', { what: row.title })" @click="ask(row)">{{ t('legal.inbox.recurring.remove') }}</UiButton>
          </div>
        </li>
      </ul>
    </ResourceState>

    <ActForm
      :open="writing !== null"
      :title="changing ? t('legal.inbox.recurring.changeOf', { what: asWritten(changing.title) }) : t('legal.inbox.recurring.add')"
      :action="changing ? t('app.save') : t('legal.inbox.recurring.add')"
      size="lg"
      :fields="fields"
      :held="held"
      :send="write"
      :said="changing ? t('app.saved') : t('legal.inbox.recurring.added')"
      @close="writing = null"
      @done="list.load()"
    >
      <UiField v-if="!changing && owners.length > 1" :label="t('legal.frame.entity')" for-id="recurring-entity" required>
        <UiSelect id="recurring-entity" v-model="owner" :options="owners" />
      </UiField>
    </ActForm>

    <ActDialog
      :open="removing !== null"
      :title="t('legal.inbox.recurring.removeTitle', { what: asWritten(removing?.title ?? '') })"
      :action="t('legal.inbox.recurring.remove')"
      :body="t('legal.inbox.recurring.removeBody')"
      danger
      size="sm"
      :busy="busy"
      :refusals="refusals"
      @close="removing = null"
      @done="remove"
    />
  </PageSection>
</template>

<style scoped>
.nothing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.round { margin: 0; padding: var(--space-2) 0; list-style: none; }
.round li { display: grid; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-5); }
.round p { margin: 0; overflow-wrap: anywhere; }
.round__what { min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.round .round__title { font-size: var(--type-2); color: var(--text); }
.round__quiet { color: var(--text-3); }
.round__next { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.round__acts { display: flex; gap: var(--space-1); margin-inline-start: calc(-1 * var(--space-3)); }
@media (min-width: 720px) {
    .round li { grid-template-columns: minmax(0, 1fr) auto auto; align-items: start; }
    .round__acts { grid-area: 1 / 2; margin: 0; }
    .round__next { grid-area: 1 / 3; min-width: 9.5rem; text-align: end; }
}
@media (max-width: 719px) { .round li { padding-inline: var(--space-4); } }
</style>
