<script setup>
/*
 * A duty that a person adds to a company, beside the ones the rules find: one a rule here describes,
 * for a period nobody has worked out yet, or one no rule describes.
 *
 * One that is on record is shown with its period and cannot be chosen. Where the name of another
 * turns out to be on record, the form leads to it.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import ActForm from '../ActForm.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { duties as api } from '../../../api/endpoints.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { inOneLine, optionsOf, periodName } from '../../../lib/legalDuty.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ entity: { type: Number, required: true } });

/** What stands for a duty no rule here describes, among the ones a rule does. */
const ANOTHER = 'another';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const choices = useChoices();
const { spec, opening, ask, close, done } = useDialog((duty) => router.push(duty.data.to));

const mayAdd = computed(() => auth.can('legal.manage_obligations'));
const mayBringAList = computed(() => mayAdd.value && auth.can('legal.manage_documents'));

/** Where the duty is that was on record already, once the server has said so. */
const there = ref(null);

async function add({ which = ANOTHER, ...body }) {
    there.value = null;

    try {
        return await api.add(props.entity, which === ANOTHER ? body : { legal_rule_id: Number(which), ...body });
    } catch (error) {
        there.value = error.payload?.on_record?.to ?? null;
        throw error;
    }
}

const start = () => ask(async () => {
    const { places, topics, longest } = (await api.toAdd(props.entity)).data;
    const words = { t, locale: locale.value };
    const isHere = ({ on_record: id }) => id !== null;
    const offered = places.flatMap((place) => place.duties.map((duty) => ({ ...duty, place })));
    const periodsOf = (which) => offered.find(({ rule_id: id }) => String(id) === which)?.periods ?? [];
    const isOwn = ({ which }) => offered.length === 0 || which === ANOTHER;

    const named = (label, isTaken) => (isTaken ? t('legal.duty.add.onRecord', { what: label }) : label);
    const unsettled = places.flatMap((place) => place.unsettled).map((rule) => inLocale(rule, 'title', locale.value));
    const fromEvents = places.reduce((sum, place) => sum + place.from_events, 0);
    const off = places.filter((place) => place.is_switched_off).map((place) => asWritten(inLocale(place, 'name', locale.value)));
    const notOffered = [
        off.length > 0 && t('legal.duty.add.switchedOff', { places: formatList(off, locale.value) }),
        fromEvents > 0 && tn('legal.duty.add.fromEvents', fromEvents),
        unsettled.length > 0 && t('legal.duty.add.unsettled', { rules: formatList([...new Set(unsettled)], locale.value) }),
    ].filter(Boolean).join(' ');

    there.value = null;

    return {
        title: t('legal.duty.add.open'), action: t('legal.duty.add.do'), size: 'lg', said: t('legal.duty.add.done'),
        body: offered.length > 0 ? t('legal.duty.add.body') : [t('legal.duty.add.noRule'), notOffered].filter(Boolean).join(' '),
        fields: [
            ...(offered.length === 0 ? [] : [{
                key: 'which', as: 'legal_rule_id', type: 'choice', label: t('legal.duty.duty'), hint: notOffered || null, required: true, wide: true,
                options: [
                    ...offered.map((duty) => ({
                        value: String(duty.rule_id),
                        label: named(inOneLine([inLocale(duty, 'title', locale.value), inLocale(duty.place, 'name', locale.value)], locale.value), duty.periods.length > 0 && duty.periods.every(isHere)),
                        disabled: duty.periods.length > 0 && duty.periods.every(isHere),
                    })),
                    { value: ANOTHER, label: t('legal.duty.add.another') },
                ],
            }]),
            {
                key: 'period', type: 'choice', label: t('legal.duty.add.period'), required: true, wide: true, when: (values) => periodsOf(values.which).length > 0,
                options: ({ which }) => periodsOf(which).map((period) => ({ value: period.key, label: named(periodName(period.key, words), isHere(period)), disabled: isHere(period) })),
            },
            { key: 'title', type: 'both', label: t('legal.duty.add.name'), required: 'either', when: isOwn },
            {
                key: 'jurisdiction_id', type: 'choice', label: t('legal.applies.place'), required: true, when: isOwn, start: places.length === 1 ? String(places[0].id) : '',
                options: places.map((place) => ({ value: String(place.id), label: inLocale(place, 'name', locale.value) })),
            },
            { key: 'topic', type: 'choice', label: t('legal.duty.subject'), required: true, when: isOwn, options: optionsOf(topics.map(({ key }) => key), t, 'legal.topic') },
            { key: 'basis', type: 'long', label: t('legal.duty.add.basis'), hint: t('legal.duty.add.basisHint', { n: formatNumber(longest.basis, { locale: locale.value }) }), required: true },
            { key: 'due_on', type: 'date', label: t('legal.duty.due'), hint: t('legal.duty.add.dueHint'), when: isOwn },
            choices.paper(props.entity, { label: t('legal.duty.add.paper'), hint: t('legal.duty.add.paperHint'), when: isOwn }),
        ],
        send: add,
    };
}, 'duty');
</script>

<template>
  <template v-if="mayAdd">
    <OpenableLink v-if="mayBringAList" class="list" :to="{ name: 'legal.entity-file', params: { entity, holds: 'duties' } }">{{ t('legal.duty.add.fromAList') }}</OpenableLink>
    <UiButton :loading="opening !== null" @click="start">{{ t('legal.duty.add.open') }}</UiButton>
    <ActForm v-if="spec" open v-bind="spec" @close="close" @done="done">
      <template v-if="there" #aside><OpenableLink class="list" :to="there">{{ t('legal.duty.add.openIt') }}</OpenableLink></template>
    </ActForm>
  </template>
</template>

<style scoped>
.list { align-self: center; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
