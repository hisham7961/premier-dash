<script setup>
/* The rooms this office keeps to use them again: their name, taking one out, and a copy of the bare furniture for another office. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';
import { useWorkforceStore } from '../../../stores/workforce.js';

const props = defineProps({ sets: { type: Array, required: true } });
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.sets.${key}`, values);
const office = useWorkforceApi();
const store = useWorkforceStore();
const dialog = useDialog(() => emit('changed'));
const metres = (n) => formatNumber(n, { decimals: 1 });
const own = (one, key = 'name') => inLocale(one, key, locale.value);
const others = computed(() => store.offices.filter(({ id }) => id !== null && id !== store.openId).map((one) => ({ value: one.id, label: own(one) })));
const names = (one) => ({ held: { name: one.name, name_ar: one.name_ar }, fields: [{ key: 'name', type: 'both', label: word('name'), required: 'either' }] });
const told = (one) => isolateFigures([
    t('workforce.arrange.catalogue.size', { w: metres(one.w), d: metres(one.d) }), one.desks > 0 && tn('workforce.arrange.desks', one.desks, { n: formatNumber(one.desks) }), one.made_by && word('by', { name: asWritten(own(one.made_by)), day: formatDate(one.created_at, locale.value) }),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));

const rename = (one) => dialog.ask({ title: word('rename'), action: word('renameIt'), ...names(one), send: (body) => office.put(`/room-sets/${one.id}`, body) });
const remove = (one) => dialog.ask({ title: word('removeTitle', { name: asWritten(own(one)) }), body: word('removeBody'), action: word('remove'), danger: true, said: word('removed'), send: () => office.delete(`/room-sets/${one.id}`) });
function copy(one) {
    const { held, fields } = names(one);
    dialog.ask({
        title: word('copyTitle', { name: asWritten(own(one)) }), body: word('copyBody'), action: word('copy'), said: word('copied'), held,
        fields: [{ key: 'office_id', type: 'choice', label: word('to'), options: others.value, required: true, wide: true }, ...fields],
        send: (body) => office.post(`/room-sets/${one.id}/copy`, { ...body, office_id: Number(body.office_id) }),
    });
}
</script>

<template>
  <WorkforceRegion :title="word('title')" :subtitle="word('subtitle')" :is-empty="() => sets.length === 0" :empty="word('none')">
    <ul class="sets">
      <li v-for="one in sets" :key="one.id">
        <span class="sets__words"><bdi>{{ own(one) }}</bdi><small>{{ told(one) }}</small></span>
        <span class="sets__acts">
          <UiButton size="sm" :aria-label="`${word('renameIt')}: ${own(one)}`" @click="rename(one)">{{ word('renameIt') }}</UiButton>
          <UiButton v-if="others.length > 0" size="sm" :aria-label="`${word('copy')}: ${own(one)}`" @click="copy(one)">{{ word('copy') }}</UiButton>
          <UiButton size="sm" variant="danger-quiet" :aria-label="`${word('remove')}: ${own(one)}`" @click="remove(one)">{{ word('remove') }}</UiButton>
        </span>
      </li>
    </ul>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.sets { margin: 0; padding: 0; list-style: none; }
li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; }
li + li { border-block-start: 1px solid var(--border); }
.sets__words { display: grid; gap: var(--space-1); min-width: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.sets__words small { font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
.sets__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
</style>
