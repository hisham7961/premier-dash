/* The Chief of Staff: a request in one's own words, the plan it becomes, the projects and one of them. */
export default {
    pages: { ask: 'Chief of Staff', projects: 'Projects', project: 'A project' },
    ask: {
        subtitle: 'Write what you want to know or decide. You see the plan before anything begins.',
        what: 'What do you need?', hint: 'In your own words, in Arabic or English.', send: 'Show the plan', again: 'Show the plan again', missing: 'Write what you need first.',
        examples: 'For example', ways: 'What can be asked for', waysSay: 'Each comes with its steps, who does them and what it ends in.', use: 'Ask for this', takes: 'It needs to know',
        example: { launch: 'Assess launching a hair care brand in Saudi Arabia', cash: 'Will we be short of cash in the next two months?', order: 'What should we order again, and from whom?' },
        endsIn: 'It ends in', doesNotFit: 'Does not fit what this company does', notYours: 'You can read plans and projects here. Asking for work takes the permission to give work.',
        changed: 'The request changed after this plan was made.', model: 'Try with an AI model', modelSays: 'The plan was made by rules. A model may read the request once more, and its proposal passes the same checks.',
        byModel: 'Read by the model {model}', afresh: 'Read it afresh', failed: 'The ways of working could not be read.',
    },
    understood: {
        title: 'What was understood', purpose: 'What is wanted', period: 'Period', decides: 'The decision', outside: 'Asked for, and it will not happen', correct: 'Correct it', correctBody: 'The plan is made again from what you say here.',
        by: 'How it was planned', playbook: 'Way of working', byPeriod: { from: 'From', to: 'Until' }, between: 'From {from} to {to}',
        takes: { subject: 'Subject', country: 'Country', countries: 'Countries', document: 'Document', company: 'Company', companies: 'Companies', period: 'Period' },
    },
    question: { title: 'One question first', send: 'Answer', other: 'Another country', missing: 'Choose or write an answer.' },
    plan: {
        title: 'The plan', graph: 'What waits for what', now: 'Begins at once', then: 'After that', alone: 'Also at once, and nothing waits for it', last: 'At the end', joined: 'One result', joinedBy: '{name} puts the parts together.', joinedByNobody: 'The parts are put together.',
        after: 'Waits for: {names}', reviewer: 'Looked at by {name}', nobody: 'Nobody has the role {role}', mayMiss: 'The rest goes on without it', result: 'Open its result', kept: 'Done under an earlier plan and still right',
        ended: 'Done {when}', began: 'Began {when}', tries: { one: '{n} attempt', other: '{n} attempts' }, risk: { moderate: 'Raised risk', sensitive: 'Sensitive' },
        cannot: 'It cannot begin like this', noSteps: 'There are no steps yet.',
        parts: { one: '{n} part', other: '{n} parts' }, people: { one: '{n} person or employee', other: '{n} people or employees' },
    },
    missing: {
        title: 'What is missing', none: 'Nothing is missing. Every part has somebody who does it.', needed: 'The plan cannot begin without this part.', goesOn: 'The plan goes on without this part, and the result says so.',
        give: 'Give it to {name}', all: 'Give each to who could do it instead', without: 'Leave it out', nobody: 'Nobody else here could do it.', hire: 'See the employees',
    },
    terms: {
        title: 'Cost and limits', cost: 'What it may cost', limits: 'Limits', most: 'At most {steps} parts, {at_once} at the same time, {attempts} attempts for each.', minutes: { one: 'An attempt ends after {n} minute at the latest.', other: 'An attempt ends after {n} minutes at the latest.' },
        willNot: 'What it will not do',
    },
    keep: {
        title: 'Ask for this work', says: 'It is kept as a project. Nothing begins before the plan is approved.', send: 'Send the request', kept: 'It is a project now.', stoodThere: 'You asked for this already. This is the project.',
        more: 'Name, days and who answers for it', moreSays: 'All of it can wait.', name: 'Name', due: 'Needed by', look: 'Look at the outcome on', lookHint: 'On that day you are asked whether it came true.', expected: 'What you expect to come of it',
        responsible: 'Who answers for it', responsibleHint: 'You do, if you choose nobody.', priority: 'Priority', begins: 'Begin without asking me if every step is routine',
    },
    list: {
        subtitle: 'What was asked of the Chief of Staff, and how far it is. What comes first stands first.', ask: 'Ask for something', find: 'Find a project', which: 'Which projects', open: 'Open', over: 'Over', all: 'All', state: 'How it stands', anyState: 'However it stands',
        mine: 'Only mine', none: 'Nothing was asked of the Chief of Staff yet.', noneSays: 'Write what you want to know or decide, and it becomes a plan with people, limits and a result.', nothing: 'No project fits what is chosen here.', showAll: 'Show all projects',
        because: 'Why here:', due: 'Needed by {day}', without: { one: '{n} part left out', other: '{n} parts left out' }, noPlan: 'No plan is in force yet', title: 'Projects',
    },
    project: {
        notThere: 'This project is not here', notThereBody: 'It belongs to another office, or it is not open to you.', stands: 'Where it stands', graph: 'Who does what', result: 'The joined result', noResult: 'The result comes when the parts are done.',
        closed: 'A result was made. It rests on records that are not open to you.', openResult: 'Open the whole result', another: 'A new version waits for a word', anotherSays: 'The work goes on by version {n} until this one is approved.',
        first: 'The plan that waits for approval', asks: 'It cannot be planned yet', led: 'What it led to', about: 'What was asked', trail: 'What happened', versions: 'Versions of the plan', version: 'Version {n}', see: 'Read it', older: 'Version {n} of the plan', failedVersion: 'This version could not be read.',
        request: 'In your words', requestOf: 'In the words of who asked', expected: 'Expected of it', due: 'Needed by', look: 'Outcome looked at on', asked: 'Asked by', from: 'Came from', fromHeard: 'Something this office heard of', responsible: 'Answers for it', chief: 'Chief of Staff', at: 'Asked on', priority: 'Priority', risk: 'Risk', note: 'Note',
        toBoard: 'Open it on the decision board', toApproval: 'Open the approval', liesBoard: 'The decision is taken on the decision board, and this page follows it.', liesApproval: 'The decision is taken with the approval, and this page follows it.',
        led_order: 'Work: number {n}', led_board: 'Decision board: number {n}', led_approval: 'Approval: number {n}', verdict: 'Decided', outcome: 'What came of it', by: '{name}, {when}', acceptedBy: { person: 'Approved by {name}', policy: 'Began by itself, every step is routine', approval: 'Approved by {name} on request' }, notAccepted: 'Not approved', because: 'Why: {why}', planned: 'By {name}',
        waits: { proposed: 'It waits for somebody who may approve plans.', planning: 'It waits for an answer.', to_decide: 'The result is there and somebody has to decide.', stuck: 'Open the part that is held up, or go on without it.' }, lookNow: 'The day to look at the outcome is here.',
    },
    acts: {
        label: 'What can be done', accept: 'Approve and begin', acceptNew: 'Approve version {n}', acceptNewBody: 'From now on the work goes by this version. What is done and still fits is kept.', acceptTitle: 'Approve version {n} of the plan', acceptBody: 'The parts are given to those named in it and the first begin at once.', accepted: 'The plan is approved and the work begins.',
        ask_for_yes: 'Ask for approval', askBody: 'Whoever may approve plans here sees the request among the approvals.', asked: 'The approval was asked for.', refuse: 'Refuse the plan', refused: 'The plan was refused.',
        change: 'Change the plan', changeBody: 'It becomes a new version. What is done and still fits is kept, and what runs goes on until the new version is approved.', changed: 'A new version is there.', nothing: 'Change something first.',
        request: 'What is asked for', leaveOut: 'Parts to leave out', who: 'Give a part to somebody else', whoAdd: 'Another part', part: 'Part', to: 'Who does it', add: 'Parts to add', addOne: 'Another part', method: 'Kind of work', partName: 'Name of the part', because: 'Why it is changed',
        without: 'Go on without a part', withoutBody: 'The rest goes on, and the result says what is missing.', withoutDone: 'It goes on without that part.', why: 'Why',
        decide_yes: 'Accept the result', decide_no: 'Do not accept it', yesBody: 'What you write under next steps becomes work on the board.', next: 'Next steps', nextAdd: 'Another step', nextTitle: 'What is to be done', nextTo: 'Who does it', nextDue: 'Needed by', note: 'Note', decidedYes: 'The result is accepted.', decidedNo: 'The result was not accepted.', noWhy: 'What is wrong with it',
        outcome: 'Say what came of it', outcomeWhat: 'Did it come true?', outcomeDone: 'The outcome is kept.', cancel: 'Call it off', cancelBody: 'What is still open ends. What was done is kept.', cancelled: 'The project was called off.',
        outcomes: { came_true: 'Yes', partly: 'In part', did_not: 'No', cannot_say: 'It cannot be said' },
    },
};
