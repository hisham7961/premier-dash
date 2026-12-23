<script setup>
/*
 * The frame of an adviser's own pages: whose engagement this is and until when, the pages beside
 * this one, and what became of an engagement that does not stand today. One that has ended is named
 * and dated, with what was kept: its pages are closed, and not missing.
 */
import { computed, useId } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../FactList.vue';
import LegalPage from '../LegalPage.vue';
import PortalTabs from './PortalTabs.vue';
import ResourceState from '../../ResourceState.vue';
import StandingLead from '../StandingLead.vue';
import StateBlock from '../../StateBlock.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** What `useMyEngagement()` gave the page. */
    mine: { type: Object, required: true },
    /** What the page asked for. A page that asks for nothing at first has none. */
    resource: { type: Object, default: null },
    rows: { type: Number, default: 5 },
});

const { t, locale } = useI18n();
const route = useRoute();
const id = useId();
const name = (row) => inLocale(row, 'name', locale.value);
const day = (value) => formatDate(value, locale.value);

const held = computed(() => props.mine.engagement.value);
const others = computed(() => props.mine.all.value.map(({ entity, state_label: label, state }) => ({
    value: entity.id,
    label: state === 'standing' ? name(entity) : `${name(entity)} (${name(label)})`,
})));
/** Beneath a list the entity is named beside the way back, so it is not said again here. */
const subtitle = computed(() => {
    if (!held.value) return null;
    const field = name(held.value.discipline_label);

    return route.meta.within ? field : t('legal.portal.for', { field, entity: asWritten(name(held.value.entity)) });
});

const became = computed(() => {
    const { state, from, until, ended_at: at } = held.value;
    if (state === 'not_begun') return { why: t('legal.portal.closed.notBegun', { date: day(from) }), notes: [] };

    return {
        why: state === 'revoked' ? t('legal.portal.closed.revoked', { date: day(at) }) : t('legal.portal.closed.ended', { date: day(until) }),
        notes: [t('legal.portal.closed.kept')],
    };
});
const terms = computed(() => [
    { key: 'purpose', label: t('legal.adviser.engage.purpose'), value: held.value.purpose },
    { key: 'from', label: t('legal.adviser.engage.from'), value: day(held.value.from) },
    { key: 'until', label: t('legal.adviser.engage.until'), value: day(held.value.until) },
]);

/** The server refuses in words of its own, which say more than "forbidden": turned off, ended a minute ago. */
const refused = computed(() => (props.resource?.state.value === 'forbidden' ? refusalsOf(props.resource.error.value, t, locale.value)[0] : null));
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle" :whose="held ? name(held.entity) : false">
    <template #actions><slot v-if="mine.stands.value" name="actions" /></template>
    <template v-if="others.length > 1 || (others.length === 1 && !held)" #choices>
      <UiField :label="t('legal.portal.which')" :for-id="id" class="which">
        <UiSelect :id="id" :model-value="mine.entityId.value ?? ''" :options="others" :placeholder="t('legal.frame.choose')" @update:model-value="mine.choose(Number($event))" />
      </UiField>
    </template>

    <PortalTabs v-if="held && mine.stands.value && !route.meta.within" />

    <StateBlock v-if="!held" state="empty" :title="t(others.length > 0 ? 'legal.portal.notYours' : 'legal.portal.nothingYet')" :body="t(others.length > 0 ? 'legal.portal.notYoursBody' : 'legal.portal.nothingYetBody')" :retryable="false" />
    <StandingLead v-else-if="!mine.stands.value" :label="t('legal.portal.title')" :standing="name(held.state_label)" :why="became.why" :notes="became.notes">
      <FactList :facts="terms" />
    </StandingLead>
    <StateBlock v-else-if="refused" state="forbidden" :title="t('legal.portal.closed.title')" :body="refused" :retryable="false" />
    <ResourceState v-else-if="resource" :resource="resource" :rows="rows"><slot /></ResourceState>
    <slot v-else />
  </LegalPage>
</template>

<style scoped>
.which { flex: 0 1 560px; min-width: 0; }
</style>
