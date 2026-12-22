<script setup>
/*
 * The legal entities — V4 §5, inside the Legal & Compliance Center (§3).
 *
 * The identity half of the centre. Every other screen in it answers a question ABOUT an entity —
 * what tax it owes, which thresholds it is near, what its board resolved — and all of them open
 * with a chooser listing names with nothing behind them. This is the screen those names come from:
 * what each entity is, where its records come from, what it is registered for, and what has been
 * recorded about who owns it.
 *
 * Read-only. §5's writes — proposing a company link, verifying one, recording a fact — are a
 * separate piece of work with an approval behind them, and half a write surface is worse than none:
 * a form that can propose a link but not withdraw one leaves a reader stuck inside their own
 * mistake.
 *
 * ## Four kinds of entity, said out loud
 *
 * `source` is the server's own reading of what an entity IS, and the four values are not degrees of
 * the same thing:
 *
 *   `odoo_linked`   its figures come from one verified Odoo company.
 *   `multi_source`  from more than one, which is the state the owner's rule forbids consolidating.
 *   `link_proposed` somebody has proposed a company and nobody has verified it. Its figures are
 *                   NOT yet this entity's.
 *   `standalone`    a real registered company with no ERP behind it at all. Not an error — a
 *                   holding company with no operations is exactly this — and so not drawn as one.
 *   `planned`       a company that does not exist yet.
 *
 * The distinction this screen exists to protect is the last two against each other. "No ERP" and
 * "an ERP nobody has linked yet" read the same to a reader and mean opposite things to an owner
 * deciding whether a figure is missing or a company is quiet.
 *
 * ## The total that defeats the masking
 *
 * `shareholding.total` is derived from the same `percentage` fields the server bullets out for a
 * reader without `legal.view_sensitive_parties`, and it arrives ungated — so with one recorded
 * holder the masked figure is readable off the total in the same response. That is the server's to
 * fix and has been reported. This screen refuses to print it: where any fact came back masked, the
 * ownership card says the arithmetic is withheld rather than showing a figure.
 *
 * ## What this screen will not say
 *
 * **"0%"** for an entity with no ownership register. Nobody has entered one; that is not a company
 * owned by nobody.
 *
 * **"Annual"** for a registration whose `filing_period_days` is null. §9 forbids the conversion,
 * and the cost of getting it wrong is a missed filing rather than a wrong pixel.
 *
 * **"Not linked to a warehouse"** for an establishment with a null `warehouse_id`. It means either
 * that or a warehouse outside this reader's company scope, and the payload cannot separate them.
 *
 * **"No shareholders"**, ever, for a masked register. Masked is not empty, which is exactly why the
 * server masks the values and keeps the rows.
 */
import { computed, onMounted, ref, watch } from 'vue';
import LegalModuleNav from '../../components/LegalModuleNav.vue';
import PageBody from '../../components/PageBody.vue';
import PageHeader from '../../components/PageHeader.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiCard from '../../components/UiCard.vue';
import UiSelect from '../../components/UiSelect.vue';
import { legal as api } from '../../api/endpoints.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import {
    companyLinks,
    entityCounts,
    entityRows,
    establishmentRows,
    factRows,
    identityFields,
    registrationRows,
    shareholding,
    spansConnections,
} from '../../lib/legalEntities.js';

const { t, locale } = useI18n();

const search = ref('');
const kindFilter = ref('');
const selectedId = ref(null);

const directory = useResource((signal) => api.entities({
    ...(search.value.trim() ? { search: search.value.trim() } : {}),
    ...(kindFilter.value ? { kind: kindFilter.value } : {}),
}, signal));

const detail = useResource((signal) => api.entity(selectedId.value, signal));

const rows = computed(() => entityRows(directory.data.value));
const counts = computed(() => entityCounts(directory.data.value));
const chosen = computed(() => detail.data.value?.data ?? null);

onMounted(async () => {
    await directory.load();
    selectFirst();
});

/*
 * The filters re-ask the server rather than filtering the rows here. The search covers the Arabic
 * name and the registration number, which a client-side filter over `display_name` would not —
 * and a reader typing a registration number is doing so precisely because they do not know which
 * name it is under.
 */
watch([search, kindFilter], async () => {
    await directory.load();

    if (!rows.value.some((row) => row.id === selectedId.value)) selectFirst();
});

watch(selectedId, () => {
    if (selectedId.value !== null) detail.load();
});

function selectFirst() {
    selectedId.value = rows.value.length > 0 ? rows.value[0].id : null;
}

const kindOptions = computed(() => [
    { value: '', label: t('legal.entities.anyKind') },
    { value: 'registered', label: t('legal.entities.kind.registered') },
    { value: 'planned', label: t('legal.entities.kind.planned') },
]);

/**
 * The tone of a `source` word.
 *
 * `standalone` is neutral and not a warning: a holding company with no ERP is a normal thing for
 * this register to hold, and colouring it as a problem would have an owner hunting a connection
 * that was never meant to exist. `multi_source` and `link_proposed` are the two that change what a
 * figure elsewhere in the product means, so those carry a tone.
 */
function sourceTone(source) {
    if (source === 'multi_source') return 'warning';
    if (source === 'link_proposed') return 'info';

    return 'neutral';
}

function sourceWord(source) {
    return t(`legal.entities.source.${source}`, {}, source);
}

const identity = computed(() => identityFields(chosen.value));
const links = computed(() => companyLinks(chosen.value));
const registrations = computed(() => registrationRows(chosen.value));
const establishments = computed(() => establishmentRows(chosen.value));
const facts = computed(() => factRows(chosen.value));
const ownership = computed(() => shareholding(chosen.value));
const manySources = computed(() => spansConnections(chosen.value));

function date(value) {
    return value === null ? t('legal.entities.unknownValue') : formatDate(value, locale.value);
}

/** A filing cycle in days, or the word for a cycle nobody has established. */
function cycle(days) {
    return days === null
        ? t('legal.entities.cycleUnknown')
        : isolateFigures(t('legal.entities.cycleDays', { n: days }));
}
</script>

<template>
  <div>
    <PageHeader :title="t('legal.entities.title')" :subtitle="t('legal.entities.subtitle')" />

    <PageBody>
      <LegalModuleNav />

      <StateBlock
        v-if="directory.state.value !== 'ready'"
        :state="directory.state.value === 'idle' ? 'loading' : directory.state.value"
        :rows="4"
        @retry="directory.load()"
      />

      <template v-else>
        <!--
          The two counts side by side and never added together. §4 keeps a planned entity out of
          every compliance denominator, and a single "5 entities" here would be the first place
          that rule quietly stops holding.
        -->
        <div class="ent-counts">
          <div class="ent-counts__item">
            <span class="ent-counts__n figures">{{ counts.registered ?? '—' }}</span>
            <span class="ent-counts__label">{{ t('legal.entities.registeredCount') }}</span>
          </div>
          <div class="ent-counts__item">
            <span class="ent-counts__n figures">{{ counts.planned ?? '—' }}</span>
            <span class="ent-counts__label">{{ t('legal.entities.plannedCount') }}</span>
          </div>
          <p v-if="counts.connectionCount > 1" class="ent-counts__note">
            {{ isolateFigures(t('legal.entities.manyConnections', { n: counts.connectionCount })) }}
          </p>
        </div>

        <div class="ent-filters">
          <label class="ent-filters__field">
            <span class="ent-filters__label">{{ t('legal.entities.search') }}</span>
            <input
              v-model="search"
              type="search"
              class="ent-filters__input"
              :placeholder="t('legal.entities.searchHint')"
            >
          </label>
          <label class="ent-filters__field">
            <span class="ent-filters__label">{{ t('legal.entities.kindLabel') }}</span>
            <UiSelect v-model="kindFilter" :options="kindOptions" />
          </label>
        </div>

        <StateBlock
          v-if="rows.length === 0"
          state="empty"
          :title="t('legal.entities.noneTitle')"
          :body="t('legal.entities.noneBody')"
        />

        <div v-else class="ent-split">
          <!--
            The list is the chooser. Every other legal screen picks an entity from a dropdown; here
            the register itself is what the reader came for, so it is a list of buttons and the
            selected one stays visible beside the detail rather than collapsing into a field.
          -->
          <nav class="ent-list" :aria-label="t('legal.entities.listLabel')">
            <button
              v-for="row in rows"
              :key="row.id"
              type="button"
              class="ent-list__row"
              :class="{ 'ent-list__row--on': row.id === selectedId }"
              :aria-current="row.id === selectedId ? 'true' : undefined"
              @click="selectedId = row.id"
            >
              <span class="ent-list__name">{{ row.name }}</span>
              <span class="ent-list__meta">
                <StatusChip :tone="sourceTone(row.source)" :label="sourceWord(row.source)" />
                <span v-if="row.country" class="ent-list__country figures">{{ row.country }}</span>
              </span>
              <span v-if="row.registrationNumber" class="ent-list__reg figures">
                {{ row.registrationNumber }}
              </span>
            </button>
          </nav>

          <section class="ent-detail">
            <StateBlock
              v-if="detail.state.value !== 'ready'"
              :state="detail.state.value === 'idle' ? 'loading' : detail.state.value"
              :rows="5"
              @retry="detail.load()"
            />

            <template v-else-if="chosen">
              <UiCard>
                <header class="ent-head">
                  <h2 class="ent-head__name">{{ chosen.display_name || chosen.name }}</h2>
                  <div class="ent-head__chips">
                    <StatusChip
                      :tone="chosen.kind === 'planned' ? 'info' : 'neutral'"
                      :label="t(`legal.entities.kind.${chosen.kind}`, {}, chosen.kind)"
                    />
                    <StatusChip
                      tone="neutral"
                      :label="t(`legal.entities.status.${chosen.status}`, {}, chosen.status)"
                    />
                    <StatusChip :tone="sourceTone(chosen.source)" :label="sourceWord(chosen.source)" />
                  </div>
                </header>

                <p class="ent-head__source">{{ t(`legal.entities.sourceSays.${chosen.source}`, {}, '') }}</p>

                <!--
                  The owner's rule, said where it bites. An entity whose verified links span two
                  Odoo connections is one where a combined figure is not a thing this platform may
                  compute, and a reader who does not know that will add two cards together.
                -->
                <p v-if="manySources" class="ent-head__warn">{{ t('legal.entities.manySources') }}</p>

                <dl class="ent-fields">
                  <template v-for="field in identity" :key="field.field">
                    <dt>{{ t(`legal.entities.field.${field.field}`) }}</dt>
                    <dd :class="{ 'ent-fields__unknown': !field.known }">
                      <span v-if="!field.known">{{ t('legal.entities.unknownValue') }}</span>
                      <span v-else-if="field.field.endsWith('Date')" class="figures">
                        {{ date(field.value) }}
                      </span>
                      <span v-else class="figures">{{ field.value }}</span>
                    </dd>
                  </template>
                  <template v-if="chosen.jurisdiction">
                    <dt>{{ t('legal.entities.field.jurisdiction') }}</dt>
                    <dd>{{ locale === 'ar' ? chosen.jurisdiction.name_ar || chosen.jurisdiction.name : chosen.jurisdiction.name }}</dd>
                  </template>
                </dl>
              </UiCard>

              <UiCard :title="t('legal.entities.records')">
                <p class="ent-note">{{ t('legal.entities.recordsNote') }}</p>

                <p v-if="links.live.length === 0" class="ent-empty">
                  {{ t('legal.entities.noLive') }}
                </p>

                <ul v-else class="ent-links">
                  <li v-for="link in links.live" :key="link.id" class="ent-links__row">
                    <span class="ent-links__company">{{ link.company_name }}</span>
                    <StatusChip
                      :tone="link.link_state === 'verified' ? 'positive' : 'info'"
                      :label="t(`legal.entities.link.${link.link_state}`, {}, link.link_state)"
                    />
                    <span class="ent-links__conn">
                      {{ t('legal.entities.throughConnection', { name: link.connection_name ?? '—' }) }}
                    </span>
                  </li>
                </ul>

                <details v-if="links.history.length > 0" class="ent-history">
                  <summary>{{ t('legal.entities.linkHistory', { n: links.history.length }) }}</summary>
                  <ul class="ent-links">
                    <li v-for="link in links.history" :key="link.id" class="ent-links__row">
                      <span class="ent-links__company">{{ link.company_name }}</span>
                      <StatusChip
                        tone="neutral"
                        :label="t(`legal.entities.link.${link.link_state}`, {}, link.link_state)"
                      />
                      <span v-if="link.reason" class="ent-links__reason">{{ link.reason }}</span>
                    </li>
                  </ul>
                </details>
              </UiCard>

              <UiCard :title="t('legal.entities.registrations')">
                <p v-if="registrations.length === 0" class="ent-empty">
                  {{ t('legal.entities.noRegistrations') }}
                </p>

                <table v-else class="ent-table">
                  <thead>
                    <tr>
                      <th scope="col">{{ t('legal.entities.regKindLabel') }}</th>
                      <th scope="col">{{ t('legal.entities.regNumber') }}</th>
                      <th scope="col">{{ t('legal.entities.regStatus') }}</th>
                      <th scope="col">{{ t('legal.entities.regCycle') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="row in registrations" :key="row.id">
                      <th scope="row">{{ t(`legal.entities.regKind.${row.kind}`, {}, row.kind) }}</th>
                      <td :data-label="t('legal.entities.regNumber')" class="figures">
                        {{ row.number ?? t('legal.entities.unknownValue') }}
                      </td>
                      <td :data-label="t('legal.entities.regStatus')">
                        {{ t(`legal.entities.regStatusWord.${row.status}`, {}, row.status) }}
                      </td>
                      <!--
                        Null is "event-driven, or nobody has researched it" and reads as unknown.
                        §9: no implicit conversion of unknown to not applicable, and a filing cycle
                        guessed as annual is a missed deadline.
                      -->
                      <td :data-label="t('legal.entities.regCycle')" class="figures">{{ cycle(row.cycleDays) }}</td>
                    </tr>
                  </tbody>
                </table>
              </UiCard>

              <UiCard :title="t('legal.entities.ownership')">
                <!--
                  Four states and four sentences. The figure appears in exactly one of them.
                -->
                <p v-if="ownership.state === 'absent'" class="ent-empty">
                  {{ t('legal.entities.ownershipAbsent') }}
                </p>
                <p v-else-if="ownership.state === 'withheld'" class="ent-empty">
                  {{ t('legal.entities.ownershipWithheld') }}
                </p>
                <template v-else>
                  <p class="ent-own">
                    <span class="ent-own__n figures">{{ ownership.total }}</span>
                    <span class="ent-own__pc">{{ t('legal.entities.perCent') }}</span>
                  </p>
                  <p class="ent-note">
                    {{ ownership.state === 'whole'
                      ? t('legal.entities.ownershipWhole')
                      : t(`legal.entities.ownership.${ownership.problem}`) }}
                  </p>
                </template>
              </UiCard>

              <UiCard :title="t('legal.entities.facts')">
                <p v-if="facts.length === 0" class="ent-empty">{{ t('legal.entities.noFacts') }}</p>

                <ul v-else class="ent-facts">
                  <li v-for="fact in facts" :key="fact.id" class="ent-facts__row">
                    <div class="ent-facts__head">
                      <span class="ent-facts__key">
                        {{ t(`legal.entities.fact.${fact.key}`, {}, fact.key) }}
                      </span>
                      <StatusChip
                        v-if="fact.masked"
                        tone="neutral"
                        :label="t('legal.entities.withheld')"
                      />
                      <span class="ent-facts__prov">
                        {{ t(`legal.entities.provenance.${fact.provenance}`, {}, fact.provenance) }}
                      </span>
                    </div>

                    <dl class="ent-facts__fields">
                      <template v-for="row in fact.fields" :key="row.field">
                        <dt>{{ t(`legal.entities.factField.${row.field}`, {}, row.field) }}</dt>
                        <dd class="figures">{{ row.value }}</dd>
                      </template>
                    </dl>

                    <!--
                      Two clocks, both printed. §8 keeps "true since" and "told on" apart, and a
                      screen that showed one under the other's label would make a late entry look
                      like a late fact.
                    -->
                    <p class="ent-facts__clocks">
                      {{ isolateFigures(t('legal.entities.trueSince', { date: date(fact.from) })) }}
                      <span v-if="fact.recordedAt">
                        · {{ isolateFigures(t('legal.entities.recordedOn', { date: date(fact.recordedAt) })) }}
                      </span>
                      <span v-if="fact.verifiedAt">
                        · {{ isolateFigures(t('legal.entities.verifiedOn', { date: date(fact.verifiedAt) })) }}
                      </span>
                    </p>

                    <p v-if="fact.noteWithheld" class="ent-facts__note">
                      {{ t('legal.entities.noteWithheld') }}
                    </p>
                    <p v-else-if="fact.note" class="ent-facts__note">{{ fact.note }}</p>
                  </li>
                </ul>
              </UiCard>

              <UiCard :title="t('legal.entities.places')">
                <p v-if="establishments.length === 0" class="ent-empty">
                  {{ t('legal.entities.noPlaces') }}
                </p>

                <ul v-else class="ent-places">
                  <li v-for="place in establishments" :key="place.id" class="ent-places__row">
                    <span class="ent-places__name">{{ place.name }}</span>
                    <span class="ent-places__kind">
                      {{ t(`legal.entities.place.${place.kind}`, {}, place.kind) }}
                    </span>
                    <span v-if="place.country" class="ent-places__country figures">{{ place.country }}</span>
                    <span v-if="place.licenceNumber" class="ent-places__licence figures">
                      {{ place.licenceNumber }}
                    </span>
                    <!--
                      Only ever shown when present. A null means the place is not a warehouse OR its
                      warehouse is outside this reader's company scope, and nothing in the payload
                      separates the two.
                    -->
                    <span v-if="place.warehouseId !== null" class="ent-places__wh">
                      {{ t('legal.entities.warehouseLinked') }}
                    </span>
                  </li>
                </ul>
              </UiCard>
            </template>
          </section>
        </div>
      </template>
    </PageBody>
  </div>
</template>

<style scoped>
.ent-counts {
    display: flex;
    align-items: baseline;
    gap: 28px;
    flex-wrap: wrap;
    padding-block-end: 14px;
    border-block-end: 1px solid var(--border);
    margin-block-end: 14px;
}

.ent-counts__item {
    display: flex;
    align-items: baseline;
    gap: 8px;
}

.ent-counts__n {
    font-size: 22px;
    font-weight: 650;
    color: var(--text);
}

.ent-counts__label {
    font-size: 13px;
    color: var(--text-muted);
}

.ent-counts__note {
    margin: 0;
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-filters {
    display: flex;
    gap: 14px;
    flex-wrap: wrap;
    margin-block-end: 16px;
}

.ent-filters__field {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-inline-size: 180px;
}

.ent-filters__label {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-muted);
}

.ent-filters__input {
    padding: 7px 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: var(--surface);
    color: var(--text);
    font: inherit;
}

.ent-split {
    display: grid;
    grid-template-columns: minmax(220px, 290px) minmax(0, 1fr);
    gap: 18px;
    align-items: start;
}

.ent-list {
    display: flex;
    flex-direction: column;
    border: 1px solid var(--border);
    border-radius: 8px;
    overflow: hidden;
    background: var(--surface);
}

.ent-list__row {
    display: grid;
    gap: 4px;
    padding: 10px 12px;
    border: 0;
    border-block-end: 1px solid var(--border);
    background: none;
    color: inherit;
    font: inherit;
    text-align: start;
    cursor: pointer;
}

.ent-list__row:last-child {
    border-block-end: 0;
}

/* The selected row is marked by a bar on the inline start and a weight, not by a tint alone. */
.ent-list__row--on {
    border-inline-start: 3px solid var(--text);
    padding-inline-start: 9px;
    background: var(--surface-sunken, transparent);
}

.ent-list__row--on .ent-list__name {
    font-weight: 650;
}

.ent-list__name {
    font-size: 14px;
    color: var(--text);
}

.ent-list__meta {
    display: flex;
    align-items: center;
    gap: 8px;
}

.ent-list__country,
.ent-list__reg {
    font-size: 12px;
    color: var(--text-muted);
}

.ent-detail {
    display: grid;
    gap: 14px;
    min-inline-size: 0;
}

.ent-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
}

.ent-head__name {
    margin: 0;
    font-size: 18px;
    font-weight: 650;
    color: var(--text);
}

.ent-head__chips {
    display: flex;
    gap: 6px;
    flex-wrap: wrap;
}

.ent-head__source {
    margin: 8px 0 0;
    font-size: 13px;
    color: var(--text-muted);
}

.ent-head__warn {
    margin: 10px 0 0;
    padding: 8px 10px;
    border-inline-start: 3px solid var(--border-strong, var(--border));
    font-size: 13px;
    color: var(--text);
}

.ent-fields {
    display: grid;
    grid-template-columns: minmax(0, auto) minmax(0, 1fr);
    gap: 4px 16px;
    margin: 14px 0 0;
}

.ent-fields dt {
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-fields dd {
    margin: 0;
    font-size: 13.5px;
    color: var(--text);
}

.ent-fields__unknown {
    color: var(--text-muted);
    font-style: italic;
}

.ent-note {
    margin: 0 0 10px;
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-empty {
    margin: 0;
    font-size: 13px;
    color: var(--text-muted);
}

.ent-links {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 8px;
}

.ent-links__row {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}

.ent-links__company {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text);
}

.ent-links__conn,
.ent-links__reason {
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-history {
    margin-block-start: 12px;
}

.ent-history summary {
    font-size: 12.5px;
    color: var(--text-muted);
    cursor: pointer;
}

.ent-history .ent-links {
    margin-block-start: 8px;
}

.ent-table {
    inline-size: 100%;
    border-collapse: collapse;
    font-size: 13px;
}

.ent-table th,
.ent-table td {
    padding: 7px 10px;
    text-align: start;
    border-block-end: 1px solid var(--border);
    vertical-align: baseline;
}

.ent-table thead th {
    font-size: 12px;
    font-weight: 600;
    color: var(--text-muted);
}

.ent-own {
    display: flex;
    align-items: baseline;
    gap: 6px;
    margin: 0 0 6px;
}

.ent-own__n {
    font-size: 26px;
    font-weight: 650;
    color: var(--text);
}

.ent-own__pc {
    font-size: 14px;
    color: var(--text-muted);
}

.ent-facts,
.ent-places {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    gap: 14px;
}

.ent-facts__row {
    padding-block-end: 12px;
    border-block-end: 1px solid var(--border);
}

.ent-facts__row:last-child {
    padding-block-end: 0;
    border-block-end: 0;
}

.ent-facts__head {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}

.ent-facts__key {
    font-size: 13.5px;
    font-weight: 650;
    color: var(--text);
}

.ent-facts__prov {
    font-size: 12px;
    color: var(--text-muted);
}

.ent-facts__fields {
    display: grid;
    grid-template-columns: minmax(0, auto) minmax(0, 1fr);
    gap: 2px 14px;
    margin: 6px 0 0;
}

.ent-facts__fields dt {
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-facts__fields dd {
    margin: 0;
    font-size: 13px;
    color: var(--text);
}

.ent-facts__clocks,
.ent-facts__note {
    margin: 6px 0 0;
    font-size: 12.5px;
    color: var(--text-muted);
}

.ent-places__row {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}

.ent-places__name {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text);
}

.ent-places__kind,
.ent-places__country,
.ent-places__licence,
.ent-places__wh {
    font-size: 12.5px;
    color: var(--text-muted);
}

@media (max-width: 860px) {
    .ent-split {
        grid-template-columns: minmax(0, 1fr);
    }

    /* The list keeps its own scroll so the detail is reachable without paging past every entity. */
    .ent-list {
        max-block-size: 260px;
        overflow-y: auto;
    }
}

@media (max-width: 620px) {
    .ent-table thead {
        display: none;
    }

    .ent-table tr {
        display: block;
        padding: 8px 0;
        border-block-end: 1px solid var(--border);
    }

    .ent-table th,
    .ent-table td {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 2px 0;
        border: 0;
    }

    .ent-table td[data-label]::before {
        content: attr(data-label);
        color: var(--text-muted);
        font-size: 12.5px;
        font-weight: 600;
    }
}
</style>
