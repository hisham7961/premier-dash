/* The control tower, the day, the schedules, what was heard of and the health of an office. */
export default {
    pages: { tower: 'Control tower', count: 'What is counted', day: 'The day', schedules: 'Schedules', schedule: 'Schedule', health: 'Health' },
    tower: {
        work: 'Open work now', openWork: 'All open work', way: 'Where the work stands', standing: 'Who stands here now',
        station: { work: { queued: 'Queued', waiting: 'Waits for other work', running: 'Under way', needs_answer: 'Waits for an answer', needs_approval: 'Waits for approval', in_review: 'In review', stuck: 'Stuck', done_today: 'Finished today' } },
        fleet: 'The fleet now', open: 'Open the list', subtitle: 'What is so in this office at this moment.', counted: 'Counted {when}. Each number opens the list it was counted from.',
        wrong: 'Is anything wrong?', nothingWrong: 'Nothing is stuck, late or missed.', yours: 'Waits for you', nothingYours: 'Nothing waits for you.', others: 'Waits for somebody',
        done: 'Finished today', nothingDone: 'Nothing was finished yet today.', withResult: { one: '{n} of them with a result that passed its checks', other: '{n} of them with a result that passed their checks' }, toDay: 'The whole day',
        now: 'Beside this, now', next: 'What comes next', noNext: 'No schedule is on.', allTimes: 'All times', rests: 'What this rests on',
        books: 'Books last read', oldest: '{when}, by the source read longest ago', cost: 'Cost today', costParts: 'Charged {actual}, estimated {estimated}, held {held}', unmeasured: { one: '{n} call has no cost yet', other: '{n} calls have no cost yet' },
        models: 'AI models', research: 'Research', health: 'Health of this office',
        model: { closed: 'They answer.', failing: { one: 'The last call failed. They are still asked.', other: 'The last {n} calls failed. They are still asked.' }, open: 'They do not answer and are left in peace for a while. Results are worked out from records.', off: 'None is connected. Results are worked out from records.', unknown: 'Not known' },
        researchOn: 'On', researchOff: 'Paused: {names}', group: { projects: 'Projects', quality: 'Quality' },
    },
    /* The towers of all offices of a reader beside each other. */
    beside: {
        which: 'Which offices', one: 'This office', all: 'All my offices',
        subtitle: 'The towers of your offices beside each other, each as it stands at this moment.',
        counted: 'Counted {when}. Each number opens its own list in its own office. A day begins and ends by the clock of its office, so nothing is added up over two of them.',
        office: 'Office', wrong: 'Is anything wrong?', yours: 'Waits', now: 'Now and today', cost: 'Cost today', group: 'Office of a group',
        nothingWrong: 'Nothing wrong', nothingYours: 'Nothing', notKnown: 'Not known', none: 'No office is open to you now.',
        held: { office: { pause: 'Paused', stop: 'Stopped' }, everything: { pause: 'All offices are paused', stop: 'All offices are stopped' } },
    },
    counts: {
        groups: { employees: 'AI employees', work: 'Work', projects: 'Projects', schedules: 'Schedules', quality: 'Reviews', approvals: 'Approvals' },
        employees: { at_work: 'at work', busy: 'busy', free: 'free', suspended: 'paused', being_prepared: 'being prepared' },
        work: {
            open: 'open', running: 'under way', queued: 'queued', waiting: 'waiting for other work', needs_answer: 'questions to answer', needs_approval: 'needing an approval', in_review: 'in review', stuck: 'stuck', late: 'late', at_risk: 'due within a day and not begun',
            critical: 'urgent', high: 'high priority', done_today: 'finished today', done_with_a_result: 'finished with a checked result', failed_today: 'failed today',
        },
        projects: { open: 'open', stuck: 'projects held up', to_decide: 'projects waiting for a decision', late: 'projects late', finished_today: 'projects finished today' },
        schedules: { today: 'still to come today', missed: 'schedules that missed their time', due_and_waiting: 'schedules due and not begun', paused: 'paused', proposed: 'proposed schedules', stopped: 'schedules stopped' },
        quality: { waiting: 'waiting for a look', for_you: 'results for you to review', waiting_long: 'reviews waiting for more than a day', given_today: 'reviewed today', sent_back_today: 'sent back today' },
        approvals: { for_you: 'requests for you to decide' },
        /* Beside its number, where the words are a thing that is counted and bend with it. */
        said: {
            work: {
                needs_answer: { one: 'question to answer', other: 'questions to answer' },
                needs_approval: { one: 'needing an approval', other: 'needing an approval' },
            },
            projects: {
                stuck: { one: 'project held up', other: 'projects held up' },
                to_decide: { one: 'project waiting for a decision', other: 'projects waiting for a decision' },
                late: { one: 'project late', other: 'projects late' },
            },
            schedules: {
                missed: { one: 'schedule that missed its time', other: 'schedules that missed their time' },
                due_and_waiting: { one: 'schedule due and not begun', other: 'schedules due and not begun' },
                proposed: { one: 'proposed schedule', other: 'proposed schedules' },
                stopped: { one: 'schedule stopped', other: 'schedules stopped' },
            },
            quality: {
                for_you: { one: 'result for you to review', other: 'results for you to review' },
                waiting_long: { one: 'review waiting for more than a day', other: 'reviews waiting for more than a day' },
            },
            approvals: {
                for_you: { one: 'request for you to decide', other: 'requests for you to decide' },
            },
        },
    },
    /* How each number is worked out, over its list. */
    how: {
        employees: { at_work: 'Active employees of this office, those with limits included.', busy: 'Employees with work under way.', free: 'Active employees without work under way.', suspended: 'Employees that take nothing on until somebody brings them back.', being_prepared: 'Drafts, and employees that are tested, reviewed or approved and not at work yet.' },
        work: {
            open: 'Work that is neither finished nor called off.', running: 'Work a run is busy with.', queued: 'Work that waits for its turn, or to be tried again.', waiting: 'Work that is planned, waits for other work or is paused.', needs_answer: 'Work that goes on once a question is answered.', needs_approval: 'Work that goes on once it is approved.',
            in_review: 'Work whose result waits for a look.', stuck: 'Work that goes no further by itself: it waits for a person or for something that is not there.', late: 'Open work whose due day is over.', at_risk: 'Open work that is due within a day and is neither under way nor in review.', critical: 'Open work marked urgent.', high: 'Open work of high priority.',
            done_today: 'Work finished since midnight, by the clock of the office. Its parts are not counted again.', done_with_a_result: 'Work finished since midnight with a result that passed its checks.', failed_today: 'Work that failed since midnight, after it was tried again.',
        },
        projects: { open: 'Projects that are planned, proposed, under way, held up or to be decided.', stuck: 'Projects of which a part goes no further.', to_decide: 'Projects whose plan or result waits for a decision.', late: 'Open projects whose due day is over.', finished_today: 'Projects finished since midnight, by the clock of the office.' },
        schedules: { today: 'Schedules whose next time is today. Those that are paused are left out.', missed: 'Schedules whose last time was missed.', due_and_waiting: 'Schedules whose time has come and nothing has begun. Each says what it waits for.', paused: 'Schedules somebody paused.', proposed: 'Schedules that begin once somebody turns them on.', stopped: 'Schedules that stopped because a right they rest on is gone.' },
        quality: { waiting: 'Results that wait for a review.', for_you: 'Results you were asked to review.', waiting_long: 'Reviews asked for more than a day ago.', given_today: 'Reviews given since midnight.', sent_back_today: 'Results sent back or refused since midnight.' },
        approvals: { for_you: 'Requests of this office you may answer.' },
    },
    list: { now: 'At the moment', withWhom: 'With whom', byDepartment: 'By department', eachIs: 'All shown here:', mostAre: 'Unless it says otherwise:', notThere: 'Nothing is counted by this name.', total: { one: '{n} at the moment', other: '{n} at the moment' }, none: 'Nothing is in it any more.', closed: 'Work you may not see', closedLook: 'A review you may not see', others: 'Also has the skills for it: {names}.', since: 'Since {when}', more: { one: 'and {n} more', other: 'and {n} more' }, all: 'See all' },
    day: {
        byDue: 'Open work by the day it is due', noDay: { one: 'And {n} without a day', other: 'And {n} without a day' },
       
        subtitle: 'What was finished, what failed, what is open and what tomorrow brings.', which: 'Day', before: 'The day before', after: 'The day after', today: 'Today', soFar: 'Until now', over: 'The whole day',
        finished: 'Finished', failed: 'Failed', open: 'Open now', openNote: 'As it is now, not as it was on that day.', tomorrow: 'Tomorrow', next: 'The day after it', comes: 'By schedule', due: 'Due',
        noFinished: 'Nothing was finished.', noFailed: 'Nothing failed.', noOpen: 'Nothing is open.', noTomorrow: 'Nothing is planned.', result: 'Result', noResult: 'Closed by a person, without a result',
    },
    every: {
        day: 'Every day', workday: 'Every working day', month: 'On day {day} of every month', quarter: 'On day {day} of every quarter',
        on: { 1: 'Every Monday', 2: 'Every Tuesday', 3: 'Every Wednesday', 4: 'Every Thursday', 5: 'Every Friday', 6: 'Every Saturday', 7: 'Every Sunday' },
        names: { 1: 'Monday', 2: 'Tuesday', 3: 'Wednesday', 4: 'Thursday', 5: 'Friday', 6: 'Saturday', 7: 'Sunday' },
    },
    sentence: {
        work: '{days} at {at}, {clock}, {who} prepares “{work}” for {department}.', workOfNone: '{days} at {at}, {clock}, {who} prepares “{work}”.', nobody: '{days} at {at}, {clock}: “{work}”. Nobody does it at the moment.',
        day_end: '{days} at {at}, {clock}, {who} is told what the day came to.', whoever: 'whoever set it',
        project: '{days} at {at}, {clock}, {who} makes a plan of “{work}” and has several work on it.',
    },
    schedules: {
        subtitle: 'What comes again by itself, and what came of the last time.', tabs: { list: 'Schedules', coming: 'The days ahead', heard: 'Events' }, which: 'What is shown', add: 'Add a schedule',
        clock: 'Times are by {clock}.', quiet: 'Quiet from {from} until {until}: nothing begins then but urgent events.', noQuiet: 'No quiet hours.', noWeekend: 'The weekend of this country is not on record, so “every working day” comes every day.', overDay: 'Over the day', nowWord: 'Now', ofPage: 'The hours and what was missed are read from this page of the list.', missedTitle: 'Missed their last time', toTurnOn: 'Waits to be turned on', nobody: 'Nobody does it at the moment', setQuiet: 'Change quiet hours',
        state: 'State', states: { all: 'All but the ended', proposed: 'Proposed', on: 'On', stopped: 'Stopped', ended: 'Ended' }, none: 'Nothing comes again by itself yet.', noneSays: 'A schedule has an AI employee do the same work each day, week, month or quarter.', noneOfThese: 'No schedule is in this state.', showAll: 'Show all',
        next: 'Next', last: 'Last time', never: 'It has not come yet.', noTime: 'None while it is {state}', missedInARow: { one: 'Missed once', other: 'Missed {n} times in a row' }, openWork: 'Open the work', openProject: 'Open the project', proposedBy: 'Proposed by the employee', pausedSince: 'Paused since {when}',
        gives: 'A schedule gives nobody a right. At each time what it needs is asked again.',
    },
    acts: {
        change: 'Change', pause: 'Pause', go_on: 'Resume', turn_on: 'Turn on', end: 'End', pauseTitle: 'Pause “{name}”?', pauseBody: 'It comes at no time until somebody lets it go on. What is under way ends its present step and waits.', why: 'Why', paused: 'Paused.',
        go_onTitle: 'Resume “{name}”?', go_onBody: 'It comes again from its next time on. What was left out meanwhile is not made up.', went_on: 'It goes on.', turn_onTitle: 'Turn “{name}” on?', turn_onBody: 'It is done for you from now on, with your rights at each time.', turned_on: 'It is on.',
        endTitle: 'End “{name}”?', endBody: 'It comes no more. What it brought so far stays.', ended: 'It has ended.', terms: 'Open the terms',
    },
    form: {
        addTitle: 'Add a schedule', addBody: 'It is done for you, with your rights at each time. Where you lose one, it stops and you are told.', added: 'The schedule is on.', add: 'Add', changeTitle: 'Change “{name}”', changeBody: 'Where you change what is done, it is done for you from then on.', termsBody: 'What it does stands in the terms of the employee. Only its time is changed here.', changed: 'Changed.', save: 'Save',
        does: 'What comes again', doing: { work: 'Work of an AI employee', day_end: 'A summary of the day for me, in the notices' }, who: 'AI employee', nobodyYet: 'Nobody at work here can be given a schedule.', notToGive: 'Work that comes again is given in your name, and you may not give work in this office. The summary of the day you can set.', what: 'Kind of work', whatHint: 'What the employee has the skills for. Leave it empty to say it in your own words.', question: 'In your own words', questionHint: 'What it should find out or prepare each time.',
        comesTo: 'What comes of it', comesToHint: 'A project begins by itself only where every part of it is routine. Any other waits for your yes.', comesToA: { work: 'One piece of work', project: 'A project with a plan for several' },
        request: 'What is to be planned', requestHint: 'Name what it is about, the country and the time, such as “assess the launch of hair care in Saudi Arabia”.',
        willBe: 'Then it will be:', every: 'How often', rhythm: { day: 'Every day', workday: 'Every working day', week: 'Every week', month: 'Every month', quarter: 'Every quarter' }, at: 'At', atHint: 'By the clock of the office, such as 08:00.', onWeek: 'On', onMonth: 'On day', onMonthHint: '1 to 28. Of a quarter it is the day of its first month.', name: 'Name', nameHint: 'Leave it empty to call it as the kind of work.', priority: 'Priority', from: 'Not before',
        quietTitle: 'Quiet hours', quietBody: 'What falls into them begins when they are over. Leave both empty for none. Critical events come all the same.', quietFrom: 'From', quietUntil: 'Until', quietSaved: 'Saved. The next times moved with them.',
    },
    fits: { title: 'A rhythm that would fit', says: 'Worked out from who is at work here. Nothing of it is on until you take it.', take: 'Use this', stands: 'Set already', none: 'Nobody', takeTitle: 'Use “{name}”?' },
    coming: { title: 'The days ahead', none: 'Nothing comes on this day.', nothing: 'No schedule comes in these days.', days: { 7: '7 days', 14: '14 days' }, howLong: 'How far ahead', cut: 'Only the first times are shown.', summary: 'Summary of the day' },
    heard: {
        title: 'Events', says: 'Changes this office heard of, and what came of each.', none: 'Nothing was heard of yet.', noneSays: 'Books that were read, laws that changed, alerts, due days and approvals stand here once an employee listens for them.', noneOfThese: 'No event ended this way.', state: 'What came of it',
        states: { all: 'Everything', waiting: 'Waits for more', given: 'Became work', joined: 'Went to other work', nothing: 'Nothing came of it' }, unknown: 'A change', critical: 'Critical', of: { one: 'for {n} employee', other: 'for {n} employees' },
    },
    schedule: { about: 'About this schedule', all: 'Every time it came', times: 'Its last times', noTimes: 'It has not come yet.', when: 'Time', came: 'What came of it', why: 'Why', work: 'Work', what: 'What it does', who: 'Who does it', for: 'Done for', forNote: 'With their rights at each time.', kind: 'Kind of work', question: 'In words', purpose: 'Purpose', priority: 'Priority', from: 'Not before', by_terms: 'It stands in the terms of the employee.', gone: 'This schedule is not here', goneBody: 'It belongs to another office, or its number is another one.' },
    health: {
        noughts: 'Nothing under: {names}.',
        subtitle: 'Whether the work of this office gets done, over the last {hours} hours.', which: 'Whose health', office: 'This office', installation: 'The whole installation', installationNote: 'Numbers over all offices. No company is named.',
        good: 'Everything runs.', bad: { one: '{n} thing needs a look.', other: '{n} things need a look.' }, alarms: 'What needs a look',
        look: { late: 'The clock of the server has not looked at schedules or work since {when}. Nothing begins by itself until it runs.', never: 'The clock of the server has never looked at schedules or work. Nothing begins by itself until it runs.', 'premier:workforce-turns': 'Schedules and turns', 'premier:workforce-orders': 'Late and waiting work' },
        without: { one: '{n} run lost its worker and is taken up at the next look.', other: '{n} runs lost their worker and are taken up at the next look.' }, queue: 'The queue does not answer.', resting: '{name} is left in peace until {when} after it failed several times.', model: 'The AI models do not answer. Results are worked out from records.', missed: { one: '{n} schedule missed its last time.', other: '{n} schedules missed their last time.' },
        runs: 'Runs', going: 'Going on now', waiting: 'Waiting', waitingSince: 'the oldest since {when}', ended: 'Ended', failed: 'Failed', again: 'Tried again', taken: 'Taken up after a stop', half: 'Half end within', most: '95 of 100 end within', nothingEnded: 'Nothing ended', tokens: 'Tokens used', pages: 'Pages read',
        places: { one: 'One run at a time has room here.', other: '{n} runs at a time have room here.' }, givesWay: 'The application is busy, so the workforce makes room and works one by one.',
        work: 'Work', open: 'Open', overdue: 'Late', money: 'Waits for a budget', oldest: 'Has stood longest', offices: 'Offices', jobs: 'Jobs in the queue', notKnown: 'Not known',
        way: 'The way of the work', clockShort: 'Clock of the server', rhythm: 'Schedules and events', on: 'Schedules on', due: 'Due and not begun', dueOne: 'Due and not begun', missedShort: 'Missed', heard: 'Events heard of', heardWaiting: 'Events that wait', clock: 'Clock of the server and AI models', neverLooked: 'Never', models: 'AI models',
        tools: 'Skills', tool: 'Skill', used: 'Used', refused: 'Refused', took: 'Takes', lastUsed: 'Last used', noTools: 'No skill was used in this time.', otherTool: 'Another skill', ms: '{n} ms', underASecond: 'less than a second', seconds: { one: '{n} second', other: '{n} seconds' }, minutes: { one: '{n} minute', other: '{n} minutes' },
        done: 'What happens when something goes wrong', doneSays: 'The rules that hold here', what: 'What happens', does: 'What is done', byItself: 'By itself', asked: 'Who is asked', whom: { nobody: 'nobody', responsible: 'whoever answers for the work', reviewer: 'the reviewer', manager: 'the manager', whoever_sets_budgets: 'whoever sets budgets', whoever_may_stop: 'whoever may stop the employee' },
    },
};
