<script setup>
/*
 * The whole company as it stood on a day: who it was, who owned it, who could sign for it, its
 * capital, where it worked and what it was registered for.
 *
 * It is what the record says today about that day. The day is in the address, so that a link carries
 * it, and it stays in view for as long as the page is read. Nothing here can be changed. What is only
 * known for today, the duties and the figures, is not on it.
 */
import FirstFew from '../../components/FirstFew.vue';
import { computed, provide, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AuthorityRows from '../../components/legal/governance/AuthorityRows.vue';
import CompanyHere from '../../components/legal/entity/CompanyHere.vue';
import FactList from '../../components/legal/FactList.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import AnswerLead from '../../components/legal/AnswerLead.vue';
import Desk from '../../components/legal/Desk.vue';
import FactGrid from '../../components/legal/FactGrid.vue';
import LifeSpan from '../../components/legal/LifeSpan.vue';
import OwnersBand from '../../components/legal/entity/OwnersBand.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import OpeningRows from '../../components/legal/OpeningRows.vue';
import Paper from '../../components/legal/Paper.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TurningDays from '../../components/legal/entity/TurningDays.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import { entityRecord as api } from '../../api/endpoints.js';
import { factRow, nameOf, particularRows, placeRow, registrationRow, textOf, throughRows } from '../../lib/entityWords.js';
import { formatDate, formatList } from '../../lib/format.js';
import { isolateFigures } from '../../components/figureText.js';
import { nameIn, today } from '../../lib/legalRisk.js';
import { provideEntityRecord, useAbout } from '../../composables/useEntityRecord.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalCatalogue } from '../../stores/legalCatalogue.js';
import { useLegalEntityStore } from '../../stores/legalEntities.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { USUAL_OF_THE_PAGE, usualOfAll } from '../../composables/useUsualState.js';

/** The parts of the record in the order they are read, after who it was. What is not here has a place of its own above. */
/** The parts of the record as they lie beside each other: what it did and where, and who it did it with and through what. */
const LONG = ['activities', 'presence', 'licences', 'registrations'];
const SHORT = ['people', 'tax', 'money'];
/** What a register above already shows, and is not said twice. */
const IN_A_REGISTER = ['shareholder'];

const { t, tn, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const catalogue = useLegalCatalogue();
const directory = useLegalEntityStore();
const filters = useFilterStore();
const named = useRecordId('entity');
const entityId = computed(() => Number(named.value));
const record = provideEntityRecord(entityId);
const { company, held } = record;

watch(entityId, (id) => filters.setEntity(id), { immediate: true });

/** Kept while the page is being left: the address changes before the page is gone. */
const day = computed((before) => (route.name === 'legal.entity-day' ? route.params.day || null : before ?? null));
const isToCome = computed(() => day.value !== null && day.value > today());
const isShown = computed(() => day.value !== null && !isToCome.value);
const said = computed(() => (day.value === null ? null : formatDate(day.value, locale.value)));

/** Asked only for a day that can be shown. */
const onThatDay = (ask) => useAbout((entity, signal) => (isShown.value ? ask(entity, day.value, signal) : Promise.resolve(null)), () => day.value, record);
const twin = onThatDay((entity, on, signal) => api.twin(entity, signal, { as_of: on }));
const ownership = onThatDay((entity, on, signal) => api.ownership(entity, { as_of: on }, signal));
const capital = onThatDay((entity, on, signal) => api.capital(entity, signal, { as_of: on }));
/** The days something happened, to choose one of them where none was chosen yet. */
const life = useAbout((entity, signal) => (day.value === null ? api.timeline(entity, {}, signal) : Promise.resolve(null)), () => day.value === null, record);

const choose = (on) => on && router.push({ name: 'legal.entity-day', params: { entity: entityId.value, day: on } });
const events = computed(() => life.data.value?.data?.events ?? []);

const words = computed(() => ({ t, tn, locale: locale.value, today: today(), day: day.value }));
const kindOf = (key) => catalogue.factKinds[key] ?? null;
const it = computed(() => twin.data.value?.data?.entity ?? null);
const sections = computed(() => Object.fromEntries((twin.data.value?.data?.sections ?? []).map((section) => [section.key, section])));

/** A fact of that day is one that held then, whatever has become of it since. */
const rowsOf = (facts) => facts.filter((fact) => kindOf(fact.fact_key) && !IN_A_REGISTER.includes(fact.fact_key)).map((fact) => {
    const kind = kindOf(fact.fact_key);
    const row = factRow(fact, kind, words.value);

    return { ...row, about: [nameOf(kind, locale.value), row.about].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ') };
});
const partsOf = (key) => {
    const section = sections.value[key];

    return section ? [
        ...(section.places ?? []).map((place) => placeRow(place, words.value)),
        ...(section.registrations ?? []).map((one) => registrationRow(one, words.value)),
        ...rowsOf(section.facts),
    ] : [];
};
/** What nobody recorded for that day. It is unknown, and not a thing the company did without. */
const unsaid = computed(() => Object.values(sections.value).flatMap(({ findings }) => findings)
    .filter(({ because }) => because === 'nothing_recorded').map((finding) => nameOf(finding, locale.value)));

const year = computed(() => {
    const span = sections.value.tax?.year;
    if (!span) return null;

    return span.from && span.to ? t('legal.onADay.year', { from: formatDate(span.from, locale.value), to: formatDate(span.to, locale.value) }) : textOf(span, locale.value);
});

const register = computed(() => ownership.data.value?.data ?? null);
const through = computed(() => throughRows(register.value?.chain, (id) => nameOf(directory.rows.find((row) => row.id === id), locale.value), words.value));
const owners = computed(() => (register.value?.withheld ? [] : (register.value?.classes ?? []).flatMap(({ holders }) => holders))
    .filter(({ fact_key: key }) => kindOf(key)).map((fact) => factRow(fact, kindOf(fact.fact_key), words.value)));
const beneficial = computed(() => rowsOf((sections.value.ownership?.facts ?? []).filter(({ fact_key: key }) => key === 'ultimate_beneficial_owner')));

const itsCapital = computed(() => capital.data.value?.data ?? null);
const capitalRows = computed(() => (itsCapital.value?.classes ?? []).map((one) => one.record).filter((fact) => fact && kindOf(fact.fact_key)).map((fact) => factRow(fact, kindOf(fact.fact_key), words.value)));

/**
 * The lists of that day are short and many, and nearly every row of them stands the same way: that is said once at the foot of
 * the page, and a row carries a word only where it stands otherwise.
 */
const usual = computed(() => usualOfAll([...['identity', ...LONG, ...SHORT].flatMap(partsOf), ...owners.value, ...beneficial.value, ...capitalRows.value]));
provide(USUAL_OF_THE_PAGE, usual);

/** Before it was formed and after it was dissolved there was no company to describe. */
const notThere = computed(() => {
    if (it.value === null) return null;
    if (it.value.formation_date && it.value.formation_date > day.value) return t('legal.onADay.notFormed', { on: formatDate(it.value.formation_date, locale.value) });
    if (company.value?.dissolution_date && company.value.dissolution_date < day.value) return t('legal.onADay.dissolved', { on: formatDate(company.value.dissolution_date, locale.value) });

    return null;
});

/** Its standing on that day comes first. A company that was not there had none, and the page says so above. */
const standing = computed(() => (notThere.value ? null : it.value.kind === 'planned' ? t('legal.entities.kind.planned') : t(`legal.governance.entityStatus.${it.value.status}`)));
const whoItWas = computed(() => [
    { key: 'status', label: t('legal.governance.standing'), value: standing.value },
    ...particularRows(it.value, { t, locale: locale.value }),
]);

const title = computed(() => (company.value ? nameOf(it.value ?? company.value, locale.value) : t('legal.entities.title')));
</script>

<template>
  <LegalPage :title="title" :subtitle="said ? t('legal.onADay.subtitle', { on: said }) : null">
    <CompanyHere>
      <div v-if="day !== null" class="day" :class="{ 'day--shown': isShown }">
        <p v-if="isShown" class="day__says" role="status">{{ isolateFigures(t('legal.onADay.band', { on: said })) }}</p>
        <UiField for-id="entity-day" :label="t('legal.onADay.day')" class="day__field">
          <UiInput id="entity-day" type="date" :max="today()" :model-value="day" @change="choose($event.target.value)" />
        </UiField>
        <router-link class="day__today" :to="{ name: 'legal.entity', params: { entity: entityId } }">{{ t('legal.onADay.today') }}</router-link>
      </div>

      <StateBlock v-if="isToCome" state="empty" :title="t('legal.onADay.notYet')" :body="t('legal.onADay.notYetBody')" :retryable="false" />

      <ResourceState v-else-if="day === null" :resource="life" :rows="2">
        <Gripping form="step" :wide="8" :rows="[150, 60]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="t('legal.onADay.turning')" :wide="12" :grips="grips">
              <TurningDays v-if="events.length > 0" :events="events" :entity="entityId" />
              <p v-else class="nothing">{{ t('legal.timeline.none') }}</p>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile :title="t('legal.onADay.other')" :wide="12" :grips="grips">
              <label class="sr-only" for="entity-day">{{ t('legal.onADay.day') }}</label>
              <div class="ask"><UiInput id="entity-day" type="date" :max="today()" @change="choose($event.target.value)" /></div>
              <p class="nothing">{{ t('legal.onADay.choose') }}</p>
              <router-link class="day__today" :to="{ name: 'legal.entity', params: { entity: entityId } }">{{ t('legal.onADay.today') }}</router-link>
            </Tile>
          </template>
        </Gripping>
      </ResourceState>

      <ResourceState v-else-if="isShown" :resource="held" :rows="8">
        <ResourceState :resource="twin" :rows="8">
          <template v-if="it">
            <p v-if="notThere" class="day__gone">{{ isolateFigures(notThere) }}</p>

            <Gripping form="step" :rows="[130, 170]">
              <template #lead="{ grips }">
                <AnswerLead :label="t('legal.onADay.sections.identity')" :statement="standing ?? nameOf(it, locale)" :grips="grips">
                  <template #facts><FactGrid :facts="whoItWas.slice(1)" /></template>
                  <template v-if="it.formation_date && it.formation_date < day" #default><LifeSpan :from="it.formation_date" :to="today()" :on="day" :first-name="t('legal.folder.formed')" :last-name="t('legal.folder.today')" /></template>
                </AnswerLead>
              </template>
              <template #beside="{ grips }">
                <Tile hue="orchid" :title="t('legal.onADay.sections.ownership')" :wide="12" :grips="grips">
                  <ResourceState :resource="ownership" :rows="3">
                    <p v-if="register?.state === 'unknown'">{{ t('legal.onADay.ownersUnknown') }}</p>
                    <OwnersBand v-else-if="register" :register="register" />
                  </ResourceState>
                </Tile>
              </template>
              <Tile :title="t('legal.onADay.sections.signing')" :wide="12"><AuthorityRows :day="day" /></Tile>
            </Gripping>

            <Desk even>
              <Paper v-if="partsOf('identity').length > 0" :title="t('legal.folder.detail')"><OpeningRows v-slot="{ row }" :rows="partsOf('identity')"><FactList :facts="row.facts" /></OpeningRows></Paper>
              <template v-for="part in LONG" :key="part">
                <Paper v-if="partsOf(part).length > 0 || (part === 'tax' && year)" :title="t(`legal.onADay.sections.${part}`)">
                  <FirstFew v-if="partsOf(part).length > 0" v-slot="{ rows }" :rows="partsOf(part)" :most="6"><OpeningRows v-slot="{ row }" :rows="rows"><FactList :facts="row.facts" /></OpeningRows></FirstFew>
                  <p v-if="part === 'tax' && year" class="year">{{ isolateFigures(year) }}</p>
                </Paper>
              </template>
              <template #side>
                <Paper v-if="owners.length + through.length + beneficial.length > 0" :title="t('legal.onADay.sections.ownership')">
                  <OpeningRows v-if="owners.length > 0" v-slot="{ row }" :rows="owners" class="after"><FactList :facts="row.facts" /></OpeningRows>
                  <template v-if="through.length > 0">
                    <h3 class="within">{{ t('legal.owners.through.title') }}</h3>
                    <ul class="lines">
                      <li v-for="one in through" :key="one.key">
                        <span><bdi>{{ one.name }}</bdi><span v-if="one.by" class="lines__about">{{ t('legal.owners.through.by', { who: nameIn(one.by) }) }}</span>
                          <span v-if="one.ends !== 'here'" class="lines__about">{{ t(`legal.owners.through.${one.ends}`) }}</span></span>
                        <span v-if="one.share" class="num">{{ one.share }}</span>
                        <span v-else>{{ t('legal.owners.through.noShare') }}</span>
                      </li>
                    </ul>
                  </template>
                  <template v-if="beneficial.length > 0">
                    <h3 class="within">{{ t('legal.onADay.beneficial') }}</h3>
                    <OpeningRows v-slot="{ row }" :rows="beneficial"><FactList :facts="row.facts" /></OpeningRows>
                  </template>
                </Paper>
                <Paper :title="t('legal.onADay.sections.capital')">
                  <ResourceState :resource="capital" :rows="2">
                    <OpeningRows v-if="capitalRows.length > 0" v-slot="{ row }" :rows="capitalRows"><FactList :facts="row.facts" /></OpeningRows>
                    <p v-else class="nothing">{{ t('legal.onADay.noCapital') }}</p>
                  </ResourceState>
                </Paper>
                <template v-for="part in SHORT" :key="part">
                  <Paper v-if="partsOf(part).length > 0 || (part === 'tax' && year)" :title="t(`legal.onADay.sections.${part}`)">
                    <FirstFew v-if="partsOf(part).length > 0" v-slot="{ rows }" :rows="partsOf(part)" :most="6"><OpeningRows v-slot="{ row }" :rows="rows"><FactList :facts="row.facts" /></OpeningRows></FirstFew>
                    <p v-if="part === 'tax' && year" class="year">{{ isolateFigures(year) }}</p>
                  </Paper>
                </template>
              </template>
            </Desk>

            <ListNotes :notes="[
              usual ? t('legal.frame.mostRows', { state: usual.state }) : null,
              unsaid.length > 0 ? t('legal.onADay.unsaid', { what: formatList(unsaid, locale) }) : null,
              t('legal.onADay.basis'),
              t('legal.onADay.leftOut'),
            ].filter(Boolean)" />
          </template>
        </ResourceState>
      </ResourceState>
    </CompanyHere>
  </LegalPage>
</template>

<style scoped>
/* The day stays in view, under the bar of the application, so that nobody reads an earlier day as today. */
.day {
    display: flex;
    flex-wrap: wrap;
    align-items: end;
    gap: var(--space-2) var(--space-4);
    padding: var(--space-3) var(--space-4);
    background: var(--tile);
    border: 1px solid var(--line);
    border-radius: var(--corner-tile);
}
.day--shown { position: sticky; inset-block-start: 64px; z-index: 4; border-color: var(--warning-text); }
.day__says { flex: 1 1 20rem; margin: 0; align-self: center; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); color: var(--text); }
.day__field { flex: 0 1 11rem; }
.day__today { align-self: center; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.day__gone { margin: 0; padding: var(--space-3) var(--space-4); background: var(--warning-tint); border-radius: var(--radius-lg); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.within { margin: var(--space-4) 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.nothing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.year { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.ask { max-inline-size: 16rem; }
.ask + .nothing { margin-block: var(--space-3); }
.lines { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lines li { display: flex; justify-content: space-between; gap: var(--space-4); padding-block: var(--space-2); }
.lines li + li { border-block-start: 1px solid var(--border); }
.lines__about { display: block; font-size: var(--type-1); color: var(--text-muted); }
</style>
