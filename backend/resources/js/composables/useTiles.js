/*
 * The figures of a view as a page writes them: its name, its note, what it was, how far it moved and whether that is welcome.
 */
import { useI18n } from '../i18n/index.js';
import { isAvailable } from '../lib/metric.js';
import { isWelcome, longestPiece, written } from '../lib/enterprise/figures.js';
import { sentenceOf } from '../lib/strategy/words.js';

export function useTiles() {
    const { t, tn, locale } = useI18n();
    const reader = () => ({ t, tn, locale: locale.value });

    const read = (tile) => ({
        ...tile,
        label: sentenceOf(tile.title, locale.value),
        note: sentenceOf(tile.says, locale.value),
        signs: longestPiece(tile.value, reader()),
        before: isAvailable(tile.before) ? t('enterprise.ground.before', { value: written(tile.before, reader()) }) : null,
        /** A movement can be an amount or a number of things as well as a share. */
        moved: isAvailable(tile.change) ? written(tile.change, reader(), { signed: true }) : null,
        welcome: isWelcome(tile.change, tile.is_more_better),
        hasCourse: (tile.course ?? []).filter((value) => value !== null).length > 2,
    });

    return { read, reader };
}
