<script setup>
/*
 * Beside the words of a contract: which places were filled and from where, who approved what, and
 * every version there is.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/legalWords.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    text: { type: Object, required: true },
    /** The version being read, where it is not the newest. */
    reading: { type: Number, default: null },
});
const emit = defineEmits(['read', 'decide']);

const { t, locale } = useI18n();
const openable = useOpenable();

const moment = (value) => formatDateTime(value, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });

const TONES = { pending: 'info', approved: 'positive', rejected: 'danger', withdrawn: 'neutral', superseded: 'neutral' };
const approval = computed(() => props.text.approval);
const decided = computed(() => {
    const { status, version, requested_by: asker, requested_at: asked, decided_by: decider, decided_at: at } = approval.value;
    const said = {
        pending: () => t('legal.letter.approval.waiting', { who: named(asker), when: moment(asked) }),
        approved: () => t('legal.letter.approval.approved', { who: named(decider), when: moment(at) }),
        rejected: () => t('legal.letter.approval.refused', { who: named(decider), when: moment(at) }),
        withdrawn: () => t('legal.letter.approval.withdrawn'),
        superseded: () => t('legal.contractText.approval.closed'),
    }[status]();

    return [t('legal.contractText.approval.about', { n: number(version) }), said];
});

const versionLine = (one) => t('legal.contractText.versionBy', { n: number(one.version), who: one.by_the_officer ? t('legal.officer.mark.itself') : named(one.written_by), when: moment(one.written_at) });
const earlier = computed(() => props.text.versions.slice(1));
</script>

<template>
  <PageSection v-if="text.filled?.length > 0" :title="t('legal.contractText.filled')">
    <dl class="filled">
      <div v-for="(one, at) in text.filled" :key="at">
        <dt>{{ saidIn(one.name, locale) }}</dt>
        <dd>
          <bdi class="filled__value">{{ isolateFigures(inLocale(one, 'value', locale)) }}</bdi>
          <span class="quiet">
            <router-link v-if="one.to && openable(one.to)" :to="one.to">{{ inLocale(one.from, 'name', locale) }}</router-link>
            <template v-else>{{ inLocale(one.from, 'name', locale) }}</template>
          </span>
        </dd>
      </div>
    </dl>
  </PageSection>

  <PageSection v-if="!text.erased_at" :title="t('legal.letter.approval.title')">
    <template v-if="approval" #actions><UiButton size="sm" variant="ghost" @click="emit('decide')">{{ t('legal.letter.approval.read') }}</UiButton></template>
    <p v-if="!approval" class="quiet">{{ t('legal.letter.approval.none') }}</p>
    <template v-else>
      <StatusChip :tone="TONES[approval.status]" :label="t(`legal.approval.state.${approval.status}`)" />
      <p v-for="line in decided" :key="line" class="quiet">{{ isolateFigures(line) }}</p>
    </template>
  </PageSection>

  <PageSection :title="t('legal.contractText.versions')">
    <p class="version">{{ isolateFigures(versionLine(text.versions[0])) }}<span class="quiet">{{ inLocale(text.versions[0].how_label, 'name', locale) }}</span></p>
    <FoldedPart v-if="earlier.length > 0" :label="t('legal.letter.reply.older')">
      <ul class="older">
        <li v-for="one in earlier" :key="one.version">
          <p class="version">
            {{ isolateFigures(versionLine(one)) }}
            <span class="quiet">{{ inLocale(one.how_label, 'name', locale) }}</span>
            <span v-if="one.approved" class="quiet">{{ t('legal.contractText.approval.given') }}</span>
          </p>
          <UiButton v-if="!one.erased_at && !text.withheld_because" size="sm" variant="ghost" :disabled="reading === one.version" @click="emit('read', one.version)">{{ t('legal.letter.reply.loadOlder') }}</UiButton>
        </li>
      </ul>
    </FoldedPart>
  </PageSection>
</template>

<style scoped>
.quiet { display: block; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.filled { display: grid; margin: 0; }
.filled > div { padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.filled > div:last-child { border-block-end: 0; }
.filled dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.filled dd { margin: 0; overflow-wrap: anywhere; }
.filled__value { font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.filled a { color: var(--brand-ink); text-decoration-line: underline; }
.version { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.older { margin: 0; padding: 0; list-style: none; }
.older li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); padding-block: var(--space-2); border-block-end: 1px solid var(--border); }
.older li:last-child { border-block-end: 0; }
</style>
