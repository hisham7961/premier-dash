/// Several companies beside one another, drawn: how healthy each is, what waits in each, what goes wrong in each, and
/// every other matter with all of them on one scale.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/law_pieces.dart' show IfAny;
import '../parts/charts.dart' show Bead, Beads, Lengths;
import '../parts/facts.dart' show kindOf;
import '../parts/said.dart';
import 'group_frame.dart';
import 'group_words.dart';

/// What one line over several companies says of one of them.
class OfOne {
  const OfOne(this.company, this.of);

  final Object? company;

  /// `{company_id, fact, why_none}`.
  final Json of;

  static OfOne at(Json line, Object? company) => OfOne(
    company,
    rowsOf(line['of']).where((of) => of['company_id'] == company).firstOrNull ?? const {},
  );

  Json get fact => mapOf(of['fact']);
  Json get figure => mapOf(fact['figure']);
  Metric get metric => Metric.from(figure['metric']);

  /// Books in two accounts are told one by one: there is no sum of them.
  List<Json> get books => rowsOf(figure['parts']);

  /// A value, a figure, or one for each of its books.
  bool get isTold =>
      fact['value'] != null || metric.isAvailable || metric.isRange || books.isNotEmpty;

  /// As a length, where it is one amount.
  double? get amount => fact['value'] != null
      ? double.tryParse('${fact['value']}')
      : metric.isAvailable
      ? shareOf(metric.raw)?.toDouble()
      : null;

  double? get known => shareOf(fact['coverage'])?.toDouble();
  VoidCallback? open(BuildContext context, GroupDesk desk) =>
      desk.into(context, fact['link'], company);

  /// Why nothing is known of it, for this company and no other.
  String whyNot(BuildContext context) {
    final strings = Strings.of(context);

    return sentenceOf(strings, fact['why_none']) ??
        sentenceOf(strings, of['why_none']) ??
        (mapOrNull(fact['figure']) == null
            ? null
            : metric.refusalText(strings.isArabic, strings.or, '')) ??
        notKnown(context);
  }

  /// What has to be known to read it: the day it stands for, what is not in it, and how much of it is known.
  List<String> readBy(BuildContext context, {bool saysDay = true}) => [
    if (saysDay)
      if (fact['as_of'] case final String day)
        told(context, 'lines.asOf', {'day': formatsOf(context).date(day)}),
    if (isTold) ?sentenceOf(Strings.of(context), fact['why_none']),
    if (known case final share? when isTold && share < 100)
      Strings.of(context)('strategy.parts.coverage.says', {'share': shareText(share)}),
  ];
}

/// A figure or a value as it stands in a cell. Nothing where it is not known: whoever draws it says so.
class AmountOfOne extends StatelessWidget {
  const AmountOfOne(this.one, {super.key, this.size = FigureSize.row});

  final OfOne one;
  final FigureSize size;

  @override
  Widget build(BuildContext context) {
    final value = one.fact['value'];
    final metric = one.metric;

    if (one.books.isNotEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final book in one.books) ...[
            Text(isolated('${book['name'] ?? ''}'), style: context.type.bodySmall),
            Figure(
              Metric.from(book['metric']),
              kind: kindOf(one.figure, Metric.from(book['metric'])),
            ),
          ],
        ],
      );
    }
    if (value == null) return Figure(metric, kind: kindOf(one.figure, metric), size: size);

    return Decimal.tryParse('$value') == null
        ? Text(isolated('$value'), style: context.type.titleSmall)
        : Text(
            pointsText(Strings.of(context), value) ?? '',
            textDirection: TextDirection.ltr,
            style: size.style(context),
          );
  }
}

/// A line by what it is about.
const _about = {
  'plans': ['plans.', 'board.', 'group.', 'guard.'],
  'markets': ['markets.', 'chances.'],
  'outside': ['presence.', 'rivals.', 'look.'],
  'profile': ['know.'],
};

/// What goes wrong is coral, what is outside is sky, money that is asked for is amber, and the rest is in order.
HueStep hueOfLineOf(Object? key, Spectrum hues) => switch ('$key') {
  'guard.incidents' || 'plans.late' || 'presence.open' => hues.coral,
  final it when it.startsWith('group.') => hues.amber,
  final it when _about['outside']!.any(it.startsWith) || it.startsWith('markets.') => hues.sky,
  final it when it.startsWith('chances.') => hues.violet,
  _ => hues.teal,
};

/// All lines of an overview, each in its place on the page.
class Standing {
  Standing(Json data) : companies = rowsOf(data['companies']), _all = rowsOf(data['lines']);

  static const _first = ['guard.incidents', 'board.decisions', 'group.capital_asked'];

  final List<Json> companies;
  final List<Json> _all;

  Json? _named(String key) => _all.where((line) => line['key'] == key).firstOrNull;
  bool _tells(Json line) => rowsOf(line['of']).any((of) => OfOne(of['company_id'], of).isTold);
  bool _isHealth(Json line) => '${line['key']}'.startsWith('plans.health');

  Json? get decisions => _knownOf('board.decisions');
  Json? get asked => _knownOf('group.capital_asked');
  Json? get incidents => _knownOf('guard.incidents');
  Json? _knownOf(String key) => switch (_named(key)) {
    final line? when _tells(line) => line,
    _ => null,
  };

  /// A company is measured by its own kind of business, and every kind has a line of its own.
  OfOne healthOf(Object? company) {
    final own = [
      for (final line in _all)
        if (_isHealth(line)) OfOne.at(line, company),
    ];

    return own.where((one) => one.isTold).firstOrNull ??
        own.firstOrNull ??
        OfOne(company, const {});
  }

  /// The server names the kind of business in brackets behind the name of the figure.
  String? kindOfHealth(Strings strings, OfOne health) =>
      RegExp(r'\(([^()]+)\)\s*$')
          .firstMatch(sentenceOf(strings, health.fact['title']) ?? '')
          ?.group(1);

  /// What is none for every one of them.
  bool isNought(Json line) {
    final of = rowsOf(line['of']);

    return of.isNotEmpty &&
        of.every(
          (of) => OfOne(of['company_id'], of).amount == 0 && of['fact']?['why_none'] == null,
        );
  }

  List<Json> get _rest => [
    for (final line in _all)
      if (!_isHealth(line) && !_first.contains(line['key'])) line,
  ];

  List<Json> get unknown => [
    for (final line in _all)
      if (!_tells(line) && !_isHealth(line)) line,
  ];

  List<Json> get nought => [
    for (final line in _rest)
      if (isNought(line)) line,
  ];

  /// What differs, by what it is about.
  Map<String, List<Json>> get matters => {
    for (final about in [..._about.keys, 'other'])
      if ([
            for (final line in _rest)
              if (_tells(line) && !isNought(line) && _aboutOf(line) == about) line,
          ]
          case final lines when lines.isNotEmpty)
        about: lines,
  };

  static String _aboutOf(Json line) =>
      _about.entries.where((it) => it.value.any('${line['key']}'.startsWith)).firstOrNull?.key ??
      'other';
}

/// How healthy each is: half a ring for each of two, a bar of a hundred for each of more. Each is reckoned by the
/// measure of its own kind of business, so they are never put in an order.
class HealthOfEach extends StatelessWidget {
  const HealthOfEach(this.desk, this.standing, {super.key, required this.called, this.grip});

  final GroupDesk desk;
  final Standing standing;
  final Called called;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: told(context, 'phone.health'),
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          LayoutBuilder(
            builder: (context, room) {
              final half = (room.maxWidth - Space.four) / 2;
              final isPair =
                  standing.companies.length == 2 &&
                  half >= 132 * MediaQuery.textScalerOf(context).scale(1);

              return isPair
                  ? Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      spacing: Space.four,
                      children: [
                        for (final one in standing.companies)
                          Expanded(child: _ring(context, one, half > 220 ? 220 : half)),
                      ],
                    )
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.two,
                      children: [for (final one in standing.companies) _bar(context, one)],
                    );
            },
          ),
          if (_notes(context) case final notes when notes.isNotEmpty)
            SaidLines(notes, isQuiet: true),
          AboveGrip(
            grip,
            child: Text(
              told(context, 'phone.ownMeasure'),
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
        ],
      ),
    ),
  );

  /// That a part did not answer, or is kept from this reader.
  List<String> _notes(BuildContext context) => [
    for (final one in standing.companies) ...[
      ?sentenceOf(Strings.of(context), one['standing']),
      if (shareOf(one['parts_that_failed'])?.toInt() ?? 0 case final failed when failed > 0)
        toldOf(context, 'lines.failed', failed, {'company': called(one['id'])}),
      if (one['withheld'] == true) told(context, 'lines.withheld', {'company': called(one['id'])}),
    ],
  ];

  List<String> _read(BuildContext context, OfOne health, Json one) => [
    if (one['is_planned'] == true) told(context, 'lines.isPlanned'),
    if (health.isTold) ?standing.kindOfHealth(Strings.of(context), health),
    if (health.isTold) ...health.readBy(context) else health.whyNot(context),
  ];

  Widget _ring(BuildContext context, Json one, double wide) {
    final health = standing.healthOf(one['id']);
    final name = called(one['id']);
    final written = pointsText(Strings.of(context), health.fact['value']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _Way(
          health.open(context, desk),
          says: written == null
              ? told(context, 'stand.noHealth', {'company': name})
              : told(context, 'stand.healthOf', {'company': name, 'value': written}),
          child: Center(
            child: Gauge(
              value: health.amount,
              written: written ?? notKnown(context),
              wide: wide,
              color: context.hues.teal.hue,
            ),
          ),
        ),
        _Way(
          desk.into(context, '/strategy/knowledge', one['id']),
          isUnder: true,
          child: NameText(name, style: context.type.titleSmall),
        ),
        _Said(_read(context, health, one)),
      ],
    );
  }

  Widget _bar(BuildContext context, Json one) {
    final health = standing.healthOf(one['id']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        NameAndFigure(
          least: 96,
          way: Directionality.of(context),
          children: [
            _Way(
              desk.into(context, '/strategy/knowledge', one['id']),
              child: NameText(called(one['id']), style: context.type.titleSmall),
            ),
            if (health.isTold)
              _Way(health.open(context, desk), child: AmountOfOne(health, size: FigureSize.high))
            else
              Text(
                notKnown(context),
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
          ],
        ),
        Lengths(
          [
            [if (health.amount case final amount?) (amount, context.hues.teal)],
          ],
          most: 100,
          high: 18,
        ),
        const SizedBox(height: Space.one),
        _Said(_read(context, health, one)),
      ],
    );
  }
}

/// A name or a figure that leads on, as high as a finger.
class _Way extends StatelessWidget {
  const _Way(this.open, {required this.child, this.says, this.isUnder = false});

  final VoidCallback? open;
  final Widget child;
  final String? says;

  /// It stands under a drawing beside others, and its first line on the line of theirs.
  final bool isUnder;

  @override
  Widget build(BuildContext context) {
    final own = says == null ? child : Semantics(label: says, excludeSemantics: true, child: child);
    if (open == null) return own;

    return Semantics(
      link: true,
      child: InkWell(
        onTap: open,
        borderRadius: BorderRadius.circular(Corner.tile),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Align(
            alignment: isUnder ? AlignmentDirectional.topStart : AlignmentDirectional.centerStart,
            widthFactor: 1,
            heightFactor: 1,
            child: own,
          ),
        ),
      ),
    );
  }
}

class _Said extends StatelessWidget {
  const _Said(this.lines);

  final List<String> lines;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      for (final line in lines)
        ProseText(line, style: context.type.bodySmall?.copyWith(color: context.shades.text2)),
    ],
  );
}

/// What waits to be decided, a dot for each, and the capital that is asked for in the currency of who asks. Lime where
/// this reader has a hand in it.
class WaitsInEach extends StatelessWidget {
  const WaitsInEach(this.desk, this.standing, {super.key, required this.called, this.grip});

  final GroupDesk desk;
  final Standing standing;
  final Called called;
  final Cuts? grip;

  /// More than these are a bar and no dots.
  static const _countable = 24;

  static bool isFor(Standing standing) => standing.decisions != null || standing.asked != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (decisions, asked) = (standing.decisions, standing.asked);
    final of = [
      for (final one in standing.companies)
        if (decisions != null) OfOne.at(decisions, one['id']),
    ]..sort((one, other) => (other.amount ?? -1).compareTo(one.amount ?? -1));
    final sums = [
      for (final one in standing.companies)
        if (asked != null)
          if (OfOne.at(asked, one['id']) case final sum when sum.isTold) sum,
    ];
    final waits = of.any((one) => (one.amount ?? 0) > 0) || sums.isNotEmpty;
    final mayAct = desk.writes || desk.can('strategy.approve');

    return Tile(
      rank: waits && mayAct ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(sentenceOf(strings, (decisions ?? asked)!['title']) ?? ''),
            ),
            for (final one in of)
              EntryRow(
                name: called(one.company),
                about: one.isTold
                    ? one.readBy(context, saysDay: false).join('\n').ifAny
                    : one.whyNot(context),
                figure: one.isTold ? AmountOfOne(one, size: FigureSize.head) : null,
                beneath: switch (one.amount?.toInt()) {
                  final many? when many > 0 && many <= _countable => Beads(
                    List.filled(many, (context.hues.lime, Bead.done)),
                    size: 14,
                  ),
                  _ => null,
                },
                onTap: one.open(context, desk),
                goesOn: one.open(context, desk) != null,
              ),
            if (sums.isNotEmpty) ...[
              if (decisions != null)
                Semantics(
                  header: true,
                  child: Text(
                    sentenceOf(strings, asked!['title']) ?? '',
                    style: context.type.titleSmall,
                  ),
                ),
              for (final one in sums)
                EntryRow(
                  name: called(one.company),
                  about: one.readBy(context, saysDay: false).join('\n').ifAny,
                  figure: AmountOfOne(one),
                  onTap: one.open(context, desk),
                  goesOn: one.open(context, desk) != null,
                ),
            ],
          ],
        ),
      ),
    );
  }
}

/// What goes wrong in each, on a block of its own.
class WrongInEach extends StatelessWidget {
  const WrongInEach(this.desk, this.standing, {super.key, required this.called});

  final GroupDesk desk;
  final Standing standing;
  final Called called;

  @override
  Widget build(BuildContext context) {
    final line = standing.incidents!;
    final of = [for (final one in standing.companies) OfOne.at(line, one['id'])];
    final most = of.fold(0.0, (most, one) => (one.amount ?? 0) > most ? one.amount! : most);

    return Tile(
      block: most > 0 ? (hues) => hues.coral : null,
      title: sentenceOf(Strings.of(context), line['title']),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            for (final one in of)
              EntryRow(
                name: called(one.company),
                about: one.isTold ? null : one.whyNot(context),
                figure: one.isTold ? AmountOfOne(one, size: FigureSize.high) : null,
                beneath: most > 0 && (one.amount ?? 0) > 0
                    ? Lengths(
                        [
                          [(one.amount!, context.hues.coral)],
                        ],
                        most: most,
                        high: 18,
                      )
                    : null,
                onTap: one.open(context, desk),
                goesOn: one.open(context, desk) != null,
              ),
          ],
        ),
      ),
    );
  }
}

/// The matters of one kind, all companies on one scale each. Pressed, a matter says of each what it rests on and leads
/// to its page.
class MattersOfAll extends StatelessWidget {
  const MattersOfAll(
    this.desk,
    this.standing, {
    super.key,
    required this.title,
    required this.lines,
    required this.called,
  });

  final GroupDesk desk;
  final Standing standing;
  final String title;
  final List<Json> lines;
  final Called called;

  @override
  Widget build(BuildContext context) => LayoutBuilder(
    builder: (context, room) {
      final ids = [for (final one in standing.companies) one['id']];
      final isBeside =
          (room.maxWidth - Tile.room.horizontal) / ids.length >=
          136 * MediaQuery.textScalerOf(context).scale(1);

      return RowPanel(
        title: title,
        children: [
          if (isBeside) NamesOver([for (final id in ids) called(id)]),
          for (final line in lines)
            FoldRow(
              key: ValueKey(line['key']),
              name: sentenceOf(Strings.of(context), line['title']) ?? '',
              beneath: _each(context, line, ids, isBeside),
              isBeneathKept: false,
              within: (context) => EachOnItsOwn(desk, line, ids, called: called),
            ),
        ],
      );
    },
  );

  Widget _each(BuildContext context, Json line, List<Object?> ids, bool isBeside) {
    final of = [for (final id in ids) OfOne.at(line, id)];
    final told = [
      for (final one in of)
        if (one.amount != null) one,
    ];
    // No length on one scale holds two currencies, and a length for one alone says nothing.
    final isOneScale = {for (final one in told) one.metric.currency}.length == 1 && told.length > 1;
    final most = told.fold(0.0, (most, one) => one.amount!.abs() > most ? one.amount!.abs() : most);
    Widget? length(OfOne one) => isOneScale && most > 0 && one.amount != null
        ? Lengths(
            [
              [(one.amount!.abs(), hueOfLineOf(line['key'], context.hues))],
            ],
            most: most,
            high: 10,
          )
        : null;
    Widget amount(OfOne one) => one.isTold
        ? AmountOfOne(one, size: isBeside ? FigureSize.head : FigureSize.row)
        : Text(
            notKnown(context),
            style: context.type.bodySmall?.copyWith(color: context.shades.text3),
          );

    return isBeside
        ? Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            spacing: Space.four,
            children: [
              for (final one in of)
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [amount(one), ?length(one)],
                  ),
                ),
            ],
          )
        : Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              for (final one in of)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    NameAndFigure(
                      least: 96,
                      way: Directionality.of(context),
                      children: [
                        NameText(called(one.company), style: context.type.bodyMedium),
                        amount(one),
                      ],
                    ),
                    ?length(one),
                  ],
                ),
            ],
          );
  }
}

/// The names of the companies over their columns, said once for all rows under them.
class NamesOver extends StatelessWidget {
  const NamesOver(this.names, {super.key});

  final List<String> names;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: Space.one),
    child: Row(
      crossAxisAlignment: CrossAxisAlignment.end,
      spacing: Space.four,
      children: [
        for (final name in names)
          Expanded(
            child: NameText(
              name,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          ),
      ],
    ),
  );
}

/// What a line says of each company at length, with the way to its page.
class EachOnItsOwn extends StatelessWidget {
  const EachOnItsOwn(this.desk, this.line, this.ids, {super.key, required this.called});

  final GroupDesk desk;
  final Json line;
  final List<Object?> ids;
  final Called called;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      for (final one in [for (final id in ids) OfOne.at(line, id)])
        EntryRow(
          name: called(one.company),
          about: (one.isTold ? one.readBy(context) : [one.whyNot(context)]).join('\n').ifAny,
          figure: one.isTold ? AmountOfOne(one) : null,
          onTap: one.open(context, desk),
          goesOn: one.open(context, desk) != null,
        ),
    ],
  );
}
