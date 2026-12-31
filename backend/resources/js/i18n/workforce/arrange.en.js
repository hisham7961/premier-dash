/* Arranging the office: its house, its versions, and how people look in it. */
export default {
    pages: { rooms: 'Rooms and desks', arrange: 'Arrange the office', versions: 'Versions of the office', look: 'Appearance', myLook: 'My appearance' },
    people: { one: '{n} person', other: '{n} people' },
    desks: { one: '{n} desk', other: '{n} desks' },
    rooms: {
        subtitle: 'The house of your office, who sits where, and what you keep by hand.', stands: 'The office now', floors: 'Floors', arrange: 'Arrange the office', goOn: 'Continue the draft',
        draft: 'A draft is open, last changed {when}. The office stays as it is until the draft is published.', none: 'The office has no rooms yet. They are laid out as soon as there is a department, which takes a minute.', again: 'Look again',
        notYours: 'You cannot arrange this office', notYoursBody: 'Somebody who manages access can give you the permission “Arrange the office”.', empty: '{room} has been empty since {since} and is removed on {until}.',
    },
    version: {
        by: 'Version {n}, {when}, by {who}: {why}.', byItself: 'Version {n}, {when}, made by the office itself: {why}.', size: '{floors}, {rooms}, {desks}.',
        floors: { one: '{n} floor', other: '{n} floors' }, rooms: { one: '{n} room', other: '{n} rooms' },
    },
    hand: {
        title: 'By hand or by itself', subtitle: 'What you arrange yourself stays as you left it. The office lays out everything else when departments and people change.', theOffice: 'The whole office',
        byHand: 'Kept by hand', byItself: 'Arranges itself', someByHand: 'Some rooms are kept by hand', keep: 'Keep by hand', giveBack: 'Let the office arrange it',
        officeHand: 'Nothing moves until you change it. New employees get a free desk if there is one.', officeItself: 'Rooms and floors follow the departments and the people in them.',
        floorHand: 'This floor stays as you left it.', floorItself: 'The office adds, resizes and moves the rooms on this floor.', floorOwn: 'A room on this floor was made by you, so the floor stays kept by hand.',
        roomHand: 'This room stays as you left it.', roomItself: 'The office resizes and furnishes this room as people come and go.', roomOwn: 'You made this room yourself, so the office has no plan to give it back to.',
        giveBackTitle: 'Let the office arrange {name}?', giveBackBody: 'It is laid out anew at once, and what was placed there by hand is lost. People may get another desk. Earlier versions stay, and you can go back to them.', given: 'The office arranges it again',
    },
    seats: {
        heading: 'Who sits where', who: 'Name', where: 'Desk', acts: 'Change', desk: '{room}, desk {n}, {floor}', none: 'No desk', byHand: 'Chosen by hand', nobody: 'Nobody works in this office yet.', noneFound: 'Nobody by that name.', find: 'Find somebody or a room',
        free: { one: '{n} free desk', other: '{n} free desks' }, noFree: 'no free desk', another: 'Another desk', move: 'Move to a department',
        title: 'Another desk for {name}', body: 'Choose a free desk, or the desk of somebody else: the two then change places. This applies at once.', which: 'Desk', now: 'Now: {where}', byOffice: 'Whichever the office chooses', isFree: 'free', give: 'Give this desk', given: 'The desk was changed',
    },
    sets: {
        title: 'Your own room sets', subtitle: 'Rooms you furnished and kept, to use again when you arrange the office.', none: 'No room set yet. While arranging, choose a room and keep it as a room set.', name: 'Name', by: 'kept by {name} on {day}',
        rename: 'Rename the room set', renameIt: 'Rename', remove: 'Delete', removeTitle: 'Delete {name}?', removeBody: 'Rooms that were made from it stay as they are.', removed: 'The room set was deleted',
        copy: 'Copy to another office', copyTitle: 'Copy {name}', copyBody: 'Only the furniture and its size are copied. Nobody and no name goes with it.', to: 'Office', copied: 'The room set was copied',
    },
    versions: {
        subtitle: 'Every arrangement of the office that ever held.', onlyOne: 'The office has one version.', onlyOneMeans: 'The second is written once a new arrangement is published, and the two are compared here.', compare: 'Compare two versions', compareHow: 'Choose two versions to see what changed between them.', from: 'Earlier version', to: 'Later version', choose: 'Choose a version', one: 'Version {n}',
        itself: 'made by the office itself', who: 'by {who}', since: 'What it changed in version {n}', dots: 'Each dot is a desk. The lit ones came with that version.', close: 'Close the comparison',
        between: 'What changed', altered: 'Changed', same: 'The two versions are the same.', all: 'All versions', none: 'The office has no version yet.', holds: 'In force', beside: 'Compare with now', back: 'Go back to this', backTitle: 'Go back to version {n}?',
        backBody: 'That is in force now. The one you go back to becomes the office at once, as a new version. Nothing is lost: the present one stays in this list. People whose desk is not there get another.', went: 'The earlier version holds again',
        floorAdded: '{name}: a new floor', floorRemoved: '{name}: the floor was removed', building: { character: 'Stone, wood or metal of the building changed', measures: 'The building changed its size', mode: 'The office switched between manual and automatic arrangement' },
        change: { added: 'new', removed: 'removed', moved: 'moved', resized: 'another size', grown: 'another number of seats', furnished: 'furnished differently', renamed: 'renamed', of_another_department: 'of another department', mode: 'switched between manual and automatic arrangement' }, desks: 'desks {from} to {to}',
    },
    workshop: {
        subtitle: 'Move furniture, desks, rooms and floors in the picture itself.', tools: 'Tools', begin: 'Begin a draft', beginBody: 'You arrange a copy of the office. It keeps itself as you go, and nobody sees it until you publish it.', beginIt: 'Begin a draft',
        tab: { add: 'Add', chosen: 'Chosen', floors: 'Floors', building: 'Building' }, publish: 'Publish', drop: 'Discard the draft', dropTitle: 'Discard the draft?', dropBody: 'Everything you changed since you began it is lost. The office stays as it is.', dropped: 'The draft was discarded', published: 'The office was published',
        narrow: 'Moving furniture needs a wider window. Here you can look at the draft and publish it.', toSeats: 'Change who sits where', cannotDraw: 'This device cannot show the model. The plan offers the same tools.',
        removeTitle: 'Remove {name}?', removeSits: 'The desk of {who} goes. The office finds them another when you publish, and you see which people change before that.', removeMore: { one: 'and {n} more', other: 'and {n} more' }, removeBody: 'Everything on it goes with it. You can undo this.',
        keepTitle: 'Keep {name} as a room set', keepBody: 'The furniture is kept as this room stands in the published office. What you changed in this draft belongs to it only after publishing.', keptSet: 'The room set was kept',
        did: { added: 'Added', copied: 'Copied', exchanged: 'Exchanged', moved: 'Moved', removed: 'Removed', resized: 'Resized', set: 'Changed', turned: 'Turned' },
    },
    draft: {
        kept: 'The draft is kept, {when}', changed: 'Not kept yet', saving: 'Keeping the draft', offline: 'No connection. Your last changes are not kept yet.', refused: 'Your last change cannot be kept.', elsewhere: 'You changed this draft in another window. Load it to go on from there.',
        gone: 'This draft was published or discarded elsewhere.', closed: 'You can no longer arrange this office.', again: 'Keep it now', takeBack: 'Take the change back', load: 'Load the office again', since: 'It was published after you began this draft. Publishing yours replaces it.',
    },
    publish: {
        title: 'Publish the office', action: 'Publish', mine: 'Publish mine instead', body: 'The draft becomes the office for everybody at once.', cannot: 'Something in the draft cannot be built like this. Mend it first.', theirsGoes: 'It was published after you began, and yours replaces it.', look: 'See what they changed',
        nobodyMoves: 'Everybody keeps their desk.', move: { one: '{n} person gets another desk', other: '{n} people get another desk' }, without: { one: '{n} person has no desk', other: '{n} people have no desk' }, note: 'Note', noteHint: 'What changed and why, for the list of versions.',
    },
    stage: {
        plan: 'Plan of the office, to arrange', model: 'Model of the office, to arrange', turn: 'Turn', copy: 'Copy', remove: 'Remove', wait: 'The office is being built',
        keys: 'N goes to the next thing, Enter into a room, Escape out of it. The arrows move, R turns, Delete removes. The same is offered by fields beside the picture.',
        bar: 'Tools of the picture', asTitle: 'How it is drawn', as: { model: 'Model', plan: 'Plan' }, lookTitle: 'What you see', look: { arrange: 'Arrange', day: 'By day', evening: 'In the evening', outside: 'From outside' }, only: 'Only look',
        undo: 'Undo', redo: 'Redo', snap: 'Align to walls and furniture', nearer: 'Nearer', further: 'Further', around: 'Turn the view', home: 'The whole floor', larger: 'Use the whole window', smaller: 'Back to the page',
    },
    keys: {
        title: 'Keys and mouse', hand: 'Press a thing to choose it and drag it where it belongs. Drag the ground to move the view. Hold Alt to place without aligning.',
        next: 'choose the next thing', into: 'go into the room', out: 'out of the room, or let go', move: 'move by 10 cm, with Shift by 50 cm', turn: 'turn', copy: 'copy', remove: 'remove', undo: 'undo',
    },
    catalogue: {
        title: 'What to add', how: 'Drag it into the picture, or press it and it finds its place.', size: '{w} by {d} m', own: 'Your own', ready: 'Ready rooms',
        groups: { work: 'Desks', tables: 'Tables', seats: 'Seats', shelves: 'Shelves', boards: 'Boards and screens', walls: 'Walls', plants: 'Plants', light: 'Light', rugs: 'Rugs', rooms: 'Rooms' },
        sets: { dept_1: 'Department, 1 desk', dept_2: 'Department, 2 desks', dept_3: 'Department, 3 desks', dept_4: 'Department, 4 desks', dept_6: 'Department, 6 desks', dept_8: 'Department, 8 desks', executive: 'Management', executive_small: 'Management, small', board: 'Boardroom', reception: 'Reception', lounge: 'Lounge', lantern_6: 'Glass meeting room, 6 seats', lantern_10: 'Glass meeting room, 10 seats', lantern_14: 'Glass meeting room, 14 seats' },
    },
    panel: {
        rooms: 'Rooms on this floor', nothing: 'Choose something in the picture, or a room here.', leave: 'Done', more: { one: 'and {n} more thing', other: 'and {n} more things' }, room: 'Room', floor: 'Floor', door: 'Door', between: 'Between {least} and {most}', noRoom: 'There is no room for that. It stays at {now}.',
        kind: 'Kind', x: 'From the left, m', z: 'From the back, m', turn: 'Turned, degrees', tint: 'Colour', asRoom: 'As the room', sits: 'Who sits here', free: 'Nobody. The desk is free.', sitsHow: 'Who sits where is changed on the page “Rooms and desks”.',
        nameAr: 'Arabic name', nameEn: 'English name', department: 'Department', noDepartment: 'None', finish: 'Floor covering', roomTint: 'Colour', noTint: 'None', w: 'Width, m', d: 'Depth, m', walls: 'Walls', side: { n: 'Back', e: 'Right', s: 'Front', w: 'Left' },
        doors: 'Doors', doorIn: 'Door {n}, {side}', addDoor: 'Add a door', inside: 'In this room', insideNone: 'Nothing stands here yet.', wall: 'Wall', at: 'Place along the wall, m', width: 'Width, m', leaf: 'Kind', leafYes: 'Door with a leaf', leafNo: 'Open passage',
        turnIt: 'Turn', copy: 'Copy', keepAsSet: 'Keep as a room set', remove: 'Remove', groundStays: 'The ground floor carries the entrance and stays.', wayStays: 'Every floor needs its lift, and the house its entrance. They can be moved.',
    },
    floors: { up: 'One floor up', down: 'One floor down', change: 'Rename', remove: 'Remove', nobody: 'Nobody sits here', how: 'A floor where somebody sits is removed only after they got another desk.', add: 'Add an empty floor', addLike: 'Add one like this' },
    building: { stone: 'Stone', wood: 'Wood', accent: 'Metal', measures: 'Size of the building', how: 'It is the same on every floor.', width: 'Width, m', depth: 'Depth, m', cut: 'Cut corner, m' },
    problems: {
        title: 'What cannot be built like this', count: { one: '{n} thing cannot be built like this', other: '{n} things cannot be built like this' }, go: 'Show', other: 'does not fit here.',
        kind_not_known: 'is of a kind that this office does not know.', outside_its_floor: 'reaches beyond the floor.', one_on_the_other: 'stands on something else.', door_beside_its_wall: 'has a door that reaches beyond its wall.', door_too_narrow: 'has a door that is too narrow to walk through.',
        no_way_in: 'has no way in.', cut_not_possible: 'cannot have its corner cut like this.', through_a_wall: 'stands through a wall.', through_a_cut_corner: 'stands in the cut corner.', no_spot_beside_it: 'leaves no room to stand beside it.', no_way_to_it: 'cannot be reached on foot.',
        no_lift: 'has no lift.', no_entrance: 'has no entrance.', twice: 'is there twice.',
    },
    figure: { label: '{name}, as they stand in the office', cannot: 'This device cannot show the figure. The portrait shows who was chosen, without the colours.', turn: 'Turn', steps: 'Take a few steps', near: 'Nearer', whole: 'Whole figure' },
    look: {
        of: 'Appearance of {name}', legend: 'Figure and colours', save: 'Save', back: 'Back to what was saved', saved: 'The appearance was saved', gone: 'This employee is not there', goneBody: 'They may have left this office, or the link is old.',
        employee: 'This is how the employee appears in the office for everybody, from now on.', shared: 'This employee works for more than one company and looks the same in all of them.',
        mine: 'This is how you appear in {offices}, for everybody there.', notChosen: 'Until you choose, the office gives you a figure.', differs: 'You look different from office to office now. Saving gives you this look in all of them.',
        mineSubtitle: 'How others see you in the virtual office.', nowhere: 'You are not a colleague in any virtual office yet. Once you are, you choose here how you look.', change: 'Change the appearance',
    },
};
