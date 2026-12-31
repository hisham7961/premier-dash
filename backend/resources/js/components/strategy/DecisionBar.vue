<script setup>
/*
 * What somebody can do with a record now, and what waits for approval.
 *
 * An act that needs an approval asks for one and changes nothing by itself. While the request waits, those
 * acts are gone and the request is read and decided in its place, through the one gate of the application.
 * Whether an act is theirs is the server's answer: the page passes the acts it named and no others.
 */
import { computed, ref } from 'vue';
import DropMenu from '../ui/DropMenu.vue';
import ApprovalDialog from '../legal/ApprovalDialog.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import RefusalNote from '../legal/RefusalNote.vue';
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import UiIcon from '../UiIcon.vue';
import { inLocale } from '../../lib/bilingual.js';
import { useAct } from '../../composables/useAct.js';
import { useActedOn } from '../../composables/useActedOn.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const props = defineProps({
    /**
     * `[{ key, label, main?, danger?, reason?, title?, about?, body?, fields?, held?, action?, said?, approval? }]`.
     * `reason` asks for one before it goes, `fields` for what else it takes (`lib/formFields.js`). With
     * `body` it is asked about once more. `approval` says that it opens a request and does nothing itself.
     */
    acts: { type: Array, default: () => [] },
    /** `(key, body) => Promise`: the request to the server. */
    act: { type: Function, required: true },
    /** What is acted on, by its name: said under the title of the window that asks. Without it that is the record these acts stand under. */
    about: { type: [String, Array], default: null },
    /** The request that stands, `{ id, status, may_decide }`, or null. */
    approval: { type: Object, default: null },
    /** Where the request is read and decided: `{ approval, approveRequest, rejectRequest, withdrawRequest }`. Without it a link leads to its page in the decision center. */
    desk: { type: Object, default: null },
    /** Behind one round button, with whatever `#more` puts before them: in a small window, where another act of the page stands out. */
    menu: { type: Boolean, default: false },
});
/** Something was done or decided, and the page asks again. */
const emit = defineEmits(['done']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const dialog = useDialog((answer) => emit('done', answer));
const actedOn = useActedOn();
const doing = ref(null);
const opened = ref(null);

const word = (key) => t(`strategy.parts.decision.${key}`);
const isOpen = computed(() => ['pending', 'approved'].includes(props.approval?.status));
const offered = computed(() => props.acts.filter((one) => !(one.approval && isOpen.value)));

async function press(one) {
    if (one.reason || one.fields || one.body) {
        dialog.ask({
            title: one.title ?? one.label,
            about: one.about ?? props.about ?? (one.title?.includes(actedOn?.value) ? null : actedOn?.value),
            action: one.action ?? one.label,
            body: one.body,
            danger: one.danger,
            held: one.held,
            said: one.said ?? word('done'),
            fields: [...(one.fields ?? []), ...(one.reason ? [{ key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint'), required: true }] : [])],
            send: (body) => props.act(one.key, body),
        });

        return;
    }

    doing.value = one.key;
    let answer = null;
    if (!await run(async () => { answer = await props.act(one.key, {}); })) return;
    // What waits for somebody else was not done, and is not said to be.
    const waits = answer?.meta?.waits;
    useUiStore().toast(waits ? inLocale(waits, 'text', locale.value) : one.said ?? word('done'), waits ? 'info' : 'success');
    emit('done', answer);
}
</script>

<template>
  <div v-if="offered.length > 0 || isOpen || (menu && $slots.more)" class="decide" :class="{ 'decide--menu': menu }">
    <div v-if="isOpen" class="decide__waits">
      <StatusChip :tone="approval.status === 'pending' ? 'info' : 'positive'" :label="word(approval.status === 'pending' ? 'waits' : 'approved')" />
      <UiButton v-if="desk" size="sm" :variant="approval.may_decide ? 'primary' : 'secondary'" @click="opened = approval.id">{{ word(approval.may_decide ? 'decide' : 'look') }}</UiButton>
      <OpenableLink v-else class="decide__way" :to="`/strategy/decisions/requests/${approval.id}`">{{ word(approval.status === 'pending' ? 'toRequest' : 'look') }}</OpenableLink>
    </div>
    <DropMenu v-if="menu && (offered.length > 0 || $slots.more)" look="round" :label="word('more')">
      <template #opener><UiIcon name="more" :size="20" /></template>
      <template #default="{ close }">
        <slot name="more" :close="close" />
        <button v-for="one in offered" :key="one.key" type="button" :disabled="busy" @click="close(); press(one)">{{ one.label }}</button>
      </template>
    </DropMenu>
    <div v-else-if="offered.length > 0" class="decide__acts">
      <UiButton
        v-for="one in offered"
        :key="one.key"
        size="sm"
        :variant="one.main ? 'primary' : one.danger ? 'danger-quiet' : 'secondary'"
        :loading="busy && doing === one.key"
        :disabled="busy && doing !== one.key"
        @click="press(one)"
      >{{ one.label }}</UiButton>
    </div>
    <RefusalNote :reasons="refusals" />
    <LegalDialog :dialog="dialog" />
    <ApprovalDialog v-if="desk" :approval="opened" :desk="desk" @close="opened = null" @decided="emit('done', null)" />
  </div>
</template>

<style scoped>
.decide { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.decide__waits, .decide__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
.decide__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-decoration: underline; text-underline-offset: 0.3em; }
@media (pointer: coarse) { .decide__acts > .btn, .decide__waits > .btn { min-height: 44px; } }
</style>
