<script setup>
/*
 * What the sources of an account say that its connector has no word for. It is kept and no figure guesses. Where the
 * connector was written here, whoever writes connectors says what a word means: it goes into the next version, which
 * holds once somebody else approved it. Nothing stands here as long as every word is known.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import LegalDialog from '../../legal/LegalDialog.vue';
import ResourceState from '../../ResourceState.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ account: { type: Number, required: true }, isWritten: { type: Boolean, default: false } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.words.${key}`, values);
const api = useEnterpriseApi();
const router = useRouter();
const told = useEnterpriseResource((ask) => ask(`/accounts/${props.account}/words`), { also: () => props.account });
const rows = computed(() => (told.data.value?.data ?? []).map((one) => ({ key: one.id, one, name: say(one.says, locale.value), about: [say(one.dataset_title, locale.value), word('since', { day: formatDate(one.since, locale.value) })] })));

const dialog = useDialog(told.load);
const mean = (one) => dialog.ask({
    title: word('meansTitle', { word: one.word }), body: word('meansSays'), action: word('toProposal'), said: word('meant'), held: { means: one.may_be },
    fields: [{ key: 'means', type: 'choice', label: word('meansWhat'), hint: one.may_be ? word('mayBe') : undefined, required: true, wide: true, options: one.meanings.map(({ value, title }) => ({ value, label: say(title, locale.value) })) }],
    send: (body) => api.post(`/accounts/${props.account}/words/${one.id}`, body),
    // It is handed in there, with whatever else the next version brings.
    after: ({ data }) => router.push(`/enterprise/connectors/writing/${data.proposal}`),
});
</script>

<template>
  <ResourceState v-if="told.error.value || rows.length > 0" :resource="told" :rows="2">
    <Tile hue="amber" :title="word('title')" :wide="12">
      <p class="says">{{ word(isWritten ? 'subtitle' : 'shipped') }}</p>
      <ul>
        <li v-for="row in rows" :key="row.key">
          <bdi class="word">{{ row.one.word }}</bdi>
          <span class="about">{{ isolateFigures(row.name) }}<span class="from">{{ isolateFigures(inOneLine(row.about, locale)) }}</span></span>
          <UiButton v-if="row.one.can_be_taken" size="sm" :aria-label="calledBy(word('means'), row.one.word)" @click="mean(row.one)">{{ word('means') }}</UiButton>
        </li>
      </ul>
    </Tile>
    <LegalDialog :dialog="dialog" />
  </ResourceState>
</template>

<style scoped>
.says { margin: 0; max-width: 84ch; font-size: var(--type-1); line-height: var(--leading-body); }
ul { display: grid; gap: var(--space-4); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
li { display: grid; grid-template-columns: minmax(0, 14rem) minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-5); }
.word { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.about { font-size: var(--type-1); line-height: var(--leading-body); }
.from { display: block; }
@media (max-width: 760px) { li { grid-template-columns: minmax(0, 1fr); justify-items: start; } }
</style>
