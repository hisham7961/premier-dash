/* Statements and tables that people bring by hand, and what a table says. */
export default {
    pages: { files: 'Statements and tables', file: 'File' },
    subtitle: 'Bring what no system hands over by itself: statements of a bank, payouts of a carrier, price lists, costs of a shipment. Nothing is taken in before you have seen what it holds.',
    bring: {
        title: 'Bring a file', source: 'What it is about', newSource: 'Something new…', kind: 'What it holds', kindSelf: 'Recognise it', file: 'File', look: 'Look at it',
        accepts: 'Tables (CSV, Excel), statements (OFX, MT940, CAMT) and JSON, up to {size} MB and {rows} lines. A file you do not take in is deleted after an hour.',
        letters: 'How its letters are written', lettersSelf: 'Recognise it',
        letterKinds: { utf_8: 'Unicode (UTF-8)', windows_1256: 'Arabic (Windows)', iso_8859_6: 'Arabic (ISO)', windows_1252: 'Western (Windows)' },
        first: 'Nothing has a place for files yet. Name the first one: an account at a bank, a carrier, a supplier.',
    },
    source: {
        open: 'Add a source for files', name: 'Name', nameHint: 'As you know it, for example the bank and what the account is for. Not the whole number of the account.', kind: 'Kind', currency: 'Currency', currencyHint: 'Three letters, for example KWD. Leave it empty where files name their own.', zone: 'Time zone', act: 'Add it', done: 'It is added.',
        covered: 'Taken in up to {day}', none: 'Nothing taken in yet',
    },
    sources: { title: 'What files are about' },
    history: {
        title: 'Files', none: 'No file has been brought for this company yet.', more: 'Show older files', name: 'File', about: 'About', holds: 'Holds', days: 'Days', rows: 'Rows', state: 'State', when: 'Brought', fresh: { one: '1 new', other: '{n} new' }, refused: { one: '1 left out', other: '{n} left out' },
    },
    reach: { of: { one: 'of 1 source has a file taken in', other: 'of {n} sources have a file taken in' }, noDays: 'Names no days: the day it was brought', today: 'Today', every: 'Every source' },
    next: { last: 'Last taken in', title: 'To be brought next', look: 'See what it holds' },
    tables: 'What tables say',
    templates: { title: 'Empty tables to fill in', note: 'Fill one in and bring it. Its columns are understood at once.', kind: 'Kind of table', get: 'Download' },
    shapes: {
        many: { one: '1 table, read without asking again', other: '{n} tables, read without asking again' },
        title: 'Tables that are understood', note: 'Files with these columns are read without asking again.', none: 'No table has been explained yet.', version: 'Version {n}', by: 'Confirmed by {name} on {day}', end: 'Ask again next time', endTitle: 'Ask about "{name}" again?', endBody: 'What was taken in by it stays. The next file with these columns has to be explained anew.', ended: 'It will be asked again.',
    },
    file: {
        working: { looking: 'The file is being looked through.', taking: 'The file is being taken in. You can leave this page.', undoing: 'The file is being taken back. You can leave this page.' },
        about: 'About', holds: 'Holds', format: 'Format', days: 'Days', account: 'Account ending in', brought: 'Brought', taken: 'Taken in', undone: 'Taken back', by: '{name}, {when}', keptUntil: 'If nobody takes it in, it is deleted at {when}.',
        notYours: 'You may see that this file was brought, but not what it holds.',
        findings: 'What was noticed', confirm: 'Confirm: ', stops: 'Has to be settled first', asks: 'Has to be confirmed', says: 'Good to know',
        because: 'Why it is taken in all the same', becauseHint: 'It is kept with the file.',
        rows: { read: 'Lines read', fresh: 'New', changed: 'Changed', same: 'Already there', older: 'Older than what stands', refused: 'Left out', gone: 'No longer valid' },
        statement: 'Statement', statements: 'Statements', opening: 'Opening balance', moved: 'Movements', closing: 'Closing balance', pending: { one: '1 still to come', other: '{n} still to come' }, fits: 'It adds up', fitsNot: 'It does not add up', fitsUnknown: 'Not checked',
        sample: 'The first lines, as they will be taken in', sampleHidden: 'People are never shown by name. The words of the bank need a right of their own.',
        refused: 'Lines that are left out', line: 'Line', why: 'Why', refusedMore: 'The first {n} of {all}.',
        take: 'Take it in', continue: 'Go on', letGo: 'Do not take it in', undo: 'Take it back', undoTitle: 'Take "{name}" back?', undoBody: 'Everything this file was the first to bring goes again. What another file says too stays, and so does what was only changed by it.', undoWhy: 'Why', undoneSaid: 'It is taken back.', takenSaid: 'It is taken in.', letGoSaid: 'It was not taken in, and the file is deleted.',
        accounts: 'Which account is meant', choose: 'Choose', accountEnding: 'Account ending in {hint}', unknownAccount: 'Account without a number',
        given: 'What the table does not say itself', lookAgain: 'Look again',
        nothing: 'Nothing to show here.',
    },
    shape: {
        title: 'What the columns mean', note: 'Say it once. The next file with the same columns is read by it.', kind: 'What a line is', name: 'Name for this table', nameHint: 'For example the bank or the supplier it comes from.',
        column: 'Column', stands: 'What stands there', means: 'Means', alsoMeans: 'and also', nothing: 'Not used', never: 'Never read: it holds numbers of cards or secrets.', number: 'Number of the line', numberOfAll: 'Number of the whole',
        in: '{name}, what came in', out: '{name}, what went out', days: 'How dates are written', amounts: 'How amounts are written', currency: 'Currency, where no column says it', choose: 'Choose…',
        words: 'What the words in "{column}" mean', others: 'Any other word', leaveOut: 'Leave the line out', always: 'The same for every line', headingsAt: 'Line with the names of the columns', again: 'Read it so', confirm: 'Confirm and look through', confirmed: 'It is confirmed.', missing: 'Still open', needed: 'needed', another: 'Add a meaning',
    },
};
