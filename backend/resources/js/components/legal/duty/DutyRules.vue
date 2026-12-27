<script setup>
/*
 * Whether a duty applies, and which rules and texts say so.
 *
 * Several rules can ask for one filing. Each is shown with what it answered on its own, the version
 * that answered and the texts that version quotes, so a filing two laws agree on is told from one
 * that rests on a single text.
 */
import { computed } from 'vue';
import ConditionTree from '../law/ConditionTree.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    duty: { type: Object, required: true },
    /** How far the texts behind the deciding rule were checked, or null where nobody can say. */
    trust: { type: Object, default: null },
});

const { t, locale } = useI18n();
const opens = useOpenable();
/** The version that answered, where this reader can open it. */
const sheet = (version) => (version ? opens({ name: 'legal.rule', params: { version: version.id } }) : null);

const TONES = { yes: 'info', exempt: 'positive', no: 'neutral', unknown: 'neutral' };
const ruleName = (rule) => said({ en: rule?.title, ar: rule?.title_ar }, locale.value) ?? rule?.key;

const texts = (line) => formatList([...new Set(line.sources.map(({ article_note: article, source_version: version }) => {
    const text = asWritten(inLocale(version?.source, 'name', locale.value));

    return article && text ? t('legal.duty.textAt', { text, article: asWritten(article) }) : text ?? asWritten(article);
}).filter(Boolean))], locale.value);

/**
 * Who put it there, for one that a rule did not find by itself. Nobody recorded a duty that was read
 * off the company's own record.
 */
const addedBy = computed(() => {
    const { how_it_came: how, origin, recorded_at: on, recorded_by: by } = props.duty;

    if (['came_with_a_list', 'added_and_found_by_a_rule_since'].includes(how?.code)) {
        return inOneLine([said(how, locale.value), asWritten(by), on && formatDate(on, locale.value)], locale.value);
    }

    return by && origin === 'manual' ? t('legal.duty.byHand', { name: asWritten(by) }) : null;
});

/** What somebody wrote about why it applies. A note that only repeats what it came from is not said twice. */
const reason = computed(() => props.duty.basis_given ?? (props.duty.came_from ? null : props.duty.manual_provenance));

/** How the texts behind it were checked, and what has happened to them since. */
const standing = computed(() => [
    said(props.duty.status.rule_approval_state, locale.value),
    said(props.trust?.verification, locale.value),
    props.trust?.is_stale && t('legal.duty.trustStale'),
    props.trust?.has_undecided_change && t('legal.duty.trustChange'),
].filter(Boolean));

const exemptions = computed(() => props.duty.exceptions.map((one) => ({
    id: one.id,
    name: ruleName(one.rule),
    says: t(one.is_full ? 'legal.duty.exemptionFull' : 'legal.duty.exemptionPart'),
    from: one.effective_from ? t('legal.duty.from', { date: formatDate(one.effective_from, locale.value) }) : null,
})));
</script>

<template>
  <div class="basis">
    <div class="answer">
      <p class="answer__word"><StatusChip :tone="TONES[duty.applicability]" :label="t(`legal.duty.applicability.${duty.applicability}`)" /></p>
      <p class="answer__why">{{ said(duty.applies_because, locale) }}</p>
      <p v-if="addedBy" class="answer__quiet">{{ isolateFigures(addedBy) }}</p>
      <p v-if="reason" class="answer__quiet"><bdi>{{ reason }}</bdi></p>
      <p v-if="duty.came_from" class="answer__quiet">
        <router-link v-if="opens(duty.came_from.link)" class="answer__source" :to="duty.came_from.link">{{ isolateFigures(said(duty.came_from, locale)) }}</router-link>
        <template v-else>{{ isolateFigures(said(duty.came_from, locale)) }}</template>
      </p>
      <p v-if="duty.period_given" class="answer__quiet">
        {{ said(duty.period_given, locale) }}
        <router-link v-if="opens(duty.period_given.link)" class="answer__source" :to="duty.period_given.link">{{ t('legal.duty.openEntity') }}</router-link>
      </p>
    </div>
    <ul class="rules">
      <li v-for="line in duty.contributions" :key="line.id" class="rule">
        <p class="rule__name">
          <router-link v-if="sheet(line.rule_version)" :to="sheet(line.rule_version)"><bdi>{{ ruleName(line.rule) }}</bdi></router-link>
          <bdi v-else>{{ ruleName(line.rule) }}</bdi>
        </p>
        <p v-if="duty.contributions.length > 1" class="rule__quiet">{{ said(line.applies_because, locale) }}</p>
        <p class="rule__quiet">
          {{ t('legal.duty.version', { version: line.rule_version?.version_label ?? '' }) }}<template v-if="line.sources.length > 0">. {{ isolateFigures(t('legal.duty.readFrom', { texts: texts(line) })) }}</template>
        </p>
        <details v-if="line.trace_in_words" class="rule__way">
          <summary>{{ t('legal.duty.howAnswered') }}</summary>
          <ConditionTree :node="line.trace_in_words" />
        </details>
      </li>
      <li v-for="one in exemptions" :key="`free-${one.id}`" class="rule">
        <p class="rule__name"><bdi>{{ one.name }}</bdi></p>
        <p class="rule__quiet">{{ one.says }}<template v-if="one.from">. {{ isolateFigures(one.from) }}</template></p>
      </li>
    </ul>
    <p v-if="standing.length > 0" class="answer__quiet">{{ standing.join(' ') }}</p>
  </div>
</template>

<style scoped>
.basis {
    padding: var(--space-4) var(--space-4);
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.answer p, .rule p { margin: 0; }
.answer__why { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.answer__quiet { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer__source { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.rules { margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.rule { padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.rule__name { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.rule__name a { color: var(--brand-ink); text-decoration-line: underline; }
.rule__name a:hover { text-decoration: underline; }
.rule__way { margin-block-start: var(--space-2); }
.rule__way summary { width: fit-content; min-height: 28px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); cursor: pointer; }
.rule__way[open] summary { margin-block-end: var(--space-2); }
.rule__quiet { max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
