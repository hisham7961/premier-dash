<script setup>
/*
 * Who takes which part of one period: who did it, who could, and why this reader may not.
 *
 * A name here is an answer to "whom do I ask", so the parts still to come name everybody who could
 * take them, and one that nobody is left for says that instead.
 */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import UiButton from '../../UiButton.vue';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten } from '../../../lib/bilingual.js';
import { personOption, someOf } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();

const named = computed(() => props.one.readiness.approval.reviewer);
const names = (list) => someOf(list, { t, locale: locale.value });

/**
 * What keeps this reader from it. That they have another part in the period is told beforehand; that
 * they lack the permission only once it is somebody's turn.
 */
const kept = ({ state, why_not: why }) => (why && (state === 'now' || why.code.startsWith('you_')) ? why[locale.value] : null);

function whoIsLeft(part) {
    if (part.step === 'review' && named.value) {
        return t('legal.closing.parts.named', { name: asWritten(named.value.name), by: asWritten(named.value.assigned_by), date: formatDate(named.value.assigned_at, locale.value) });
    }

    return part.could.length > 0 ? t('legal.closing.parts.could', { names: names(part.could) }) : t('legal.closing.parts.nobody');
}

const rows = computed(() => props.one.steps.map((part) => {
    const isDone = part.state === 'done';
    const by = part.done_by.map(({ name }) => name);
    const isHalfSigned = part.step === 'approve' && !isDone;

    return {
        key: part.step,
        part,
        name: t(`legal.closing.parts.${part.step}`),
        about: [
            by.length > 0 && t(isHalfSigned ? 'legal.closing.parts.first' : `legal.closing.parts.done.${part.step}`, { names: names(by) }),
            ...(isDone ? [] : [
                part.takes > 1 && by.length === 0 && t('legal.closing.parts.takesTwo'),
                whoIsLeft(part),
                kept(part),
            ]),
        ],
        state: t(`legal.closing.parts.state.${part.state}`),
    };
}));

async function nameOne() {
    const { data } = await api.reviewers(props.one.id);

    return {
        title: t('legal.closing.signing.nameOne'),
        action: t('legal.closing.signing.nameOne'),
        fields: [{
            key: 'reviewer_id', type: 'choice', label: t('legal.closing.signing.reviewer'), wide: true,
            placeholder: t('legal.closing.signing.nobodyChoice'),
            options: data.map(personOption),
        }],
        held: { reviewer_id: named.value?.id },
        send: ({ reviewer_id: id }) => api.nameReviewer(props.one.id, id ? Number(id) : null),
    };
}
const mayName = ({ step, state }) => step === 'review' && state !== 'done' && props.one.may.work;
</script>

<template>
  <h2 class="sr-only">{{ t('legal.closing.parts.title') }}</h2>
  <!-- Three people take three parts. What is done is a block of colour, and the one it is time for leads. -->
  <Tile v-for="row in rows" :key="row.key" class="part" :wide="4" :level="3" :title="row.name" :period="row.state" :rank="row.part.state === 'now' ? 'lead' : null" :hue="row.part.state === 'done' ? 'sky' : null">
    <template v-if="mayName(row.part)" #acts><UiButton variant="secondary" size="sm" :loading="dialog.opening.value === 'reviewer'" @click="dialog.ask(nameOne, 'reviewer')">{{ t(named ? 'legal.closing.signing.change' : 'legal.closing.signing.nameOne') }}</UiButton></template>
    <p v-for="line in row.about.filter(Boolean)" :key="line" class="part__line">{{ isolateFigures(line) }}</p>
  </Tile>
  <NoteLine class="part__note" :notes="[t('legal.closing.parts.note')]" />
</template>

<style scoped>
.part { min-block-size: 168px; }
.part__line { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.part__line + .part__line { margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.part__note { grid-column: 1 / -1; padding-inline: var(--space-3); }
</style>
