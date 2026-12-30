<script setup>
/* Sources this platform could not read. Somebody has to open each one and bring its text. */
import { computed, ref } from 'vue';
import BringText from './BringText.vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import OptionalSection from '../OptionalSection.vue';
import UiButton from '../../UiButton.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
import { calledBy, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    mayBring: { type: Boolean, default: false },
    /** The place the center is narrowed to, as the parameters of a request. */
    within: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const asked = useCompanyResource((signal) => api.askedFor(props.within, signal), () => JSON.stringify(props.within));
const rows = computed(() => (asked.data.value?.data ?? []).filter(({ source }) => source));
const bringing = ref(null);

const nameOf = (source) => inLocale(source, 'name', locale.value);

function brought() {
    asked.load();
    emit('changed');
}
</script>

<template>
  <OptionalSection :title="t('legal.source.asked')" :subtitle="t('legal.source.askedIntro')" :resource="asked" :count="rows.length">
    <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="5">
      <ul class="asked">
        <li v-for="row in shown" :key="row.id">
          <div class="asked__what">
            <OpenableName :to="{ name: 'legal.source', params: { source: row.source.id } }" class="asked__name"><bdi>{{ nameOf(row.source) }}</bdi></OpenableName>
            <p>{{ said(row.why, locale) }}</p>
            <p class="asked__quiet">{{ isolateFigures(t('legal.source.askedOn', { date: formatDate(row.asked_at, locale) })) }}</p>
            <p v-if="!row.source.text_is_permitted" class="asked__quiet">{{ t('legal.source.copyNotAllowed') }}</p>
          </div>
          <UiButton
            v-if="mayBring && row.source.text_is_permitted"
            size="sm"
            :aria-label="calledBy(t('legal.source.bring'), t('legal.source.bringOf', { name: nameOf(row.source) }), nameOf(row.source))"
            @click="bringing = row.source"
          >{{ t('legal.source.bring') }}</UiButton>
        </li>
      </ul>
    </FirstFew>
    <BringText :source="bringing" @close="bringing = null" @brought="brought" />
  </OptionalSection>
</template>

<style scoped>
.asked { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.asked li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-5); padding: var(--space-4) var(--space-4); }
.asked li + li { border-block-start: 1px solid var(--border); }
.asked__what { flex: 1 1 20rem; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.asked__what p { margin: 0; }
.asked__name { font-weight: 500; color: var(--text); text-decoration: none; }
.asked__name:hover { color: var(--brand-ink); text-decoration: underline; }
.asked__what .asked__quiet { font-size: var(--type-1); color: var(--text-muted); }
</style>
