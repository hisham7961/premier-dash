<script setup>
/*
 * Which of the reader's entities a change concerns and why, and what the proposed rules would come to
 * for one of them on what it has on record.
 *
 * The money is asked for one entity at a time and never added up: two entities are two companies'
 * books.
 */
import { computed, ref } from 'vue';
import CostOfChange from '../law/CostOfChange.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ change: { type: Object, required: true } });

const PROPOSES = ['amend_rule', 'end_rule'];

const { t, locale } = useI18n();
const concerned = useCompanyResource((signal) => api.impact(props.change.id, {}, signal), () => props.change.entities_concerned);
const rows = computed(() => concerned.data.value?.data.entities ?? []);
const nameOf = (entity) => inLocale(entity, 'name', locale.value);
/** What a company does that the rules quoting this text name. */
const activities = (named) => named?.length > 0 && t('legal.change.activities', { activities: formatList(named.map((one) => asWritten(nameOf(one))), locale.value) });
const inAll = computed(() => (rows.value.length > 1 ? activities(concerned.data.value?.data.activities) : null));

/* ── What it would cost ────────────────────────────────────────────────────────────────── */

const rules = computed(() => new Map(props.change.recommendations.filter(({ rule }) => rule).map(({ rule }) => [rule.version_id, rule])));
/** Asked wherever a rule has a rate or would change: that a change has no amount, and why, is an answer too. */
const canBeAsked = computed(() => props.change.recommendations.some(({ rule, kind, state }) => rule && (rule.rate || (PROPOSES.includes(kind.code) && state.code !== 'rejected'))));

const asked = ref(null);
const cost = useResource((signal) => api.impact(props.change.id, { entity: asked.value.id }, signal));
const figure = computed(() => cost.data.value?.data.figure ?? null);

function price(entity) {
    asked.value = entity;
    cost.clear();
    cost.load();
}
</script>

<template>
  <PageSection :title="t('legal.change.concerned')" :subtitle="inAll || null">
    <ResourceState :resource="concerned" :rows="3">
      <ul v-if="rows.length > 0" class="whom">
        <li v-for="row in rows" :key="row.entity.id">
          <div class="whom__who">
            <h3><bdi>{{ nameOf(row.entity) }}</bdi></h3>
            <p v-for="reason in row.reasons" :key="reason.code">{{ said(reason, locale) }}</p>
            <p v-if="activities(row.activities)">{{ activities(row.activities) }}</p>
          </div>
          <UiButton v-if="canBeAsked" size="sm" :aria-label="t('legal.change.costOf', { name: nameOf(row.entity) })" @click="price(row.entity)">{{ t('legal.change.cost') }}</UiButton>
        </li>
      </ul>
      <p v-else class="none">{{ t('legal.change.concernedNone') }}</p>
    </ResourceState>

    <div v-if="asked" class="cost">
      <ResourceState :resource="cost" :rows="2">
        <CostOfChange v-if="figure" :figure="figure" :label="t('legal.change.costOf', { name: asWritten(nameOf(asked)) })" :named="rules" />
      </ResourceState>
    </div>
  </PageSection>
</template>

<style scoped>
.whom { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.whom li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); }
.whom li + li { border-block-start: 1px solid var(--border); }
.whom__who { flex: 1 1 20rem; min-width: 0; }
.whom__who h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.whom__who p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.cost { margin-block-start: var(--space-3); min-width: 0; }
</style>
