/*
 * The words of the guardrails in the reader's language: what a policy does, what became of an
 * operation, which operations there are. Empty until they are here.
 */
import { formatDateTime } from '../lib/format.js';
import { useGuardrailWordStore } from '../stores/guardrailWords.js';
import { useI18n } from '../i18n/index.js';

export function useGuardrailWords() {
    const store = useGuardrailWordStore();
    const { t, locale } = useI18n();

    /** One of a pair the server sent in both languages. */
    const pick = (said) => said?.[locale.value] ?? said?.en ?? '';
    const known = () => store.data?.words ?? {};

    /** What stands for a code: `word('effect', 'held')`. */
    const word = (kind, code) => pick(known()[kind]?.[code]);

    return {
        pick,
        word,
        /** A kind of word as the choices of a menu, in the order the server gives them. */
        options: (kind, codes = Object.keys(known()[kind] ?? {})) => codes.map((code) => ({ value: code, label: word(kind, code) })),
        operation: (key) => pick(store.data?.operations.find((operation) => operation.key === key)),
        operations: () => (store.data?.operations ?? []).map((operation) => ({ value: operation.key, label: pick(operation) })),
        sentence: (key) => pick(store.data?.sentences[key]),
        /** What happens to an operation that waits if nobody answers it, or null where nothing does. */
        next({ escalated, escalates_at: at }) {
            if (escalated) return t('legal.guardrail.escalated');
            if (!at) return null;

            return t(new Date(at) > new Date() ? 'legal.guardrail.escalates' : 'legal.guardrail.escalatesLate', { at: formatDateTime(at, locale.value) });
        },
        /** How long a release of this kind may last, in hours. */
        longest: (kind) => store.data?.longest_release_hours[kind] ?? 0,
        /** What a policy that does this may do in each of the four situations. */
        behaviours: (mode, situation) => store.data?.behaviours_allowed[mode]?.[situation] ?? [],
        /** The answer to a request once there are words to write it in as well. */
        withWords: async (request) => (await Promise.all([request, store.ensure()]))[0],
    };
}
