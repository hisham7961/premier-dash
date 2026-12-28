/**
 * Every icon of the phone goes through one file of names, `mobile/lib/ui/kit/signs.dart`.
 *
 *   node design/phone/signs.mjs          turns `Icons.x` into `Signs.y` over mobile/lib and mobile/test
 *   node design/phone/signs.mjs --check  says what is left, and ends with 1 where there is something
 *
 * It may be run again at any time: files that come in from elsewhere are turned by the next run. A Material
 * icon that has no name here yet is said, with the file it is in, and left as it is.
 */
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const MOBILE = join(dirname(fileURLToPath(import.meta.url)), '../../mobile');
const KIT = 'lib/ui/kit/signs.dart';

/** Our name, and the Material names it stands for, without `_rounded`, `_outlined` and `_outline`. */
const NAMES = {
    check: 'check done',
    close: 'close clear',
    onward: 'chevron_right navigate_next keyboard_arrow_right arrow_forward_ios',
    back: 'chevron_left navigate_before keyboard_arrow_left arrow_back_ios',
    goBack: 'arrow_back',
    goOn: 'arrow_forward arrow_right_alt',
    down: 'expand_more keyboard_arrow_down arrow_drop_down',
    up: 'expand_less keyboard_arrow_up arrow_drop_up',
    north: 'arrow_upward north',
    south: 'arrow_downward south',
    mic: 'mic mic_none',
    search: 'search',
    add: 'add',
    remove: 'remove',
    clock: 'schedule access_time',
    info: 'info',
    tune: 'tune',
    sparkle: 'auto_awesome',
    moreDown: 'more_vert',
    more: 'more_horiz',
    alert: 'priority_high error',
    warning: 'warning_amber warning',
    sync: 'sync autorenew refresh',
    syncOff: 'sync_problem',
    help: 'help question_mark',
    sound: 'volume_up',
    stop: 'stop_circle stop',
    play: 'play_arrow',
    pause: 'pause pause_circle',
    lock: 'lock',
    talk: 'forum chat chat_bubble',
    trash: 'delete',
    checkCircle: 'check_circle',
    bookmark: 'bookmark_border bookmark',
    bookmarkAdd: 'bookmark_add',
    eye: 'visibility',
    eyeOff: 'visibility_off',
    circle: 'circle radio_button_unchecked radio_button_off',
    picked: 'radio_button_checked adjust',
    ban: 'block',
    clip: 'attach_file',
    wifiOff: 'wifi_off',
    home: 'space_dashboard',
    power: 'power_settings_new',
    network: 'hub',
    checked: 'fact_check',
    copy: 'copy content_copy',
    trendUp: 'trending_up',
    swap: 'swap_horiz compare_arrows',
    swapDown: 'swap_vert',
    paper: 'summarize description',
    settings: 'settings',
    send: 'send schedule_send',
    flask: 'science',
    rules: 'rule',
    bell: 'notifications_none notifications',
    truck: 'local_shipping',
    tag: 'label',
    share: 'ios_share share',
    stock: 'inventory',
    box: 'inventory_2 view_in_ar',
    insight: 'insights query_stats',
    sum: 'functions',
    download: 'download file_download system_update',
    cloudOff: 'cloud_off',
    wallet: 'account_balance_wallet',
    warehouse: 'warehouse',
    key: 'vpn_key',
    verified: 'verified',
    rows: 'table_rows',
    ruler: 'straighten',
    cart: 'shopping_cart',
    shield: 'shield',
    quote: 'request_quote',
    receipt: 'receipt_long',
    radar: 'radar',
    pin: 'push_pin',
    camera: 'photo_camera',
    phone: 'phonelink_lock phonelink_erase phone_iphone',
    personAdd: 'person_add_alt_1',
    percent: 'percent',
    people: 'people_alt group groups',
    robot: 'groups_3',
    openOut: 'open_in_new',
    grow: 'open_in_full fit_screen',
    shrink: 'close_fullscreen',
    book: 'menu_book',
    map: 'map',
    leave: 'logout',
    lockReset: 'lock_reset',
    link: 'link',
    inbox: 'inbox',
    personCheck: 'how_to_reg',
    hourglass: 'hourglass_empty hourglass_bottom',
    history: 'history history_toggle_off',
    shieldAlert: 'gpp_maybe',
    archive: 'folder_zip',
    folder: 'folder_open folder',
    flag: 'flag',
    fingerprint: 'fingerprint',
    pencil: 'edit edit_note',
    grip: 'drag_indicator',
    pie: 'donut_large',
    minusCircle: 'do_not_disturb_on',
    server: 'dns',
    period: 'date_range',
    calendar: 'calendar_today',
    grid: 'dashboard_customize',
    cross: 'cancel',
    building: 'business',
    scale: 'balance',
    badge: 'badge',
    stamp: 'approval',
    fork: 'alt_route',
    talkAdd: 'add_comment',
    tree: 'account_tree',
    bank: 'account_balance',
};
const OF = new Map(Object.entries(NAMES).flatMap(([ours, theirs]) => theirs.split(' ').map((one) => [one, ours])));

const files = ['lib', 'test'].flatMap((folder) =>
    readdirSync(join(MOBILE, folder), { recursive: true }).filter((file) => file.endsWith('.dart')).map((file) => join(MOBILE, folder, file)));
const unknown = [];
let [turned, left] = [0, 0];

for (const file of files) {
    const name = relative(MOBILE, file);
    if (name === KIT || name === 'test/icons_test.dart') continue;
    const before = readFileSync(file, 'utf8');
    let used = false;
    const after = before.replace(/(?<![\w.])Icons\.(\w+)/g, (whole, theirs) => {
        const ours = OF.get(theirs) ?? OF.get(theirs.replace(/_(rounded|outlined|outline|sharp)/g, ''));
        if (!ours) {
            unknown.push(`${name}: ${whole}`);
            return whole;
        }
        used = true;
        return `Signs.${ours}`;
    });
    if (!used) continue;
    left++;
    if (process.argv.includes('--check')) continue;
    turned++;
    writeFileSync(file, imported(after, name));
}

/** The kit is imported where it is used: among the relative imports of the app, or as the package in a test. */
function imported(source, name) {
    const from = name.startsWith('test/')
        ? 'package:premier_dashboard/ui/kit/signs.dart'
        : relative(dirname(join(MOBILE, name)), join(MOBILE, KIT)).replace(/^(?!\.)/, '');
    if (/^part of /m.test(source) || source.includes(`'${from}'`) || source.includes("kit/kit.dart'")) return source;
    const lines = source.split('\n');
    const line = `import '${from}';`;
    const isPackage = (one) => /^import '(dart|package):/.test(one);
    const imports = lines.map((one, at) => [one, at]).filter(([one]) => one.startsWith("import '"));
    const group = imports.filter(([one]) => isPackage(one) === from.startsWith('package:'));
    // An import may run over several lines: it ends where its semicolon is.
    const endOf = (at) => { while (!lines[at].includes(';')) at++; return at; };
    if (!group.length) lines.splice(endOf(imports.at(-1)[1]) + 1, 0, '', line);
    else {
        const next = group.find(([one]) => one > line);
        lines.splice(next ? next[1] : endOf(group.at(-1)[1]) + 1, 0, line);
    }

    return lines.join('\n');
}

if (unknown.length) console.log([...new Set(unknown)].join('\n'));
console.log(process.argv.includes('--check') ? `${left} files hold icons that are not from the kit` : `${turned} files turned`);
process.exitCode = process.argv.includes('--check') && left + unknown.length ? 1 : 0;
