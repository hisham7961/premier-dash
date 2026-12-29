export default {
    pages: { skills: 'Skills', skill: 'Skill', reviews: 'Reviewing skills' },
    subtitle: 'What the AI employees can do, from the services Premier Dash already has. A skill reads and prepares; it changes nothing in Odoo and sends nothing outside.',
    shelves: { finance: 'Finance', trade: 'Trade', law: 'Law and compliance', strategy: 'Strategy and market', connected: 'Across departments', work: 'Everyday work' },
    leaves: { none: 'Only reads', draft: 'A draft', task: 'A task', notice: 'A message or a notice inside Premier Dash' },
    looks: { none: 'Nobody has to', checks: 'Automatic checks', person: 'A person', qualified: 'A qualified person' },
    costs: { none: 'Nothing', model: 'Use of an AI model', research: 'The research budget' },
    data: { public: 'Public', internal: 'Internal', confidential: 'Confidential', restricted: 'Restricted' },
    reach: { company: 'The companies of the office', group: 'A group, by its own permission', public: 'Public sources, with nothing of the company in the question' },
    filters: {
        q: 'Find a skill', shelf: 'Kind', field: 'Department', clear: 'Clear the filters',
        any: { shelf: 'Every kind', field: 'Every department', leaves: 'Whatever it leaves behind' },
    },
    stands: { label: 'Whether it can be used here', all: 'All', ready: 'Ready', missing: 'Something is missing', refused: 'Not permitted to you', closed: 'Not on' },
    list: {
        unheld: 'Skills nobody has yet', shelf: '{shelf}: {n}', inWay: 'What is in the way', review: 'Skills that wait to be read',
        costs: 'Costs: {what}', looks: 'Looked at by: {who}',
        held: 'Who has it', nobody: 'Nobody yet', holders: { one: '{n} employee', other: '{n} employees' },
        none: 'The library holds no skill yet.', noneFits: 'No skill fits what is chosen above.',
        toReview: { one: 'Review {n} waiting skill', other: 'Review {n} waiting skills' },
    },
    here: {
        title: 'In this office', ready: 'It can be used here now, under your rights.', missing: 'What is missing', instead: 'What can be used instead',
        lacks: 'You do not have: {rights}. Whoever manages users can give it to you.', toUsers: 'Open users',
        nothingInstead: 'Nothing that is ready here does part of it.',
    },
    terms: {
        title: 'What it does', note: 'Having a skill gives no right. The rights of whoever asks are checked again at each use.',
        leaves: 'Leaves behind', gives: 'Gives', takes: 'Takes', data: 'Data', reach: 'Reads', costs: 'Costs', looks: 'Looks at the result',
        rights: 'Asks for the right to', more: 'Gives more with the right to', needs: 'Has to be there', worksFor: 'Departments', suits: 'Made for these activities',
        noRight: 'No right besides the center itself', always: '{what} (always)', any: { both: 'Figures and tables, as the records have them', figures: 'Figures, as the records have them', tables: 'Tables, as the records have them' },
    },
    holders: {
        title: 'Who has it here', none: 'No employee of this office has this skill.', older: 'Reviewed with version {n}, now it is {now}: may read with it and draft nothing',
        how: 'An employee who has it uses it while doing a task you ask for.', toWork: 'Open tasks',
    },
    uses: {
        title: 'Used lately', took: 'Took', byThemselves: 'A person, without an employee', notKnown: 'Not known', seconds: '{n} s',
        none: { yours: 'It was not used for you here in the last {days} days.', everybody: 'It was not used here in the last {days} days.' },
        count: {
            yours: { one: 'Used {n} time for you in the last {days} days.', other: 'Used {n} times for you in the last {days} days.' },
            everybody: { one: 'Used {n} time in the last {days} days.', other: 'Used {n} times in the last {days} days.' },
        },
    },
    versions: {
        title: 'Versions and review', note: 'The same for every office.', version: 'Version {n}', on: 'On', notOn: 'Not on', passed: 'It holds to its contract.', found: 'It breaks its contract',
        tested: 'Tested before it is released: {tests}.', tests: { contract: 'what it takes and gives', without_its_data: 'an office without its data', another_company: 'nothing of another company' },
        none: 'No version of it has been looked at yet.', reviewedBy: 'Reviewed by {who} on {when}', reviewedAt: 'Reviewed on {when}', checked: 'Checked on {when}. It only reads, so no review is needed.',
        checkedOnly: 'Checked on {when}, not reviewed yet', offBecause: 'Turned off, with this reason:',
    },
    review: {
        subtitle: 'A skill that prepares something, costs something or reads sensitive data waits here until somebody has read what it may do.',
        waiting: 'Waiting', none: 'Nothing waits for a review.', tick: 'I have read it',
        notYours: 'Whoever administers the center, or governs every office, puts it on.',
        chosen: { one: '{n} skill read', other: '{n} skills read' },
    },
    acts: {
        putOn: 'Put on', putOnOne: 'Put on {skill}?', putOnSeveral: { one: 'Put on {n} skill?', other: 'Put on {n} skills?' },
        putOnBody: 'It can then be used in every office that is on, by employees whose terms name it.', isOn: 'Put on.', note: 'What you looked at', noteHint: 'It stands beside the version, with your name.',
        turnOff: 'Turn off', turnOffOne: 'Turn off {skill}?', turnOffBody: 'It stops at once in every office, also in work under way. What it made before stays.', isOff: 'Turned off.',
        reason: 'Reason', reasonHint: 'Whoever reviews it again reads this.',
    },
    page: { notThere: 'There is no such skill', notThereBody: 'The library holds nothing under this address.' },
};
