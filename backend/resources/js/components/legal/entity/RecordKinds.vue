<script setup>
/*
 * Everything on record that belongs to a company, kept apart by what it is, each leading to where
 * it is kept. A kind with nothing in it is still named: a branch nobody recorded is not a branch
 * that does not exist.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { countryName } from '../../../lib/countries.js';
import { nameOf } from '../../../lib/entityWords.js';
import { partPath } from '../../../lib/entityParts.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { useAuthStore } from '../../../stores/auth.js';
import OpenableName from '../../OpenableName.vue';

const props = defineProps({
    /** `records` of the company's overview: the rows of each kind. */
    records: { type: Object, required: true },
});

const { t, locale } = useI18n();
const router = useRouter();
const { entityId, catalogue } = useEntityRecord();

const wordFor = (list, key) => nameOf((catalogue.offered[list] ?? []).find((one) => one.key === key), locale.value) ?? key;
const PLANS = { study: ['legal.expansionStudy', 'study'], simulation: ['legal.scenario', 'scenario'] };
const planPage = ({ of, id }) => (router.hasRoute(PLANS[of]?.[0]) ? { name: PLANS[of][0], params: { [PLANS[of][1]]: id }, query: { entity: entityId.value } } : null);
const where = computed(() => partPath(entityId.value, 'who'));

const SAYS = {
    legal_entity: (row) => [nameOf(row, locale.value)],
    // One the reader was never given is said to be there, and not which one it is.
    erp_company: (row) => [row.name ?? t('legal.shared.companyOutside'), row.connection],
    branch: (row) => [nameOf(row, locale.value)],
    establishment: (row) => [nameOf(row, locale.value), wordFor('establishment_kinds', row.use)],
    // A place where goods are counted is evidence of a place of work and is not one.
    warehouse: (row) => [row.name, t(row.stands_for === null ? 'legal.twin.standsForNothing' : 'legal.twin.standsForPlace')],
    tax_registration: (row) => (row.withheld_because
        ? [t('legal.shared.withheld'), saidIn(row.withheld_because, locale.value)]
        : [wordFor('registration_kinds', row.kind), nameOf(row.where, locale.value) ?? countryName(row.where?.code, locale.value)]),
    planned_scenario: (row) => [nameOf(row, locale.value)],
};
/** An adviser is not told of the plans, so the page does not say that there are none. */
const told = useAuthStore().isFromOutside ? (kind) => kind !== 'planned_scenario' : () => true;
const kinds = computed(() => Object.entries(SAYS).filter(([kind]) => told(kind)).map(([kind, says]) => ({
    key: kind,
    label: t(`legal.twin.kind.${kind}`),
    rows: props.records[kind].map((row) => {
        const [name, about] = says(row);

        return { id: `${row.of ?? ''}${row.id}`, name, about, to: kind === 'planned_scenario' ? planPage(row) : where.value };
    }),
})));
</script>

<template>
  <dl class="kinds">
    <div v-for="kind in kinds" :key="kind.key" class="kinds__row">
      <dt>{{ kind.label }}</dt>
      <dd>
        <ul v-if="kind.rows.length > 0">
          <li v-for="row in kind.rows" :key="row.id">
            <OpenableName v-if="row.to" :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><bdi v-else>{{ row.name }}</bdi>
            <span v-if="row.about" class="kinds__about"><bdi>{{ row.about }}</bdi></span>
          </li>
        </ul>
        <span v-else class="kinds__about">{{ t('legal.record.none') }}</span>
      </dd>
    </div>
  </dl>
</template>

<style scoped>
.kinds { display: grid; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.kinds__row { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-1) var(--space-3); padding-block: var(--space-2); }
.kinds dt { color: var(--text-muted); }
.kinds dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.kinds ul { margin: 0; padding: 0; list-style: none; }
.kinds li { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
/* A name that opens is as high as a finger needs wherever it stands, and higher where a finger is all there is. */
.kinds li { align-items: center; }
.kinds a { display: inline-flex; align-items: center; min-block-size: var(--space-5); color: var(--brand-ink); text-decoration-line: underline; }
@media (pointer: coarse) { .kinds a { min-block-size: var(--frame-touch); } }
.kinds__about { color: var(--text-muted); }
</style>
