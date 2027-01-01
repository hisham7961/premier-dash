<script setup>
/*
 * The frame of an adviser's own pages: whose engagement this is and until when, the pages beside
 * this one, and what became of an engagement that does not stand today. One that has ended is named
 * and dated, with what was kept: its pages are closed, and not missing.
 */
import { computed, useId } from 'vue';
import { useRoute } from 'vue-router';
import BarField from '../../frame/BarField.vue';
import FactList from '../FactList.vue';
import HoldsAlong from '../advisors/HoldsAlong.vue';
import InBar from '../../frame/InBar.vue';
import LegalPage from '../LegalPage.vue';
import PageComing from '../../layout/PageComing.vue';
import PortalTabs from './PortalTabs.vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import Tile from '../../layout/Tile.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { dayOn, formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What `useMyEngagement()` gave the page. */
    mine: { type: Object, required: true },
    /** What the page asked for. A page that asks for nothing at first has none. */
    resource: { type: Object, default: null },
    rows: { type: Number, default: 5 },
    /** The shape of the first pieces while they come, where the page has more than rows (`PageComing`). */
    form: { type: String, default: null },
    /** The first piece says whose house it is, so the bar does not. */
    saysWhose: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
/** In a hand the house stands at the end of the row of the pages, which has room for it: a row of its own would hold a name alone. */
const narrow = useNarrow();
const route = useRoute();
const id = useId();
const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);

const held = computed(() => props.mine.engagement.value);
const others = computed(() => props.mine.all.value.map(({ entity, state_label: label, state }) => ({
    value: entity.id,
    label: state === 'standing' ? name(entity) : `${name(entity)} (${name(label)})`,
})));
/** Beneath a list the field and the house stand beside the way back, in one line as on an engagement; on the others they are told in a sentence. */
const whose = computed(() => {
    if (!held.value) return false;

    return route.meta.within ? inOneLine([name(held.value.discipline_label), name(held.value.entity)], locale.value) : name(held.value.entity);
});
const subtitle = computed(() => (held.value && !route.meta.within ? t('legal.portal.for', { field: name(held.value.discipline_label), entity: asWritten(name(held.value.entity)) }) : null));

const became = computed(() => {
    const { state, from, until, ended_at: at } = held.value;
    if (state === 'not_begun') return { why: t('legal.portal.closed.notBegun', { date: day(from) }), notes: [] };

    return {
        why: state === 'revoked' ? t('legal.portal.closed.revoked', { date: day(at) }) : t('legal.portal.closed.ended', { date: day(until) }),
        notes: [t('legal.portal.closed.kept')],
    };
});
/** The days it held or will hold: to the day it was ended on, where that came before its own. */
const along = computed(() => {
    const { id: key, state, from, until, ended_at: at, discipline_label: field } = held.value;

    return [{ key, name: name(field), from, until: at ? dayOn(at) : until, looks: state === 'not_begun' ? 'not_begun' : 'over', says: name(held.value.state_label) }];
});
const terms = computed(() => [
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: held.value.purpose },
    { key: 'from', label: t('legal.adviser.engage.from'), value: day(held.value.from) },
    { key: 'until', label: t('legal.adviser.engage.until'), value: day(held.value.until) },
]);
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle" :whose="whose">
    <template #actions><slot v-if="mine.stands.value" name="actions" /></template>
    <template v-if="others.length > 1 || (others.length === 1 && !held)" #choices>
      <BarField :label="t('legal.portal.which')" :for-id="id">
        <UiSelect :id="id" :model-value="mine.entityId.value ?? ''" :options="others" :placeholder="t('legal.frame.choose')" @update:model-value="mine.choose(Number($event))" />
      </BarField>
    </template>
    <InBar v-if="held && others.length < 2 && !saysWhose && !route.meta.within" :place="narrow ? 'purpose' : 'scope'"><span class="house"><bdi>{{ asWritten(name(held.entity)) }}</bdi></span></InBar>

    <PortalTabs v-if="held && mine.stands.value && !route.meta.within" />

    <StateBlock v-if="!held" state="empty" :title="t(others.length > 0 ? 'legal.portal.notYours' : 'legal.portal.nothingYet')" :body="t(others.length > 0 ? 'legal.portal.notYoursBody' : 'legal.portal.nothingYetBody')" :retryable="false" />
    <Tile v-else-if="!mine.stands.value" rank="lead" :title="asWritten(name(held.entity))" :wide="12" class="closed">
      <p class="closed__state">{{ name(held.state_label) }}</p>
      <p class="closed__why">{{ isolateFigures(became.why) }}</p>
      <p v-for="note in became.notes" :key="note" class="closed__note">{{ note }}</p>
      <HoldsAlong :items="along" :today="today()" :label="t('legal.portal.title')" class="closed__along" />
      <FactList :facts="terms" />
    </Tile>
    <ResourceState v-else-if="resource" :resource="resource" :rows="rows">
      <template v-if="form" #coming="{ state, closed }"><PageComing :state="state" :told="closed" :form="form" words @retry="resource.load()" /></template>
      <slot />
    </ResourceState>
    <slot v-else />
  </LegalPage>
</template>

<style scoped>
.closed p { margin: 0; line-height: var(--leading-body); }
.closed .closed__state { margin-block-start: var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.closed .closed__why { margin-block-start: var(--space-2); font-size: var(--type-3); }
.closed .closed__note { font-size: var(--type-1); color: var(--text-2); }
.closed__along { margin-block: var(--space-5); }
.house { display: inline-flex; align-items: center; max-inline-size: 24rem; min-block-size: 40px; padding-inline: var(--space-4); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); background: var(--tile); border-radius: var(--corner-pill); }
@media (max-width: 899px) { .house { order: -1; max-inline-size: calc(100vw - 210px); padding-inline: var(--space-1); background: none; text-align: start; } }
</style>
