<script setup>
/*
 * What rests on this paper, in whichever of its versions: replacing one leaves whatever was judged on
 * it standing on the old text. A part this account may not open is counted and not named.
 *
 * A contract's days and duties are followed from its entry on the register of contracts, so a
 * contract nobody has recorded there says so, and its entry begins with what was read in it.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import DeclaredForm from '../compliance/DeclaredForm.vue';
import Paper from '../Paper.vue';
import RefusalNote from '../RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { entryFields, entryPayload, starting } from '../../../lib/complianceForms.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { recordPlace, said, together } from '../../../lib/compliance.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({ document: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const opens = useOpenable();
const uses = computed(() => props.document.relied_on_for?.entries ?? []);
const withheld = computed(() => props.document.relied_on_for?.withheld ?? 0);

const sortOf = (use) => together([inLocale(use, 'sort', locale.value), inLocale(use, 'area', locale.value)], locale.value);
const nameOf = (use) => together([inLocale(use, 'title', locale.value), use.period], locale.value);
const on = (use) => t('legal.compliance.evidence.addedOn', { date: formatDate(use.on, locale) });
const otherVersion = (use) => t('legal.document.restsOn.otherVersion', { n: formatNumber(use.version, { locale: locale.value }) });

const auth = useAuthStore();
const router = useRouter();
const unrecorded = computed(() => props.document.classification === 'contract' && props.document.state === 'active'
    && !uses.value.some((use) => use.record_kind === 'contract'));

const beginning = useAct();
const form = ref({ open: false, title: '', fields: [], held: [], save: async () => {} });

/** The entry's form, begun with the days and the parties this paper gave. Nothing is recorded until it is saved. */
const record = () => beginning.run(async () => {
    const { legal_entity_id: entity, id } = props.document;
    const { definition, begins_with: first } = (await api.contractFrom(entity, id)).data;
    const { fields, ...shared } = first;

    form.value = {
        open: true,
        title: said(definition, locale.value),
        note: t('legal.document.contract.check'),
        fields: entryFields(definition, t),
        held: starting({ ...shared, ...fields }),
        async save(values) {
            const made = await api.addRecord(entity, { kind: definition.key, ...entryPayload(values) });
            router.push(recordPlace('controls', made.data.module, made.data.id, entity));
        },
    };
});
</script>

<template>
  <Paper v-if="uses.length > 0 || withheld > 0 || unrecorded" :title="t('legal.document.restsOn.title')">
    <div v-if="unrecorded" class="unrecorded">
      <p>{{ t('legal.document.contract.unrecorded') }}</p>
      <UiButton v-if="auth.can('legal.manage_obligations')" size="sm" variant="secondary" :loading="beginning.busy.value" @click="record">{{ t('legal.document.contract.record') }}</UiButton>
      <RefusalNote :reasons="beginning.refusals.value" />
    </div>
    <ul v-if="uses.length > 0 || withheld > 0" class="uses">
      <li v-for="use in uses" :key="use.key">
        <span class="quiet">{{ sortOf(use) }}</span>
        <router-link v-if="opens(use.page)" :to="use.page">{{ nameOf(use) }}</router-link>
        <span v-else class="uses__name">{{ nameOf(use) }}</span>
        <span v-if="use.on" class="quiet">{{ isolateFigures(on(use)) }}</span>
        <span v-if="use.accepted === false" class="quiet">{{ t('legal.document.restsOn.waiting') }}</span>
        <span v-if="use.document_id !== document.id && use.version !== null" class="uses__other">{{ isolateFigures(otherVersion(use)) }}</span>
      </li>
      <li v-if="withheld > 0" class="quiet">{{ isolateFigures(tn('legal.document.restsOn.withheld', withheld)) }}</li>
    </ul>
  </Paper>

  <DeclaredForm v-bind="form" :entity="document.legal_entity_id" @close="form.open = false" />
</template>

<style scoped>
.unrecorded { display: grid; justify-items: start; gap: var(--space-2); margin-block-end: var(--space-2); }
.unrecorded p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.uses { display: grid; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.uses li { display: grid; min-width: 0; padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.uses li:last-child { border-block-end: 0; }
.uses a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.uses__name { font-weight: var(--weight-word); overflow-wrap: anywhere; }
.quiet { font-size: var(--type-1); color: var(--text-muted); overflow-wrap: anywhere; }
.uses__other { font-size: var(--type-1); color: var(--warning-text); }
</style>
