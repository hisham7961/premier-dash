<script setup>
/* The books of one company the entity answers for: what is open in them now, or year by year. */
import AuditNow from './AuditNow.vue';
import AuditYears from './AuditYears.vue';
import ResourceState from '../../ResourceState.vue';
import StateBlock from '../../StateBlock.vue';
import { audit as api } from '../../../api/endpoints.js';
import { useBooksOf, useFollowing } from '../../../composables/useBooks.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** now | years */
    view: { type: String, required: true },
});

const { t } = useI18n();
const { companyId, choose } = useBooksOf();

const books = useEntityResource(
    (entity, signal) => api.books(entity, { company_id: companyId.value }, signal),
    () => companyId.value,
);

useFollowing(books, () => books.data.value?.data.running.length > 0);
</script>

<template>
  <ResourceState :resource="books" :rows="6">
    <StateBlock
      v-if="books.data.value.data.company === null"
      state="empty"
      :title="t('legal.audit.noBooks')"
      :body="t('legal.audit.noBooksBody')"
      :retryable="false"
    />
    <component :is="view === 'years' ? AuditYears : AuditNow" v-else :answer="books.data.value" @choose="choose" @again="books.load()" />
  </ResourceState>
</template>
