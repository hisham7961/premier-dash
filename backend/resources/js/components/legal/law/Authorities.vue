<script setup>
/*
 * Who applies the law of a place: the authorities a filing goes to and a letter comes from, and the
 * text each is known from. One with no text says so.
 */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import NothingYet from '../NothingYet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { authorityBody, authorityFields } from '../../../lib/legalLaw.js';
import { useChoices } from '../../../composables/useChoices.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place with its `authorities`. */
    place: { type: Object, required: true },
    kinds: { type: Array, default: () => [] },
    mayKeep: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const choices = useChoices();
const textOf = (one) => (one.text ? { ...one.text, label: asWritten(inLocale(one.text, 'name', locale.value)), to: { name: 'legal.source', params: { source: one.text.source_id } } } : null);
const rows = computed(() => props.place.authorities.map((one) => ({
    key: one.id,
    name: inLocale(one, 'name', locale.value),
    about: [said(one.kind_name, locale.value), one.notes],
    text: textOf(one),
    one,
})));

const doing = ref(null);
const form = computed(() => {
    const { act, one } = doing.value ?? {};
    const name = one && asWritten(inLocale(one, 'name', locale.value));
    const held = one && textOf(one);
    const fields = authorityFields(props.kinds, choices.acceptedText({
        label: t('legal.place.knownFrom'), hint: t('legal.place.knownFromHint'), options: held ? [{ value: held.source_version_id, label: held.label }] : [],
    }), { t, locale: locale.value });

    return act && {
        add: () => ({ title: t('legal.place.addAuthority'), action: t('legal.place.addAuthority'), size: 'lg', fields, send: (body) => api.addAuthority(props.place.id, body) }),
        correct: () => ({ title: t('legal.source.correctOf', { name }), action: t('app.save'), size: 'lg', fields, held: one, send: (body) => api.correctAuthority(props.place.id, one.id, authorityBody(body)) }),
        remove: () => ({ title: t('legal.place.removeOf', { name }), action: t('legal.place.remove'), danger: true, body: t('legal.place.removeAuthorityBody'), send: () => api.removeAuthority(props.place.id, one.id) }),
    }[act]();
});
</script>

<template>
  <SheetPart :level="2" beside :title="t('legal.place.authorities')">
    <template v-if="mayKeep" #acts><UiButton size="sm" @click="doing = { act: 'add' }">{{ t('legal.place.addAuthority') }}</UiButton></template>
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: shown }" :rows="rows" :most="5">
      <RowList bare :rows="shown">
        <template #within="{ row }">
          <p class="known">
            <OpenableName v-if="row.text" :to="row.text.to"><bdi>{{ isolateFigures(row.one.source_locator ? t('legal.place.namedAt', { text: row.text.label, where: asWritten(row.one.source_locator) }) : t('legal.place.namedIn', { text: row.text.label })) }}</bdi></OpenableName>
            <template v-if="row.one.standing.code !== 'named_in_an_accepted_text'">{{ said(row.one.standing, locale) }}</template>
          </p>
        </template>
        <template v-if="mayKeep" #acts="{ row }">
          <UiButton variant="ghost" size="sm" :aria-label="t('legal.source.correctOf', { name: row.name })" @click="doing = { act: 'correct', one: row.one }">{{ t('legal.source.correct') }}</UiButton>
          <UiButton variant="ghost" size="sm" :aria-label="t('legal.place.removeOf', { name: row.name })" @click="doing = { act: 'remove', one: row.one }">{{ t('legal.place.remove') }}</UiButton>
        </template>
      </RowList>
    </FirstFew>
    <NothingYet v-else :text="t('legal.place.noAuthority')" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </SheetPart>
</template>

<style scoped>
.known { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.known a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
