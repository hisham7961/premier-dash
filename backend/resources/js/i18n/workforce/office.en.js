export default {
    pages: { office: 'Virtual Headquarters' },

    title: 'Headquarters of {name}',
    now: '{n} of {of} are at work now',
    of: '{n} of {of}', atWorkOf: '{n} of {of} at work', noDesk: 'Nobody has a desk here',
    close: 'Close',
    old: 'The connection was lost, so this may have moved on.', again: 'Ask again',
    withheld: 'Some of the work you see people at is not yours to read. Their state is shown, and what it is about is not.',
    beingBuilt: 'The house of this office is being built. It stands here within a few minutes.',
    firstDesk: { title: 'Nobody works here yet', what: 'The rooms are ready. The first AI employee takes the first desk.', waits: 'The rooms are ready. An employee is taken in by whoever leads this office.' },
    nobodyYet: 'Nobody works in this office yet. The first AI employee gets a desk, and the house with it.', toStudio: 'Take in an AI employee',
    may: { arrange: 'Arrange the rooms', meet: 'Meetings' },

    standings: {
        working: 'Working', meeting: 'In a meeting', reviewing: 'Reviewing', waiting: 'Waiting for someone', queued: 'Work is queued', available: 'Available', done: 'Done',
        still: 'Stopped', failed: 'Failed', unknown: 'Not known', away: 'Off',
    },
    counts: { label: 'How everybody stands', nobody: 'Nobody stands like this now.' },
    legend: {
        open: 'Legend', title: 'What the signs mean', more: 'What else you see', close: 'Close',
        working: 'A step of a task is being done now, or a colleague said they are busy.', meeting: 'Sits with others in a meeting that is being held.', reviewing: 'Reads somebody else’s result and will say whether it passes.',
        waiting: 'Cannot go on until somebody answers or approves.', queued: 'Has been given work that has not begun.', available: 'Has nothing in hand. Work can be given.', done: 'Finished a task a short while ago.',
        still: 'Was paused by somebody, is stopping, or is held up by a rule.', failed: 'A task ended without a result. The panel says why.', unknown: 'Was not heard of for longer than it should take.', away: 'Is not at work: switched off, or a colleague who is away.',
        seen: {
            lamp: 'A lit lamp stands at a desk where somebody works now.', folders: 'A folder on a desk is a task that waits there. Nine are drawn at most.', cards: 'A card on the wall of the review room is a result that waits for a review. Nine are drawn at most.',
            carries: 'Whoever carries something through the house hands over a real result.', lantern: 'A bright meeting room is one where a meeting is being held.', breath: 'Breathing and small movements mean nothing. They are there so that the house is not still.',
        },
    },

    model: {
        label: 'Model of the office. The list view says the same in words.', keys: 'Arrow keys move the view, with Shift they turn it, plus and minus bring it nearer and further, and Home shows the whole floor and then the house. The plates over the rooms and the list view are chosen with Tab and Enter.',
        opening: 'The house is being set up',
    },
    plan: { nobody: 'Nobody is in the house now.' },
    stage: {
        label: 'The office', understood: 'Got it',
        trouble: {
            no_graphics: 'This device cannot draw the model, so here is the plan. It can do everything the model can.', lost: 'The graphics of this device stopped, so here is the plan. It can do everything the model can.',
            files_missing: 'The model could not be loaded, so here is the plan. It can do everything the model can.', slow: 'The model is slow on this device. The plan can do everything it can.',
        },
    },
    tools: {
        label: 'Look at the office', nearer: 'Nearer', further: 'Further', whole: 'See the whole of it', names: 'Show all names', round: 'Walk through the work', houses: 'All houses', full: 'Full screen', leave: 'Leave full screen',
        drawing: 'How the office is drawn', model: 'Model', plan: 'Plan',
    },
    floors: { label: 'Floors', house: 'The whole house', meets: 'Meeting now' },
    houses: { title: 'All houses', label: 'The houses of all offices on a table', empty: 'Nobody works here yet' },
    needs: { title: 'Needs somebody', titleIn: 'Needs somebody in {name}', allAi: 'All of them AI employees', allHuman: 'All of them colleagues', none: 'Nobody waits for an answer, and nothing has failed.', meetings: 'Meetings now', sit: { one: '{n} takes part', other: '{n} take part' } },
    room: { held: 'Meeting now', nobody: 'Nobody has a desk here.', nobodyMeets: 'Nobody meets here now.', names: '{who}: {names}', others: { one: '{n} takes part without a desk in this house', other: '{n} take part without a desk in this house' } },
    panel: {
        talk: 'Talk', give: 'Give work', pause: 'Pause', pauseWork: 'Pause this work', stop: 'Stop this work', movedOn: 'This is no longer what {name} is at. It may be finished already.', decide: 'Decide on the approval', answer: 'Answer its question', reviewYours: 'Review the result', reviewGives: 'See what is being reviewed', reviewGets: 'See the review',
        task: 'Works on', taskOf: 'Its work', now: 'Now:', nothing: 'Has no work in hand.', waiting: { one: '{n} piece of work waits.', other: '{n} pieces of work wait.' }, meeting: 'Sits in the meeting', meetingClosed: 'A meeting you are not part of', steps: { one: '{n} step', other: '{n} steps' },
        next: 'Next', heldUp: 'Held up', done: 'Done lately', timeline: 'What happened', over: 'Who stands over it', manager: 'Works for', reviewer: 'Is reviewed by', answers_for_it: 'Answers for it',
        cost: 'Cost of this month', spent: { actual: 'spent', estimated: 'estimated', none: 'Nothing was spent this month.', unknown: { one: 'The cost of {n} call is not known.', other: 'The cost of {n} calls is not known.' }, notAll: 'Part of the cost is not known.' },
    },
    list: {
        name: 'Everybody in this office',
        who: 'Who', state: 'State', doing: 'Works on', place: 'Where', since: 'Since', search: 'Find by name, work or room', notFound: 'Nobody here fits what you searched for.', nobody: 'Nobody stands like this now.',
        nothing: 'Nothing in hand', closed: 'Not open to you', noPlace: 'Not in the house', notKnown: 'Not known',
    },
};
