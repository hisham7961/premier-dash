/*
 * Where the hours of a rhythm stand along a day: in their order, half by their distance and half evenly, so that a long stretch with nothing in it takes no
 * more than it says, and never nearer to each other than what stands on them has room for. What lies between two of them keeps its share of the way.
 */

export const minutesOf = (hour) => { const [hours, minutes] = String(hour).split(':').map(Number); return hours * 60 + minutes; };

/**
 * @param {string[]} hours `08:00`, in any order
 * @param {(hour: string) => number} [wide] how wide what stands on an hour is, in hundredths of the width
 * @returns {(hour: string) => number|null} where the middle of an hour stands, in hundredths; null outside of what is drawn
 */
export function alongTheDay(hours, wide = () => 12) {
    const all = [...new Set(hours)].sort((a, b) => minutesOf(a) - minutesOf(b));
    const at = all.map(minutesOf);
    if (at.length === 0) return () => null;
    if (at.length === 1) return (hour) => (minutesOf(hour) === at[0] ? 50 : null);
    const half = all.map((hour) => wide(hour) / 2);
    const [first, last] = [half[0], 100 - half.at(-1)];
    const needed = half.slice(1).map((one, n) => one + half[n]);
    const spare = Math.max(0, last - first - needed.reduce((sum, one) => sum + one, 0));
    const whole = at.at(-1) - at[0];
    const place = [first];
    needed.forEach((need, n) => place.push(place[n] + need + spare * (((at[n + 1] - at[n]) / whole) * 0.5 + 0.5 / needed.length)));
    const tight = (last - first) / (place.at(-1) - first);
    if (tight < 1) place.forEach((one, n) => { place[n] = first + (one - first) * tight; });

    return (hour) => {
        const wanted = minutesOf(hour);
        const n = at.findIndex((one) => one >= wanted);
        if (at[n] === wanted) return place[n];
        if (n < 1) return null;

        return place[n - 1] + ((wanted - at[n - 1]) / (at[n] - at[n - 1])) * (place[n] - place[n - 1]);
    };
}

/** The hour it is where the office is, `21:05`. */
export const hourIn = (zone, now = new Date()) => new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(now);

/** The hour and the day of a time that is told by the clock of the office, `2026-12-31T16:00`. */
export const partsOf = (there) => ({ day: String(there).slice(0, 10), hour: String(there).slice(11, 16) });

/** What of a list has come and was not begun, and what comes nearest, each with the hour it was or is at. A minute is left to the clock of the server. */
export function nextOf(schedules, now = Date.now()) {
    const all = schedules.filter((one) => one.next_at).sort((a, b) => Date.parse(a.next_at) - Date.parse(b.next_at));
    const isDue = (one) => Date.parse(one.next_at) < now - 120000;

    return { due: all.filter(isDue), next: all.find((one) => !isDue(one)) ?? null };
}
