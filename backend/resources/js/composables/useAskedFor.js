/*
 * A dialog whose main button is pressed before it is whole says what is missing at its box, and puts the hand there.
 *
 *     const { sayNeeded } = useNeeds()              in the dialog (`ActDialog`): true where a box could say it
 *     const { isAsked } = useAskedFor(box, () => …)   in the box (`UiField`), which knows whether it may stay empty
 */
import { inject, onBeforeUnmount, onMounted, provide, ref } from 'vue';

const NEEDED = Symbol('needed');
const CONTROLS = 'input,select,textarea';

const isBlank = (control) => (['checkbox', 'radio'].includes(control.type) ? !control.checked : String(control.value ?? '').trim() === '');

export function useNeeds() {
    const boxes = new Set();
    provide(NEEDED, boxes);

    return {
        sayNeeded() {
            const empty = [...boxes].filter((one) => one.isEmpty());
            for (const one of boxes) one.isAsked.value = empty.includes(one);
            empty[0]?.focus();

            return empty.length > 0;
        },
    };
}

/**
 * @param {import('vue').Ref<HTMLElement|null>} box
 * @param {() => boolean} isRequired
 * @param {() => boolean} [isEmpty] for a box whose controls do not tell it: a file that was let fall, a choice with a search over it
 */
export function useAskedFor(box, isRequired, isEmpty = null) {
    const boxes = inject(NEEDED, null);
    const isAsked = ref(false);
    if (boxes === null) return { isAsked };

    const controls = () => [...(box.value?.querySelectorAll(CONTROLS) ?? [])].filter((one) => one.type !== 'hidden');
    const mine = { isAsked, isEmpty: () => isRequired() && (isEmpty ? isEmpty() : controls().every(isBlank)), focus: () => controls()[0]?.focus() };
    onMounted(() => boxes.add(mine));
    onBeforeUnmount(() => boxes.delete(mine));

    return { isAsked };
}
