<script setup>
/*
 * Who owns a company, how much of it nobody has accounted for, who is behind those owners, and what
 * its capital has been.
 */
import { computed } from 'vue';
import ActRegister from '../governance/ActRegister.vue';
import FactSection from './FactSection.vue';
import HoldingBar from './HoldingBar.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { countryOptions } from '../../../lib/countries.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { amount, nameOf, percentage } from '../../../lib/entityWords.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useI18n } from '../../../i18n/index.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useRecordActs } from '../../../composables/useRecordActs.js';

const { t, locale } = useI18n();
const { entityId, may, dialog, ready, facts } = useEntityRecord();
const { behind, decided } = useRecordActs();
const { draft } = useDecisionActs();
const directory = useLegalEntityStore();

const ownership = useAbout((entity, signal) => api.ownership(entity, {}, signal));
const capital = useAbout((entity, signal) => api.capital(entity, signal));

const register = computed(() => ownership.data.value?.data ?? null);
const nobody = computed(() => register.value?.state === 'unknown');

/** Who stands behind an owner that is itself a company. An owner with nobody behind it is on the list already. */
const through = computed(() => (register.value?.chain ?? []).filter(({ path, ends }) => path.length > 1 || ends !== 'here').map((one, at) => ({
    key: at,
    name: one.holder.masked ? t('legal.record.nameWithheld') : one.holder.value.name,
    share: percentage(one.percentage),
    by: formatList(one.path.slice(1).map((id) => nameOf(directory.rows.find((row) => row.id === id), locale.value) ?? t('legal.shared.withheld')), locale.value),
    ends: one.ends,
})));

const moves = computed(() => (capital.data.value?.data?.withheld ? [] : capital.data.value?.data?.history ?? [])
    .filter(({ record }) => !record.masked)
    .map(({ record, move }) => ({
        key: record.id,
        on: formatDate(record.effective_from, locale.value),
        what: nameOf(move, locale.value),
        to: amount(record.value.amount, record.value.currency, locale.value),
        by: move.by ? amount(move.by, record.value.currency, locale.value) : null,
    })));

/* ── Passing shares from one owner to another ─────────────────────────────────────────── */

const holdings = computed(() => (facts.data.value?.data ?? []).filter((fact) => fact.fact_key === 'shareholder' && fact.state === 'in_force' && !fact.masked));
const holders = () => holdings.value.map((fact) => ({ value: String(fact.id), label: [fact.value.name, percentage(fact.value.percentage)].join(' ') }));

const transfer = () => dialog.ask(async () => {
    await ready();
    const [decision, ...rest] = behind(decided('transfer'), { paper: { required: true, hint: t('legal.record.paperNeeded') } }).reverse();

    // The shares pass because somebody decided it, so there is nothing to enter before there is one.
    if (decision.key !== 'caused_by_act_id') {
        return {
            title: t('legal.owners.transfer.title'), body: t('legal.owners.transfer.decideFirst'), action: t('legal.decision.write'), said: '',
            send: () => null, after: () => queueMicrotask(() => draft(['share_transfer'])),
        };
    }

    const isNew = ({ holding }) => !holding;

    return {
        title: t('legal.owners.transfer.title'), body: t('legal.owners.transfer.body'), action: t('legal.owners.transfer.action'), size: 'lg',
        fields: [
            { key: 'from', type: 'choice', label: t('legal.owners.transfer.from'), required: true, options: holders() },
            { key: 'percentage', type: 'percent', label: t('legal.owners.transfer.share'), hint: t('legal.owners.transfer.shareHint'), required: true },
            { key: 'holding', as: 'to.holding_id', type: 'choice', label: t('legal.owners.transfer.to'), placeholder: t('legal.owners.transfer.somebodyNew'), options: ({ from }) => holders().filter(({ value }) => value !== from), wide: true },
            { key: 'name', as: 'to.name', type: 'text', label: t('legal.owners.transfer.name'), required: true, when: isNew },
            { key: 'country', as: 'to.country', type: 'choice', label: t('legal.shared.country'), options: countryOptions(locale.value), when: isNew },
            { key: 'effective_on', type: 'date', label: t('legal.owners.transfer.on'), required: true },
            { ...decision, required: true, hint: null }, ...rest.reverse(),
        ],
        send: ({ holding, name, country, from, caused_by_act_id: act, evidence_document_id: paper, ...sent }) => api.transfer(entityId.value, {
            ...sent, from: Number(from), caused_by_act_id: Number(act), evidence_document_id: Number(paper),
            to: holding ? { holding_id: Number(holding) } : { name, ...(country ? { country } : {}) },
        }),
    };
}, 'transfer');
</script>

<template>
  <ResourceState :resource="ownership" :rows="3">
    <PageSection :title="t('legal.owners.title')">
      <div class="owners">
        <p v-if="nobody" class="owners__says">{{ t('legal.owners.unknown') }}</p>
        <p v-else-if="register.withheld" class="owners__says">{{ t('legal.owners.withheld') }}</p>
        <template v-else><HoldingBar v-for="one in register.classes" :key="one.class ?? ''" :holding="one" :named="register.classes.length > 1" /></template>
      </div>
    </PageSection>
  </ResourceState>

  <FactSection kind="shareholder">
    <template v-if="may.write && holdings.length > 0" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'transfer'" @click="transfer">{{ t('legal.owners.transfer.title') }}</UiButton>
    </template>
  </FactSection>

  <PageSection v-if="through.length > 0" :title="t('legal.owners.through.title')" :subtitle="t('legal.owners.through.body')">
    <ul class="lines">
      <li v-for="one in through" :key="one.key">
        <span><bdi>{{ one.name }}</bdi><span v-if="one.by" class="lines__about">{{ t('legal.owners.through.by', { who: nameIn(one.by) }) }}</span>
          <span v-if="one.ends !== 'here'" class="lines__about">{{ t(`legal.owners.through.${one.ends}`) }}</span></span>
        <span v-if="one.share" class="num">{{ one.share }}</span>
        <span v-else>{{ t('legal.owners.through.noShare') }}</span>
      </li>
    </ul>
  </PageSection>

  <FactSection kind="ultimate_beneficial_owner" :subtitle="t('legal.owners.beneficialBody')" />

  <FactSection kind="share_capital">
    <ul v-if="moves.length > 1" class="lines owners__moves">
      <li v-for="one in moves" :key="one.key">
        <span>{{ one.what }}<span class="lines__about">{{ isolateFigures(one.on) }}</span></span>
        <span>{{ isolateFigures(one.to) }}</span>
      </li>
    </ul>
  </FactSection>

  <PageSection :title="t('legal.owners.dividends')" :subtitle="t('legal.owners.dividendsBody')">
    <template v-if="may.write" #actions>
      <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft(['dividend_declaration'])">{{ t('legal.decision.write') }}</UiButton>
    </template>
    <ActRegister :kinds="['dividend_declaration']" :empty="t('legal.owners.noDividends')" />
  </PageSection>

  <FactSection kind="related_party" />
</template>

<style scoped>
.owners { padding: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.owners__says { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.owners__moves { margin-block-start: 8px; }
.lines { margin: 0; padding: 4px 16px; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); font-size: 14px; line-height: 1.7; }
.lines li { display: flex; justify-content: space-between; gap: 16px; padding-block: 8px; }
.lines li + li { border-block-start: 1px solid var(--border); }
.lines__about { display: block; font-size: 13px; color: var(--text-muted); }
</style>
