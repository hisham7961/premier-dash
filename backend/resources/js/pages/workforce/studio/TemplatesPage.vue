<script setup>
/*
 * The templates of this office: patterns of its own to begin employees with. They keep terms, and no person, money or memory. The list
 * stands beside the one that is read, so that somebody sees whom it would make before they begin with it.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import ListAndReading from '../../../components/layout/ListAndReading.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import TemplateRead from '../../../components/workforce/studio/TemplateRead.vue';
import TemplateRow from '../../../components/workforce/studio/TemplateRow.vue';
import UiButton from '../../../components/UiButton.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import Piece from '../../../components/layout/Piece.vue';
import OpenableName from '../../../components/OpenableName.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useInAddress } from '../../../composables/useInAddress.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useStudioWords } from '../../../composables/useStudioWords.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.templates.${key}`, values);
const router = useRouter();
const api = useWorkforceApi();
const which = ref('open');
const resource = useWorkforceResource((ask) => ask('/studio/templates', which.value === 'closed' ? { closed: 1 } : {}), { also: () => which.value });
/** The one that is read is asked for by itself: the list holds no terms of it. */
const open = useInAddress('open');
const shown = ref(null);
const read = useWorkforceResource((ask) => (shown.value === null ? Promise.resolve(null) : ask(`/studio/templates/${shown.value}`)), { also: () => [shown.value] });
const told = computed(() => (String(read.data.value?.data.id) === String(shown.value) ? read.data.value.data : null));
const { choices } = useStudioWords({ writes: () => false, ready: () => shown.value !== null });
const studio = useWorkforceResource((ask) => ask('/studio'));
const may = computed(() => studio.data.value?.data.may.includes('begin') ?? false);
const own = (row, what) => inLocale(row, what, locale.value);
const tabs = computed(() => ['open', 'closed'].map((value) => ({ value, label: word(value) })));

const openable = useOpenable();
/** One that is new is changed on its own page; whoever may not go there reads it here. */
const dialog = useDialog(async ({ data: { id } }) => {
    const page = openable(`/workforce/studio/templates/${id}`);
    if (page) return router.push(page);
    await resource.load();
    open.value = id;
});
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
    <div class="which">
      <SegmentedTabs v-model="which" :options="tabs" :aria-label="t('workforce.studio.pages.templates')" />
      <UiButton v-if="may" variant="primary" :loading="dialog.opening.value === 'make'" @click="make">{{ word('make') }}</UiButton>
    </div>
    <WorkforceRegion quiet plain :title="word(which)" :resource="resource" :is-empty="(answer) => answer.data.length === 0" :empty="word(which === 'open' ? 'none' : 'noneClosed')">
      <template #empty><UiButton v-if="may && which === 'open'" @click="make">{{ word('make') }}</UiButton></template>
      <ListAndReading v-model:chosen="open" :items="resource.data.value.data" :label="t('workforce.studio.pages.templates')" :name-of="(one) => own(one, 'title')" @reading="(id) => { shown = id; }">
        <template #item="{ item }"><TemplateRow :one="item" /></template>
        <template #reading="{ item }">
          <ResourceState :resource="read" :rows="6"><TemplateRead v-if="told" :key="told.id" :told="told" :choices="choices" /></ResourceState>
          <!-- What the list knows of it, and its ways, do not wait for its terms. -->
          <Piece v-if="item && !told && read.error.value" as="section" class="still" :aria-label="own(item, 'title')">
            <h2><OpenableName :to="`/workforce/studio/templates/${item.id}`">{{ own(item, 'title') }}</OpenableName></h2>
            <p v-if="own(item, 'about')">{{ own(item, 'about') }}</p>
            <OpenableLink v-if="item.may.includes('begin')" :to="{ path: '/workforce/studio/new', query: { from: `template:${item.id}` } }" :aria-label="`${word('begin')}: ${own(item, 'title')}`">{{ word('begin') }}</OpenableLink>
          </Piece>
        </template>
      </ListAndReading>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.still { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: var(--space-2); }
.still > * { margin: 0; }
.still h2 { font-size: var(--type-4); line-height: var(--leading-head); }
/* Which ones are read and what makes a new one stand on one line. */
.which { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
</style>
