<script setup>
/*
 * Writing a rule, or putting a draft of one right: what it decides, what it looks at, whom it
 * reaches, what it gives, the days it covers and the cases it has to pass.
 *
 * Beside the boxes the rule stands as it reads so far, in words, with what it still wants. It is built from the server's grammar,
 * choice by choice. What is saved is a draft that applies to
 * nobody, and where it says so is added on its own page.
 */
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ActForm from '../../components/legal/ActForm.vue';
import CasesEditor from '../../components/legal/law/CasesEditor.vue';
import ConditionEditor from '../../components/legal/law/ConditionEditor.vue';
import FormFields from '../../components/legal/FormFields.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import RuleSoFar from '../../components/legal/law/RuleSoFar.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { legalPacks, legalRules as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatList } from '../../lib/format.js';
import { notChosen, openWith, sendable, stillNeeded } from '../../lib/formFields.js';
import { inOneLine, said } from '../../lib/legalDuty.js';
import { offered } from '../../lib/legalLaw.js';
import { conditionOf, heldInWords, inputFields, inputHeld, inputOf, inputsIn, leafFields, nameFor, opened, outcomeFields, outcomeHeld, outcomeOf, readOf, rootOf } from '../../lib/legalRuleForm.js';
import { useAct } from '../../composables/useAct.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useNeeded } from '../../composables/useNeeded.js';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const pack = useRecordId('pack');
const words = computed(() => ({ t, locale: locale.value }));

/** `?version=` is the pack's version it is written into, and `?correct=` a draft to put right. */
const asked = computed(() => ({ version: route.query.version, correct: route.query.correct }));

const source = useCompanyResource(async (signal) => {
    const { correct, version } = asked.value;
    const [grammar, sheet] = await Promise.all([api.grammar(signal), correct ? api.sheet(correct, signal) : null]);
    const into = correct ? sheet.data.pack_version.id : version;

    return { offers: grammar.data.offers, sheet: sheet?.data ?? null, into: (await legalPacks.version(pack.value, into, {}, signal)).data };
}, () => JSON.stringify([pack.value, asked.value]));

const sheet = computed(() => source.data.value?.sheet ?? null);
const into = computed(() => source.data.value?.into);
/** What the grammar offers, with the forms of company of this law's own country and of no other. One that only an invented rule describes is offered to another invented one. */
const offers = computed(() => {
    const all = source.data.value?.offers;

    return all && { ...all, forms: all.forms.filter(({ country, is_invented: isInvented }) => country === into.value.country_code && (into.value.is_invented || !isInvented)) };
});

/* ── What the boxes hold ───────────────────────────────────────────────────────────────── */

const about = ref({});
const outcome = ref({});
const days = ref({});
const inputs = ref({});
const root = ref(null);
const cases = ref([]);
/** The rule itself, once it is on record: it is not written twice where its version was refused. */
const rule = ref(null);

const aboutFields = computed(() => [
    { key: 'title', type: 'both', label: t('legal.law.ruleName'), hint: t('legal.law.ruleNameHint'), required: true },
    ...(rule.value ? [] : [
        { key: 'kind', type: 'choice', label: t('legal.law.decides'), options: offered(offers.value?.kinds, locale.value), required: true },
        { key: 'key', type: 'text', label: t('legal.law.shortName'), hint: t('legal.law.shortNameHint'), required: true },
    ]),
    { key: 'notes', type: 'long', label: t('legal.place.notes'), rest: true },
]);
const kind = computed(() => offers.value?.kinds.find(({ code }) => code === (rule.value?.kind ?? about.value.kind)) ?? null);
const siblings = computed(() => (into.value?.rules ?? []).filter(({ rule_id: one }) => one !== rule.value?.id));
const givesFields = computed(() => (kind.value ? outcomeFields(kind.value, offers.value, siblings.value, words.value) : []));
const dayFields = computed(() => [
    { key: 'version_label', type: 'text', label: t('legal.law.versionName'), hint: t('legal.law.versionNameHint'), required: true },
    { key: 'effective_from', type: 'date', label: t('legal.source.from') },
    { key: 'effective_to', type: 'date', label: t('legal.source.until'), hint: t('legal.law.untilHint') },
    { key: 'review_note', type: 'long', label: t('legal.law.noteForReader'), hint: t('legal.law.noteForReaderHint'), rest: true },
]);

const reads = computed(() => Object.entries(inputs.value).map(([name, input]) => readOf(name, input, offers.value)));
const conditions = computed(() => leafFields(reads.value, offers.value, words.value));
const bodyOf = (leaf) => sendable(conditions.value, leaf.values);
const given = computed(() => (kind.value ? outcomeOf(kind.value, sendable(givesFields.value, outcome.value), offers.value) : {}));

watch(source.data, (loaded) => {
    if (!loaded) return;
    const held = loaded.sheet;

    rule.value = held ? { id: held.rule.id, kind: held.rule.kind.code } : null;
    about.value = openWith(aboutFields.value, held?.rule ?? {});
    inputs.value = { ...(held?.version.inputs ?? {}) };
    outcome.value = openWith(givesFields.value, kind.value ? outcomeHeld(kind.value, held?.version.outcome ?? {}, offers.value) : {});
    days.value = openWith(dayFields.value, held?.version ?? { effective_from: loaded.into.version.effective_from });
    cases.value = [...(held?.version.cases ?? [])];
    root.value = reactive(opened(rootOf(held?.version.expression, inputs.value), conditions.value));
});
// Another kind of rule gives other things. One already on record keeps its kind.
watch(() => about.value.kind, () => { if (rule.value === null) outcome.value = openWith(givesFields.value, {}); });

/* ── What it looks at ──────────────────────────────────────────────────────────────────── */

/** The name of the one being changed, or an empty word for a new one. */
const looking = ref(null);
const lookFields = computed(() => (offers.value ? inputFields(offers.value, words.value) : []));
const used = computed(() => new Set(root.value ? inputsIn(root.value, bodyOf) : []));
const looks = computed(() => reads.value.map((read) => ({
    key: read.name,
    name: said(read.label, locale.value),
    about: [
        inOneLine([said(read.source, locale.value), said(read.type, locale.value), read.unit_name && said(read.unit_name, locale.value), read.reads.code !== 'one' && said(read.reads, locale.value)], locale.value),
        !used.value.has(read.name) && t('legal.law.notUsed'),
    ].filter(Boolean),
})));

async function look(body) {
    const input = inputOf(offers.value, body);
    const name = looking.value || nameFor(input, Object.keys(inputs.value));
    inputs.value = { ...inputs.value, [name]: input };
}
const drop = (name) => { inputs.value = Object.fromEntries(Object.entries(inputs.value).filter(([one]) => one !== name)); };

/* ── Saving it ─────────────────────────────────────────────────────────────────────────── */

/* ── What it says so far ──────────────────────────────────────────────────────────────── */

const soFar = computed(() => ({
    name: asWritten(locale.value === 'ar' ? about.value.title_ar || about.value.title : about.value.title || about.value.title_ar) ?? '',
    decides: kind.value ? said(kind.value, locale.value) : '',
    root: root.value,
    fields: conditions.value,
    operators: offers.value.operators,
    gives: heldInWords(givesFields.value, outcome.value, words.value),
    days: heldInWords(dayFields.value.filter(({ type }) => type !== 'long'), days.value, words.value),
    cases: cases.value.map(({ expects }) => expects),
    lacking: lacking(),
}));

const { busy, refusals, run } = useAct();
const errors = ref([]);
const { errors: ofAbout, ask: askAbout } = useNeeded(() => aboutFields.value, about);
const { errors: ofOutcome, ask: askOutcome } = useNeeded(() => givesFields.value, outcome);
const { errors: ofDays, ask: askDays } = useNeeded(() => dayFields.value, days);

const lacking = () => {
    const leaves = (node) => (node.leaf ? [node] : node.parts.flatMap(leaves));
    const forms = [[aboutFields.value, about.value], [givesFields.value, outcome.value], [dayFields.value, days.value], ...leaves(root.value).map((leaf) => [conditions.value, leaf.values])];
    const of = (find) => [...new Set(forms.flatMap(([fields, values]) => find(fields, values, t('legal.frame.inEnglish'))))];

    return [['needed', of(stillNeeded)], ['unchosen', of(notChosen)]]
        .filter(([, labels]) => labels.length > 0)
        .map(([why, labels]) => t(`legal.form.${why}`, { fields: formatList(labels, locale.value) }));
};

async function save() {
    errors.value = lacking();
    [askAbout, askOutcome, askDays].forEach((ask) => ask());
    if (errors.value.length > 0) return;

    const described = sendable(aboutFields.value, about.value, sheet.value?.rule ?? {});
    const expression = conditionOf(root.value, reads.value, bodyOf);
    // What no condition looks at is a question nobody would see asked, so it is not part of the rule.
    const kept = Object.fromEntries(Object.entries(inputs.value).filter(([name]) => used.value.has(name)));
    const names = Object.keys(kept);
    const body = {
        ...sendable(dayFields.value, days.value, sheet.value?.version ?? {}),
        expression,
        inputs: kept,
        outcome: given.value,
        // Facts about something the rule no longer looks at would have the case refused.
        cases: cases.value.map((one) => ({ ...one, evidence: Object.fromEntries(Object.entries(one.evidence ?? {}).filter(([name]) => names.includes(name))) })),
    };

    await run(async () => {
        if (rule.value === null) rule.value = { id: (await api.add(pack.value, described)).data.id, kind: described.kind };
        else await api.correct(pack.value, rule.value.id, described);

        const version = asked.value.correct
            ? (await api.rewrite(pack.value, rule.value.id, asked.value.correct, body)).data
            : (await api.write(pack.value, rule.value.id, { ...body, country_pack_version_id: Number(asked.value.version) })).data;

        router.replace({ name: 'legal.rule', params: { version: version.id ?? asked.value.correct } });
    });
}

const title = computed(() => (sheet.value
    ? t('legal.source.correctOf', { name: asWritten(inLocale(sheet.value.rule, 'title', locale.value)) })
    : t('legal.law.writeRule')));
</script>

<template>
  <LegalPage :title="title" :subtitle="into && t('legal.law.writtenInto', { name: asWritten(into.version.version_label) })">
    <StateBlock v-if="source.error.value?.status === 404" state="empty" :title="t(asked.correct ? 'legal.law.ruleNotHere' : 'legal.law.packNotHere')" :body="t('legal.place.notHereBody')" :retryable="false" />
    <ResourceState v-else :resource="source" :rows="8">
      <form v-if="root" class="writing" @submit.prevent="save">
        <Sheet>
          <SheetPart :title="t('legal.law.whatDecides')">
            <FormFields v-model="about" :fields="aboutFields" :errors="ofAbout" />
          </SheetPart>

          <SheetPart :title="t('legal.law.reads')" :note="t('legal.law.readsNote')">
            <template #acts><UiButton size="sm" @click="looking = ''">{{ t('legal.law.addLook') }}</UiButton></template>
            <RowList v-if="looks.length > 0" bare :rows="looks">
              <template #acts="{ row }">
                <UiButton variant="ghost" size="sm" :aria-label="t('legal.source.correctOf', { name: row.name })" @click="looking = row.key">{{ t('legal.source.correct') }}</UiButton>
                <UiButton v-if="!used.has(row.key)" variant="ghost" size="sm" :aria-label="t('legal.place.removeOf', { name: row.name })" @click="drop(row.key)">{{ t('legal.place.remove') }}</UiButton>
              </template>
            </RowList>
            <NothingYet v-else :text="t('legal.law.looksAtNothing')" />
          </SheetPart>

          <SheetPart :title="t('legal.law.asks')" :note="root.parts.length > 0 ? t('legal.law.asksNote') : reads.length === 0 ? t('legal.law.looksFirst') : null">
            <ConditionEditor :node="root" :reads="reads" :offers="offers" />
          </SheetPart>

          <SheetPart :title="t('legal.law.gives')">
            <FormFields v-if="givesFields.length > 0" v-model="outcome" :fields="givesFields" :errors="ofOutcome" />
            <NothingYet v-else :text="t(kind ? 'legal.law.givesOnly' : 'legal.law.chooseKind')" />
          </SheetPart>

          <SheetPart :title="t('legal.law.whichDays')">
            <FormFields v-model="days" :fields="dayFields" :errors="ofDays" />
          </SheetPart>

          <SheetPart v-if="kind" :title="t('legal.law.itsCases')" :note="t('legal.law.itsCasesNote')">
            <CasesEditor v-model="cases" :kind="kind" :reads="reads.filter(({ name }) => used.has(name))" :outcome="given" />
          </SheetPart>
        </Sheet>
        <div class="reading">
          <Tile rank="lead" :title="t('legal.law.soFar')" :wide="12"><RuleSoFar v-bind="soFar" /></Tile>
          <div class="foot">
            <RefusalNote :reasons="[...errors, ...refusals]" />
            <UiButton type="submit" variant="primary" :loading="busy">{{ t('legal.law.saveDraft') }}</UiButton>
            <p>{{ t('legal.law.saveDraftNote') }}</p>
          </div>
        </div>
      </form>
    </ResourceState>

    <ActForm
      v-if="looking !== null"
      open
      :title="t(looking ? 'legal.law.lookAt' : 'legal.law.addLook')"
      :action="t('legal.law.keepLook')"
      :fields="lookFields"
      :held="looking ? inputHeld(inputs[looking]) : {}"
      :send="look"
      @close="looking = null"
    />
  </LegalPage>
</template>

<style scoped>
.writing { display: grid; gap: var(--space-4); align-items: start; }
.reading { display: grid; gap: var(--space-4); }
.foot { display: grid; gap: var(--space-2); justify-items: start; padding-inline: var(--space-3); }
.foot p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* Two boxes a line at most, so that they fill a wide sheet and stay under each other. */
.writing :deep(.fields) { grid-template-columns: repeat(auto-fit, minmax(min(100%, max(220px, 40%)), 1fr)); }
/* It stands under the bar of the frame, which stays. */
@media (min-width: 1100px) {
    .writing { grid-template-columns: minmax(0, 1fr) minmax(20rem, 26rem); }
    .reading { position: sticky; inset-block-start: 148px; max-block-size: calc(100dvh - 164px); overflow: auto; }
}
</style>
