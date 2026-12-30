<script setup>
/*
 * Making a copy of a paper without some of its words.
 *
 * The passages are chosen from the words as they were read, because those are what the copy is made
 * of. Each is marked wherever it stands before anything is made, so that whoever chooses sees what
 * the copy will not hold, and what it still will.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import Desk from '../../components/legal/Desk.vue';
import Tile from '../../components/layout/Tile.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Paper from '../../components/legal/Paper.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import StateBlock from '../../components/StateBlock.vue';
import TwoLanguages from '../../components/legal/TwoLanguages.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import UiTextArea from '../../components/UiTextArea.vue';
import { formatNumber } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { isTooShort, MARK, pieces, says, standing } from '../../lib/redaction.js';
import { redaction as api } from '../../api/endpoints.js';
import { refusalsOf } from '../../lib/refusals.js';
import { titleOf } from '../../lib/legalWords.js';
import { useAct } from '../../composables/useAct.js';
import { useRecordResource, useLegalEntity, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const router = useRouter();
const ui = useUiStore();
const { entityId } = useLegalEntity();
const id = useRecordId('document');
const record = useRecordResource((entity, signal) => api.words(entity, id.value, signal), () => id.value);
const words = computed(() => record.data.value?.data.words ?? null);
/** The paper the copy is made from, which this page belongs to. */
const original = computed(() => (record.data.value ? { label: titleOf(record.data.value.data, locale.value) } : null));
const meta = computed(() => record.data.value?.meta ?? null);
/** Refused with a reason of its own: the paper can name people this reader may not see. */
const refused = computed(() => (record.state.value === 'forbidden' ? refusalsOf(record.error.value, t, locale.value)[0] : null));
const blocked = computed(() => (meta.value?.in_the_way ?? []).map((one) => inLocale(one, 'text', locale.value)));

/* ── Choosing ──────────────────────────────────────────────────────────────────────────── */

/** `{ text, kind }`, in the order they were chosen. */
const passages = ref([]);
const kind = ref('person');
const typed = ref('');
const selected = ref('');
const sheet = ref(null);
const problem = ref(null);

const kinds = computed(() => (meta.value?.kinds ?? []).map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })));
const found = computed(() => standing(words.value ?? '', passages.value.map(({ text }) => text)));
/** A page that ends is a blank line here, and the space above the first word is left out. */
const shown = computed(() => pieces(words.value ?? '', found.value.parts)
    .map((piece, index) => ({ ...piece, text: (index === 0 ? piece.text.trimStart() : piece.text).replaceAll('\f', '\n\n') })));
const howMany = computed(() => (found.value.parts.length === 0 ? t('legal.redaction.nothingYet') : isolateFigures(tn('legal.redaction.places', found.value.parts.length))));
/** The words as the copy will have them, in place of the marked original. */
const asCopied = ref(false);

/** What the reader has marked in the words, with a mouse, a finger or the keyboard. */
function noticed() {
    const chosen = window.getSelection();
    const inside = chosen && !chosen.isCollapsed && sheet.value?.contains(chosen.anchorNode) && sheet.value.contains(chosen.focusNode);
    selected.value = inside ? chosen.toString().trim() : '';
}
onMounted(() => document.addEventListener('selectionchange', noticed));
onBeforeUnmount(() => document.removeEventListener('selectionchange', noticed));

function add(text) {
    const passage = text.trim();
    problem.value = null;

    if (isTooShort(passage)) problem.value = t('legal.redaction.tooShort');
    else if (standing(words.value, [passage]).found[0] === 0) problem.value = t('legal.redaction.notThere');
    else if (passages.value.length >= meta.value.most_passages) problem.value = t('legal.redaction.most', { n: formatNumber(meta.value.most_passages, { locale: locale.value }) });
    else if (!passages.value.some((one) => one.text === passage)) passages.value = [...passages.value, { text: passage, kind: kind.value }];

    if (problem.value !== null) return;
    typed.value = '';
    window.getSelection()?.removeAllRanges();
}
const drop = (passage) => { passages.value = passages.value.filter((one) => one !== passage); };

/* ── Making it ─────────────────────────────────────────────────────────────────────────── */

const reason = ref('');
const title = ref('');
const titleAr = ref('');
const { busy, refusals, run } = useAct();

/** The title goes out with the copy, and the reason is read by whoever may read the copy here. */
const stillSaid = computed(() => [title.value, titleAr.value, reason.value].some((line) => says(line, passages.value.map(({ text }) => text))));

async function make() {
    let copy = null;
    const body = { passages: passages.value, reason: reason.value.trim(), title: title.value.trim() || null, title_ar: titleAr.value.trim() || null };
    if (!await run(async () => { copy = (await api.make(entityId.value, id.value, body)).data; })) return;

    ui.toast(t('legal.redaction.made'), 'success');
    router.push({ name: 'legal.document', params: { document: copy.id }, query: { entity: entityId.value } });
}
</script>

<template>
  <LegalPage :title="t('legal.redaction.title')" :subtitle="t('legal.redaction.subtitle')" whose :within="original">
    <StateBlock v-if="refused" state="forbidden" :title="t('legal.document.file.withheld')" :body="refused" />
    <RecordState v-else :resource="record" :title="t('legal.document.notFoundTitle')" :body="t('legal.document.notFoundBody')">
      <template v-if="words === null">
        <NothingYet v-for="line in blocked" :key="line" :text="line" />
      </template>

      <template v-else>
        <AlertBanner v-if="meta.recognised" :title="t('legal.document.file.recognised')" :body="inLocale(meta.recognised, 'text', locale)" />
        <Desk>
          <Tile rank="lead" :title="t('legal.redaction.words')" :wide="12">
            <template #acts>
              <label class="as"><input v-model="asCopied" type="checkbox" /> {{ t('legal.redaction.asCopied') }}</label>
            </template>
            <div ref="sheet" class="sheet more-behind" dir="auto" tabindex="0" :aria-label="t('legal.redaction.words')"><template v-for="(piece, index) in shown" :key="index"><del v-if="piece.out && !asCopied">{{ piece.text }}</del><span v-else-if="piece.out" class="mark" :aria-label="t('legal.redaction.removed')">{{ MARK }}</span><template v-else>{{ piece.text }}</template></template></div>
            <p class="many" role="status">{{ howMany }}</p>
          </Tile>

          <template #side>
            <Paper :title="t('legal.redaction.choose')">
              <div class="choose">
                <UiField :label="t('legal.redaction.kind')" for-id="passage-kind">
                  <UiSelect id="passage-kind" v-model="kind" :options="kinds" />
                </UiField>
                <div v-if="selected" class="picked">
                  <p><bdi>{{ selected }}</bdi></p>
                  <!-- Pressing it must not take the selection away before it is read. -->
                  <UiButton variant="primary" @mousedown.prevent @click="add(selected)">{{ t('legal.redaction.takeSelected') }}</UiButton>
                </div>
                <p v-else class="quiet">{{ t('legal.redaction.how') }}</p>
                <form class="typed" @submit.prevent="add(typed)">
                  <UiField :label="t('legal.redaction.typed')" for-id="passage-typed"><UiInput id="passage-typed" v-model="typed" dir="auto" autocomplete="off" /></UiField>
                  <UiButton type="submit" variant="secondary" :disabled="typed.trim() === ''">{{ t('legal.redaction.take') }}</UiButton>
                </form>
                <RefusalNote :reasons="problem ? [problem] : []" />
              </div>

              <ul v-if="passages.length > 0" class="passages">
                <li v-for="(passage, index) in passages" :key="passage.text">
                  <p class="passages__text"><bdi>{{ passage.text }}</bdi></p>
                  <p class="quiet">{{ isolateFigures(tn('legal.redaction.stands', found.found[index])) }}</p>
                  <div class="passages__row">
                    <UiSelect v-model="passage.kind" :options="kinds" :aria-label="t('legal.redaction.kind')" />
                    <UiButton size="sm" variant="ghost" @click="drop(passage)">{{ t('legal.redaction.keep') }}</UiButton>
                  </div>
                </li>
              </ul>
            </Paper>

            <Paper :title="t('legal.redaction.finish')">
              <form class="finish" @submit.prevent="make">
                <UiField :label="t('legal.redaction.reason')" for-id="redaction-reason" required :hint="t('legal.redaction.reasonHint')">
                  <UiTextArea id="redaction-reason" v-model="reason" :rows="2" />
                </UiField>
                <TwoLanguages v-model:english="title" v-model:arabic="titleAr" :label="t('legal.redaction.name')" :required="false" />
                <p class="quiet">{{ t('legal.redaction.nameHint') }}</p>
                <RefusalNote :reasons="stillSaid ? [t('legal.redaction.stillSaid')] : refusals" />
                <UiButton type="submit" variant="primary" :loading="busy" :disabled="passages.length === 0 || reason.trim() === '' || stillSaid">{{ t('legal.redaction.make') }}</UiButton>
              </form>
            </Paper>
            <Paper :title="t('legal.redaction.means')"><p class="quiet">{{ inLocale(meta.means, 'text', locale) }}</p></Paper>
          </template>
        </Desk>
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.as { display: inline-flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text); cursor: pointer; }
.as input { accent-color: var(--brand-600); }
.sheet {
    max-height: 70vh;
    overflow: auto;
    padding: var(--space-5);
    white-space: pre-wrap;
    /* A paper in both languages: each line runs the way it is written. */
    unicode-bidi: plaintext;
    text-align: start;
    overflow-wrap: anywhere;
    font-size: var(--type-2);
    line-height: var(--leading-read);
    /* The paper itself, light on a dark page and dark on a light one, and what is taken out is a bar over the words. */
    color: var(--on-bone);
    background: var(--bone);
    border-radius: var(--corner-tile);
}
.sheet del { padding: var(--space-1); color: var(--bone); background: var(--on-bone); border-radius: var(--corner-small); text-decoration: none; }
.sheet .mark { font-weight: var(--weight-name); }
.many { margin: var(--space-4) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.choose, .finish { display: grid; gap: var(--space-3); }
.finish .btn { justify-self: start; }
.picked { display: grid; justify-items: start; gap: var(--space-2); padding: var(--space-3); background: var(--well); border-radius: var(--corner-inner); }
.picked p { margin: 0; max-height: 6.8em; overflow: auto; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.typed { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2); }
.typed .field { flex: 1 1 12rem; min-width: 0; }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.passages { margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.passages li { padding-block: var(--space-3); }
.passages li + li { border-block-start: 1px solid var(--border); }
.passages__text { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-body); overflow-wrap: anywhere; }
.passages__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-2); }
.passages__row > :first-child { flex: 1 1 10rem; min-width: 0; }
@media (max-width: 1099px) {
    .sheet { max-height: 50vh; }
}
</style>
