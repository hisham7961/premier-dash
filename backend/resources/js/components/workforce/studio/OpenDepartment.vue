<script setup>
/* A department that is not open in this office yet, opened from where it is missing, and chosen at once. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi } from '../../../composables/useWorkforceView.js';

/** `departments` of `GET studio/choices`: every one of the product, `open` or not. */
const props = defineProps({ departments: { type: Array, required: true } });
const emit = defineEmits(['opened']);

const { t, locale } = useI18n();
const word = (key) => t(`workforce.studio.department.${key}`);
const office = useWorkforceApi();
const dialog = useDialog();
const closed = computed(() => props.departments.filter(({ open }) => !open).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));

const ask = () => dialog.ask({
    title: word('title'), body: word('body'), action: word('open'), said: word('isOpen'),
    fields: [{ key: 'key', type: 'choice', label: word('which'), options: closed.value, required: true, wide: true }],
    send: async ({ key }) => {
        await office.post('/departments', { keys: [key] });
        const { data } = await office.get('/studio/choices');
        const made = data.departments.find((one) => one.key === key);
        if (made?.id) emit('opened', made.id);

        return data;
    },
});
</script>

<template>
  <p v-if="closed.length > 0" class="open">{{ word('notThere') }} <button type="button" @click="ask">{{ word('open') }}</button><LegalDialog :dialog="dialog" /></p>
</template>

<style scoped>
.open { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.open button { min-height: 32px; padding: 0; border: 0; background: none; color: var(--text); font: inherit; font-weight: var(--weight-name); cursor: pointer; }
.open button:hover { text-decoration: underline; }
</style>
