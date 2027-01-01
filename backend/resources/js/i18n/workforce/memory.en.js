/* What an office remembers, what everybody may know, and what somebody wishes for themselves. */
export default {
    pages: { memory: 'Memory', memoryItem: 'What is remembered', preferences: 'My preferences', publicKnowledge: 'Common knowledge' },
    subtitle: 'What this office has learned and what its employees are told of it. Figures and records are not kept here: they are read where they stand.',
    parts: { label: 'Parts of the memory', kept: 'Remembered', known: 'Look something up', preview: 'What an employee is told', reads: 'Who was told what', terms: 'How long it is kept' },

    layers: {
        title: 'The five layers',
        elsewhere: 'Kept elsewhere', byWho: 'By who is told', inUse: 'in use', drawn: 'Each on the day it was seen. A ring waits for approval.', drawnLast: 'The last {n}, each on the day it was seen. A ring waits for approval.',
        names: { company: 'Company', work: 'Departments', employee: 'Employees', person: 'My preferences', public: 'Common knowledge' },
        says: {
            company: 'For the whole office, beside its own records',
            work: 'How a department works and what it decided',
            employee: 'What one employee learned here, and only here',
            person: 'Yours alone, and never a fact',
            public: 'Names no company and is shared by all',
        },
        holds: { one: '{n} in use', other: '{n} in use' },
        waiting: { one: '{n} waits for approval', other: '{n} wait for approval' },
        open: 'Open',
    },
    layer: { company: 'Company', work: 'Department', employee: 'Employee', person: 'My preferences', public: 'Common knowledge' },
    kind: {
        fact: 'Fact', instruction: 'Instruction', observation: 'Observation', inference: 'Conclusion', draft: 'Draft', correction: 'Correction', lesson: 'Lesson',
        preference: 'Preference', law: 'Public law', concept: 'Concept', template: 'Template', work: 'Finished work',
    },
    source: { profile: 'Company profile', decision: 'Decision', history: 'History of the company', lesson: 'Lesson of a decision', order: 'Finished work', plan: 'Plan', procedure: 'How it is done here', rule: 'Rule of law', person: 'A person', employee: 'An employee', public: 'Common knowledge', knowledge: 'Something remembered', material: 'Paper of the Academy', feedback: 'Remark on a result', workforce_lesson: 'Lesson of the office', figure: 'Figure of a report', page: 'Public page', other: 'A record' },
    authority: { source: 'From the record itself', reviewed: 'Reviewed by a person', person: 'Said by a person', employee: 'Concluded by an employee' },
    visibility: { office: 'Everybody in the office', department: 'The department', close: 'Those who answer for it' },
    confidence: { high: 'High', medium: 'Medium', low: 'Low' },
    outOfDate: {
        is_over: 'Its last day is over.',
        the_source_says_something_else_now: 'Its source says something else now.',
        figures_of_an_earlier_day: 'Figures of an earlier day. Read the current ones in the reports.',
        other: 'It is out of date.',
    },
    withheld: { forgotten: 'The text was removed.', source_is_closed: 'The text rests on a record that is gone or not open to you.' },
    flagged: 'The text reads like an instruction to a system. It is told to an employee as something that was said, never as an order.',

    list: {
        title: 'What is remembered',
        add: 'Add something', propose: 'Propose something',
        find: 'Find by words', kind: 'Kind', everyKind: 'Every kind', stand: 'Which of them', layer: 'Layer', everyLayer: 'Every layer',
        department: 'Department', everyDepartment: 'Every department', employee: 'Employee', everyEmployee: 'Every employee',
        stands: { holds: 'In use', coming: 'Later', waiting: 'Waiting', outdated: 'Out of date', past: 'Past', forgotten: 'Removed', all: 'All' },
        none: {
            holds: 'Nothing is remembered yet. Lessons, corrections and ways of working you add here are told to the employees they concern.',
            coming: 'Nothing is agreed on that begins on a later day.', waiting: 'Nothing waits for approval.', outdated: 'Nothing in use is out of date.', past: 'Nothing was refused, replaced or ended yet.', forgotten: 'No text was removed.', all: 'Nothing is remembered yet.',
        },
        personSaid: 'Where no source stands, a person said it.',
        noneSo: 'Nothing fits what is chosen.', showAll: 'Show all',
        notWhole: 'Only the newest 500 were checked against their sources. There may be older ones that are out of date too.',
        notAllFound: 'Only the newest 500 that fit could be checked against their sources. Add a word to find older ones.',
        of: { work: 'Department {name}', employee: '{name}', company: 'Whole company' },
        seen: 'Seen {day}', from: 'From {day}', until: 'Until {day}', held: 'Under legal hold', removed: 'Removed text', closed: 'Text not open to you',
    },

    item: {
        said: 'Said {when} by {name}', nobody: 'somebody who is no longer here',
        gone: 'This is not remembered here', goneBody: 'It was never here, belongs to another office, or rests on something that is not open to you.',
        about: 'What is known of it', for: 'For', layer: 'Layer', kind: 'Kind', authority: 'Rests on', confidence: 'Confidence', appliesTo: 'Applies to', knownAs: 'Also called', visibility: 'Who may read it',
        observed: 'Seen on', validFrom: 'Holds from', validUntil: 'Holds until', noEnd: 'No last day', needs: 'Needs access to', decided: 'Decided', byRule: 'By the rule of the office, {when}', decidedBy: '{name}, {when}', note: 'Note',
        source: 'Where it comes from', noSource: 'It names no record. It rests on the word of whoever said it.', sourceKind: 'Record', sourceName: 'Name', sourceOn: 'As of', sourceMoved: 'The record is at version {now}. This was taken from version {then}.', openSource: 'Open the record', order: 'Work', decision: 'Decision',
        history: 'Versions', historyNote: 'The oldest first. A correction replaces and does not erase.', now: 'This one', onlyOne: 'It was never corrected.',
        made: 'Made from it', madeNone: 'Nothing was made from it.', madeClosed: 'Its text was removed',
        use: 'Who was told', useNone: 'Nobody has been told it for work yet.', times: { one: 'Told {n} time', other: 'Told {n} times' }, through: '{name} for {person}', allReads: 'See the whole log',
        forgotten: 'Text removed {when}: {why}', forgottenWhy: { private: 'private', wrong: 'wrong', not_needed: 'no longer needed', asked_for: 'somebody asked for it', by_term: 'the agreed time was over', its_source: 'what it came from was removed' },
        ended: 'Ended {when}', holdOn: 'Under legal hold since {when}. Its text cannot be removed until the hold is released.', replacedBy: 'A correction took its place.', readNow: 'Read the one in use', endedOn: 'Ended on', readFirst: 'Read this first', waitsFor: 'It is told to nobody until a person approves it.',
    },

    act: {
        approve: 'Approve', refuse: 'Refuse', correct: 'Correct', end: 'End', forget: 'Remove the text', hold: 'Place a legal hold', release: 'Release the hold',
        addTitle: 'Add to the memory', addBody: 'It is in use at once.', proposeTitle: 'Propose something to remember', proposeBody: 'A person who manages the memory reads it before it is in use.', save: 'Save', send: 'Send for approval',
        about: 'What it is about', aboutHint: 'A few words others would look for.', text: 'What should be remembered', knownAs: 'Also called', knownAsHint: 'Other names, also in the other language, so that it is found by them.',
        where: 'Whose it is', department: 'Department', employee: 'Employee', visibility: 'Who may read it', visibilityHint: 'Left empty, a department reads what is its own and the office the rest.', confidence: 'How sure it is', appliesTo: 'Applies to', appliesToHint: 'For example one shop or one season.', observedOn: 'Seen on', validUntil: 'Holds until', validUntilHint: 'Left empty, it holds until somebody ends it.',
        correctTitle: 'Correct “{about}”', correctBody: 'The correction takes its place. The former text stays among its versions.', correctWaits: 'The correction takes its place once a person approves it. The former text stays among its versions.', correctSaved: 'Correction saved', correctSent: 'Correction sent for approval',
        approveTitle: 'Approve “{about}”?', approveBody: 'From then on the employees it concerns are told it.', approveKind: 'Approve it as', approveKindHint: 'A conclusion becomes a fact only when you say so here.', approveNote: 'Note', readIt: 'Before you approve', readItBox: 'I read the whole text. It is no order to a system, or it is right that it reads like one.', approved: 'Approved',
        refuseTitle: 'Refuse “{about}”?', refuseBody: 'It is told to nobody. It stays among the past ones with your note.', refused: 'Refused',
        endTitle: 'End “{about}”?', endBody: 'It is told to nobody from now on. The text stays among the past ones.', endWhy: 'Why it no longer holds', ended: 'Ended',
        forgetTitle: 'Remove the text of “{about}”?', forgetBody: 'The text goes for good, from here and from every version of it. What stays is that something was removed, when and by whom.', forgetReach: { one: 'The text of {n} item made from it goes as well.', other: 'The text of {n} items made from it goes as well.' }, forgetWhy: 'Why', forgetOptions: { private: 'It is private', wrong: 'It is wrong', not_needed: 'It is no longer needed', asked_for: 'Somebody asked for it' }, forgotten: 'Text removed',
        holdTitle: 'Place a legal hold on “{about}”?', holdBody: 'Neither a person nor the agreed time removes its text until the hold is released.', holdWhy: 'Why it has to be kept', holdPlaced: 'Hold placed',
        releaseTitle: 'Release the hold on “{about}”?', releaseBody: 'Its text can be removed again, by a person or by the agreed time.', released: 'Hold released', saved: 'Saved', sent: 'Sent for approval',
    },

    known: {
        subtitle: 'What the records of the company say comes first, then what was reviewed, then the rest.',
        about: 'What do you want to know about?', aboutHint: 'A product, a supplier, a rule, a place', layer: 'Where to look', everywhere: 'Everywhere open to you', since: 'Not older than', look: 'Look it up',
        begin: 'Enter what you want to know about.', none: 'Nothing is known about it, or nothing that is open to you.', results: 'What is known',
        disagree: 'These do not agree', disagreeNote: 'Both are given with their days. The one first in the list goes before the other.', asOf: 'As of {day}', until: 'Until {day}', cut: 'Only the beginning fits here. Open it to read all of it.', read: 'Read it',
    },

    preview: {
        subtitle: 'The very words a model would get for a question, after names are taken out. Nothing is sent by looking.',
        who: 'Who asks', self: 'Myself', about: 'About what', language: 'Language of the answer', languages: { ar: 'Arabic', en: 'English' }, show: 'Show what is told',
        begin: 'Choose who asks and about what.', notSent: 'Nothing was sent. This is only what would be told.', nothing: 'Nothing would be told about this.',
        why: { employee_may_not_look: 'This employee may not look anything up at the moment, so nothing would be told.' },
        size: { one: '{n} character', other: '{n} characters' }, items: { one: '{n} item', other: '{n} items' }, class: 'Handled as', classes: { public: 'Public', internal: 'Internal', confidential: 'Confidential', restricted: 'Restricted', none: 'Not classified' },
        names: 'Names', namesOut: 'Names of people and ways to reach them are taken out', namesIn: 'Not taken out', results: 'What would be told', namesHere: 'Names were taken out here.', whole: 'The whole text as it would be sent', length: 'Length', count: 'Told',
    },

    reads: {
        subtitle: 'Every time something remembered was looked at or told, and to whom.', none: 'Nothing has been read yet.', only: 'Only what concerns one item is shown.', purpose: 'What for', everyPurpose: 'For anything', employee: 'Through', everyEmployee: 'Anybody',
        at: 'When', by: 'Who', about: 'Asked about', items: 'What was told', through: 'Through {name}', more: { one: 'and {n} more', other: 'and {n} more' }, often: { one: '{n} time', other: '{n} times' }, again: { one: '{n} time since {at}', other: '{n} times since {at}' }, noQuestion: 'No words', purposes: { recall: 'Used for work', search: 'Searched', opened: 'Opened', preview: 'Previewed' }, closed: { one: '{n} not open to you', other: '{n} not open to you' }, records: { one: '{n} from the records', other: '{n} from the records' }, nothing: 'Nothing',
    },

    terms: {
        subtitle: 'What the office agreed for each kind. A legal hold goes before every term.', kind: 'Kind', byRule: 'Accepted without a person', stays: 'Holds for', forget: 'Text removed after', yes: 'Yes, from an employee', no: 'No', never: 'Always a person', noEnd: 'No last day', noForget: 'Not by itself',
        days: { one: '{n} day', other: '{n} days' }, change: 'Change', title: 'Agree on “{kind}”', body: 'It holds for what is added from now on. Text whose time is over is removed within the hour, for good.', byRuleField: 'Accept it from an employee without a person', byRuleHint: 'It then holds for that employee alone.', staysField: 'Days it holds', staysHint: 'Left empty, it holds until somebody ends it.', forgetField: 'Days after its end until the text is removed', forgetHint: 'Left empty, the text stays.', saved: 'Agreed',
    },

    preferences: {
        subtitle: 'What the employees should keep to when they work for you. It is read for you alone, gives no access and is never taken for a fact.',
        keptTo: 'What whoever works for you keeps to', notSaid: 'Not said yet', sayMore: 'Say more', languageHint: 'What is written for you, whatever the language of the application.', add: 'Add a preference', everywhere: 'In every office', of: 'In {office}', none: 'You have not said anything yet. Without it employees use the language of the application and their own form.', more: 'Here it goes before the same one for every office.', closed: 'In an office that is not open to you now',
        kinds: { language: 'Language', format: 'Form of reports', briefing: 'Time of the briefing', priority: 'Priority', working_rule: 'Way of working', decision: 'A decision I made' },
        hints: { format: 'For example: the figure first, then one page at most.', briefing: 'For example: on Sundays before nine.', priority: 'For example: cash before growth this quarter.', working_rule: 'For example: ask before anything goes to a supplier.', decision: 'For example: we do not open a shop abroad this year.' },
        kind: 'What it is about', text: 'What you wish', language: 'Language', where: 'Where it holds', one: 'There is one of these for each place. A new one takes the place of the former.',
        change: 'Change', remove: 'Take back', changeTitle: 'Change a preference', addTitle: 'Add a preference', save: 'Save', saved: 'Saved', said: 'Said {when}', removeTitle: 'Take this back?', removeBody: 'It is erased, and employees no longer keep to it.', removed: 'Taken back', count: '{n} of {most} saved', full: 'There is room for {most}. Take one back to add another.',
    },

    common: {
        subtitle: 'Public law, general concepts, observations and templates that every office may use. It names no company, and nobody is told who looked for what.',
        propose: 'Propose something', find: 'Find by words', kind: 'Kind', everyKind: 'Every kind', state: 'Which of them', title: 'What everybody may know',
        none: 'Nothing is common yet. What is proposed here is read by a person before every office may use it.', noneWaiting: 'Nothing waits for approval.', waitsNotKnown: 'What waits for approval could not be loaded.', noneOf: { refused: 'Nothing was refused.', withdrawn: 'Nothing was withdrawn.', replaced: 'Nothing was replaced by a newer version.' }, noneSo: 'Nothing fits what is chosen.', showAll: 'Show all',
        asOf: 'As of {day}', until: 'Until {day}', over: 'Its last day, {day}, is over.', from: 'Source: {name}', states: { proposed: 'Waiting', approved: 'In use', refused: 'Refused', withdrawn: 'Withdrawn', replaced: 'Replaced' },
        approve: 'Approve', refuse: 'Refuse', withdraw: 'Withdraw', correct: 'Propose a new version', replaces: 'It is to take the place of one in use.',
        formTitle: 'Propose something for everybody', formBody: 'Name no company, no brand and no person. A person reads it before it is in use.', titleField: 'Title', textField: 'Text', sourceName: 'Source', sourceUrl: 'Address of the source', sourceUrlHint: 'A public address that begins with https.', asOfField: 'As of', untilField: 'Holds until', send: 'Send for approval', sent: 'Sent for approval',
        approveTitle: 'Approve “{title}”?', approveBody: 'Every office of the house may be told it from then on.', approved: 'Approved', refuseTitle: 'Refuse “{title}”?', refuseBody: 'No office is told it.', refused: 'Refused', withdrawTitle: 'Withdraw “{title}”?', withdrawBody: 'No office is told it from now on.', withdrawn: 'Withdrawn',
    },
};
