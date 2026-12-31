<script setup>
/*
 * The views of the center somebody saved for themselves: a page, the office, and what it is narrowed
 * to, under a name of their own. Opening one goes to its address, which asks for its rights again.
 *
 * Each says under its name which page it opens and what of it, and the one that stands on the page now says so. What the
 * next one would keep is written over its name, in the words the bar has for it.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import KeptMark from '../frame/KeptMark.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import ResourceState from '../ResourceState.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiIcon from '../UiIcon.vue';
import UiInput from '../UiInput.vue';
import UiModal from '../UiModal.vue';
import { workforce as api } from '../../api/workforce.js';
import { inOneLine } from '../../lib/bilingual.js';
import { EVERY_PAGE } from '../../lib/workforce/center.js';
import { formatDate } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { useUiStore } from '../../stores/ui.js';
import { useWorkforceStore } from '../../stores/workforce.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    page: { type: Object, required: true },
    /** What the page is narrowed to now, in words. */
    shows: { type: Array, required: true },
});

const { t, locale } = useI18n();
const store = useWorkforceStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const id = useId();

const open = ref(false);
const name = ref('');
const office = computed(() => store.openId);
const views = useResource((signal) => api.views(office.value, signal), { ready: () => open.value && office.value !== null });
const { busy, refusals, run, forget } = useAct();

watch([open, office], () => {
    views.clear();
    forget();
    if (open.value && office.value !== null) views.load();
});

const now = computed(() => ({ ...store.inAddress(props.page.takes), ...(props.page.drawn ? { view: store.view } : {}) }));
const isSame = (one, other) => Object.keys({ ...one, ...other }).every((key) => String(one[key] ?? '') === String(other[key] ?? ''));

/** Its page, and how much of it. The names of the departments are not asked for here, so a part of the office is said as one. */
const told = (page, { range = null, view = null, start = null, end = null, ...own }) => inOneLine([
    page,
    Object.keys(own).length > 0 ? t('workforce.shell.saved.part') : null,
    range === 'custom' && start && end ? `${formatDate(start, locale.value)} – ${formatDate(end, locale.value)}` : range === null ? null : t(`range.${range}`, {}, ''),
    view === 'management' ? t('workforce.shell.bar.views.management') : null,
], locale.value);

const rows = computed(() => (views.data.value?.data ?? []).map((view) => {
    const page = EVERY_PAGE.find(({ id: one }) => one === view.page) ?? null;
    const to = page === null ? null : opens({ name: view.page, query: { office: office.value, ...view.view } });

    return { ...view, to, told: to === null ? t('workforce.shell.saved.gone') : told(t(page.name), view.view ?? {}), isHere: mayKeep.value && view.page === props.page.id && isSame(view.view ?? {}, now.value) };
}));

/** The page of one record is no list that somebody narrowed. */
const mayKeep = computed(() => Object.keys(route.params).length === 0);

async function keep() {
    const isKept = await run(() => api.keepView(office.value, { name: name.value, page: props.page.id, view: now.value }));
    if (!isKept) return;
    name.value = '';
    ui.toast(t('workforce.shell.saved.kept'));
    views.load();
}

async function drop(view) {
    if (!await run(() => api.dropView(office.value, view.id))) return;
    ui.toast(t('workforce.shell.saved.dropped'));
    views.load();
}

function go(view) {
    open.value = false;
    router.push(view.to);
}
</script>

<template>
  <template v-if="office !== null">
    <KeptMark :says="t('workforce.shell.saved.title')" @open="open = true" />
    <UiModal :open="open" :title="t('workforce.shell.saved.title')" @close="open = false">
      <ResourceState :resource="views" :rows="2">
        <p v-if="rows.length === 0" class="saved__note">{{ t('workforce.shell.saved.none') }}</p>
        <ul v-else class="saved">
          <li v-for="view in rows" :key="view.id" class="saved__row">
            <button v-if="view.to" type="button" class="saved__open" :aria-label="t('workforce.shell.saved.open', { name: view.name })" :aria-current="view.isHere ? 'true' : null" @click="go(view)">
              <bdi>{{ view.name }}</bdi><span class="saved__told">{{ view.told }}</span>
              <span v-if="view.isHere" class="saved__here"><UiIcon name="check" :size="14" />{{ t('workforce.shell.saved.now') }}</span>
            </button>
            <span v-else class="saved__open saved__open--gone"><bdi>{{ view.name }}</bdi><span class="saved__told">{{ view.told }}</span></span>
            <button type="button" class="saved__drop" :aria-label="t('workforce.shell.saved.drop', { name: view.name })" :disabled="busy" @click="drop(view)"><UiIcon name="close" :size="16" /></button>
          </li>
        </ul>
      </ResourceState>
      <form v-if="mayKeep" class="saved__keep" @submit.prevent="keep">
        <p class="saved__what"><bdi>{{ inOneLine([page.name ? t(page.name) : null, ...shows], locale) }}</bdi></p>
        <UiField :label="t('workforce.shell.saved.name')" :hint="t('workforce.shell.saved.nameHint')" :for-id="id"><UiInput :id="id" v-model="name" /></UiField>
        <UiButton type="submit" variant="primary" :loading="busy" @click.prevent="keep">{{ t('workforce.shell.saved.keep') }}</UiButton>
      </form>
      <RefusalNote :reasons="refusals" />
      <p class="saved__note">{{ t('workforce.shell.saved.note') }}</p>
    </UiModal>
  </template>
</template>

<style scoped>
.saved { list-style: none; margin: 0 calc(-1 * var(--space-3)); padding: 0; }
.saved__row { display: flex; align-items: center; gap: var(--space-1); }
.saved__open {
    flex: 1;
    min-width: 0;
    min-height: 44px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0 var(--space-3);
    padding: var(--space-2) var(--space-3);
    border: 0;
    border-radius: var(--corner-inner);
    background: none;
    color: var(--text);
    font: inherit;
    font-weight: var(--weight-word);
    text-align: start;
    overflow-wrap: anywhere;
}
button.saved__open { cursor: pointer; }
button.saved__open:hover { background: var(--up); }
.saved__open--gone { color: var(--text-3); }
.saved__told { grid-column: 1; color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
.saved__here { grid-area: 1 / 2 / span 2; align-self: center; display: inline-flex; align-items: center; gap: var(--space-1); color: var(--signal-ink); font-size: var(--type-1); font-weight: 400; }
.saved__drop {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-3);
    cursor: pointer;
}
.saved__drop:hover { background: var(--up); color: var(--text); }
.saved__keep { display: grid; gap: var(--space-3); justify-items: start; margin-block-start: var(--space-5); }
.saved__keep > .field { width: 100%; }
.saved__what { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.saved__note { margin: var(--space-3) 0 0; color: var(--text-3); font-size: var(--type-1); }
</style>
