/* What happened at the sources and what came of it. Types, states and reasons come with the answers of the server. */
export default {
    pages: { events: 'What happened', event: 'What happened', follows: 'What follows', messages: 'Messages of providers' },
    subtitle: 'Orders, payouts, failures and changes at the connected sources, each told once to those who act on it.',
    health: { fine: 'Everything is worked off as it comes', behind: 'The oldest that is due has waited for {n} minutes', turned_away: 'Messages of a provider are turned away', nothing_yet: 'Nothing has come in yet', aside: { one: '1 was set aside and waits for somebody', other: '{n} were set aside and wait for somebody' }, held: { one: '1 is held back', other: '{n} are held back' }, everywhere: 'In all companies' },
    type: 'What', everyType: 'Everything', severity: 'How grave', anySeverity: 'Any', source: 'Source', everySource: 'Every source', turn: 'What came of it', anyTurn: 'Anything', from: 'From', to: 'To',
    none: 'Nothing happened yet. What a source tells from now on appears here.', noneFits: 'Nothing fits this choice.', showAll: 'Show all',
    when: 'When', about: 'About', heard: 'Who heard', nobody: 'Written down only', withheld: 'What it says is for those who may read this area.', pick: 'Choose: {what}',
    chosen: { one: '1 event chosen', other: '{n} events chosen' }, chooseNone: 'Choose none',
    again: 'Play again', againTitle: { one: 'Play 1 event again', other: 'Play {n} events again' }, againDone: 'It is under way. What came of it stands with the event.',
    foreseen: { one: '1 effect would come of it.', other: '{n} effects would come of it.' }, foreseenNone: 'Nothing would come of it: everybody who hears of this had it already, or cannot have it any more.', foreseenNote: 'What had its effect is not repeated.',
    who: 'Who hears it', all: 'All who hear of it', why: 'Why', whyHint: 'It stays with the event, with your name.',
    follows: 'What follows',
    trace: {
        title: 'How it came and what came of it', message: 'A message of the provider', reading: 'A reading', readingSays: 'It was found while the source was read.', openReading: 'Look at the reading', fact: 'What is known of it', none: 'Nobody hears of this kind. It is only written down.',
        event: 'Told as an event', received: 'Learned of at {at}', tries: { one: 'after 1 failure', other: 'after {n} failures' }, next: 'Next try at {at}', together: { one: '1 more event came the same way.', other: '{n} more events came the same way.' }, times: { one: 'arrived once', other: 'arrived {n} times' },
    },
    facts: 'What it says', played: 'Played again', playedBy: '{who}, {at}', underWay: { one: '1 still under way', other: '{n} still under way' },
    rules: {
        subtitle: 'What each kind of event sets off in this company. Never by anything a message says: whoever writes to us cannot order work here.',
        kindsFact: 'Kinds of event', allUsual: 'All {n} kinds follow the usual rule; none was changed here.', someChosen: 'Of {n} kinds, {chosen} were changed for this company.', kind: 'Kind', sets: 'Sets off', from: 'From', usual: 'As usual', whose: 'Whose choice', chosen: 'Chosen here', nothing: 'Written down only', change: 'Change', title: 'What follows of: {what}', pick: 'This follows', fromHint: 'Less grave ones are only written down.', save: 'Save', saved: 'From now on it follows so.', back: 'As usual again', backMeans: 'The choice of this company goes, and what is usual for everybody holds again.',
        usually: 'Usually {severity}',
    },
    messages: {
        subtitle: 'Some providers tell by themselves when something changes. It is quicker than reading by rhythm, which goes on either way.',
        doors: 'Addresses', doorsNone: 'None of the sources of this company can tell by itself.', tells: 'Tells of', state: 'State', last: 'Last message', never: 'None yet', noDoor: 'No address yet',
        make: 'Make an address', makeTitle: 'An address for {source}', makeMeans: 'You enter it at the provider yourself. Nothing is registered there from here, and address and secret are shown once.',
        quiet: 'Readings find changes that no message told of. Look at the provider whether the address still stands there.', refused: 'Turned away in the last {n} days', offBy: 'The clock was off by {n} minutes', until: 'The secret before holds until {at}', ends: 'ends with',
        secret: 'Change the secret', secretTitle: 'Change the secret of {source}', secretGiven: 'The secret the provider shows', secretGivenHint: 'Copy it as it stands there. It is kept sealed and never shown again.', secretMeans: 'The one before holds for two more days, for messages under way.', known: 'Somebody else may know the old one', knownHint: 'With yes it ends at once.', secretDone: 'The new secret holds.',
        pause: 'Pause', pauseMeans: 'Nobody is let in until you open it again. Reading by rhythm goes on.', paused: 'It is paused.', open: 'Open again', opened: 'It is open again.', close: 'Close for good', closeMeans: 'The address never works again, and what waits is dropped. Take it out at the provider as well.', closed: 'It is closed.',
        once: { title: 'Enter this at the provider', body: 'This is shown once and cannot be asked for again.', address: 'Address', secret: 'Secret', where: 'Where it is entered', then: 'Then bring the secret the provider shows back here, under "Change the secret".', copy: 'Copy', copied: 'Copied', leave: 'Close', unread: 'Copy it first. Once this is closed it is gone.', leaveAnyway: 'Close anyway' },
        list: 'What came', anyState: 'Everything', none: 'No message came yet.', kind: 'Kind', about: 'About', came: 'What came of it', received: 'Received', again: 'Work it off once more', againTitle: 'Work this message off once more', againDone: 'It waits for its turn.',
    },
};
