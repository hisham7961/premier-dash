<script setup>
/*
 * A scenario being written: which decision it is about, then what that decision has to be told.
 *
 * Only the question is kept. A scenario of the reader's own is changed under its own name; under
 * another name, or as a copy of somebody else's, it is kept beside the first.
 */
import { computed, ref, watch } from 'vue';
import ActForm from '../ActForm.vue';
import ResourceState from '../../ResourceState.vue';
import UiModal from '../../UiModal.vue';
import { expansion, simulations as api, whatIf } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { placesByCoverage } from '../../../lib/legalPlaces.js';
import { bodyOf, fieldsOf, heldIn, isFromTheBooks, kindsByGroup } from '../../../lib/legalScenario.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useLegalEntityStore } from '../../../stores/legalEntities.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    /** The whole answer of `/legal/simulation-types`. */
    catalogue: { type: Object, required: true },
    /** The scenario being changed or copied. Without one, a new one is written. */
    scenario: { type: Object, default: null },
    copy: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'done']);

const { t, locale } = useI18n();
const auth = useAuthStore();
const directory = useLegalEntityStore();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);

/* The threads of the page this is opened from: the same three, in the same hues. */
const HUES = { selling: 'violet', company: 'sky', people: 'orchid' };
const picked = ref(null);
const kind = computed(() => props.scenario?.scenario_type ?? picked.value);
const about = computed(() => props.catalogue.data[kind.value]);

/* ── What there is to choose from ──────────────────────────────────────────────────────── */

const choices = useResource((signal) => expansion.choices(signal));
const levers = useResource((signal) => whatIf.levers(signal));
const codes = useResource((signal, asked) => api.vocabulary(asked, signal));

watch(() => props.open, (open) => {
    if (!open) return;
    picked.value = null;
    directory.ensure();
    choices.load();
}, { immediate: true });
watch([() => props.open, kind], ([open, now]) => { if (open && now === 'sales_growth') levers.load(); }, { immediate: true });

const offered = computed(() => {
    const { countries = [], currencies = [], places } = choices.data.value?.data ?? {};

    return {
        currencies,
        currency: auth.reportingCurrency,
        codes: codes.data.value?.data,
        places: placesByCoverage(places, locale.value, (place) => t('legal.expansion.form.noRules', { place })),
        countries: countries.map((one) => ({ value: one.value, label: words(one, 'label') })),
        companies: directory.rows.map((one) => ({ value: one.id, label: one.display_name || one.name })),
        levers: (levers.data.value?.data ?? []).filter(({ modelled }) => modelled).map((one) => ({ value: one.lever, label: inLanguage(locale.value, one.en, one.ar) })),
        company: props.scenario ? null : directory.entity?.id ?? null,
    };
});

const fields = computed(() => (kind.value ? fieldsOf(kind.value, props.catalogue, offered.value, { t, locale: locale.value }) : []));
const held = computed(() => {
    if (!props.scenario) return {};
    const said = heldIn(props.scenario);

    return props.copy ? { ...said, opens: 'me', name: props.scenario.is_mine ? t('legal.scenario.form.copyOf', { name: said.name }) : said.name } : said;
});

/* The codes a rule uses are those of the places and the day chosen so far. */
const codesOf = ref('');
function follow({ jurisdiction_ids: places = [], as_of: day }) {
    const asked = { as_of: day, jurisdiction_ids: places.slice(0, 10) };
    const named = JSON.stringify(asked);
    if (!day || places.length === 0 || named === codesOf.value) return;
    codesOf.value = named;
    codes.load(asked);
}

/* ── What a kind needs before it can be asked ──────────────────────────────────────────── */

const seesTheBooks = computed(() => auth.can('finance.view') && auth.can('finance.view_simulations'));
const groups = computed(() => kindsByGroup(props.catalogue.data));
const closed = (one) => isFromTheBooks(one) && !seesTheBooks.value;

const changesOwn = computed(() => props.scenario !== null && !props.copy);
const title = computed(() => (about.value ? inLanguage(locale.value, about.value.en, about.value.ar) : ''));
const intro = computed(() => {
    if (!about.value) return null;
    if (!changesOwn.value) return words(about.value, 'about');

    return t(props.scenario.adoption.state === 'not_asked' ? 'legal.scenario.form.changeNote' : 'legal.scenario.form.changeAsked');
});

const send = (typed) => api.save({
    ...bodyOf(kind.value, typed, props.catalogue, {
        t,
        answers: props.scenario?.definition.stored_definition.answers,
        placeOfCompany: (id) => directory.rows.find((one) => one.id === id)?.jurisdiction?.id ?? null,
    }),
    is_new: !changesOwn.value || typed.name !== props.scenario.name,
});
</script>

<template>
  <UiModal :open="open && !kind" :title="t('legal.scenario.form.which')" size="xl" @close="emit('close')">
    <div class="kinds">
      <section v-for="group in groups" :key="group.key" class="kinds__thread" :class="`hue-${HUES[group.key]}`">
        <h3 class="kinds__title">{{ t(`legal.scenario.group.${group.key}`) }}</h3>
        <ul>
          <li v-for="one in group.kinds" :key="one">
            <button type="button" class="kinds__one" :disabled="closed(one)" @click="picked = one">
              <span class="kinds__name">{{ inLanguage(locale, catalogue.data[one].en, catalogue.data[one].ar) }}</span>
              <span class="kinds__about">{{ closed(one) ? t('legal.scenario.form.needsBooks') : words(catalogue.data[one], 'about') }}</span>
            </button>
          </li>
        </ul>
      </section>
    </div>
  </UiModal>

  <ActForm
    :open="open && kind !== null"
    size="lg"
    :title="title"
    :action="t(changesOwn ? 'legal.scenario.form.again' : 'legal.scenario.form.save')"
    :body="intro"
    :fields="fields"
    :held="held"
    :send="send"
    @close="emit('close')"
    @done="emit('done', $event.data)"
    @typed="follow"
  >
    <ResourceState v-if="kind === 'sales_growth' && !levers.isReady.value" :resource="levers" :rows="2" />
    <p v-if="kind === 'relocation' && offered.companies.length < 2" class="note">{{ t('legal.scenario.form.twoCompanies') }}</p>
  </ActForm>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-5); }
.kinds__title { margin: 0 0 var(--space-2); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.kinds ul { position: relative; margin: 0; padding: 0; list-style: none; }
/* Each kind is a bead on its thread, as its scenario will be. */
.kinds ul::before { content: ''; position: absolute; inset-block: var(--space-5); inset-inline-start: 7px; inline-size: 2px; background: var(--hue); opacity: 0.45; }
.kinds__one { position: relative; display: grid; gap: var(--space-1); width: 100%; min-block-size: 56px; padding-block: var(--space-3); padding-inline: var(--space-6) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; font: inherit; color: var(--text); text-align: start; cursor: pointer; }
.kinds__one::before { content: ''; position: absolute; inset-block-start: 17px; inset-inline-start: 0; inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: var(--hue); }
.kinds__one:hover:not(:disabled) { background: var(--up); }
.kinds__one:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
.kinds__one:disabled { cursor: default; }
.kinds__one:disabled::before { background: var(--rest); }
.kinds__one:disabled .kinds__name { color: var(--text-2); }
.kinds__name { font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); }
.kinds__about { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (min-width: 900px) { .kinds { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
</style>
