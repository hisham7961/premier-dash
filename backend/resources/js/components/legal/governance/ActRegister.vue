<script setup>
/*
 * The decisions of a company's bodies, the latest first, each opening on its own page.
 *
 * `kinds` keeps it to some of them, for a page about dividends or meetings.
 */
import { computed, ref, watch } from 'vue';
import OpenableName from '../../OpenableName.vue';
import FilterBar from '../FilterBar.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { chipOf, titleOfAct, whenDecided } from '../../../lib/decisionWords.js';
import { dividendLine } from '../../../lib/dividendWords.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api } from '../../../api/endpoints.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    kinds: { type: Array, default: null },
    /** Draws the two menus that narrow the whole register. */
    filters: { type: Boolean, default: false },
    empty: { type: String, required: true },
});

/** What the list holds each time it is read, `whole` only when nothing narrows it, and `unread` whether it failed to answer. */
const emit = defineEmits(['read', 'whole', 'unread']);

const { t, locale } = useI18n();
const { entityId, words, catalogue } = useEntityRecord();
const kind = ref('');
const state = ref('');

if (props.filters) catalogue.ensureDecisions();

const acts = useAbout((entity, signal) => api.governanceActs(entity, {
    ...(kind.value ? { kind: kind.value } : {}), ...(state.value ? { record_state: state.value } : {}),
}, signal), () => [kind.value, state.value].join());

const kindOptions = computed(() => catalogue.decisionKinds.map(({ key }) => ({ value: key, label: t(`legal.governance.kind.${key}`) }))
    .sort((a, b) => a.label.localeCompare(b.label, locale.value)));
const stateOptions = computed(() => ['drafted', 'recorded', 'withdrawn', 'superseded'].map((key) => ({ value: key, label: t(`legal.governance.state.${key}`) })));

const rows = computed(() => (acts.data.value?.data ?? [])
    .filter((act) => props.kinds === null || props.kinds.includes(act.kind))
    .map((act) => ({
        /* A title that is withheld names nothing: the kind of the decision stands in its place, and that it is withheld beside the day. */
        id: act.id, act, waits: act.record_state === 'drafted' || act.effect.state === 'awaiting_registration', title: act.masked ? t(`legal.governance.kind.${act.kind}`) : titleOfAct(act, words.value), chip: chipOf(act, words.value),
        about: [act.masked ? titleOfAct(act, words.value) : t(`legal.governance.kind.${act.kind}`), whenDecided(act, words.value), dividendLine(act, words.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
    })));
watch(rows, (all) => emit('read', all), { immediate: true });
const narrowed = computed(() => kind.value !== '' || state.value !== '');
watch(() => acts.data.value, (read) => { if (read && !narrowed.value) emit('whole', rows.value); }, { immediate: true });
watch(() => acts.error.value !== null, (failed) => emit('unread', failed), { immediate: true });
</script>

<template>
  <FilterBar v-if="filters" class="register__filters">
    <UiField :label="t('legal.governance.kindFilter')" for-id="decision-kind">
      <UiSelect id="decision-kind" v-model="kind" :options="kindOptions" :placeholder="t('legal.governance.anyKind')" />
    </UiField>
    <UiField :label="t('legal.governance.stateFilter')" for-id="decision-state">
      <UiSelect id="decision-state" v-model="state" :options="stateOptions" :placeholder="t('legal.governance.anyState')" />
    </UiField>
  </FilterBar>
  <ResourceState :resource="acts" :rows="3">
    <ul v-if="rows.length > 0" class="register">
      <li v-for="row in rows" :key="row.id">
        <OpenableName class="register__one" :to="{ name: 'legal.decision', params: { act: row.id }, query: { entity: entityId } }">
          <span class="register__what">
            <bdi class="register__title">{{ row.title }}</bdi>
            <span class="register__about">{{ isolateFigures(row.about) }}</span>
          </span>
          <StatusChip :tone="row.chip.tone" :label="row.chip.label" />
        </OpenableName>
      </li>
    </ul>
    <p v-else class="register__none">{{ narrowed ? t('table.noResults') : empty }}</p>
  </ResourceState>
</template>

<style scoped>
.register { margin: 0; padding: 0; list-style: none; }
.register__one {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: var(--space-2) var(--space-4);
    padding-block: var(--space-3);
    color: inherit;
    text-decoration: none;
}
.register__one:hover .register__title { text-decoration: underline; text-underline-offset: 4px; }
.register__one:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; border-radius: var(--corner-small); }
.register__what { min-width: 0; }
.register__title { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.register__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.register__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.register__filters { margin-block-end: var(--space-3); }
@media (max-width: 480px) { .register__one { flex-direction: column; align-items: flex-start; } }
</style>
