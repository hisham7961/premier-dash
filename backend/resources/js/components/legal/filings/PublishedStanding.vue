<script setup>
/*
 * How one version of a form or a taxonomy stands: whether filings may use it, what it still needs
 * first, whether its authority ever accepted anything made with it, and what this reader may do. What it is made of is drawn by the
 * page it stands on, in the default slot.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import LeadArea from '../../layout/LeadArea.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { usePublishedActs } from '../../../composables/usePublishedActs.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { periodsOf } from '../../../lib/filings.js';
import { formatDate } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    kind: { type: String, required: true },
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
    /** What else is true of it: a sentence each. */
    notes: { type: Array, default: () => [] },
    /** `[{ key, label, value, to }]` of its own, after the ones every version has. */
    facts: { type: Array, default: () => [] },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const acts = usePublishedActs(props.kind, () => props.one);

const mayWrite = computed(() => auth.can('legal.manage_jurisdictions'));
const waiting = computed(() => props.one.request_id !== null);
const needs = computed(() => props.one.still_needs);

const standing = computed(() => {
    const { status } = props.one;
    const word = inLocale(props.one, 'status_label', locale.value);

    if (waiting.value) return { word, tone: 'neutral', why: t('legal.filing.published.waitingWhy') };
    if (status === 'draft') return { word, tone: needs.value.length > 0 ? 'warning' : 'neutral', why: t(needs.value.length > 0 ? 'legal.filing.published.needsWhy' : 'legal.filing.published.draftWhy') };
    if (status === 'approved') return { word, tone: 'positive', why: t('legal.filing.published.approvedWhy') };

    return { word, tone: 'neutral', why: t('legal.filing.published.withdrawnWhy') };
});
const lines = computed(() => [
    ...needs.value.map((row) => inLocale(row, 'message', locale.value)),
    ...(props.one.test_only ? [t('legal.filing.published.inventedMeans')] : []),
    ...(props.one.status === 'approved' && props.one.proven_on === null && !props.one.test_only ? [t(`legal.filing.${props.kind}.notProven`)] : []),
    ...props.notes,
]);

const isAsked = computed(() => waiting.value || (props.one.status === 'draft' && mayWrite.value));
const known = computed(() => [
    { key: 'authority', label: t('legal.filing.authority'), value: inLocale(props.one, 'authority', locale.value) },
    { key: 'code', label: t('legal.filing.published.code'), value: props.one.code, mono: true },
    { key: 'approved', label: t('legal.filing.published.approvedBy'), value: props.one.approved_by && t('legal.filing.openedBy', { name: asWritten(props.one.approved_by), date: formatDate(props.one.approved_at, locale.value) }), sentence: true },
    { key: 'proven', label: t('legal.filing.published.proven'), value: props.one.proven_on && t('legal.filing.published.provenBy', { date: formatDate(props.one.proven_on, locale.value) }), sentence: true },
    ...props.facts,
    { key: 'at', label: t('legal.filing.published.at'), value: address.value === null ? props.one.published_at : null },
].filter(({ value }) => value));
/** Where a reader checks it against the authority's own. Only an address is a link. */
const address = computed(() => (/^https?:\/\/\S+$/i.test(props.one.published_at) ? props.one.published_at : null));
</script>

<template>
  <LeadArea form="step" :label="t('legal.filing.stage')" :statement="standing.word" :finding="standing.why">
    <ul v-if="lines.length > 0" class="lines"><li v-for="line in lines" :key="line">{{ line }}</li></ul>
    <slot />
    <template #beside="{ grips }">
      <Tile :rank="isAsked ? 'signal' : null" :hue="isAsked ? null : 'graphite'" :title="t('legal.filing.published.covers')" :grips="grips">
        <p class="large">{{ periodsOf(one, { t, locale }) }}</p>
        <div class="acts">
          <OpenableLink v-if="waiting" :to="{ name: 'legal.approvals' }" class="acts__link">{{ t('legal.filing.published.toApprovals') }}</OpenableLink>
          <template v-if="mayWrite">
            <template v-if="one.may_change">
              <UiButton size="sm" :variant="needs.length === 0 ? 'primary' : 'secondary'" :disabled="needs.length > 0" @click="dialog.ask(acts.ask())">{{ t('legal.filing.published.ask') }}</UiButton>
              <UiButton size="sm" @click="dialog.ask(acts.change())">{{ t('legal.filing.published.change') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="dialog.ask(acts.discard())">{{ t('legal.filing.published.discard') }}</UiButton>
            </template>
            <UiButton v-else-if="!waiting" size="sm" @click="dialog.ask(acts.another)">{{ t('legal.filing.published.another') }}</UiButton>
          </template>
          <UiButton v-if="one.status === 'approved' && auth.can('legal.approve_rules')" size="sm" variant="ghost" @click="dialog.ask(acts.withdraw())">{{ t('legal.filing.published.withdraw') }}</UiButton>
        </div>
      </Tile>
    </template>
    <template #others>
      <Tile :title="inLocale(one, 'authority', locale)" hue="sky">
        <dl class="facts"><div v-for="fact in known.slice(1)" :key="fact.key"><dt>{{ fact.label }}</dt> <dd><OpenableName v-if="fact.to" :to="fact.to"><bdi>{{ fact.value }}</bdi></OpenableName><bdi v-else :class="{ mono: fact.mono }">{{ fact.value }}</bdi></dd></div></dl>
        <p v-for="filing in one.proven_by" :key="filing.id" class="source">
          <OpenableName :to="{ name: 'legal.filing', params: { filing: filing.id } }">{{ t('legal.filing.published.provenFiling', { entity: asWritten(inLocale(filing, 'legal_entity', locale)), period: inLocale(filing, 'period', locale) }) }}</OpenableName>
        </p>
        <p v-if="address" class="source"><a :href="address" target="_blank" rel="noopener noreferrer">{{ t('legal.filing.published.read') }}</a></p>
      </Tile>
    </template>
  </LeadArea>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-1); max-width: 44rem; margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-3); }
.acts__link, .source :deep(a), .source a, .facts :deep(a) { font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts dt { font-weight: var(--weight-text); }
.facts dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.mono { font-family: var(--font-mono); font-size: var(--type-0); }
.source { margin: var(--space-2) 0 0; line-height: var(--leading-body); }
</style>
