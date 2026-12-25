/**
 * The people while somebody arranges around them. Whoever sits somewhere goes on there, also when the desk now stands in
 * another room. Whoever's desk is not there stands in his room, or in the first of the house, until it is known where he
 * sits: nobody is shown working without a desk, and nobody is taken out of the office by a draft.
 */
export function fitted(figures, world) {
    const ground = world.floors[0]?.rooms ?? [];
    const spare = ground.find((r) => r.kind === 'reception' || r.kind === 'lounge') ?? ground[0];
    return figures.map((f) => {
        if (f.posture === 'away') return f;
        const seat = f.seat && world.seats.get(f.seat);
        if (seat) return seat.room === f.room ? f : { ...f, room: seat.room };
        if (!f.seat && world.rooms.has(f.room)) return f;
        const room = world.rooms.has(f.room) ? f.room : spare?.id;
        return room ? { ...f, room, seat: null, posture: 'stands_idle' } : { ...f, seat: null, posture: 'away' };
    });
}
