<script setup>
/*
 * Choosing what a figure is called, from the names the taxonomy's own files declare. Only a name
 * that can hold a value of this kind is offered.
 */
import { computed, ref, useId, watch } from 'vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../SearchField.vue';
import { isolateFigures } from '../../figureText.js';
import { taxonomies as api } from '../../../api/endpoints.js';
import { useResource } from '../../../composables/useResource.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    taxonomy: { type: Number, required: true },
    /** Whether what is being named is an amount. */
    money: { type: Boolean, required: true },
});
/** `{ namespace, name, holds, period_type, unit }`, or null. */
const chosen = defineModel({ type: Object, default: null });

const { t, locale } = useI18n();
const group = useId();
const search = ref('');

const found = useResource((signal) => api.concepts(props.taxonomy, search.value, signal), { immediate: true });
watch(search, () => found.load());

const offered = computed(() => (found.data.value?.data ?? []).filter(({ holds }) => (holds === 'monetary') === props.money));
const count = (n) => formatNumber(n, { locale: locale.value });
/** The server lists the first hundred it finds, whatever they hold. */
const more = computed(() => {
    const { data = [], meta } = found.data.value ?? {};

    return meta && meta.total > data.length ? t('legal.filing.taxonomies.more', { shown: count(data.length), all: count(meta.total) }) : null;
});
/** A handful is read faster than it is searched. */
const searchable = computed(() => search.value !== '' || (found.data.value?.meta?.total ?? 0) > 12);
const same = (one) => chosen.value?.name === one.name && chosen.value?.namespace === one.namespace;
</script>

<template>
  <fieldset class="concepts">
    <legend class="t-label concepts__label">{{ t('legal.filing.taxonomies.name') }} <span aria-hidden="true" class="concepts__required">*</span></legend>
    <SearchField v-if="searchable" :id="`${group}-search`" v-model="search" :label="t('legal.filing.taxonomies.search')" />
    <ResourceState :resource="found" :rows="3">
      <ul v-if="offered.length > 0" class="concepts__all">
        <li v-for="one in offered" :key="`${one.namespace} ${one.name}`">
          <label class="concepts__one">
            <input type="radio" :name="group" :value="one.name" :checked="same(one)" @change="chosen = one" />
            <bdi class="concepts__name">{{ one.name }}</bdi>
            <span class="concepts__when">{{ t(`legal.filing.taxonomies.when.${one.period_type}`) }}</span>
          </label>
        </li>
      </ul>
      <p v-else class="concepts__note">{{ t('legal.filing.taxonomies.noneFits') }}</p>
      <p v-if="more" class="concepts__note">{{ isolateFigures(more) }}</p>
    </ResourceState>
  </fieldset>
</template>

<style scoped>
.concepts { display: grid; gap: 10px; min-width: 0; margin: 0; padding: 0; border: 0; }
.concepts__label { padding: 0 0 6px; color: var(--text-muted); }
.concepts__required { color: var(--danger-text); }
.concepts__all {
    max-height: 15rem;
    margin: 0;
    padding: 0;
    overflow-y: auto;
    list-style: none;
    border: 1px solid var(--border);
    border-radius: var(--radius-md);
}
.concepts__all li + li { border-block-start: 1px solid var(--border); }
.concepts__one { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 10px; min-height: 40px; padding: 6px 12px; font-size: 14px; line-height: 1.5; color: var(--text); cursor: pointer; }
.concepts__one input { flex: none; width: 18px; height: 18px; accent-color: var(--brand-500); }
.concepts__name { min-width: 0; overflow-wrap: anywhere; }
.concepts__when { font-size: 12.5px; color: var(--text-muted); }
.concepts__note { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
