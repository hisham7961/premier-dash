/*
 * Saying of several things at once whether they are so: statements, brands, offers, addresses. What the
 * server did not take is said, also where it took the others.
 */
import { computed, ref, watch } from 'vue';
import { inLocale } from '../lib/bilingual.js';
import { formatNumber } from '../lib/format.js';
import { useAct } from './useAct.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';
import { useUiStore } from '../stores/ui.js';

/** @param {(done: number[]) => void} after once something was decided */
export function useDecisions(after) {
    const { t, tn, locale } = useI18n();
    const api = useStrategyApi();
    const { busy, refusals, run } = useAct();

    /**
     * @param {string} path `/facts`, `/brands`, `/offers`, `/assets`
     * @param {'confirm'|'refuse'} what
     */
    async function decide(path, ids, what, more = {}) {
        let answer = null;
        const { because, is_public: isPublic } = more;
        const reason = because ? { because } : {};
        const marked = what === 'confirm' && isPublic !== undefined ? { is_public: isPublic } : {};
        const body = path === '/facts'
            ? { decisions: ids.map((id) => ({ id, is_so: what === 'confirm', ...marked })), ...reason }
            : { what, ids, ...marked, ...reason };
        if (!await run(async () => { answer = await api.post(`${path}/decisions`, body); })) return;

        const { done, refused } = answer.data;
        refusals.value = [...new Set(refused.flatMap(({ details }) => details.map((one) => inLocale({ text: one.en, text_ar: one.ar }, 'text', locale.value))))];
        useUiStore().toast(tn(`strategy.know.decide.${what}Done`, done.length, { n: formatNumber(done.length, { locale: locale.value }) }), 'success');
        after(done);
    }

    return { busy, refusals, decide, label: (what) => t(`strategy.know.decide.${what}`) };
}

/** Which rows of the page in view are chosen. Another page or another filter begins with none. */
export function useChosen(rows, mayBe = () => true) {
    const chosen = ref([]);
    const open = computed(() => rows().filter(mayBe).map(({ id }) => id));
    watch(open, (now) => { chosen.value = chosen.value.filter((id) => now.includes(id)); });

    return {
        chosen,
        open,
        isAll: computed(() => open.value.length > 0 && chosen.value.length === open.value.length),
        all: (on) => { chosen.value = on ? [...open.value] : []; },
        tick: (id, on) => { chosen.value = on ? [...chosen.value, id] : chosen.value.filter((one) => one !== id); },
    };
}
