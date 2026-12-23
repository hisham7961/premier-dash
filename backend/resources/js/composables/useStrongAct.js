/*
 * An act that takes the password and a code from the authenticator for each time it is done.
 *
 * They are asked for before it is sent, because an attempt without them is turned away and stands on
 * the audit trail as one. A confirmation that no act has used is good for the next try, so a form with
 * something missing in it does not cost a second code.
 */
import { ApiError, confirmIdentity } from '../api/client.js';
import { useI18n } from '../i18n/index.js';

/** A little less than the server gives it, so that it does not run out on the way there. */
const GOOD_FOR = 4.5 * 60_000;

let goodUntil = 0;

export function useStrongAct() {
    const { t } = useI18n();

    /** @param {() => Promise<any>} act the request. Fails as it does, or because nobody confirmed. */
    return async function strongly(act) {
        if (Date.now() >= goodUntil) {
            if (!await confirmIdentity({ strong: true })) {
                const said = t('reauth.notConfirmed');
                throw new ApiError(403, { message: said, message_ar: said });
            }

            goodUntil = Date.now() + GOOD_FOR;
        }

        const answer = await act();
        goodUntil = 0;

        return answer;
    };
}
