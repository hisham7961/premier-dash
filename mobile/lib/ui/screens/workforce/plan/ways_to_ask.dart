/// What can be asked of the Chief of Staff: the few that can be asked with one press, and all of them by the matter
/// they are about. The server names every way by its key and says whether it fits what the companies do; a way that is
/// not known here stands under the last matter, never nowhere.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../parts/asking.dart' show QuietLine;
import 'plan_words.dart';

/// One matter: its name in the words, its sign, its hue and its ways, those that fit first.
typedef AskMatter = ({String key, IconData sign, HueStep Function(Spectrum) hue, List<Json> ways});

/// The matters in the order of the web, each with the ways it holds (`lib/workforce/ways.js`).
final _matters = <(String, IconData, HueStep Function(Spectrum), List<String>)>[
  ('day', Signs.period, (hues) => hues.petrol, ['morning', 'end_of_the_day', 'plan_of_a_quarter']),
  (
    'money',
    Signs.wallet,
    (hues) => hues.azure,
    [
      'month_of_finance',
      'pressure_on_cash',
      'collecting',
      'dear_month',
      'missing_payout',
      'investment',
    ],
  ),
  (
    'trade',
    Signs.box,
    (hues) => hues.violet,
    [
      'falling_margin',
      'keeping_subscribers',
      'campaign_in_question',
      'reorder',
      'late_consignment',
    ],
  ),
  (
    'law',
    Signs.scale,
    (hues) => hues.mute,
    ['compliance_health', 'contract', 'rules_of_a_product'],
  ),
  ('market', Signs.map, (hues) => hues.sky, ['launch', 'enter_a_market', 'move_of_a_rival']),
  (
    'systems',
    Signs.server,
    (hues) => hues.teal,
    ['quality_of_data', 'source_ended', 'dearer_cloud'],
  ),
];

/// The examples in whole sentences, and the way each of them is about.
const examples = {'launch': 'launch', 'cash': 'pressure_on_cash', 'order': 'reorder'};

List<AskMatter> waysByMatter(List<Json> ways) {
  final known = {for (final (_, _, _, keys) in _matters) ...keys};
  List<Json> sorted(Iterable<Json> those) => [
    for (final fits in const [true, false])
      for (final one in those)
        if ((one['fits'] != false) == fits) one,
  ];

  return [
    for (final (key, sign, hue, keys) in [
      ..._matters,
      (
        'other',
        Signs.more,
        (Spectrum hues) => hues.mute,
        [
          for (final one in ways)
            if (!known.contains(one['key'])) '${one['key']}',
        ],
      ),
    ])
      if (sorted([
            for (final name in keys)
              for (final one in ways)
                if (one['key'] == name) one,
          ])
          case final those when those.isNotEmpty)
        (key: key, sign: sign, hue: hue, ways: those),
  ];
}

/// One of each matter that fits and needs nothing said besides, those made for what the companies do before the rest;
/// none that an example asks for.
List<Json> waysAtOnce(List<Json> ways, {int most = 4}) {
  bool can(Json one) =>
      one['fits'] != false &&
      !examples.containsValue(one['key']) &&
      !rowsOf(one['takes']).any((need) => (need['needed'] ?? need['required']) == true);
  final firsts = [
    for (final matter in waysByMatter(ways))
      if (matter.ways.where(can).toList() case final those when those.isNotEmpty)
        those.where((one) => one['fits'] == true).firstOrNull ?? those.first,
  ];

  return [
    for (final made in const [true, false])
      for (final one in firsts)
        if ((one['fits'] == true) == made) one,
  ].take(most).toList();
}

String _own(Strings strings, Json one, String key) =>
    inLanguage(strings, one[key], one['${key}_ar']) ?? '';

/// The few ways that fit now and need nothing said besides: a press on one asks for its plan.
class WaysAtOnce extends StatelessWidget {
  const WaysAtOnce(this.ways, {super.key, required this.use, this.grip});

  final List<Json> ways;
  final void Function(Json way)? use;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.sky,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final title = Headline(chiefSay(strings, 'ask.ready'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: title) else title,
            const SizedBox(height: Space.two),
            for (final one in ways)
              EntryRow(
                name: _own(strings, one, 'name'),
                about: _own(strings, one, 'purpose'),
                goesOn: true,
                onTap: use == null ? null : () => use!(one),
              ),
          ],
        );
      },
    ),
  );
}

/// All that can be asked for, by its matter: closed, a matter tells the names of its ways; opened, each of them says
/// what it answers, and under it what it ends in, who decides, what it has to know and its parts.
List<Widget> matterRows(BuildContext context, List<Json> ways, {void Function(Json way)? use}) {
  final strings = Strings.of(context);

  return [
    for (final matter in waysByMatter(ways))
      FoldRow(
        key: ValueKey(matter.key),
        name: chiefSay(strings, 'ask.matter.${matter.key}'),
        lead: SignMark(matter.sign, hue: matter.hue),
        about: together(
          strings,
          amidLines([for (final one in matter.ways) _own(strings, one, 'name')]),
        ),
        isAboutKept: false,
        within: (_) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [for (final one in matter.ways) _WayRow(one, use: use)],
        ),
      ),
  ];
}

class _WayRow extends StatelessWidget {
  const _WayRow(this.way, {required this.use});

  final Json way;
  final void Function(Json way)? use;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => chiefSay(strings, 'ask.$key');
    final steps = rowsOf(way['steps']);
    final needs = [
      for (final need in rowsOf(way['takes']))
        if (need['needed'] == true)
          strings.or('workforce.chief.understood.takes.${need['key']}', '${need['key']}'),
    ];

    return FoldRow(
      name: _own(strings, way, 'name'),
      about: _own(strings, way, 'purpose'),
      beneath: way['fits'] == false ? QuietLine(t('doesNotFit')) : null,
      within: (_) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          for (final (label, words) in [
            (t('endsIn'), _own(strings, way, 'result')),
            (chiefSay(strings, 'understood.decides'), saidOf(strings, way['decides']) ?? ''),
            if (needs.isNotEmpty) (t('takes'), formatsOf(context).list(needs)),
            (
              strings.plural('workforce.chief.plan.parts', steps.length),
              formatsOf(context).list([for (final step in steps) partTitle(strings, step)]),
            ),
          ])
            if (words.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(label, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
                  ProseText(words),
                ],
              ),
          if (use case final ask?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(t('use'), onPressed: () => ask(way)),
            ),
        ],
      ),
    );
  }
}
