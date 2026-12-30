<script setup>
/*
 * What each thing the companies in view do brings them in each place, a line for an activity, a
 * company and a place.
 *
 * An activity no approved rule names has no counts, as a place without rules has none: a nought would say that it brings
 * nothing. Those stand together before the others, under the one word that holds for all of them.
 */
import { computed } from 'vue';
import AnswerRows from './AnswerRows.vue';
import ResourceState from '../../ResourceState.vue';
import SheetPart from '../../layout/SheetPart.vue';
import StateBlock from '../../StateBlock.vue';
import { duties as api } from '../../../api/endpoints.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { linesByActivity } from '../../../lib/whatApplies.js';

const props = defineProps({
    /** The place and the activity the page is narrowed to, as the parameters of a request. */
    view: { type: Object, required: true },
});

const { t, locale } = useI18n();
const found = useCompanyResource((signal) => api.byActivity(props.view, signal), () => JSON.stringify(props.view));

const lines = computed(() => (found.data.value ? linesByActivity(found.data.value, { t, locale: locale.value }) : []));
const isNarrowed = computed(() => Object.keys(props.view).length > 0);

const known = computed(() => lines.value.filter(({ isKnown }) => isKnown).map((row) => ({ ...row, key: row.id, name: row.what, counts: row })));
/** `[{ research, rows }]`: what is still to be read, by how far anybody came with it. */
const unread = computed(() => Object.entries(Object.groupBy(lines.value.filter(({ isKnown }) => !isKnown), ({ research }) => research)).map(([research, rows]) => ({ research, rows })));
const under = (row) => inOneLine([row.companyName, row.where, row.about], locale.value);
</script>

<template>
  <SheetPart :title="t('legal.applies.byActivity')" :note="t('legal.applies.byActivityNote')">
    <ResourceState :resource="found" :rows="4">
      <StateBlock
        v-if="lines.length === 0"
        state="empty"
        :title="isNarrowed ? null : t('legal.applies.noActivity')"
        :body="t(isNarrowed ? 'legal.view.nothing' : 'legal.applies.noActivityBody')"
        :retryable="false"
      />
      <template v-else>
        <section v-for="{ research, rows } in unread" :key="research" class="unread">
          <h3>{{ t(`legal.industries.reason.${research}`) }}</h3>
          <ul>
            <li v-for="row in rows" :key="row.id"><router-link :to="row.to"><bdi>{{ row.what }}</bdi></router-link><span>{{ under(row) }}</span></li>
          </ul>
        </section>
        <AnswerRows :rows="known"><template #under="{ row }">{{ under(row) }}</template></AnswerRows>
      </template>
    </ResourceState>
  </SheetPart>
</template>

<style scoped>
.unread { margin-block-end: var(--space-4); padding: var(--space-4) var(--space-5); border: 1.5px dashed var(--hatch); border-radius: var(--corner-inner); }
h3 { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); color: var(--amber-ink); }
.unread ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 16rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.unread a { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; }
.unread a:hover { text-decoration: underline; text-underline-offset: 4px; }
.unread span { color: var(--text-2); }
</style>
