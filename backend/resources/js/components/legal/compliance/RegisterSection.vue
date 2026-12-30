<script setup>
/*
 * One register, as a part of the sheet of an area: its name with what may be done stands at the side, and beside it the entries that
 * want somebody, each with what is wrong in the sentence the server found. Those that stand as they should are one line of names under
 * them, which opens. Over every company at once each entry names its own and is opened under it.
 *
 * What narrows a register stands in the address under its own name. Several share a page, and a
 * reader who comes back from an entry finds each of them as they left it.
 */
import { computed, useId, watch } from 'vue';
import HiddenByOpening from '../HiddenByOpening.vue';
import EntryRows from './EntryRows.vue';
import FilterBar from '../FilterBar.vue';
import LeftOut from '../LeftOut.vue';
import HoldsLine from './HoldsLine.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../SearchField.vue';
import Stretch from '../../marks/Stretch.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useLegalList } from '../../../composables/useLegalList.js';
import { useI18n } from '../../../i18n/index.js';
import { choicesFrom, entryName, pagerOf, quoted, recordPlace, said, toneOf } from '../../../lib/compliance.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    /** The register as the server declares it. */
    kind: { type: Object, required: true },
    /** How many entries it has, whatever became of them, before anything narrows it. */
    held: { type: Number, required: true },
    workspace: { type: String, required: true },
    mayWrite: { type: Boolean, default: false },
    /** Counts up when something was written, so the entries are asked for again. */
    version: { type: Number, default: 0 },
});
defineEmits(['add']);

const { t, locale } = useI18n();
const { entityId } = useLegalEntity();
const heading = useId();

/** Only a register too long to read at a glance offers a search. */
const LONG = 10;
/** As many as are told apart without a count. */
const GLANCE = 3;

/* A list of choices that describes a person is in no address and in no filter. */
const CHOICES = props.kind.fields.filter(({ type, personal }) => type === 'choice' && !personal);
const NARROWS = ['status', ...CHOICES.map(({ key }) => key)];

function question({ ended, ...asked }) {
    const isChoice = (name) => CHOICES.some(({ key }) => key === name);

    return {
        kind: props.kind.key,
        per_page: 25,
        include_ended: ended ? 1 : null,
        ...Object.fromEntries(Object.entries(asked).map(([name, value]) => [isChoice(name) ? `filter[${name}]` : name, value])),
    };
}

const register = useLegalList(
    (whose, asked, signal) => api.records(whose, question(asked), signal),
    ['search', 'ended', ...NARROWS], ['place', 'activity', 'form'], { several: true, under: props.kind.key, opens: { ended: 1 } },
);
const { resource: entries, rows, filters, every, viewed } = register;
watch(() => props.version, () => entries.load());

const meta = computed(() => entries.data.value?.meta ?? {});
const pager = computed(() => (every.value ? meta.value : pagerOf(meta.value)));
const narrowed = computed(() => register.narrowed(['search', ...NARROWS]) > 0);

const menus = computed(() => [
    { key: 'status', label: t('legal.compliance.report.status'), options: choicesFrom(props.kind.statuses, locale.value) },
    ...CHOICES.map((field) => ({ key: field.key, label: said(field, locale.value), options: choicesFrom(field.options, locale.value) })),
]);

/* The entries that want somebody stand first; what is as it should be is named in one line, and what has ended is under both. */
const asks = (row) => row.findings.length + row.missing.length > 0 || ['danger', 'warning'].includes(toneOf(row.standing));
const wanting = computed(() => rows.value.filter(asks));
const calm = computed(() => {
    const groups = new Map();
    for (const row of rows.value.filter((one) => !asks(one))) {
        const word = said(row, locale.value, 'standing_label');
        groups.set(word, [...(groups.get(word) ?? []), row]);
    }

    return [...groups].map(([word, of]) => ({
        word, rows: of, holds: toneOf(of[0].standing) === 'positive',
        items: of.map((row) => ({ key: row.id, name: entryName(props.kind, row, { t, locale: locale.value }), to: recordPlace(props.workspace, row.module, row.id, every.value ? row.legal_entity_id : entityId.value) })),
    }));
});
/** Whoever looks after every one of them, said once. */
const keeper = computed(() => {
    const names = new Set(rows.value.map((row) => row.owner?.name ?? null));

    return !every.value && rows.value.length > 1 && names.size === 1 ? t('legal.compliance.ownedBy', { name: quoted([...names][0]) || t('legal.compliance.nobody') }) : null;
});

/** How its entries stand, one stretch for each word: only where all of them are on the page and are more than a glance. */
const LOOKS = { danger: ['full', 'coral'], warning: ['open', 'amber'], positive: ['full', 'teal'] };
const standing = computed(() => {
    if (every.value || narrowed.value || (pager.value.last_page ?? 1) > 1 || rows.value.length <= GLANCE) return [];
    const by = new Map();
    for (const row of [...wanting.value, ...calm.value.flatMap((group) => group.rows)]) by.set(row.standing, [...(by.get(row.standing) ?? []), row]);

    return [...by].map(([key, of]) => {
        const [look, hue] = LOOKS[toneOf(key)] ?? ['rest', 'graphite'];

        return { key, look, hue, n: of.length, says: isolateFigures(t('legal.compliance.countOf', { what: said(of[0], locale.value, 'standing_label'), n: formatNumber(of.length, { locale: locale.value }) })) };
    });
});

/** What has ended is counted for one company. Over several, it is only said that there is some. */
const showEnded = computed(() => {
    if (every.value) return (meta.value.companies ?? []).some(({ counts }) => counts.ended > 0) ? t('legal.compliance.showEndedOfEvery') : null;

    return meta.value.ended > 0 ? t('legal.compliance.showEnded', { n: formatNumber(meta.value.ended, { locale: locale.value }) }) : null;
});

const nothing = computed(() => t(narrowed.value ? 'legal.compliance.noMatch' : viewed.value ? 'legal.view.nothing' : 'legal.compliance.noEntries'));
</script>

<template>
  <section class="register" :aria-labelledby="heading">
    <header class="register__side">
      <h3 :id="heading" class="register__name">{{ said(kind, locale, 'plural') }}</h3>
      <template v-if="standing.length > 0">
        <div class="register__bar" aria-hidden="true"><Stretch v-for="part in standing" :key="part.key" :look="part.look" :hue="part.hue" :round="4" :style="{ flexGrow: part.n }" /></div>
        <p class="register__says register__stands"><span v-for="part in standing" :key="part.key">{{ part.says }}</span></p>
      </template>
      <p v-if="keeper" class="register__says">{{ keeper }}</p>
      <div class="register__acts">
        <UiButton v-if="mayWrite && !every" size="sm" @click="$emit('add', kind)">{{ t('legal.compliance.addTo') }}</UiButton>
        <FilterBar v-if="held > 1" :hidden="register.narrowed(NARROWS)">
          <SearchField v-if="held > LONG" :id="`${kind.key}-search`" :model-value="filters.search" :label="t('legal.compliance.search')" @update:model-value="register.set({ search: $event })" />
          <template #more>
            <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`${kind.key}-${menu.key}`">
              <UiSelect :id="`${kind.key}-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" :placeholder="t('legal.compliance.report.every')" @update:model-value="register.set({ [menu.key]: $event })" />
            </UiField>
          </template>
        </FilterBar>
        <UiButton v-if="narrowed" size="sm" variant="ghost" @click="register.clear()">{{ t('legal.frame.clearFilters') }}</UiButton>
      </div>
    </header>
    <div class="register__main">
      <ResourceState :resource="entries" :rows="3">
        <HiddenByOpening v-if="register.hidden.value > 0" :list="register" :opens-with="t('legal.view.notEnded')" />
        <p v-else-if="rows.length === 0" class="register__says">{{ nothing }}</p>
        <template v-else>
          <EntryRows v-if="wanting.length > 0" :kind="kind" :rows="wanting" :workspace="workspace" :entity="every ? null : entityId" :owned="!keeper" />
          <HoldsLine v-for="group in calm" :key="group.word" :word="group.word" :items="group.items" v-bind="group.holds ? {} : { icon: 'minus', hue: 'graphite' }">
            <EntryRows quiet :kind="kind" :rows="group.rows" :workspace="workspace" :entity="every ? null : entityId" :owned="!keeper" />
          </HoldsLine>
        </template>
        <TablePager v-if="(pager.last_page ?? 1) > 1" :meta="pager" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </ResourceState>
      <UiButton v-if="showEnded && filters.status === '' && register.hidden.value === 0" class="register__ended" size="sm" variant="ghost" @click="register.set({ ended: filters.ended ? undefined : 1 })">{{ filters.ended ? t('legal.compliance.hideEnded') : showEnded }}</UiButton>
      <LeftOut :meta="meta" />
    </div>
  </section>
</template>

<style scoped>
.register { display: grid; gap: var(--space-4) var(--space-6); min-inline-size: 0; padding: var(--space-5) var(--table-inset); }
.register + .register { border-block-start: 1px solid var(--line); }
.register__side { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; }
.register__name { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.register__bar { display: flex; gap: var(--space-1); block-size: var(--space-3); }
.register__bar > * { flex: 1 1 0; block-size: 100%; min-inline-size: var(--space-2); }
.register__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.register__stands { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.register__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-1); }
@media (max-width: 640px) { .register__acts > :deep(.filters:has(.filters__more[open])) { flex-basis: 100%; } }
.register__main { display: grid; align-content: start; gap: var(--space-3); min-inline-size: 0; --table-inset: 0px; }
.register__ended { justify-self: start; }
@container (min-width: 60rem) { .register { grid-template-columns: minmax(12rem, 1fr) minmax(0, 3.6fr); } }
</style>
