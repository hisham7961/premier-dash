/*
 * An answer while somebody is writing it: its paragraphs as boxes on a screen, and as they are sent.
 *
 * What a source says is looked up by the server and not carried here. A paragraph sends which paper
 * it rests on and the words it quotes, and nothing about whether they were found.
 */
import { inLanguage, named } from './legalWords.js';

let keys = 0;

/** An empty paragraph of this kind. */
export const blank = (kind = 'statement') => ({ key: (keys += 1), kind, text: '', text_ar: '', about: null, rests_on: [] });

/** The paragraphs of a saved version, to change. A letter with none starts with one to fill in. */
export function openedForWriting(draft) {
    const held = (draft?.paragraphs ?? []).map((paragraph) => ({
        ...blank(paragraph.kind),
        text: paragraph.text ?? '',
        text_ar: paragraph.text_ar ?? '',
        about: paragraph.about ?? null,
        rests_on: [...(paragraph.rests_on ?? [])],
    }));

    return held.length > 0 ? held : [blank()];
}

const source = ({ kind, document_id: document, quote, rule_version_id: rule }) => {
    if (kind === 'document') return { kind, document_id: document, ...(quote ? { quote } : {}) };

    return kind === 'rule' ? { kind, rule_version_id: rule } : { kind };
};

/** The paragraphs as the server takes them. Only a statement rests on something. */
export function writtenOut(paragraphs) {
    return paragraphs.map((paragraph) => ({
        kind: paragraph.kind,
        text: paragraph.text.trim() || null,
        text_ar: paragraph.text_ar.trim() || null,
        ...(paragraph.about ? { about: paragraph.about } : {}),
        rests_on: paragraph.kind === 'wording' ? [] : paragraph.rests_on.map(source),
    }));
}

/** Whether what is on screen differs from what was opened. */
export const isChanged = (opened, now) => JSON.stringify(writtenOut(opened)) !== JSON.stringify(writtenOut(now));

/** The list with the paragraph at `from` moved by one place, or as it was where there is no such place. */
export function moved(paragraphs, from, by) {
    const to = from + by;
    if (to < 0 || to >= paragraphs.length) return paragraphs;

    const next = [...paragraphs];
    next.splice(to, 0, ...next.splice(from, 1));

    return next;
}

/** What a paragraph still to be written is for. */
export function gapText(paragraph, { t, locale }) {
    const about = paragraph.about;

    return t(`legal.letter.reply.gapFor.${about?.for}`, { title: named(inLanguage(locale, about?.title, about?.title_ar)) }, '')
        || t('legal.letter.reply.gapPlain');
}

/** What a statement rests on, by name: a paper and its version, a rule, the letter being answered, or the case it is about. */
export function sourceName(one, { t, locale }) {
    if (one.withheld) return t('legal.letter.reply.source.withheld');
    if (one.kind === 'letter') return t('legal.letter.reply.source.letter');

    const title = inLanguage(locale, one.title, one.title_ar) ?? t(`legal.letter.reply.source.${one.kind}`);

    return one.version ? t('legal.letter.reply.source.version', { title: named(title), version: one.version }) : title;
}
