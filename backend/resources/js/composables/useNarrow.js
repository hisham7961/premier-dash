/* Whether the window is a small one, where the command bar holds the name of the page and no controls of it. */
import { ref } from 'vue';

const query = globalThis.window?.matchMedia?.('(max-width: 899px)');
const narrow = ref(query?.matches ?? false);
query?.addEventListener?.('change', ({ matches }) => { narrow.value = matches; });

export const useNarrow = () => narrow;
