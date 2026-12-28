/*
 * One question before an act that others feel, or that cannot be taken back: what follows from it stands beside its
 * button, in the language and the dress of the platform, and the act goes on when somebody says yes.
 *
 *     const { asked, ask, answer } = useAsk();
 *     if (!await ask({ title: t('…'), body: t('…Confirm', { name }), action: t('…'), danger: true })) return;
 *     <AskOnce :asked="asked" @answer="answer" />
 *
 * A second question while the first is open answers the first with no.
 */
import { onScopeDispose, shallowRef } from 'vue';

export function useAsk() {
    const asked = shallowRef(null);
    let settle = null;

    function answer(yes) {
        const tell = settle;
        settle = null;
        asked.value = null;
        tell?.(yes === true);
    }

    function ask(question) {
        answer(false);
        asked.value = question;

        return new Promise((resolve) => { settle = resolve; });
    }

    onScopeDispose(() => answer(false));

    return { asked, ask, answer };
}
