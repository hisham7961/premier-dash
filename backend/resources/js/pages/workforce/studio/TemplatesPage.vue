<script setup>
/* The templates of this office: patterns of its own to begin employees with. They keep terms, and no person, money or memory. */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.templates.${key}`, values);
const router = useRouter();
const api = useWorkforceApi();
const which = ref('open');
const resource = useWorkforceResource((ask) => ask('/studio/templates', which.value === 'closed' ? { closed: 1 } : {}), { also: () => which.value });
const studio = useWorkforceResource((ask) => ask('/studio'));
const may = computed(() => studio.data.value?.data.may.includes('begin') ?? false);
const own = (row, what) => inLocale(row, what, locale.value);
const tabs = computed(() => ['open', 'closed'].map((value) => ({ value, label: word(value) })));

const dialog = useDialog((answer) => router.push(`/workforce/studio/templates/${answer.data.id}`));
const make = () => dialog.ask(async () => {
    const [roles, employees] = await Promise.all([api.get('/studio/roles'), api.get('/employees', { per_page: 100 })]);
    const [ofRoles, ofPeople] = [roles.data.roles.map((one) => ({ value: one.key, label: own(one, 'title') })), employees.data.filter(({ kind }) => kind !== 'personal').map((one) => ({ value: String(one.id), label: own(one, 'name') }))];

    return {
        title: word('make'), body: word('makeBody'), action: word('makeAct'), said: word('isMade'),
        fields: [
            { key: 'from', type: 'choice', label: word('from'), options: ['role', ...(ofPeople.length > 0 ? ['employee'] : []), 'nothing'].map((value) => ({ value, label: word(`of.${value}`) })), required: true, wide: true },
            { key: 'role', type: 'choice', label: word('of.role'), options: ofRoles, required: true, wide: true, when: ({ from }) => from === 'role' },
            { key: 'deployment_id', type: 'choice', label: word('of.employee'), options: ofPeople, required: true, wide: true, when: ({ from }) => from === 'employee' },
            { key: 'title', type: 'both', label: word('title'), required: 'either' },
            { key: 'about', type: 'bothLong', label: word('about') },
        ],
        send: ({ role, deployment_id: whose, title, title_ar, about, about_ar }) => api.post('/studio/templates', { ...(role ? { role } : {}), ...(whose ? { deployment_id: Number(whose) } : {}), title_en: title ?? null, title_ar: title_ar ?? null, about_en: about ?? null, about_ar: about_ar ?? null }),
    };
}, 'make');
</script>

<template>
  <WorkforcePage :title="t('workforce.studio.pages.templates')" :subtitle="word('subtitle')">
    <template v-if="may" #actions><UiButton variant="primary" :loading="dialog.opening.value === 'make'" @click="make">{{ word('make') }}</UiButton></template>
    <SegmentedTabs v-model="which" :options="tabs" :aria-label="t('workforce.studio.pages.templates')" />
    <WorkforceRegion quiet :title="word(which)" :resource="resource" :is-empty="(answer) => answer.data.length === 0" :empty="word(which === 'open' ? 'none' : 'noneClosed')">
      <template #empty><UiButton v-if="may && which === 'open'" @click="make">{{ word('make') }}</UiButton></template>
      <ul class="templates">
        <li v-for="one in resource.data.value.data" :key="one.id">
          <div class="templates__words">
            <strong><OpenableName :to="`/workforce/studio/templates/${one.id}`">{{ own(one, 'title') }}</OpenableName></strong>
            <span v-if="own(one, 'about')">{{ own(one, 'about') }}</span>
            <small>{{ isolateFigures([one.department ? own(one.department, 'name') : null, word('version', { n: one.version }), word('changed', { when: formatDate(one.changed_at, locale) })].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')) }}</small>
          </div>
          <OpenableLink v-if="one.may.includes('begin')" class="way" :to="{ path: '/workforce/studio/new', query: { from: `template:${one.id}` } }" :aria-label="`${word('begin')}: ${own(one, 'title')}`">{{ word('begin') }}</OpenableLink>
        </li>
      </ul>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.templates { list-style: none; margin: 0; padding: 0; }
.templates li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.templates li:last-child { border-block-end: 0; }
.templates__words { display: grid; gap: var(--space-1); flex: 1 1 320px; min-width: 0; line-height: var(--leading-body); }
.templates__words span, .templates__words small { font-size: var(--type-1); color: var(--text-muted); }
.templates__words a { color: var(--text); }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
</style>
