<script setup>
/*
 * What a version would change for the reader's companies: the duties that begin, end or move, and
 * what each tax would have come to on what a company has on record.
 *
 * Worked out when it is asked for and kept nowhere. Each company stands on its own, and nothing is
 * added up across them.
 */
import { computed, ref } from 'vue';
import CostOfChange from './CostOfChange.vue';
import FigureValue from '../../FigureValue.vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { legalPacks as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange, formatList } from '../../../lib/format.js';
import { hasFigure } from '../../../lib/entitiesCompared.js';
import { said } from '../../../lib/legalDuty.js';
import { unavailableText } from '../../../lib/metric.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    pack: { type: Number, required: true },
    version: { type: Number, required: true },
    wide: { type: Number, default: 12 },
});

const TONES = { begins: 'warning', becomes_unknown: 'warning', withheld: 'warning', date_moves: 'info', on_other_terms: 'info' };

const { t, tn, locale } = useI18n();
const directory = useLegalEntityStore();
const day = (value) => formatDate(value, locale.value);
const named = (things) => formatList(things.map((what) => said(what, locale.value)), locale.value);

/** Several companies in one answer are for whoever may see them side by side. */
const asked = computed(() => (useAuthStore().can('reports.view_combined')
    ? directory.rows.map(({ id }) => id)
    : [directory.entity?.id].filter(Boolean)));

const found = useResource((signal) => api.impact(props.pack, props.version, { entities: asked.value.join(',') }, signal));
const looked = ref(false);
async function look() {
    looked.value = true;
    await directory.ensure();
    if (asked.value.length > 0) await found.load();
}

const lookedAt = computed(() => found.data.value?.data.looked_at ?? 0);
const rows = computed(() => (found.data.value?.data.moved ?? []).map((one) => ({
    ...one,
    key: one.entity.id,
    name: inLocale(one.entity, 'name', locale.value),
    duties: one.duties.map((duty) => ({
        key: duty.rule.id,
        name: inLocale(duty.rule, 'title', locale.value),
        to: duty.version_id ? { name: 'legal.rule', params: { version: duty.version_id } } : undefined,
        about: [
            duty.due_was && duty.due_now && t('legal.law.dayMoves', { was: day(duty.due_was), now: day(duty.due_now) }),
            duty.missing.length > 0 && t('legal.law.missing', { what: named(duty.missing) }),
            duty.withheld.length > 0 && t('legal.law.withheld', { what: named(duty.withheld) }),
        ].filter(Boolean),
        state: said(duty.move, locale.value),
        tone: TONES[duty.move.code] ?? 'neutral',
    })),
})));
</script>

<template>
  <Tile :title="t('legal.law.effect')" :wide="wide" class="flat">
    <p class="looked">{{ t('legal.law.effectNote') }}</p>
    <template v-if="!looked" #foot><UiButton size="sm" @click="look">{{ t('legal.law.effectAsk') }}</UiButton></template>
    <NothingYet v-if="looked && asked.length === 0" :text="t('legal.frame.noEntity')" />
    <ResourceState v-else-if="looked" :resource="found" :rows="3">
      <p class="looked">{{ isolateFigures(lookedAt > 0 ? tn('legal.law.effectLooked', lookedAt) : t('legal.law.effectNobody')) }}</p>
      <section v-for="one in rows" :key="one.key" class="one">
        <h3><bdi>{{ one.name }}</bdi></h3>
        <RowList v-if="one.duties.length > 0" :rows="one.duties" />
        <CostOfChange v-if="one.figure" :figure="one.figure" class="came">
          <template #total>
            <p class="money">
              <span>{{ isolateFigures(t('legal.law.effectMoney', { period: formatDateRange(one.figure.period.from, one.figure.period.to, locale) })) }}</span>
              <strong><FigureValue :metric="one.figure.total" signed /></strong>
            </p>
            <p v-if="!hasFigure(one.figure.total)" class="why">{{ isolateFigures(unavailableText(one.figure.total, t, locale)) }}</p>
          </template>
        </CostOfChange>
      </section>
      <NothingYet v-if="rows.length === 0" :text="t('legal.law.effectNone')" />
    </ResourceState>
  </Tile>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
.looked { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.one + .one { margin-block-start: var(--space-3); }
.one h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.came { margin-block-start: var(--space-2); }
.money { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-1) var(--space-4); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.money strong { color: var(--text); }
.why { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
