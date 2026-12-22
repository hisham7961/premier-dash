<script setup>
/* Who applies the law of a place: the authorities a filing goes to and a letter comes from. */
import { computed, ref } from 'vue';
import ActForm from '../ActForm.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { legalPlaces as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { said } from '../../../lib/legalDuty.js';
import { authorityFields } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The place with its `authorities`. */
    place: { type: Object, required: true },
    kinds: { type: Array, default: () => [] },
    mayKeep: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const rows = computed(() => props.place.authorities.map((one) => ({
    key: one.id,
    name: inLocale(one, 'name', locale.value),
    about: [said(one.kind_name, locale.value), one.notes],
    one,
})));

const doing = ref(null);
const form = computed(() => {
    const { act, one } = doing.value ?? {};
    const name = one && asWritten(inLocale(one, 'name', locale.value));
    const fields = authorityFields(props.kinds, { t, locale: locale.value });

    return act && {
        add: () => ({ title: t('legal.place.addAuthority'), action: t('legal.place.addAuthority'), size: 'lg', fields, send: (body) => api.addAuthority(props.place.id, body) }),
        correct: () => ({ title: t('legal.source.correctOf', { name }), action: t('app.save'), size: 'lg', fields, held: one, send: (body) => api.correctAuthority(props.place.id, one.id, body) }),
        remove: () => ({ title: t('legal.place.removeOf', { name }), action: t('legal.place.remove'), danger: true, body: t('legal.place.removeAuthorityBody'), send: () => api.removeAuthority(props.place.id, one.id) }),
    }[act]();
});
</script>

<template>
  <PageSection :title="t('legal.place.authorities')">
    <template v-if="mayKeep" #actions><UiButton size="sm" @click="doing = { act: 'add' }">{{ t('legal.place.addAuthority') }}</UiButton></template>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template v-if="mayKeep" #acts="{ row }">
        <UiButton variant="ghost" size="sm" :aria-label="t('legal.source.correctOf', { name: row.name })" @click="doing = { act: 'correct', one: row.one }">{{ t('legal.source.correct') }}</UiButton>
        <UiButton variant="ghost" size="sm" :aria-label="t('legal.place.removeOf', { name: row.name })" @click="doing = { act: 'remove', one: row.one }">{{ t('legal.place.remove') }}</UiButton>
      </template>
    </RowList>
    <NothingYet v-else :text="t('legal.place.noAuthority')" />
    <ActForm v-if="form" open v-bind="form" @close="doing = null" @done="emit('changed')" />
  </PageSection>
</template>
