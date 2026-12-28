<script setup>
/*
 * What a remark rests on, each kind of thing under its own word: what the study asks, what somebody
 * found and where they read it, the approved rule with its text, and what is on file. Whatever has a
 * page here is a link for a reader who can open it.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { textOnFile } from '../../../lib/legalExpansion.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    on: { type: Array, required: true },
    /** Whose file the facts are in, for the way there. */
    company: { type: Number, default: null },
});

const { t, tn, locale } = useI18n();
const opens = useOpenable();

/** More than this is folded: a remark about a dozen findings is still one remark. */
const SHOWN = 4;

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const page = (name, params) => opens({ name, params });
const text = (one) => ({ ...textOnFile(one, locale.value), to: opens(one.to) });

/** `{ says, to?, notes?, texts? }`: a line, where it opens, what is known of it, and the texts behind it. */
const lines = {
    asked: (one) => ({ says: `${words(one, 'label')}: ${words(one, 'says')}` }),
    finding: (one) => ({
        says: `${[nameIn(words(one, 'place')), words(one, 'label')].filter(Boolean).join(' ')}: ${nameIn(words(one, 'says'))}`,
        notes: [
            t('legal.expansion.source.readIn', { date: formatDate(one.read_on, locale.value), where: nameIn(one.read_in) }),
            one.provenance === 'ai_proposed' ? t('legal.expansion.standing.ai_proposed') : !one.is_checked && t('legal.expansion.unchecked'),
        ],
        texts: one.source ? [text(one.source)] : [],
    }),
    rule: (one) => ({
        says: nameIn(words(one, 'title')),
        to: page('legal.rule', { version: one.rule_version_id }),
        notes: [t('legal.expansion.next.version', { v: nameIn(one.version), date: formatDate(one.effective_from, locale.value) })],
        texts: one.texts.map(text),
    }),
    place: (one) => ({
        says: nameIn(words(one, 'name')),
        to: page('legal.jurisdiction', { place: one.jurisdiction_id }),
        notes: [t(`legal.expansion.next.${one.is_covered ? 'reviewed' : 'notReviewed'}`)],
    }),
    fact: (one) => ({
        says: t(`legal.entities.fact.${one.fact_key}`),
        to: props.company && page('legal.entity', { entity: props.company }),
        notes: [t(`legal.expansion.standing.${one.provenance}`)],
    }),
};

/** The things of one kind together, in the order the kinds were met. */
function grouped(list) {
    const groups = new Map();
    // A remark about the company's own file rests on nothing but facts, and names no kind.
    for (const { kind = 'fact', ...one } of list) groups.set(kind, [...(groups.get(kind) ?? []), lines[kind](one)]);

    return [...groups].map(([kind, these]) => ({ kind, lines: these.map((line, at) => ({ key: at, ...line, notes: (line.notes ?? []).filter(Boolean) })) }));
}

const isLong = computed(() => props.on.length > SHOWN + 1);
const parts = computed(() => [
    { key: 'shown', groups: grouped(isLong.value ? props.on.slice(0, SHOWN) : props.on) },
    ...(isLong.value ? [{ key: 'more', more: tn('legal.expansion.next.more', props.on.length - SHOWN), groups: grouped(props.on.slice(SHOWN)) }] : []),
]);
</script>

<template>
  <div class="rests">
    <component :is="part.more ? FoldedPart : 'div'" v-for="part in parts" :key="part.key" v-bind="part.more ? { label: part.more } : {}">
      <dl class="rests__list" :aria-label="t('legal.expansion.next.restsOn')">
        <div v-for="group in part.groups" :key="group.kind" class="rests__group">
          <dt>{{ t(`legal.expansion.next.${group.kind}`) }}</dt>
          <dd>
            <ul>
              <li v-for="line in group.lines" :key="line.key">
                <router-link v-if="line.to" :to="line.to">{{ isolateFigures(line.says) }}</router-link>
                <template v-else>{{ isolateFigures(line.says) }}</template>
                <div v-for="note in line.notes" :key="note" class="rests__note">{{ isolateFigures(note) }}</div>
                <div v-for="one in line.texts" :key="one.key" class="rests__note">
                  <router-link v-if="one.to" :to="one.to"><bdi>{{ one.name }}</bdi></router-link>
                  <bdi v-else>{{ one.name }}</bdi>
                  <strong v-if="one.standing">{{ ' ' }}{{ one.standing }}</strong>
                </div>
              </li>
            </ul>
          </dd>
        </div>
      </dl>
    </component>
  </div>
</template>

<style scoped>
.rests { container-type: inline-size; min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rests__list { display: grid; gap: var(--space-2); margin: 0; }
.rests__group { display: grid; gap: 0 var(--space-3); }
.rests dt { color: var(--text-muted); }
.rests dd { margin: 0; min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.rests ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.rests a { color: var(--brand-ink); text-decoration-line: underline; }
.rests__note { font-size: var(--type-0); color: var(--text-muted); }
.rests__note strong { margin-inline-start: var(--space-1); font-weight: 500; }
@container (min-width: 22rem) {
    .rests__group { grid-template-columns: 6.5rem minmax(0, 1fr); }
}
</style>
