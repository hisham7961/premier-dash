/// A report as an adviser from outside reads it: how many lines it came to and what they are, how to take it along, and
/// the lines. What nearly all lines agree on is said once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show amidLine;
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'area_pieces.dart' show SmallWords;
import 'compliance_pieces.dart' show ActBar, LeadWord, PageAct, restOf;
import 'paper_pieces.dart' show ActRow, HeldTogether, RecordAct;
import 'portal_pieces.dart' show leftUntil;

/// How a cell of a report reads, or nothing where it is empty.
String wordsOfCell(BuildContext context, Json column, Object? cell) {
  final strings = Strings.of(context);
  final formats = formatsOf(context);

  return switch (cell) {
    null || '' => '',
    final bool answer => strings(answer ? 'legal.compliance.yes' : 'legal.compliance.no'),
    final Map<dynamic, dynamic> both =>
      '${both[strings.isArabic ? 'ar' : 'en'] ?? both['en'] ?? both['ar'] ?? ''}',
    _ when column['type'] == 'date' => formats.date('$cell'),
    final num n when column['type'] == 'number' => formats.count(n),
    // A fingerprint is compared and never read out: its start is enough to find it by.
    _ when column['key'] == 'sha256' => isolated('$cell'.substring(0, 12)),
    _ => isolated('$cell'),
  };
}

/// The lines of a report as they were read, by the names of their columns.
class GivenLines {
  GivenLines(this.columns, List<Object?> rows)
    : rows = [
        for (final row in rows)
          {
            for (final (at, cell) in listOf(row).indexed)
              if (at < columns.length) '${columns[at]['key']}': cell,
          },
      ];

  final List<Json> columns;
  final List<Json> rows;

  Json columnOf(String key) => columns.where((one) => one['key'] == key).firstOrNull ?? const {};
  bool _has(String key) => columns.any((one) => one['key'] == key);

  /// What tells the lines of a report apart at one look: where they stand, or what they hold up.
  String? get _telling => const ['standing', 'status', 'supports_a'].where(_has).firstOrNull;

  /// The lines by what tells them apart, the largest heap first. Those that have a day to meet are behind it or not.
  List<(String, int, HueStep Function(Spectrum))> heaps(BuildContext context) {
    final strings = Strings.of(context);
    if (_has('days_left') && !_has('standing')) {
      final behind = [
        for (final row in rows)
          if (row['days_left'] case final num left when left < 0) row,
      ].length;

      return [
        if (behind > 0) (strings('legal.portal.reports.behind'), behind, (hues) => hues.coral),
        if (rows.length > behind)
          (strings('legal.portal.reports.ahead'), rows.length - behind, (hues) => hues.sky),
      ];
    }
    final telling = _telling;
    if (telling == null) return const [];

    final heaps = <String, int>{};
    final wanted = <String, HueStep Function(Spectrum)?>{};
    for (final row in rows) {
      final said = wordsOfCell(context, columnOf(telling), row[telling]);
      final name = said.isEmpty ? strings('legal.compliance.form.notRecorded') : said;
      heaps.update(name, (n) => n + 1, ifAbsent: () => 1);
      wanted[name] = _hues[mapOf(row[telling])['en']];
    }
    final names = heaps.keys.toList()..sort((a, b) => heaps[b]!.compareTo(heaps[a]!));

    // A heap whose hue is taken, or that has none of its own, takes the next in the order that nobody wants.
    final taken = <HueStep Function(Spectrum)>{};
    final free = [
      for (final hue in _order)
        if (!wanted.containsValue(hue)) hue,
    ];
    HueStep Function(Spectrum) hueOf(String name) {
      final own = wanted[name];
      if (own != null && taken.add(own)) return own;

      return free.isEmpty ? _mute : free.removeAt(0);
    }

    return [for (final name in names) (name, heaps[name]!, hueOf(name))];
  }

  /// What more than half of the lines say in a column of few answers. It is said once under them.
  Map<String, String> usual(BuildContext context) {
    if (rows.length < 4) return const {};

    return {
      for (final key in const ['standing', 'status', 'supports_a', 'jurisdiction', 'module'])
        if (_has(key)) key: ?_most(context, key),
    };
  }

  String? _most(BuildContext context, String key) {
    final counted = <String, int>{};
    for (final row in rows) {
      counted.update(
        wordsOfCell(context, columnOf(key), row[key]),
        (n) => n + 1,
        ifAbsent: () => 1,
      );
    }
    final most = counted.entries.reduce((a, b) => b.value > a.value ? b : a);

    return most.key.isNotEmpty && most.value * 2 > rows.length ? most.key : null;
  }

  static HueStep _teal(Spectrum hues) => hues.teal;
  static HueStep _coral(Spectrum hues) => hues.coral;
  static HueStep _amber(Spectrum hues) => hues.amber;
  static HueStep _mute(Spectrum hues) => hues.mute;
  static HueStep _violet(Spectrum hues) => hues.violet;
  static HueStep _azure(Spectrum hues) => hues.azure;
  static HueStep _orchid(Spectrum hues) => hues.orchid;
  static HueStep _sky(Spectrum hues) => hues.sky;
  static const _order = [_violet, _azure, _orchid, _sky, _teal, _amber, _coral];

  /// The states whose matter has a hue. The server names them and sends no code with them.
  static const _hues = {
    'Met': _teal,
    'Current': _teal,
    'Not met': _coral,
    'Expired': _coral,
    'Needs review': _amber,
    'Running out': _amber,
    'Not assessed': _mute,
    'Does not count': _mute,
  };
}

/// The report laid out: what it came to with its file in reach, and the lines, beside each other where there is room.
class GivenReport extends StatelessWidget {
  const GivenReport({
    super.key,
    required this.lead,
    required this.lines,
    required this.total,
    required this.takes,
    required this.others,
    required this.leftOut,
    required this.onMore,
    this.waited,
    this.besides = const [],
  });

  final Widget Function(Cuts? grip) lead;
  final GivenLines lines;
  final int total;

  /// The ways to take it along. None where it is to be read only.
  final List<RecordAct> takes;
  final List<PageAct> others;

  /// What the list does not hold, and why.
  final List<String> leftOut;
  final VoidCallback onMore;
  final Widget? waited;

  /// What else can be had here, before the lines, which may be many.
  final List<Widget> besides;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final usual = lines.usual(context);

    return Sides([
      if (takes.isEmpty)
        lead(null)
      else
        HeldTogether(
          above: lead,
          below: (grip) => TakeAlong(takes, waited: waited, grip: grip),
        ),
      ...besides,
      Aside(
        RowPanel(
          foot: others.isEmpty ? null : ActBar(others: others),
          children: [
            if (lines.rows.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: ProseText(strings('legal.compliance.report.none')),
              ),
            for (final row in lines.rows) GivenLine(lines, row, usual: usual),
            ...restOf(context, shown: lines.rows.length, total: total, onMore: onMore),
            SmallWords([
              if (usual.isNotEmpty)
                strings('legal.adviser.assign.unless', {
                  'what': together(strings, [for (final one in usual.values) amidLine(one)]),
                }),
              ...leftOut,
            ]),
          ],
        ),
      ),
    ]);
  }
}

/// How many lines the report came to and what they are, a dot for each: whole where it was read, a ring where it follows
/// further down. Which report it is and what it is narrowed to stand first, for both can be changed.
class GivenLead extends StatelessWidget {
  const GivenLead({
    super.key,
    required this.name,
    required this.house,
    required this.about,
    required this.picks,
    required this.total,
    required this.lines,
    this.isToRead = false,
    this.grip,
  });

  /// The report by its name, where nothing else can be chosen.
  final String? name;

  /// Whose registers it was drawn from, where the page does not say it over them.
  final String? house;
  final String about;
  final List<ScopePick> picks;
  final int total;
  final GivenLines lines;

  /// No file of it may be taken.
  final bool isToRead;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    title: name,
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final formats = formatsOf(context);
        final heaps = lines.heaps(context);
        final rest = total - lines.rows.length;
        final said = [
          for (final (name, count, _) in heaps) '$name ${isolated(formats.count(count))}',
          if (rest > 0 && heaps.isNotEmpty)
            '${strings('legal.portal.reports.further')} ${isolated(formats.count(rest))}',
        ];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            // Two at most: they go into a second line before one of them runs out of the piece.
            Wrap(spacing: Space.two, runSpacing: Space.two, children: picks),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                LeadWord(
                  total == 0
                      ? formats.count(total)
                      : strings.plural('legal.compliance.report.lines', total),
                ),
                ProseText(about, style: context.type.bodyMedium),
              ],
            ),
            if (heaps.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  CountDots(
                    [
                      ...heaps,
                      if (rest > 0)
                        (strings('legal.portal.reports.further'), rest, (hues) => hues.mute),
                    ],
                    unsure: {if (rest > 0) heaps.length},
                    says: together(strings, said),
                  ),
                  ExcludeSemantics(
                    child: Wrap(
                      spacing: Space.four,
                      runSpacing: Space.one,
                      children: [
                        for (final (at, words) in said.indexed)
                          Row(
                            mainAxisSize: MainAxisSize.min,
                            spacing: Space.two,
                            children: [
                              if (at < heaps.length)
                                HueMark(heaps[at].$3)
                              else
                                Container(
                                  width: Space.three,
                                  height: Space.three,
                                  decoration: BoxDecoration(
                                    shape: BoxShape.circle,
                                    border: Border.all(color: context.hues.mute.hue),
                                  ),
                                ),
                              Flexible(child: Text(words, style: context.type.bodySmall)),
                            ],
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            AboveGrip(
              grip,
              child: SmallWords([
                if (house case final whose?) isolated(whose),
                if (isToRead) strings('legal.adviser.assign.toRead'),
              ]),
            ),
          ],
        );
      },
    ),
  );
}

/// Taking the lines along, on the signal: the same lines in the same columns, in the form the reader wants them.
class TakeAlong extends StatelessWidget {
  const TakeAlong(this.acts, {super.key, this.grip, this.waited});

  final List<RecordAct> acts;
  final Cuts? grip;

  /// How a file stands that is being written.
  final Widget? waited;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(strings('legal.portal.reports.take'))),
            ProseText(strings('legal.portal.reports.takeNote'), style: context.type.bodyMedium),
            ?waited,
            ActRow(acts),
          ],
        ),
      ),
    );
  }
}

/// One line: what it is called, the day it has to be met by or what sets it apart, and everything else under it.
class GivenLine extends StatelessWidget {
  const GivenLine(this.lines, this.row, {super.key, required this.usual});

  final GivenLines lines;
  final Json row;
  final Map<String, String> usual;

  static const _names = ['title', 'label', 'document'];
  static const _apart = [
    'entity',
    'result',
    'standing',
    'status',
    'supports',
    'supports_a',
    'kind',
    'module',
  ];

  /// A company or a record by its own name keeps its capital wherever it stands in the line.
  static bool _isName(String key) => const {'entity', 'supports'}.contains(key);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String words(String key) => wordsOfCell(context, lines.columnOf(key), row[key]);
    final filled = [
      for (final column in lines.columns)
        if (words('${column['key']}').isNotEmpty) '${column['key']}',
    ];
    final name = [
      ..._names,
      ...filled,
    ].where((key) => key != 'entity' && filled.contains(key)).firstOrNull;
    final day = filled.contains('due_on') ? row['due_on'] : null;
    // What happens on the day reads on into the day itself.
    final met = day == null
        ? null
        : [
            filled.contains('event') ? words('event') : said(strings, lines.columnOf('due_on')),
            isolated(formatsOf(context).dayInList('$day')),
          ].join(' ');
    final told = [
      ?met,
      for (final key in _apart)
        if (key != name && filled.contains(key) && usual[key] != words(key))
          _isName(key) ? isolated(words(key)) : words(key),
    ].take(3).toList();
    final left = leftUntil(strings, day);

    return FoldRow(
      name: name == null ? strings('legal.compliance.form.notRecorded') : words(name),
      about: told.isEmpty
          ? null
          : together(strings, [told.first, for (final one in told.skip(1)) amidLine(one)]),
      beneath: left == null
          ? null
          : left.isLate
          ? NewsMark(left.text, news: News.critical)
          : Text(left.text, style: context.type.titleSmall),
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: Pairs([
          for (final key in filled)
            if (key != name) (said(strings, lines.columnOf(key)), words(key)),
        ]),
      ),
    );
  }
}
