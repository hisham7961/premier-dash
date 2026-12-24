// Which addresses are public. The same list as `App\Domain\Support\PublicAddress`, held together by
// RendererTest: the application and the browser's way out judge alike, and neither trusts the other.
import { BlockList, isIPv4, isIPv6 } from 'node:net';

const V4 = ['0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '168.63.129.16/32', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
    '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3'];
const V6 = ['2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20'];

const listed = (ranges, family) => ranges.reduce((list, range) => {
    const [base, bits] = range.split('/');
    list.addSubnet(base, Number(bits), family);

    return list;
}, new BlockList());

const closed4 = listed(V4, 'ipv4');
const closed6 = listed(V6, 'ipv6');
const global6 = listed(['2000::/3'], 'ipv6');

/** ISATAP: `0:5efe` or `200:5efe` and then an IPv4 address, whatever the network before it. */
function tunnelledV4(address) {
    const [before, after] = new URL(`http://[${address}]`).hostname.slice(1, -1).split('::');
    const [first, last] = [before, after ?? ''].map((part) => part.split(':').filter((one) => one !== ''));
    const all = [...first, ...Array(8 - first.length - last.length).fill('0'), ...last].map((one) => parseInt(one, 16));

    return [0, 0x200].includes(all[4]) && all[5] === 0x5efe ? [all[6] >> 8, all[6] & 255, all[7] >> 8, all[7] & 255].join('.') : null;
}

export function isPublic(address) {
    if (isIPv4(address)) {
        return !closed4.check(address, 'ipv4');
    }

    // Outside 2000::/3 nothing is public, nor is an address there with a zone of this machine in it.
    if (!isIPv6(address) || address.includes('%') || !global6.check(address, 'ipv6') || closed6.check(address, 'ipv6')) {
        return false;
    }

    // What carries an IPv4 address inside it is no way round the list.
    const inside = tunnelledV4(address);

    return inside === null || isPublic(inside);
}

/** A name of the public web: with a point in it, no number, and none of the endings used inside a network. */
export function isPublicName(name) {
    return name.length <= 253
        && /^(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/.test(name)
        && !/(?:^|\.)(?:local|localhost|localdomain|internal|intranet|lan|home|corp|private|arpa)$/.test(name);
}

if (process.argv[1] === import.meta.filename) {
    process.stdout.write(JSON.stringify(Object.fromEntries(process.argv.slice(2).map((one) => [one, isPublic(one)]))));
}
