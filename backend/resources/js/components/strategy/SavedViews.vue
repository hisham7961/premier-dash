<script setup>
/*
 * The views of the center somebody saved for themselves: a page, the company, and what it is narrowed
 * to, under a name of their own. Opening one goes to its address, which asks for its rights again.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import RefusalNote from '../legal/RefusalNote.vue';
import ResourceState from '../ResourceState.vue';
import UiButton from '../UiButton.vue';
import UiField from '../UiField.vue';
import UiIcon from '../UiIcon.vue';
import UiInput from '../UiInput.vue';
import UiModal from '../UiModal.vue';
import { strategy as api } from '../../api/strategy.js';
import { EVERY_PAGE } from '../../lib/strategy/center.js';
import { useAct } from '../../composables/useAct.js';
import { useOpenable } from '../../composables/useOpenable.js';
import { useResource } from '../../composables/useResource.js';
import { useStrategyStore } from '../../stores/strategy.js';
import { useUiStore } from '../../stores/ui.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    page: { type: Object, required: true },
    /** Several companies are in view, and a view belongs to one. */
    several: { type: Boolean, default: false },
});

const { t } = useI18n();
const store = useStrategyStore();
const ui = useUiStore();
const route = useRoute();
const router = useRouter();
const opens = useOpenable();
const id = useId();

const open = ref(false);
const name = ref('');
const company = computed(() => (store.company !== null && store.isOpenFor(store.company) ? store.company.id : null));
const views = useResource((signal) => api.views(company.value, signal), { ready: () => open.value && company.value !== null });
const { busy, refusals, run, forget } = useAct();

watch([open, company], () => {
    views.clear();
    forget();
    if (open.value && company.value !== null) views.load();
});

const rows = computed(() => (views.data.value?.data ?? []).map((view) => ({
    ...view,
    page: EVERY_PAGE.find((page) => page.id === view.page)?.name ?? null,
    to: EVERY_PAGE.some((page) => page.id === view.page) ? opens({ name: view.page, query: { entity: company.value, ...view.view } }) : null,
})));

/** The page of one record is no list that somebody narrowed. */
const mayKeep = computed(() => !props.several && Object.keys(route.params).length === 0);

async function keep() {
    const isKept = await run(() => api.keepView(company.value, { name: name.value, page: props.page.id, view: store.inAddress(props.page.takes) }));
    if (!isKept) return;
    name.value = '';
    ui.toast(t('strategy.web.saved.kept'));
    views.load();
}

async function drop(view) {
    if (!await run(() => api.dropView(company.value, view.id))) return;
    ui.toast(t('strategy.web.saved.dropped'));
    views.load();
}

function go(view) {
    open.value = false;
    router.push(view.to);
}
</script>

<template>
  <div v-if="company !== null">
    <UiButton aria-haspopup="dialog" @click="open = true">{{ t('strategy.web.saved.title') }}</UiButton>
    <UiModal :open="open" :title="t('strategy.web.saved.title')" @close="open = false">
      <ResourceState :resource="views" :rows="2">
        <p v-if="rows.length === 0" class="saved__note">{{ t('strategy.web.saved.none') }}</p>
        <ul v-else class="saved">
          <li v-for="view in rows" :key="view.id" class="saved__row">
            <button v-if="view.to" type="button" class="saved__open" :aria-label="t('strategy.web.saved.open', { name: view.name })" @click="go(view)">
              <bdi>{{ view.name }}</bdi><span class="saved__page">{{ t(view.page) }}</span>
            </button>
            <span v-else class="saved__open saved__open--gone"><bdi>{{ view.name }}</bdi><span class="saved__page">{{ t('strategy.web.saved.gone') }}</span></span>
            <button type="button" class="saved__drop" :aria-label="t('strategy.web.saved.drop', { name: view.name })" :disabled="busy" @click="drop(view)"><UiIcon name="close" :size="16" /></button>
          </li>
        </ul>
      </ResourceState>
      <form v-if="mayKeep" class="saved__keep" @submit.prevent="keep">
        <UiField :label="t('strategy.web.saved.name')" :hint="t('strategy.web.saved.nameHint')" :for-id="id"><UiInput :id="id" v-model="name" /></UiField>
        <UiButton type="submit" variant="primary" :loading="busy" @click.prevent="keep">{{ t('strategy.web.saved.keep') }}</UiButton>
      </form>
      <RefusalNote :reasons="refusals" />
      <p class="saved__note">{{ t(several ? 'strategy.web.saved.notHere' : 'strategy.web.saved.note') }}</p>
    </UiModal>
  </div>
</template>

<style scoped>
.saved { list-style: none; margin: 0; padding: 0; }
.saved__row { display: flex; align-items: center; gap: var(--space-2); border-block-end: 1px solid var(--border); }
.saved__open {
    flex: 1;
    min-width: 0;
    min-height: 44px;
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-2);
    padding: var(--space-3) var(--space-1);
    border: 0;
    background: none;
    color: var(--text);
    font: inherit;
    font-weight: 500;
    text-align: start;
    overflow-wrap: anywhere;
}
button.saved__open { cursor: pointer; }
button.saved__open:hover { background: var(--surface-sunken); }
.saved__open--gone { color: var(--text-muted); }
.saved__page { color: var(--text-muted); font-size: var(--type-1); font-weight: 400; }
.saved__drop {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border: 0;
    border-radius: var(--radius-sm);
    background: none;
    color: var(--text-muted);
    cursor: pointer;
}
.saved__drop:hover { background: var(--surface-sunken); color: var(--text); }
.saved__keep { display: grid; gap: var(--space-3); justify-items: start; margin-block-start: var(--space-4); }
.saved__keep > :first-child { width: 100%; }
.saved__note { margin: var(--space-3) 0 0; color: var(--text-muted); font-size: var(--type-1); }
</style>
