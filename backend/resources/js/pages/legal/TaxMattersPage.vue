<script setup>
/*
 * Every tax matter there is to keep an eye on, and what the approved rules say of each: covered, not
 * covered, or waiting for a record nobody keeps. Not covered is not "nothing is required", and the
 * page says so before it counts. All of them stand on one board by their matter, each with the mark of where it stands, and a part of
 * the band above it keeps the ones that stand there.
 */
import { computed, ref } from 'vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import MatterStates from '../../components/legal/tax/MatterStates.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OpenableName from '../../components/OpenableName.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import TaxRegisterTabs from '../../components/legal/tax/TaxRegisterTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import { taxRegister as api } from '../../api/endpoints.js';
import { useEntityResource, useLegalEntity, useLegalView } from '../../composables/useLegalScope.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';
import { oftenText } from '../../lib/measuredOver.js';
import { pageOfMatter } from '../../lib/taxMatters.js';
import { onSignal } from '../../lib/signal.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const GROUPS = ['taxes', 'levels', 'reliefs', 'standing', 'afterwards'];
/** From what is answered for to what nobody has said anything of. */
const STATES = ['rule_in_force', 'on_record', 'no_source', 'not_covered', 'nothing_recorded'];

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const opens = useOpenable();
const { entityId } = useLegalEntity();
const { view, viewed } = useLegalView(['day']);
const register = useEntityResource((id, signal) => api.all(id, signal, view.value), () => JSON.stringify(view.value));
const found = computed(() => register.data.value.data);
const meta = computed(() => register.data.value.meta);

const word = (key, params) => t(`legal.taxRegister.matters.${key}`, params);
const count = (n) => formatNumber(n, { locale: locale.value });
const covered = computed(() => found.value.domains.filter(({ state }) => state === 'rule_in_force').length);

const states = computed(() => STATES.map((key) => ({ key, name: word(`state.${key}`), count: found.value.domains.filter(({ state }) => state === key).length })).filter(({ count: n }) => n > 0));
/** One part of the band, kept in sight on the board while the others step back. */
const kept = ref(null);
/** What cannot be answered because nobody keeps the record it is read from. */
const lacking = computed(() => found.value.domains.filter(({ state }) => state === 'no_source'));

/* Two countries may have a rule of one name, so each says where it is from. */
const ruleLine = (rule) => [
    word('rule', { title: asWritten(inLocale(rule, 'title', locale.value)), place: inLocale(rule, 'place', locale.value) }),
    rule.contested && word('contested'),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

const groups = computed(() => GROUPS.map((key) => ({
    key,
    title: word(`group.${key}`),
    rows: found.value.domains.filter(({ group }) => group === key).map((matter) => ({
        key: matter.domain,
        name: inLocale(matter, 'label', locale.value),
        to: opens(pageOfMatter(matter.domain)),
        about: [inLocale(matter, 'why', locale.value)],
        rules: matter.rules.map(ruleLine),
        look: matter.state,
        state: word(`state.${matter.state}`),
        isKept: kept.value === null || kept.value === matter.state,
    })),
})).filter(({ rows }) => rows.length > 0));

const forms = computed(() => found.value.forms.map((form) => ({
    key: `${form.form} ${form.rule_version_id}`,
    name: inLocale(form, 'title', locale.value),
    about: [
        word('form', { form: asWritten(form.form), place: inLocale(form, 'place', locale.value), frequency: oftenText(form.frequency, { t, tn }) }),
        form.needs.length > 0 && { text: word('waitsFor', { what: formatList(form.needs.map((gap) => inLocale(gap, 'label', locale.value)), locale.value) }), tone: 'danger' },
    ],
    state: word(`applies.${form.applies}`),
})));

const us = computed(() => {
    const said = found.value.us_classification;

    return said === null
        ? { key: 'us', name: t('legal.shared.notRecorded'), about: [viewed.value ? t('legal.view.nothing') : word('usNone')] }
        : { key: 'us', name: inLocale(said, 'label', locale.value), about: [word('usSince', { on: formatDate(said.since, locale.value) }), !said.verified && word('usUnchecked')], quote: said.basis };
});
const file = computed(() => ({ name: 'legal.entity', params: { entity: entityId.value, part: 'money' } }));
</script>

<template>
  <LegalPage :title="t('legal.taxRegister.title')" :subtitle="t('legal.taxRegister.subtitle')" entity :follows="['day']">
    <TaxRegisterTabs />
    <RegisterAtRest register="taxRegistrations" />

    <ResourceState :resource="register" :rows="8">
      <LeadArea :label="word('lead')" :period="formatDate(meta.as_of, locale)" :statement="word('some', { n: count(covered), all: count(found.domains.length) })" :finding="inLocale(meta, 'coverage_note', locale)">
        <MatterStates v-model="kept" :states="states" :label="word('lead')" />
        <template v-if="lacking.length > 0 || meta.asks_us_classification" #beside>
          <Tile v-if="lacking.length > 0" class="fills" v-bind="onSignal(auth.can('tax.prepare_calculations'))" :title="word('state.no_source')">
            <p class="large">{{ inLocale(lacking[0], 'label', locale) }}</p>
            <p v-if="lacking[0].why" class="says">{{ inLocale(lacking[0], 'why', locale) }}</p>
            <p v-if="lacking.length > 1" class="also">{{ formatList(lacking.slice(1).map((matter) => inLocale(matter, 'label', locale)), locale) }}</p>
          </Tile>
          <Tile v-if="meta.asks_us_classification" :title="word('us')" hue="graphite">
            <p class="large">{{ us.name }}</p>
            <p v-for="line in us.about.filter(Boolean)" :key="line" class="says">{{ line }}</p>
            <p v-if="us.quote" class="says"><bdi>{{ us.quote }}</bdi></p>
            <p class="says"><OpenableLink class="go" :to="file">{{ t('legal.taxRegister.record') }}</OpenableLink></p>
          </Tile>
        </template>
      </LeadArea>

      <Sheet :title="t('legal.taxRegister.tabs.matters')">
        <div class="board">
          <section v-for="group in groups" :key="group.key" class="group">
            <h3>{{ group.title }}</h3>
            <ul>
              <li v-for="row in group.rows" :key="row.key" :class="[`is-${row.look}`, { 'steps-back': !row.isKept }]">
                <p class="name"><i aria-hidden="true" /><OpenableName v-if="row.to" :to="row.to">{{ row.name }}</OpenableName><span v-else>{{ row.name }}</span> <span class="stands">{{ row.state }}</span></p>
                <p v-for="line in row.about.filter(Boolean)" :key="line" class="why">{{ line }}</p>
                <details v-if="row.rules.length > 0" class="rules">
                  <summary>{{ tn('legal.taxRegister.matters.rules', row.rules.length, { n: count(row.rules.length) }) }}</summary>
                  <ul><li v-for="(rule, at) in row.rules" :key="at">{{ rule }}</li></ul>
                </details>
              </li>
            </ul>
          </section>
        </div>
      </Sheet>

      <Sheet :title="word('forms')">
        <ul v-if="forms.length > 0" class="board forms">
          <li v-for="one in forms" :key="one.key">
            <p class="name">{{ one.name }}</p>
            <p v-for="line in one.about.filter(Boolean)" :key="line.text ?? line" class="why" :class="{ 'why--open': line.tone }">{{ line.text ?? line }}</p>
            <p class="why">{{ one.state }}</p>
          </li>
        </ul>
        <NothingYet v-else :text="viewed ? t('legal.view.nothing') : word('formsNone')" />
      </Sheet>
    </ResourceState>
  </LegalPage>
</template>

<style scoped>
.fills { flex: 1 1 auto; }
.large { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.also { margin: var(--space-4) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.go { font-weight: var(--weight-name); color: inherit; }
.board { columns: 320px; column-gap: var(--space-7); padding: var(--space-2) var(--table-inset) var(--space-5); }
.group { margin-block-end: var(--space-5); break-inside: avoid-column; }
.group h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.board ul { margin: 0; padding: 0; list-style: none; }
.forms { margin: 0; list-style: none; }
.forms > li { break-inside: avoid-column; }
.forms .why { padding-inline-start: 0; }
.why--open { color: var(--watch); }
:is(.group > ul, .forms) > li { padding-block: var(--space-2); }
/* What the chosen part of the band does not hold stays to be read: its marks go out, and its name is as quiet as what is said of it. */
.steps-back .name, .steps-back .name :deep(a) { font-weight: var(--weight-text); color: var(--text-3); }
.steps-back .name i { border-color: var(--hatch); background: none; }
.name { display: flex; align-items: baseline; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
/* The mark says what the band above it says: solid is answered for, outlined is not. */
.name i { flex: none; align-self: center; inline-size: 12px; block-size: 12px; border: 1.5px dashed var(--text-3); border-radius: var(--corner-mark); }
:is(.is-rule_in_force, .is-on_record) .name i { border-style: solid; border-color: var(--sky); }
.is-rule_in_force .name i { background: var(--sky); }
.is-no_source .name i { border: 0; background: var(--watch); }
.stands { margin-inline-start: auto; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); white-space: nowrap; }
.why { margin: var(--space-1) 0 0; padding-inline-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rules { padding-inline-start: var(--space-5); font-size: var(--type-1); color: var(--text-2); }
.rules summary { display: inline-flex; align-items: center; gap: var(--space-2); min-block-size: 44px; cursor: pointer; }
.rules ul { display: grid; gap: var(--space-1); padding-block: var(--space-1) var(--space-2); line-height: var(--leading-body); }
</style>
