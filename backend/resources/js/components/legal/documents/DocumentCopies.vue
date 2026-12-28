<script setup>
/*
 * What of this paper can leave, or did: the copies made without some of its words, the paper this one
 * was made from in that way, and the rooms it was put in for somebody outside.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import OpenableName from '../../OpenableName.vue';
import PageSection from '../../PageSection.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ document: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();

const source = computed(() => props.document.redacted_from);
const copies = computed(() => props.document.redacted_copies ?? []);
const mayMake = computed(() => props.document.may_be_redacted && auth.can('legal.manage_documents'));
/** The paper of a draft is shown to nobody outside. */
const maySeeRooms = computed(() => auth.can('legal.manage_advisors') && !props.document.drafted_as);

const make = () => router.push({ name: 'legal.redacted-copy', params: { document: props.document.id }, query: { entity: props.document.legal_entity_id } });
const pageOf = ({ id }) => ({ name: 'legal.document', params: { document: id }, query: { entity: props.document.legal_entity_id } });
const name = (paper) => titleOf(paper, locale.value) ?? t('legal.document.nameWithheld');
const kinds = computed(() => formatList(source.value.kinds.map((kind) => inLocale(kind, 'name', locale.value)), locale.value));
</script>

<template>
  <PageSection v-if="source || copies.length > 0 || mayMake || maySeeRooms" :title="t('legal.redaction.copies')">
    <template #actions>
      <UiButton v-if="mayMake" size="sm" variant="ghost" @click="make">{{ t('legal.redaction.makeOne') }}</UiButton>
    </template>

    <div v-if="source" class="from">
      <p>
        {{ t('legal.redaction.madeFrom') }}
        <OpenableName v-if="source.document" :to="pageOf(source.document)"><bdi>{{ name(source.document) }}</bdi></OpenableName>
        <template v-else>{{ t('legal.redaction.outOfReach') }}</template>
      </p>
      <p class="quiet">{{ isolateFigures(`${tn('legal.redaction.places', source.places)}: ${kinds}`) }}</p>
      <p v-if="source.reason" class="quiet">{{ t('legal.redaction.because', { why: asWritten(source.reason) }) }}</p>
    </div>

    <ul v-if="copies.length > 0" class="copies">
      <li v-for="copy in copies" :key="copy.id">
        <OpenableName :to="pageOf(copy)"><bdi>{{ name(copy) }}</bdi></OpenableName>
        <span class="quiet">{{ isolateFigures(t('legal.redaction.madeOn', { date: formatDate(copy.made_at, locale) })) }}</span>
      </li>
    </ul>
    <p v-else-if="!source" class="quiet">{{ t('legal.redaction.noCopies') }}</p>

    <p v-if="maySeeRooms" class="rooms">
      <OpenableLink :to="{ name: 'legal.data-rooms', query: { entity: document.legal_entity_id, document: document.id } }">{{ t('legal.room.withThis') }}</OpenableLink>
    </p>
  </PageSection>
</template>

<style scoped>
p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
a:hover { text-decoration: underline; }
.quiet { font-size: var(--type-1); color: var(--text-muted); }
.copies { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); }
.copies li { display: grid; line-height: var(--leading-body); }
.rooms { margin-block-start: var(--space-2); }
</style>
