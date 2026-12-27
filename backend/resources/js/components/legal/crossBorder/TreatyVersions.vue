<script setup>
/*
 * The versions of one treaty: what each says for each kind of payment, how far it has come, and the
 * step it waits for. A rate is used only while its version is in force.
 */
import ApprovalStep from '../ApprovalStep.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { VERSION_TONES } from '../../../lib/crossBorder.js';
import { percentText } from '../../../lib/agreements.js';
import { formatList } from '../../../lib/format.js';
import { periodText } from '../../../lib/records.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    treaty: { type: Object, required: true },
    acts: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
    mayApprove: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`legal.crossBorder.treaty.${key}`, values);

const under = (rate) => formatList([
    word('rateLine', { article: asWritten(rate.article) }),
    rate.minimum_shareholding_percent && word('ifHeld', { share: percentText(rate.minimum_shareholding_percent) }),
    rate.requires_beneficial_owner && word('ifOwn'),
    rate.condition_note && asWritten(rate.condition_note),
].filter(Boolean), locale.value);

const about = (version) => [
    periodText(version, { t, locale: locale.value }),
    version.source ? asWritten(version.source.name) : word('noText'),
    version.source && !version.source.is_accepted ? word('notAccepted') : null,
    version.relief_method ? `${word(`relief.${version.relief_method}`)} (${word('rateLine', { article: asWritten(version.relief_article) })})` : null,
].filter(Boolean);
</script>

<template>
  <ul class="versions">
    <li v-for="version in treaty.versions" :key="version.id">
      <header>
        <h4><bdi>{{ version.version_label }}</bdi></h4>
        <StatusChip :tone="VERSION_TONES[version.state]" :label="word(`versionState.${version.state}`)" />
      </header>
      <p v-for="line in about(version)" :key="line" class="under">{{ isolateFigures(line) }}</p>
      <dl v-if="version.rates.length > 0" class="rates">
        <div v-for="(rate, index) in version.rates" :key="index">
          <dt>{{ t(`legal.crossBorder.payment.${rate.payment_kind}`) }}</dt>
          <dd>
            <span class="num">{{ percentText(rate.rate_percent) }}</span>
            <span class="under">{{ isolateFigures(under(rate)) }}</span>
          </dd>
        </div>
      </dl>
      <div v-if="mayWrite || mayApprove" class="acts">
        <template v-if="version.state === 'draft' && mayWrite">
          <UiButton size="sm" @click="acts.change(treaty, version)">{{ word('changeVersion') }}</UiButton>
          <UiButton size="sm" @click="acts.verify(treaty, version)">{{ word('verify') }}</UiButton>
        </template>
        <ApprovalStep v-else-if="version.state === 'verified'" :approval="version.approval" :may="version.approval ? mayApprove : mayWrite" :action="word('activate')" @ask="acts.ask(treaty, version)" @carry-out="acts.activate(treaty, version)" />
        <UiButton v-else-if="version.state === 'active' && mayApprove" size="sm" variant="ghost" @click="acts.withdraw(treaty, version)">{{ word('withdraw') }}</UiButton>
      </div>
    </li>
  </ul>
  <p v-if="treaty.versions.length === 0" class="under">{{ word('noVersion') }}</p>
</template>

<style scoped>
.versions { display: grid; margin: 0; padding: 0; list-style: none; }
.versions > li { padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
header { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
h4 { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
.under { display: block; margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.rates { display: grid; gap: 0 var(--space-6); margin: var(--space-2) 0 0; }
.rates > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-1) var(--space-3); padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.rates dt { color: var(--text-muted); }
.rates dd { margin: 0; font-weight: 500; color: var(--text); }
.rates .under { font-weight: 400; }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.acts:empty { display: none; }
@media (min-width: 900px) { .rates { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
