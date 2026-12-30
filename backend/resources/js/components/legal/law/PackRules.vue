<script setup>
/* The rules of one version of a pack, by the kind of thing each decides, and what each waits for. */
import { computed } from 'vue';
import NothingYet from '../NothingYet.vue';
import Tile from '../../layout/Tile.vue';
import OpenableLink from '../OpenableLink.vue';
import RowList from '../RowList.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { inOneLine, said } from '../../../lib/legalDuty.js';
import { sureness, VERSION_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';
import { useNamedRow } from '../../../composables/useNamedRow.js';

const props = defineProps({
    rules: { type: Array, required: true },
    pack: { type: Number, required: true },
    version: { type: Number, required: true },
    /** A rule can still be written into it. */
    open: { type: Boolean, default: false },
    wide: { type: Number, default: 12 },
});

const { t, tn, locale } = useI18n();
/** The rule a search or a link was about. */
const { named } = useNamedRow('rule', () => props.rules.map((rule) => `rule:${rule.rule_id}`));
const rows = computed(() => props.rules.map((rule) => ({
    key: rule.version_id,
    id: `rule:${rule.rule_id}`,
    marked: named.value === `rule:${rule.rule_id}`,
    name: inLocale(rule, 'title', locale.value),
    to: { name: 'legal.rule', params: { version: rule.version_id } },
    about: [
        inOneLine([
            said(rule.kind, locale.value),
            rule.provenance === 'ai_proposed' && t('legal.law.byModel', { sure: sureness(rule.confidence, locale.value) }),
            rule.cases > 0 ? tn('legal.law.cases', rule.cases) : t('legal.law.noCasesYet'),
        ], locale.value),
        rule.next && said(rule.next, locale.value),
    ],
    state: said(rule.standing, locale.value),
    tone: VERSION_TONES[rule.standing.code] ?? 'neutral',
})));
const writing = computed(() => ({ name: 'legal.rule.write', params: { pack: props.pack }, query: { version: props.version } }));
</script>

<template>
  <Tile :title="t('legal.place.rules')" :wide="wide" class="flat">
    <template v-if="open" #acts><OpenableLink :to="writing" class="write">{{ t('legal.law.writeRule') }}</OpenableLink></template>
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="t('legal.law.noRulesInIt')" />
  </Tile>
</template>

<style scoped>
.flat { --table-ground: transparent; --table-inset: 0px; }
.write { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
</style>
