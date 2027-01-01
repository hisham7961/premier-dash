<script setup>
/*
 * Who owns a company, how much of it nobody has accounted for, who is behind those owners, and what
 * its capital has been.
 */
import { computed } from 'vue';
import ActRegister from '../governance/ActRegister.vue';
import Desk from '../Desk.vue';
import FactSection from './FactSection.vue';
import Gripping from '../../layout/Gripping.vue';
import OwnersBand from './OwnersBand.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { countryOptions } from '../../../lib/countries.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { amount, nameOf, percentage, throughRows } from '../../../lib/entityWords.js';
import { formatDate } from '../../../lib/format.js';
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

/** Who stands behind an owner that is itself a company. */
const through = computed(() => throughRows(register.value?.chain, (id) => nameOf(directory.rows.find((row) => row.id === id), locale.value), { t, locale: locale.value }));

const moves = computed(() => (capital.data.value?.data?.withheld ? [] : capital.data.value?.data?.history ?? [])
    .filter(({ record }) => !record.masked)
    .map(({ record, move }) => ({
        key: record.id,
        on: formatDate(record.effective_from, locale.value),
        what: nameOf(move, locale.value),
        to: amount(record.value.amount, record.value.currency, locale.value),
        by: move.by ? amount(move.by, record.value.currency, locale.value) : null,
    })));

/** Capital that is on record and not for this reader is not capital nobody recorded. */
const isHidden = computed(() => capital.data.value?.data?.withheld === true || (capital.data.value?.data?.history ?? []).length > 0);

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
  <Gripping form="step" :rows="[170, 150]">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="t('legal.owners.title')" :wide="12" :grips="grips">
        <ResourceState :resource="ownership" :rows="3"><div class="hue-orchid owners"><OwnersBand :register="register" /></div></ResourceState>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <Tile hue="violet" :title="t('legal.folder.capital')" :wide="12" :grips="grips">
        <StateBlock v-if="capital.blocked.value" :state="capital.state.value" @retry="capital.load" />
        <p v-else-if="moves.length > 0" class="money big">{{ isolateFigures(moves[0].to) }}</p>
        <p v-else-if="capital.isReady.value" class="says">{{ t(isHidden ? 'legal.shared.withheld' : 'legal.record.none') }}</p>
        <ul v-if="moves.length > 1" class="lines">
          <li v-for="one in moves" :key="one.key"><span>{{ one.what }} {{ isolateFigures(one.on) }}</span><b>{{ isolateFigures(one.to) }}</b></li>
        </ul>
        <p v-else-if="moves.length === 1" class="says">{{ moves[0].what }} {{ isolateFigures(moves[0].on) }}</p>
      </Tile>
    </template>
    <Paper :title="t('legal.owners.dividends')" :subtitle="t('legal.owners.dividendsBody')">
      <template v-if="may.write" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'draft'" @click="draft(['dividend_declaration'])">{{ t('legal.decision.write') }}</UiButton>
      </template>
      <ActRegister :kinds="['dividend_declaration']" :empty="t('legal.owners.noDividends')" />
    </Paper>
  </Gripping>

  <Desk even>
    <FactSection kind="shareholder" told="beside">
      <template v-if="may.write && holdings.length > 0" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'transfer'" @click="transfer">{{ t('legal.owners.transfer.title') }}</UiButton>
      </template>
    </FactSection>
    <FactSection kind="share_capital" told="name" />
    <template #side>
      <Paper v-if="through.length > 0" :title="t('legal.owners.through.title')" :subtitle="t('legal.owners.through.body')">
        <ul class="lines">
          <li v-for="one in through" :key="one.key">
            <span><bdi>{{ one.name }}</bdi><span v-if="one.by" class="lines__about">{{ t('legal.owners.through.by', { who: nameIn(one.by) }) }}</span>
              <span v-if="one.ends !== 'here'" class="lines__about">{{ t(`legal.owners.through.${one.ends}`) }}</span></span>
            <span v-if="one.share" class="num">{{ one.share }}</span>
            <span v-else>{{ t('legal.owners.through.noShare') }}</span>
          </li>
        </ul>
      </Paper>
      <FactSection kind="ultimate_beneficial_owner" :subtitle="t('legal.owners.beneficialBody')" />
      <FactSection kind="related_party" />
    </template>
  </Desk>
</template>

<style scoped>
.owners { color: var(--hue-ink); }
.owners :deep(.owners__names), .owners :deep(.owners__says), .owners :deep(.owners__class) { color: var(--text); }
.owners :deep(.owners__band) { block-size: 92px; }
.owners :deep(.owners__names) { margin-block-start: var(--space-5); gap: var(--space-2); font-size: var(--type-2); }
.owners :deep(.owners__names b) { font-size: var(--figure-small); }
.money { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lines { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lines li { display: flex; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-1); }
.lines b { font-weight: var(--weight-name); }
.lines__about { display: block; color: var(--text-2); }
</style>
