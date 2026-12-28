<script setup>
/*
 * What the approved law, the approved rules and the entity's own papers say about a word.
 *
 * Every passage carries where it came from. What was not searched is listed with the answer, because
 * "nothing found" is only as good as what was looked through.
 */
import { computed, ref, watch } from 'vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import StateBlock from '../../../StateBlock.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import UiField from '../../../UiField.vue';
import UiInput from '../../../UiInput.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useResource } from '../../../../composables/useResource.js';
import { useI18n } from '../../../../i18n/index.js';
import { quoted, said, together } from '../../../../lib/compliance.js';
import { formatDate } from '../../../../lib/format.js';
import { inOneLine } from '../../../../lib/legalDuty.js';
import { besideTheWords, daysCovered, howChecked } from '../../../../lib/legalSources.js';

const props = defineProps({ entity: { type: Number, required: true } });

const { t, locale } = useI18n();

const words = ref('');
/** The words the answer on screen is about, which are not always the ones being typed. */
const looked = ref('');
const answer = useResource((signal) => api.knowledge(props.entity, looked.value, signal));

function look() {
    looked.value = words.value.trim();
    if (looked.value.length >= 2) answer.load();
}
watch(() => props.entity, () => { looked.value = ''; answer.clear(); });

const found = computed(() => answer.data.value?.data ?? { law: [], rules: [], documents: [], not_searched: [] });
const nothing = computed(() => found.value.law.length + found.value.rules.length + found.value.documents.length === 0);

const where = (one) => together([
    said(one, locale.value, 'authority'),
    one.jurisdiction && said(one.jurisdiction, locale.value, 'name'),
    one.document,
    one.section,
    one.version && t('legal.compliance.knowledge.version', { version: one.version }),
], locale.value);
const when = (one) => inOneLine([
    daysCovered(one.effective_from, one.effective_to, { t, locale: locale.value }),
    one.published_on && t('legal.compliance.knowledge.published', { date: formatDate(one.published_on, locale.value) }),
], locale.value);
</script>

<template>
  <div class="knowledge">
    <form class="ask" role="search" @submit.prevent="look">
      <UiField :label="t('legal.compliance.knowledge.ask')" for-id="knowledge-words" class="ask__words">
        <UiInput id="knowledge-words" v-model="words" type="search" />
      </UiField>
      <UiButton type="submit" variant="primary" :disabled="words.trim().length < 2" :loading="answer.state.value === 'loading'">{{ t('legal.compliance.knowledge.look') }}</UiButton>
    </form>

    <StateBlock v-if="looked === ''" state="empty" :title="t('legal.compliance.knowledge.startTitle')" :body="t('legal.compliance.knowledge.start')" />
    <ResourceState v-else :resource="answer" :rows="4">
      <StateBlock v-if="nothing" state="empty" :title="t('legal.compliance.knowledge.nothing', { words: quoted(looked) })" :body="t('legal.compliance.knowledge.nothingBody')" />

      <PageSection v-if="found.law.length > 0" :title="t('legal.compliance.knowledge.law')">
        <ul class="found">
          <li v-for="one in found.law" :key="`${one.source_version_id}:${one.passage}`">
            <p class="found__name"><router-link :to="{ name: 'legal.source', params: { source: one.source_id } }"><bdi>{{ said(one, locale, 'source') }}</bdi></router-link> <StatusChip v-if="!one.in_force" tone="warning" :label="t('legal.compliance.knowledge.notInForce')" /></p>
            <blockquote class="found__passage" :lang="one.language" dir="auto">{{ one.passage }}</blockquote>
            <p v-if="one.is_a_translation" class="quiet warn">{{ t('legal.compliance.knowledge.translation') }}</p>
            <p class="quiet">{{ where(one) }}</p>
            <p class="quiet">{{ isolateFigures(when(one)) }}</p>
            <p class="quiet" :class="{ warn: !one.is_verified }">{{ isolateFigures(howChecked(one, { t, locale })) }}</p>
            <p v-for="part in besideTheWords(one, { t, locale })" :key="part.key" class="quiet beside"><strong>{{ part.title }}</strong> <bdi>{{ part.words }}</bdi></p>
            <a v-if="one.url" :href="one.url" target="_blank" rel="noopener noreferrer" class="link" dir="ltr">{{ one.url }}</a>
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="found.rules.length > 0" :title="t('legal.compliance.knowledge.rules')">
        <ul class="found">
          <li v-for="one in found.rules" :key="one.rule_version_id">
            <p class="found__name"><bdi>{{ said(one, locale, 'title') }}</bdi></p>
            <p class="quiet">
              {{ together([one.jurisdiction && said(one.jurisdiction, locale, 'name'), t('legal.compliance.knowledge.version', { version: one.version }), one.effective_from && t('legal.compliance.knowledge.from', { date: formatDate(one.effective_from, locale) })], locale) }}
            </p>
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="found.documents.length > 0" :title="t('legal.compliance.knowledge.documents')">
        <ul class="found">
          <li v-for="one in found.documents" :key="one.id">
            <p class="found__name"><bdi>{{ one.withheld ? t('legal.compliance.evidence.titleWithheld') : said(one, locale, 'title') }}</bdi></p>
          </li>
        </ul>
      </PageSection>

      <section v-if="found.not_searched.length > 0" class="unread">
        <h2 class="unread__title">{{ t('legal.compliance.knowledge.notSearched') }}</h2>
        <ul><li v-for="one in found.not_searched" :key="one.what">{{ locale === 'ar' ? one.ar : one.en }}</li></ul>
      </section>
    </ResourceState>
  </div>
</template>

<style scoped>
.knowledge { display: grid; gap: var(--space-5); }
.ask { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3); }
.ask__words { flex: 1 1 18rem; max-width: 34rem; }
.found { margin: 0; padding: 0; list-style: none; border-block-start: 1px solid var(--border); }
.found li { padding: var(--space-4) var(--space-1); border-block-end: 1px solid var(--border); }
.found p { margin: 0; }
.found__name { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.found__passage { max-width: 46rem; margin: var(--space-2) 0; padding-inline-start: var(--space-4); border-inline-start: 2px solid var(--border-strong); font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.found__name a { color: var(--brand-ink); text-decoration-line: underline; }
.found__name a:hover { text-decoration: underline; }
.quiet { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.beside strong { font-weight: 500; color: var(--text); }
.beside strong::after { content: ':'; }
.warn { color: var(--warning-text); }
.link { font-size: var(--type-1); color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
.unread { font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.unread__title { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.unread ul { margin: 0; padding-inline-start: var(--space-5); }
</style>
