<script setup>
/*
 * What a changed text means, in the words of the person who read it, and the decision on it.
 *
 * Reading it comes first and settles nothing. Accepting it says that the law changed, and changes
 * no rule.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { legalChanges as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { choicesOf } from '../../../lib/legalSources.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    change: { type: Object, required: true },
    /** What a change can be. */
    kinds: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const day = (value) => formatDate(value, locale.value);

const read = computed(() => props.change.read_at !== null);
const facts = computed(() => (read.value ? [
    { key: 'kind', label: t('legal.change.kind'), value: said(props.change.kind, locale.value) },
    { key: 'from', label: t('legal.change.from'), value: props.change.takes_effect_on ? day(props.change.takes_effect_on) : t('legal.change.noDay') },
    { key: 'note', label: t('legal.change.note'), value: props.change.reading_note },
    { key: 'by', label: t('legal.change.readBy'), value: t('legal.change.onDay', { name: asWritten(props.change.read_by), date: day(props.change.read_at) }), sentence: true },
] : []));

/** Where the decision stands, for this reader. */
const standing = computed(() => {
    const { state, decided_by: by, decided_at: at, approval, may } = props.change;

    if (state.code !== 'open') return t(`legal.change.${state.code}By`, { name: asWritten(by), date: day(at) });
    if (!read.value) return t('legal.change.unread');
    if (approval?.status === 'pending' && !may.decide) return t('legal.change.asked');

    return t(may.decide ? 'legal.change.decisionBody' : 'legal.change.notYours');
});

const mayAsk = computed(() => {
    const { may, approval } = props.change;

    return may.read && !may.decide && read.value && approval?.status !== 'pending';
});

/** It stands on the signal while it is open and this reader may take it further. */
const waits = computed(() => props.change.state.code === 'open' && (props.change.may.read || props.change.may.decide));

const doing = ref(null);
const form = computed(() => {
    const { id } = props.change;
    const note = { key: 'note', type: 'long', label: t('legal.change.comment') };

    return doing.value && {
        read: () => ({
            title: t(read.value ? 'legal.change.correct' : 'legal.change.say'),
            action: t('app.save'),
            body: read.value ? t('legal.change.correctBody') : null,
            fields: [
                { key: 'change_kind', type: 'choice', wide: true, label: t('legal.change.kind'), options: choicesOf(props.kinds, locale.value), required: true },
                { key: 'takes_effect_on', type: 'date', wide: true, label: t('legal.change.from'), hint: t('legal.change.fromHint') },
                { key: 'note', type: 'long', label: t('legal.change.note') },
            ],
            held: read.value ? { change_kind: props.change.kind.code, takes_effect_on: props.change.takes_effect_on, note: props.change.reading_note } : {},
            send: (body) => api.read(id, body),
        }),
        ask: () => ({ title: t('legal.change.ask'), action: t('legal.change.ask'), fields: [note], send: (body) => api.ask(id, body) }),
        accept: () => ({ title: t('legal.change.accept'), action: t('legal.change.accept'), body: t('legal.change.decisionBody'), fields: [note], send: (body) => api.decide(id, 'accept', body) }),
        refuse: () => ({ title: t('legal.change.refuse'), action: t('legal.change.refuse'), fields: [{ ...note, label: t('legal.change.why'), required: true }], send: (body) => api.decide(id, 'refuse', body) }),
    }[doing.value]();
});
</script>

<template>
  <Tile :rank="waits ? 'signal' : null" :hue="waits ? null : 'graphite'" :title="t('legal.change.reading')" :grips="grips">
    <p class="state">{{ said(change.state, locale) }}</p>
    <p class="says">{{ isolateFigures(standing) }}</p>
    <p v-if="change.decision_note" class="says"><bdi>{{ change.decision_note }}</bdi></p>
    <dl v-if="read" class="read">
      <div v-for="fact in facts.filter(({ value }) => value)" :key="fact.key"><dt>{{ fact.label }}</dt><dd><template v-if="fact.sentence">{{ isolateFigures(fact.value) }}</template><bdi v-else>{{ isolateFigures(fact.value) }}</bdi></dd></div>
    </dl>
    <div v-if="change.may.read || change.may.decide || mayAsk" class="acts">
      <template v-if="change.may.decide">
        <UiButton size="sm" variant="primary" @click="doing = 'accept'">{{ t('legal.change.accept') }}</UiButton>
        <UiButton size="sm" @click="doing = 'refuse'">{{ t('legal.change.refuse') }}</UiButton>
      </template>
      <UiButton v-else-if="mayAsk" size="sm" variant="primary" @click="doing = 'ask'">{{ t('legal.change.ask') }}</UiButton>
      <UiButton v-if="change.may.read" size="sm" :variant="read ? 'secondary' : 'primary'" @click="doing = 'read'">{{ t(read ? 'legal.change.correct' : 'legal.change.say') }}</UiButton>
    </div>
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </Tile>
</template>

<style scoped>
.state { margin: 0; font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says { max-width: 42ch; margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.read { display: grid; gap: var(--space-2); margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.read div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-3); }
.read dd { margin: 0; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
