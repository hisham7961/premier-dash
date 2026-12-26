/* Who works in an office: the tree of it, its AI employees, its colleagues, and the work in one's own hands. */
export default {
    pages: { organisation: 'Organisation', employees: 'AI employees', employee: 'AI employee', people: 'Colleagues', person: 'Colleague', myWork: 'My work' },

    organisation: {
        subtitle: 'Who works for whom, who reviews whom, and which places nobody has.',
        view: 'How it is shown', lines: 'By manager', departments: 'By department',
        tree: 'Who works for whom', empty: 'Nobody works in this office yet.',
        team: { one: '{n} under them', other: '{n} under them' }, show: 'Show the team of {name}', hide: 'Hide the team of {name}',
        reviewedBy: 'Reviewed by', gone: 'No longer reaches this office', left: 'Their last day here is over', owner: 'Owner', byDepartment: 'By the department', officer: 'Officer',
        noDepartment: 'Without a department', nobodyHere: 'Nobody works in this department yet.', leads: 'Leads', managedBy: 'Managed by',
        move: 'Move {name}', moveShort: 'Move',
        gaps: 'Places to fill', gapsNone: 'Every place has somebody.',
        gap: {
            nobody_leads: 'Nobody leads {department}', nobody_works_there: 'Nobody works in {department}', manager_is_gone: 'The manager of {who} is no longer in this office', reviewer_is_gone: 'The reviewer of {who} is no longer in this office',
            nobody_answers: 'Nobody answers for {who}', nobody_reviews: 'Nobody reviews {who}', officer_without_a_place_legal: 'The law officer works for this company and has no place here', officer_without_a_place_strategy: 'The strategy officer works for this company and has no place here',
        },
        fill: 'Fill',
        former: 'Worked here before', formerNone: 'Nobody has left yet.', formerDays: '{from} to {until}', formerUntil: 'Until {until}', formerMore: 'The latest {n} of {of}.',
    },
    department: {
        title: 'Departments', add: 'Add a department', change: 'Change', close: 'Close', reopen: 'Open again', none: 'This office has no departments. Everybody stands under a manager or the owner.',
        addTitle: 'Add a department', known: 'Usual departments', knownHint: 'They come with the roles that belong to them. For another one, choose none and write its name.', changeTitle: 'Change {name}', name: 'Name', under: 'Part of', lead: 'Led by', manager: 'Managed by', managerHint: 'A colleague who stands over it.', save: 'Save', saved: 'Saved',
        closeTitle: 'Close {name}?', closeBody: 'Whoever still works in it goes to the department you name.', closeAct: 'Close', closed: 'Closed', successor: 'Who works in it goes to', reopened: 'Opened again',
        counts: '{employees}, {people}', employees: { one: '{n} AI employee', other: '{n} AI employees' }, people: { one: '{n} colleague', other: '{n} colleagues' }, isClosed: 'Closed since {day}', noLead: 'Nobody leads it',
    },

    employees: {
        subtitle: 'Who works here by itself, for whom, and how far it may go.', find: 'Name or title', state: 'Standing', anyState: 'Any standing', none: 'No AI employee works here yet.',
        name: 'Employee', department: 'Department', manager: 'Manager', level: 'Level', stands: 'Standing', since: 'Since', studio: 'Take in an employee', organisation: 'Organisation', held: 'Not at work today',
    },
    employee: {
        gone: 'This employee is not here', goneBody: 'It does not work in this office, or its number is another one.',
        give: 'Give work', more: 'Other changes', rename: 'Change name or title', look: 'Its look',
        act: { place: 'Move', promotion: 'Promote', suspended: 'Pause', retired: 'Retire', active: 'Bring back', limited: 'Bring back with limits', draft: 'Bring back as a draft', transfer: 'End its work here and move it to another company', testing: 'Hand in for its tests', in_review: 'Hand in for approval' },
        renameTitle: 'Change the name or title', renameBody: 'It is called so everywhere in this office.', nameField: 'Name', title: 'Title', reason: 'Reason', save: 'Save', saved: 'Saved',
        about: 'About', department: 'Department', manager: 'Manager', reviewer: 'Reviewer', responsible: 'Answers for it', role: 'Role', days: 'Works', from: 'from {day}', until: 'until {day}', nextTurn: 'Works by itself next', leads: 'Leads', manages: 'Manages', reviews: 'Reviews',
        shared: 'Works in several offices. Its place, work and memory are each office’s own.', assistantOf: 'Assistant of', heldBack: 'Not at work today',
        duties: 'What it does', goals: 'What it is measured by',
        work: 'Work in hand', workNone: 'Nothing is in its hands.', workAll: 'All its work', results: 'Results', resultsNone: 'No result yet.', resultsAll: 'All its results', closedWork: 'Not open to you',
        skills: 'Skills', skillsNone: 'It has no skills yet.', ready: 'Ready', notReady: 'Not ready',
        limits: 'Level and limits', version: 'Terms', approvedBy: 'Approved by {name} on {day}', openVersion: 'Version {n} is on its way', noTerms: 'No terms hold for it yet, so it does no work.', model: 'Model it works with', models: { none: 'None: fixed steps only', thrifty: 'The least costly that will do', balanced: 'By what each step asks for', careful: 'The most careful there is' }, escalate: 'Turns to',
        limit: { at_once: 'Work at once', depth: 'Levels it may hand down', children: 'Parts of one piece of work', attempts: 'Attempts', seconds: 'Minutes for one run', pages: 'Public pages for one piece', tokens: 'Tokens for one piece' },
        budget: { run: 'Money for one run', day: 'Money a day', month: 'Money a month' }, noMoney: 'It may not spend anything.',
        toManager: 'Its manager', toResponsible: 'Whoever answers for it', toReviewer: 'Its reviewer', governance: 'What it may do is settled in Governance',
        memory: 'What it learned here', memoryNone: 'It has learned nothing here yet.', memoryAll: 'All it remembers',
        performance: 'Performance', performanceAll: 'Performance in full', performanceNone: 'Not enough has been reviewed to say how it does.', unknown: 'Not known yet',
        history: 'History', historyNone: 'Nothing has happened yet.', earlier: 'Earlier',
        parts: 'Parts of the page', part: { now: 'Now', terms: 'Skills and limits', talk: 'Talk', learned: 'Memory and performance', history: 'History' },
    },
    officer: {
        title: 'As an officer', body: 'Its mandate, its pause and its approvals stand in its own center. This is what that center says.',
        closed: 'This center is not open to you.', open: 'Open in its center', state: 'Now', mandate: 'Mandate', given: 'Given by {name}', since: 'since {day}', until: 'until {day}', none: 'No mandate stands', pause: 'Paused until {day}', pausedOpen: 'Paused',
        next: 'Next turn', waiting: 'Waits for a yes', waitingNone: 'Nothing waits', runs: 'Last runs', runsNone: 'It has not worked yet.', run: 'Run of {day}',
        states: {
            no_leave: 'Has no mandate', mandate_ended: 'Its mandate ended', at_work: 'At work', never_worked: 'Has not worked yet', rests_until_due: 'Rests until its next turn',
            paused: 'Paused', stopped: 'Stopped', unknown: 'Not known',
        },
        ran: { open: 'Under way', ended: 'Finished', running: 'Under way', finished: 'Finished', incomplete: 'Finished in part', stopped: 'Stopped', failed: 'Failed', refused: 'Refused', unknown: 'Not known' },
    },

    people: {
        subtitle: 'People of the company with a part in this office. How they stand is what they said themselves.', none: 'Nobody has been taken in as a colleague yet.', takeIn: 'Take in a colleague',
        takeInTitle: 'Take in a colleague', takeInBody: 'Whoever already reaches this office can have a part in it. No account is made and nobody is invited.', nobodyLeft: 'Everybody who reaches this office is a colleague already.',
        person: 'Person', part: 'Part', title: 'Title', department: 'Department', manager: 'Manager', from: 'From', until: 'Until', take: 'Take in', taken: 'Taken in',
        name: 'Colleague', stands: 'Standing', notSaid: 'Has not said', former: 'Worked here before', past: 'Show who left', change: 'Change',
    },
    parts: { manager: 'Manager', reviewer: 'Reviewer', member: 'Member', expert: 'Expert' },
    standing: { available: 'Available', busy: 'Busy', away: 'Away', off: 'Not working', until: 'until {when}', saidAt: 'Said {when}' },
    person: {
        gone: 'This colleague is not here', goneBody: 'They have no part in this office, or it is not open to you.', noColleague: 'Reaches this office and has no part in it yet.', lost: 'No longer reaches this office. Their work waits to be handed over.', leftOn: 'Worked here until {day}.', beginsOn: 'Begins on {day}.', stillTheirs: 'Something is still theirs and waits for somebody to take it over.',
        stand: 'Say how you stand', standBody: 'Only you say this. Nothing is measured or guessed.', standField: 'I am', untilField: 'Until', say: 'Say so', said: 'Said',
        change: 'Change their place', changed: 'Changed', leave: 'Leaves the office', leaveTitle: '{name} leaves the office', leaveBody: 'Their work and what they answer for go to somebody first. An assistant of their own ends with them. Their record stays.', leaveAct: 'Let them leave', left: 'Left the office',
        handOver: 'Hand over their work', handTitle: 'Hand over the work of {name}', handBody: 'What runs comes to a safe place first.', to: 'Who has it from now on', answers: 'Who answers for it from now on', reviewsIt: 'Who reviews from now on what they were to review', done: 'What is done so far', open: 'What is open', handAct: 'Hand over', handed: 'Handed over', leftOver: 'This stayed', reason: 'Reason',
        about: 'Place in the office', reaches: 'Reaches the office', department: 'Department', manager: 'Manager', part: 'Part', days: 'In the office', isOwner: 'Owner',
        work: 'Work in hand', workNone: 'Nothing is in their hands.', workAll: 'All their work', answersFor: 'Answers for', assistants: 'Works for them alone', manages: 'Manages', reviews: 'Reviews', departments: 'Leads departments', nothing: 'Nobody and nothing',
        answered: { one: 'Answers for {n} open piece of work.', other: 'Answers for {n} open pieces of work.' },
        approve: 'What they may approve', approveYou: 'What you may approve', may: 'May', mayNot: 'May not', without: 'Needs the permission “{name}”', outside: 'Does not reach this office',
    },
    approve: {
        workforce_version_approve: 'Terms of an employee', workforce_work_approve: 'A step of a piece of work', workforce_plan_start: 'The start of a plan of work', workforce_deliverable_accept: 'A sensitive result',
        workforce_budget_raise: 'More money for the workforce', workforce_grant_give: 'A permission lent for a time', workforce_lesson_adopt: 'A lesson for every employee', other: 'Another request',
    },

    mine: {
        subtitle: 'What was given to you in your offices and what waits for your word. Tasks of law and strategy stand on the page of work.', none: 'Nothing waits for you.', group: { asks_you: 'Nobody asks you anything.', to_review: 'Nothing is there to be reviewed.', yours: 'Nothing is in your hands.', declined: 'Nothing was declined.', stands_still: 'Nothing stands still.' },
        accepted: 'Accepted {when}', office: 'Office', more: 'Show {n}', of: '{n} of {of}', open: 'Open it',
    },
    act: {
        accept: 'Accept', decline: 'Decline', ask_back: 'Ask back', answer: 'Answer', attach: 'Add evidence', done_outside: 'Done outside', finish: 'Finish', reassign: 'Give to another', close: 'Close', more: 'Other steps',
        accepted: 'Accepted', declineTitle: 'Decline “{title}”', declineBody: 'Whoever gave it is told and gives it to somebody else.', why: 'Why not', declined: 'Declined',
        askTitle: 'Ask about “{title}”', askBody: 'It waits until you have an answer.', question: 'What do you want to know?', asked: 'Asked',
        answerTitle: 'Answer “{title}”', answerField: 'Your answer', answered: 'Answered',
        attachTitle: 'Add evidence to “{title}”', attachBody: 'It stands beside the work. Nothing else changes.', says: 'What it shows', reference: 'Where it can be seen', referenceHint: 'A number of a receipt or letter, a place, an address of a page.', document: 'A paper of the company', documentHint: 'Search by its title.', on: 'The day it happened', attached: 'Added',
        outsideTitle: '“{title}” was done outside', outsideBody: 'You say it with your name. It is closed as done, with what shows it.', what: 'What was done', outsideDone: 'Closed as done',
        finishTitle: 'Finish “{title}”', finishBody: 'Where somebody reviews it, it goes to them first.', note: 'What came out', finished: 'Finished',
        reassignTitle: 'Give “{title}” to another', to: 'Who takes it over', done: 'What is done so far', reassigned: 'Given on', closeTitle: 'Close “{title}”?', closed: 'Closed',
    },
};
