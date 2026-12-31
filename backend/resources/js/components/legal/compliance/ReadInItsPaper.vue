<script setup>
/*
 * What was read in the document an entry rests on, beside what the entry says.
 *
 * Nothing here is in the entry until somebody takes it over. A date or a choice goes straight into
 * its field. A clause opens the form of its own register, filled in with what the clause says, and
 * what it does not say is left for the person to answer.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import MoneyText from '../../MoneyText.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import ReadList from '../ReadList.vue';
import ReadRow from '../ReadRow.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { entryFields, entryPayload, starting } from '../../../lib/complianceForms.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { quoted, recordPlace, said, valueWords } from '../../../lib/compliance.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    record: { type: Object, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
    actions: { type: Object, required: true },
});
const emit = defineEmits(['replace']);

const { t, tn, locale } = useI18n();
const { busy, mayWrite } = props.actions;

const paper = computed(() => props.record.from_its_paper);
const waiting = computed(() => paper.value.readings.filter((one) => one.state === 'waits'));
const subtitle = computed(() => (waiting.value.length === 0 ? null : [
    t('legal.compliance.paperRead.subtitle'),
    paper.value.from_a_picture && t('legal.compliance.paperRead.recognised'),
].filter(Boolean).join(' ')));
const settled = computed(() => paper.value.readings.filter((one) => one.state !== 'waits'));
const TONES = { same: 'positive', recorded: 'positive', changed: 'neutral', left: 'neutral' };

const fieldOf = (one) => props.record.definition.fields.find((field) => field.key === one.about) ?? null;
/** A clause that becomes an entry of its own has no field here to go into. */
const register = (one) => (fieldOf(one) ? null : props.record.registers_under.find((kind) => kind.key === one.about) ?? null);
const written = (one, value) => (fieldOf(one).type === 'amount'
    ? `${formatDecimal(value.amount, { decimals: decimalsOf(value.amount), locale: locale.value })} ${value.currency}`
    : inOneLine(valueWords(fieldOf(one), value, { t, locale: locale.value }), locale.value));
/** Whoever approved this version approved what it says, so anything else is said in the next one. */
const closed = computed(() => !props.record.may.revise);

/** How the last day to give notice was worked out, from the words of the clause. */
function counted({ counted: how }) {
    if (!how) return null;
    const length = tn(`legal.compliance.paperRead.before.${how.unit}`, how.count, { n: formatNumber(how.count, { locale: locale.value }) });

    return how.from
        ? t(`legal.compliance.paperRead.from.${how.from_is}`, { length, date: formatDate(how.from, locale.value) })
        : t('legal.compliance.paperRead.from.unknown', { length });
}
const lines = (one) => [
    counted(one),
    one.state === 'waits' && one.held !== null && fieldOf(one) && t('legal.compliance.paperRead.saysNow', { value: quoted(written(one, one.held)) }),
    one.decided_at && t('legal.compliance.entry.byOn', { name: quoted(one.decided_by), moment: formatDate(one.decided_at, locale.value) }),
].filter(Boolean);

const answer = (one, outcome, more = {}) => api.compareWithPaper(props.entity, props.record.id, { about: one.about, reading: one.reading, outcome, ...more });
const named = (one) => `read-${one.about}-${one.reading}`;

function take(one) {
    const kind = register(one);

    if (!kind) {
        if (closed.value) return emit('replace', { [one.about]: one.value });

        return props.actions.act(named(one), () => answer(one, 'taken'));
    }

    // The document and the passage are the clause's own, so the form does not ask for either.
    const fields = entryFields(kind, t).filter((field) => !['legal_document_id', 'citation', 'jurisdiction_id'].includes(field.key));

    return props.actions.ask({
        title: said(kind, locale.value),
        note: one.quote,
        fields,
        held: starting({ label: one.suggested.label, label_ar: one.suggested.label_ar, ...one.suggested.fields }),
        save: (values) => answer(one, 'taken', entryPayload(values)),
        saveLabel: t('legal.compliance.paperRead.record'),
    });
}
const leave = (one) => props.actions.act(`${named(one)}-left`, () => answer(one, 'left'));
</script>

<template>
  <Sheet :title="t('legal.compliance.paperRead.title')" :notes="[subtitle].filter(Boolean)">
    <SheetPart>
    <p v-if="!paper.read" class="quiet">{{ t('legal.compliance.paperRead.notRead') }}</p>
    <p v-else-if="paper.withheld" class="quiet">{{ t('legal.compliance.paperRead.withheld', { n: formatNumber(paper.waiting, { locale }) }) }}</p>
    <p v-else-if="paper.readings.length === 0 && !paper.amounts_withheld" class="quiet">{{ t('legal.compliance.paperRead.nothing') }}</p>
    <template v-else>
      <p v-if="waiting.length === 0 && !paper.amounts_withheld" class="quiet">{{ t('legal.compliance.paperRead.allDone') }}</p>
      <ReadList v-else-if="waiting.length > 0" class="read">
        <ReadRow v-for="one in waiting" :key="named(one)" :name="said(one, locale)" :passage="one">
          <template v-if="one.value !== null" #value>
            <MoneyText v-if="fieldOf(one)?.type === 'amount'" :value="one.value.amount" :currency="one.value.currency" />
            <bdi v-else>{{ written(one, one.value) }}</bdi>
          </template>
          <p v-for="words in lines(one)" :key="words" class="line">{{ isolateFigures(words) }}</p>
          <template v-if="mayWrite" #acts>
            <UiButton v-if="register(one) || one.value !== null" size="sm" variant="secondary" :loading="busy === named(one)" @click="take(one)">
              {{ register(one) ? t('legal.compliance.paperRead.record') : closed ? t('legal.compliance.entry.newVersion') : t('legal.compliance.paperRead.take') }}
            </UiButton>
            <UiButton size="sm" variant="ghost" :loading="busy === `${named(one)}-left`" @click="leave(one)">{{ t('legal.compliance.paperRead.leave') }}</UiButton>
          </template>
        </ReadRow>
      </ReadList>

      <p v-if="paper.amounts_withheld" class="quiet">{{ t('legal.compliance.paperRead.amountsWithheld', { n: formatNumber(paper.amounts_withheld, { locale }) }) }}</p>

      <FoldedPart v-if="settled.length > 0" class="settled" :label="t('legal.compliance.paperRead.settled', { n: formatNumber(settled.length, { locale }) })">
        <ReadList class="read">
          <ReadRow v-for="one in settled" :key="named(one)" :name="said(one, locale)" :passage="one">
            <template #marks><StatusChip :tone="TONES[one.state]" :label="t(`legal.compliance.paperRead.state.${one.state}`)" /></template>
            <template v-if="one.value !== null" #value>
              <MoneyText v-if="fieldOf(one)?.type === 'amount'" :value="one.value.amount" :currency="one.value.currency" />
              <bdi v-else>{{ written(one, one.value) }}</bdi>
            </template>
            <p v-for="words in lines(one)" :key="words" class="line">{{ isolateFigures(words) }}</p>
            <template #acts>
              <router-link v-if="one.became_record_id" class="link" :to="recordPlace(workspace, record.module, one.became_record_id, entity)">{{ t('legal.compliance.paperRead.open') }}</router-link>
              <router-link v-else-if="one.legal_obligation_id" class="link" :to="{ path: `/legal/status/${one.legal_obligation_id}`, query: { entity } }">{{ t('legal.compliance.paperRead.open') }}</router-link>
              <UiButton v-else-if="mayWrite && ['left', 'changed'].includes(one.state) && (register(one) || one.value !== null)" size="sm" variant="ghost" :loading="busy === named(one)" @click="take(one)">
                {{ t('legal.compliance.paperRead.afterAll') }}
              </UiButton>
            </template>
          </ReadRow>
        </ReadList>
      </FoldedPart>
    </template>
    </SheetPart>
  </Sheet>
</template>

<style scoped>
/* The clauses lie on the sheet itself. */
.read { padding-block: 0; background: none; }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.read + .quiet { margin-block-start: var(--space-4); }
.line { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.settled { margin-block-start: var(--space-2); }
.link { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; }
</style>
