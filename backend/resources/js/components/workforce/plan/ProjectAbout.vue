<script setup>
/* What was asked, in the words of whoever asked, with the days it goes by and who answers for it, and what it led to. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ project: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.chief.project.${key}`);
const auth = useAuthStore();
const person = (key, who) => ({ key, label: word(key), value: inLocale(who, 'name', locale.value), to: who?.to });
const facts = computed(() => {
    const it = props.project;

    return [
        { key: 'request', label: word(it.asked_by?.id === `u${auth.user?.id}` ? 'request' : 'requestOf'), value: it.request },
        { key: 'expected', label: word('expected'), value: it.expected_outcome },
        { key: 'due', label: word('due'), value: it.due_on ? formatDate(it.due_on, locale.value) : null, sentence: true },
        { key: 'look', label: word('look'), value: it.look_on ? formatDate(it.look_on, locale.value) : null, sentence: true },
        { key: 'from', label: word('from'), value: it.came_from ? saidIn(it.came_from.names, locale.value) ?? word('fromHeard') : null, to: it.came_from?.to },
        person('asked', it.asked_by), person('responsible', it.responsible),
        { key: 'decides', label: t('workforce.chief.understood.decides'), value: inLocale(it.decides, 'text', locale.value), sentence: true },
        { key: 'priority', label: word('priority'), value: t(`workforce.work.priority.${it.priority}`), sentence: true }, { key: 'risk', label: word('risk'), value: t(`workforce.parts.risk.${it.risk}`), sentence: true },
        { key: 'at', label: word('at'), value: formatDateTime(it.at, locale.value), sentence: true },
    ];
});
</script>

<template><FactList :facts="facts" /></template>
