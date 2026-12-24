<script setup>
/* The companies somebody began to enter and did not finish. With none, it says nothing, and where nobody could tell it says so. */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import StateBlock from '../../StateBlock.vue';
import OpenableLink from '../OpenableLink.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    /** The answer of `/legal/onboarding`, for a page that has asked for it. */
    answer: { type: Object, default: null },
});

const { t, locale } = useI18n();
const own = useResource((signal) => api.onboardings(signal));
if (props.answer === null) own.load();

const rows = computed(() => ((props.answer ?? own.data.value)?.data.unfinished ?? []).map((one) => ({
    id: one.entity.id,
    name: nameOf(one.entity, locale.value),
    about: [
        t('legal.onboarding.gone', { n: formatNumber(one.gone_through, { locale: locale.value }), all: formatNumber(one.parts, { locale: locale.value }) }),
        one.next ? t('legal.onboarding.next', { part: nameOf(one.next, locale.value) }) : t('legal.onboarding.onlyFinish'),
    ].join(' '),
    last: one.started_by ? t('legal.onboarding.last', { who: nameIn(one.started_by), on: formatDate(one.last_at, locale.value) }) : null,
})));
</script>

<template>
  <PageSection v-if="rows.length > 0" :title="t('legal.onboarding.unfinished')">
    <ul class="begun">
      <li v-for="row in rows" :key="row.id">
        <span class="begun__what">
          <bdi class="begun__name">{{ row.name }}</bdi>
          <span class="begun__about">{{ isolateFigures(row.about) }}</span>
          <span v-if="row.last" class="begun__about">{{ isolateFigures(row.last) }}</span>
        </span>
        <OpenableLink class="begun__go" :to="{ name: 'legal.onboarding.steps', params: { entity: row.id } }" :aria-label="t('legal.onboarding.continueWith', { name: row.name })">{{ t('legal.onboarding.continue') }}</OpenableLink>
      </li>
    </ul>
  </PageSection>
  <PageSection v-else-if="answer === null && own.blocked.value" :title="t('legal.onboarding.unfinished')">
    <StateBlock :state="own.state.value" @retry="own.load" />
  </PageSection>
</template>

<style scoped>
.begun { margin: 0; padding: 4px 16px; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.begun li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 16px; padding-block: 12px; }
.begun li + li { border-block-start: 1px solid var(--border); }
.begun__what { min-width: 0; }
.begun__name { display: block; font-size: 14px; font-weight: 600; line-height: 1.6; color: var(--text); overflow-wrap: anywhere; }
.begun__about { display: block; font-size: 13px; line-height: 1.65; color: var(--text-muted); }
.begun__go { font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
