<script setup>
/*
 * What the approved law, the approved rules and the entity's own papers say about a word.
 *
 * The question leads, on the piece that leads. What the approved texts say is a paper of quotations under it, the rules and the entity's
 * own documents stand beside that as names. Every passage carries where it came from. What was not searched is listed with the answer, because
 * "nothing found" is only as good as what was looked through.
 */
import { computed, ref, watch } from 'vue';
import FirstFew from '../../../FirstFew.vue';
import ResourceState from '../../../ResourceState.vue';
import StateBlock from '../../../StateBlock.vue';
import StatusChip from '../../../StatusChip.vue';
import Tile from '../../../layout/Tile.vue';
import TileGrid from '../../../layout/TileGrid.vue';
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
    <Tile rank="lead" :title="t('legal.compliance.knowledge.startTitle')" :wide="12">
      <form class="ask" role="search" @submit.prevent="look">
        <UiField :label="t('legal.compliance.knowledge.ask')" for-id="knowledge-words" class="ask__words">
          <UiInput id="knowledge-words" v-model="words" type="search" />
        </UiField>
        <UiButton type="submit" variant="signal" :disabled="words.trim().length < 2" :loading="answer.state.value === 'loading'">{{ t('legal.compliance.knowledge.look') }}</UiButton>
      </form>
      <p class="quiet">{{ t('legal.compliance.knowledge.start') }}</p>
    </Tile>

    <ResourceState v-if="looked !== ''" :resource="answer" :rows="4">
      <div class="result">
        <StateBlock v-if="nothing" state="empty" :title="t('legal.compliance.knowledge.nothing', { words: quoted(looked) })" :body="t('legal.compliance.knowledge.nothingBody')" />
        <TileGrid v-else>
          <Tile v-if="found.law.length > 0" :title="t('legal.compliance.knowledge.law')" :wide="found.rules.length + found.documents.length > 0 ? 7 : 12" :tall="2">
            <ul class="found">
              <li v-for="one in found.law" :key="`${one.source_version_id}:${one.passage}`">
                <blockquote class="found__passage" :lang="one.language" dir="auto">{{ one.passage }}</blockquote>
                <p class="found__name"><router-link :to="{ name: 'legal.source', params: { source: one.source_id } }"><bdi>{{ said(one, locale, 'source') }}</bdi></router-link> <StatusChip v-if="!one.in_force" tone="warning" :label="t('legal.compliance.knowledge.notInForce')" /></p>
                <p v-if="one.is_a_translation" class="quiet warn">{{ t('legal.compliance.knowledge.translation') }}</p>
                <p class="quiet">{{ where(one) }}</p>
                <p class="quiet">{{ isolateFigures(when(one)) }}</p>
                <p class="quiet" :class="{ warn: !one.is_verified }">{{ isolateFigures(howChecked(one, { t, locale })) }}</p>
                <p v-for="part in besideTheWords(one, { t, locale })" :key="part.key" class="quiet beside"><strong>{{ part.title }}</strong> <bdi>{{ part.words }}</bdi></p>
                <a v-if="one.url" :href="one.url" target="_blank" rel="noopener noreferrer" class="link" dir="ltr">{{ one.url }}</a>
              </li>
            </ul>
          </Tile>
          <Tile v-if="found.rules.length > 0" :title="t('legal.compliance.knowledge.rules')" :wide="found.law.length > 0 ? 5 : 7">
            <FirstFew v-slot="{ rows }" :rows="found.rules" :most="6">
              <ul class="named">
                <li v-for="one in rows" :key="one.rule_version_id">
                  <p class="found__name"><bdi>{{ said(one, locale, 'title') }}</bdi></p>
                  <p class="quiet">
                    {{ together([one.jurisdiction && said(one.jurisdiction, locale, 'name'), t('legal.compliance.knowledge.version', { version: one.version }), one.effective_from && t('legal.compliance.knowledge.from', { date: formatDate(one.effective_from, locale) })], locale) }}
                  </p>
                </li>
              </ul>
            </FirstFew>
          </Tile>
          <Tile v-if="found.documents.length > 0" :title="t('legal.compliance.knowledge.documents')" :wide="found.law.length + found.rules.length > 0 ? 5 : 12">
            <ul class="named">
              <li v-for="one in found.documents" :key="one.id"><p class="found__name"><bdi>{{ one.withheld ? t('legal.compliance.evidence.titleWithheld') : said(one, locale, 'title') }}</bdi></p></li>
            </ul>
          </Tile>
        </TileGrid>
        <section v-if="found.not_searched.length > 0" class="unread">
          <h2 class="unread__title">{{ t('legal.compliance.knowledge.notSearched') }}</h2>
          <ul><li v-for="one in found.not_searched" :key="one.what">{{ locale === 'ar' ? one.ar : one.en }}</li></ul>
        </section>
      </div>
    </ResourceState>
  </div>
</template>

<style scoped>
/* No gap between columns: a tile of a whole row spans twelve, and each gap would narrow what stands under it. */
.knowledge, .result { display: grid; gap: var(--space-3) 0; grid-template-columns: minmax(0, 1fr); }
.ask { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3); margin-block: var(--space-4) var(--space-3); }
.ask__words { flex: 1 1 18rem; }
.found { display: grid; gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.named { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.found p, .named p { margin: 0; }
.found__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); }
/* The words of the law are what was looked for: they are read first and set as a quotation. */
.found__passage { max-inline-size: 46rem; margin: 0 0 var(--space-3); padding-inline-start: var(--space-4); border-inline-start: 2px solid var(--line); font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); }
.found__name a { color: inherit; text-decoration-line: underline; }
.quiet { max-inline-size: 46rem; margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.beside strong { font-weight: var(--weight-name); color: var(--text); }
.beside strong::after { content: ':'; }
.warn { color: var(--watch); }
.link { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; overflow-wrap: anywhere; }
.unread { padding-inline: var(--space-1); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.unread__title { margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.unread ul { margin: 0; padding-inline-start: var(--space-5); }
</style>
