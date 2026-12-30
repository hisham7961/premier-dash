<script setup>
/*
 * Who may sign for a company and who acts for it, from the decisions that gave them that.
 *
 * It is a record of what was decided. It opens nothing in this platform to anybody. Read for a day that
 * is past it holds who could sign then, and offers nothing to do about it.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { amount, nameOf, textOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { REVOCATION, useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A day that is past, as the server writes one. Without it the list is of now. */
    day: { type: String, default: null },
});

const { t, locale } = useI18n();
const record = useEntityRecord();
const { entityId, may } = record;
const { draft } = useDecisionActs(record);

const authorities = useAbout((entity, signal) => api.authorities(entity, { as_of: props.day }, signal), () => props.day);

const TONES = { in_force: 'positive', not_yet: 'info' };

/** How far each may bind it, against whoever may bind it furthest in the same money. */
const most = computed(() => (authorities.data.value?.data ?? []).reduce((all, { limit }) => (limit ? { ...all, [limit.currency]: Math.max(all[limit.currency] ?? 0, Number(limit.amount)) } : all), {}));
const rows = computed(() => (authorities.data.value?.data ?? []).filter(({ state }) => props.day === null || state === 'in_force').map((one) => {
    const over = !['in_force', 'not_yet'].includes(one.state);
    const from = one.from ? formatDate(one.from, locale.value) : null;
    const to = one.to ? formatDate(one.to, locale.value) : null;

    return {
        key: one.act_id,
        name: one.masked ? t('legal.record.nameWithheld') : one.holder,
        about: [t(`legal.decision.gives.${one.kind}`), one.role].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
        state: nameOf(one.state_name, locale.value),
        tone: TONES[one.state] ?? 'neutral',
        act: one.act_id,
        limit: one.limit ? amount(one.limit.amount, one.limit.currency, locale.value) : null,
        share: one.limit && most.value[one.limit.currency] > 0 ? (Number(one.limit.amount) / most.value[one.limit.currency]) * 100 : null,
        over,
        facts: [
            { key: 'scope', label: t('legal.decision.covers'), value: one.scope },
            { key: 'signs', label: t('legal.decision.signs'), value: nameOf(one.signs_name, locale.value) },
            { key: 'with', label: t('legal.decision.jointly'), value: one.jointly_with },
            { key: 'limit', label: t('legal.decision.limit'), value: one.limit ? amount(one.limit.amount, one.limit.currency, locale.value) : null },
            { key: 'from', label: t('legal.decision.form.from'), value: from },
            { key: 'to', label: t('legal.decision.form.to'), value: to },
            { key: 'by', label: t('legal.decision.delegator'), value: one.delegator },
            // A term that ends one day has not ended for that reason yet.
            { key: 'why', label: t('legal.record.whyOver'), value: over && one.ended_because ? textOf(one.ended_because, locale.value) : null, sentence: true },
        ],
    };
}));
</script>

<template>
  <ResourceState :resource="authorities" :rows="2">
    <ul v-if="rows.length > 0" class="signers">
      <li v-for="row in rows" :key="row.key">
        <details>
          <summary>
            <span class="signers__name"><bdi>{{ row.name }}</bdi></span>
            <span v-if="row.limit" class="signers__limit num">{{ row.limit }}</span>
            <span class="signers__about">{{ row.about }}</span>
            <StatusChip v-if="row.tone !== 'positive'" :tone="row.tone" :label="row.state" /><span v-else class="sr-only">{{ row.state }}</span>
            <span v-if="row.share" class="signers__way" aria-hidden="true"><Stretch look="rest" /><Stretch :look="row.over ? 'open' : 'full'" hue="orchid" :style="{ inlineSize: `${row.share}%` }" /></span>
          </summary>
          <FactList :facts="row.facts" />
          <div class="authority__acts">
            <OpenableLink class="authority__act" :to="{ name: 'legal.decision', params: { act: row.act }, query: { entity: entityId } }">{{ t('legal.decision.open') }}</OpenableLink>
            <UiButton v-if="may.write && !row.over && day === null" size="sm" @click="draft([REVOCATION], { supersedes_act_id: String(row.act) })">{{ t('legal.decision.endAuthority') }}</UiButton>
          </div>
        </details>
      </li>
    </ul>
    <p v-else class="authority__none">{{ t(day === null ? 'legal.decision.nobodySigns' : 'legal.onADay.nobodySigned') }}</p>
  </ResourceState>
</template>

<style scoped>
.signers { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.signers summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); cursor: pointer; list-style: none; }
.signers summary::before { content: none; }
.signers summary:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 4px; border-radius: var(--corner-small); }
.signers__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.signers summary:hover .signers__name { text-decoration: underline; text-underline-offset: 0.3em; }
.signers__limit { font-size: var(--figure-small); font-weight: var(--weight-lead); white-space: nowrap; }
.signers__about { grid-column: 1; font-size: var(--type-1); color: var(--text-2); line-height: var(--leading-body); }
.signers__way { position: relative; grid-column: 1 / -1; block-size: 26px; }
.signers__way > * { position: absolute; inset-block: 0; inset-inline-start: 0; block-size: 100%; }
.signers details > .facts { margin-block-start: var(--space-4); }
.authority__acts { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: var(--space-2); }
.authority__act { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
.authority__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
