<script setup>
/* What was asked, in the words of whoever asked, with the days it goes by and who answers for it, and what it led to. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    project: { type: Object, required: true },
    /** The piece that leads: the request is written large over the facts. */
    leads: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.chief.project.${key}`);
const auth = useAuthStore();
const person = (key, who) => ({ key, label: word(key), value: inLocale(who, 'name', locale.value), to: who?.to });
const of = computed(() => word(props.project.asked_by?.id === `u${auth.user?.id}` ? 'request' : 'requestOf'));
const facts = computed(() => {
    const it = props.project;

    return [
        { key: 'request', label: of.value, value: props.leads ? null : it.request },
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

<template>
  <div class="about">
    <p v-if="leads && project.request" class="about__said"><span>{{ of }}</span> <bdi>{{ project.request }}</bdi></p>
    <FactList :facts="facts" />
  </div>
</template>

<style scoped>
.about { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.about__said { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.about__said span { display: block; margin-block-end: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
@media (max-width: 640px) { .about__said { font-size: var(--type-4); } }
</style>
