/// One market as it is seen first: its numbers, one of them read in full and the others pressed into its place, or what
/// has to hold there where hardly a number is known; and beside it the one step that comes next.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/forecast.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/forecast.dart';
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart' show AsyncSection;
import '../../legal/compliance_pieces.dart' show ActBar, PageAct, StateChip;
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/charts.dart' show Bead, Beads;
import '../parts/coded.dart' show wordOf;
import '../parts/said.dart' show sentencesOf;
import '../parts/statement.dart' show AddressLine, webAddress;
import '../parts/words.dart' show PartsBelow;
import 'market_desk.dart';
import 'markets_drawn.dart' show aboutMarket, gapsOf;
import 'markets_screens.dart' show OnTheWeb;

/// The numbers lead where there are enough of them to choose from.
bool numbersLead(Json one) => rowsOf(one['numbers']).length > 2;

/// The number that is read first: where two sources disagree, then how large the market is, then who lives there.
String? firstMeasure(Json one) {
  final numbers = rowsOf(one['numbers']);
  final all = [for (final number in numbers) wordOf(number['measure'])];

  return [
        for (final number in numbers)
          if (number['sources_disagree'] == true) wordOf(number['measure']),
        'market_size',
        'population',
      ].where(all.contains).firstOrNull ??
      all.firstOrNull;
}

/// What a market is called, and how the company stands to it.
class _Named extends StatelessWidget {
  const _Named(this.one, {required this.desk});

  final Json one;
  final MarketDesk desk;

  @override
  Widget build(BuildContext context) => PartsBelow(spacing: Space.one, [
    MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.25,
      child: Semantics(
        header: true,
        child: NameText(isolated(desk.name(one)), style: context.type.headlineMedium),
      ),
    ),
    for (final line in [
      desk.formats.facts([desk.label(one['relation']), amidLine(desk.label(one['state']))]),
      ?aboutMarket(desk, one),
    ])
      Text(line, style: context.type.bodyMedium?.copyWith(color: context.shades.text3)),
  ]);
}

/// What leads.
class MarketLead extends StatelessWidget {
  const MarketLead(this.one, {super.key, required this.desk, this.years, this.grip});

  final Json one;
  final MarketDesk desk;

  /// The years of the first number, where they came with the page.
  final Json? years;
  final Cuts? grip;

  Widget _foot(Widget? said) => grip == null ? _plain(said) : AboveGrip(grip, child: said);

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: PartsBelow(spacing: Space.four, [
      _Named(one, desk: desk),
      if (numbersLead(one))
        NumbersRead(one, desk: desk, years: years, foot: _foot)
      else
        ToHold(one, desk: desk, isLead: true, foot: _foot),
    ]),
  );
}

/// What is said last of a piece, beside what grips into it.
typedef Foot = Widget Function(Widget? said);

Widget _plain(Widget? said) => said ?? const SizedBox.shrink();

/// What would have to be true there: a ring for each, for nobody has shown it yet.
class ToHold extends StatelessWidget {
  const ToHold(this.one, {super.key, required this.desk, this.isLead = false, this.foot = _plain});

  final Json one;
  final MarketDesk desk;

  /// It is what the page is about. Elsewhere the piece it stands in names it.
  final bool isLead;
  final Foot foot;

  @override
  Widget build(BuildContext context) {
    final all = sentencesOf(desk.strings, one['has_to_hold']);

    return PartsBelow(spacing: Space.three, [
      if (isLead) Headline(desk.t('market.hasToHold')),
      if (all.isEmpty) ProseText(desk.t('market.nothingToHold')),
      for (final each in all)
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Padding(
              padding: const EdgeInsets.only(top: 2),
              child: Beads(size: isLead ? 20 : 16, [(context.hues.sky, Bead.ahead)]),
            ),
            Expanded(
              child: Text(each, style: isLead ? context.type.titleSmall : context.type.bodyMedium),
            ),
          ],
        ),
      foot(
        all.isEmpty
            ? null
            : ProseText(desk.t('market.hasToHoldNote'), style: context.type.bodySmall),
      ),
    ]);
  }
}

/// The numbers of a market. One is read in full: every source of it, for two that disagree both stand here and neither
/// is chosen; with its years, where anybody measured more than one. The others stand under it.
class NumbersRead extends StatefulWidget {
  const NumbersRead(this.one, {super.key, required this.desk, this.years, this.foot = _plain});

  final Json one;
  final MarketDesk desk;
  final Json? years;
  final Foot foot;

  @override
  State<NumbersRead> createState() => _NumbersReadState();
}

class _NumbersReadState extends State<NumbersRead> {
  late String? _chosen = firstMeasure(widget.one);

  @override
  Widget build(BuildContext context) {
    final desk = widget.desk;
    final numbers = rowsOf(widget.one['numbers']);
    final chosen =
        numbers.where((number) => wordOf(number['measure']) == _chosen).firstOrNull ??
        numbers.firstOrNull;
    final others = [
      for (final number in numbers)
        if (number != chosen) number,
    ];
    final measure = chosen == null ? '' : wordOf(chosen['measure']);
    final isFirst = measure == firstMeasure(widget.one);

    return PartsBelow(spacing: Space.four, [
      if (chosen == null)
        ProseText(desk.t('numbers.none'))
      else ...[
        PartsBelow(spacing: Space.four, [
          for (final (index, fact) in rowsOf(chosen['facts']).indexed)
            _Read(
              fact,
              desk: desk,
              market: idOf(widget.one['id']),
              name: desk.label(chosen['measure']) ?? '',
              isFirst: index == 0,
              disagree: chosen['sources_disagree'] == true,
            ),
        ]),
        // Known to have none, it takes no room.
        if (!isFirst || widget.years == null || rowsOf(widget.years!['lines']).isNotEmpty)
          AsyncSection<Json>(
            key: ValueKey('years.$measure'),
            rows: 1,
            called: desk.t('series.title'),
            initial: isFirst ? widget.years : null,
            load: () => desk.repository.series(idOf(widget.one['id']), measure),
            builder: (context, answer) => _Years(answer, desk: desk),
          ),
      ],
      if (others.isNotEmpty)
        LayoutBuilder(
          builder: (context, room) {
            final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;
            final wide = isLarge ? room.maxWidth : (room.maxWidth - Space.three) / 2;

            return Wrap(
              spacing: Space.three,
              runSpacing: Space.one,
              children: [
                for (final number in others) SizedBox(width: wide, child: _other(context, number)),
              ],
            );
          },
        ),
      if (widget.one['withheld'] == true)
        ProseText(desk.strings('strategy.parts.region.withheld'), style: context.type.bodySmall),
      widget.foot(desk.mayJudge ? OnTheWeb(desk.t('phone.numbersOnTheWeb')) : null),
    ]);
  }

  Widget _other(BuildContext context, Json number) {
    final desk = widget.desk;
    final facts = rowsOf(number['facts']);
    final assumed = facts.where((fact) => wordOf(fact['basis']) == 'assumed').firstOrNull;

    return Semantics(
      button: true,
      child: InkWell(
        borderRadius: BorderRadius.circular(Corner.mark),
        onTap: () => setState(() => _chosen = wordOf(number['measure'])),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 48),
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: PartsBelow(spacing: 2, [
              Text(
                desk.label(number['measure']) ?? '',
                style: context.type.bodySmall?.copyWith(color: context.shades.text3),
              ),
              for (final fact in facts)
                Text(desk.number(fact) ?? desk.notKnown, style: context.type.titleMedium),
              if (assumed != null)
                Text(
                  desk.label(assumed['basis']) ?? '',
                  style: context.type.bodySmall?.copyWith(color: context.hues.amber.ink),
                ),
              if (number['sources_disagree'] == true)
                Text(
                  desk.t('disagree'),
                  style: context.type.bodySmall?.copyWith(color: context.hues.coral.ink),
                ),
            ]),
          ),
        ),
      ),
    );
  }
}

/// One number of one source, with all that is known of it.
class _Read extends StatelessWidget {
  const _Read(
    this.fact, {
    required this.desk,
    required this.market,
    required this.name,
    required this.isFirst,
    required this.disagree,
  });

  final Json fact;
  final MarketDesk desk;
  final int market;
  final String name;
  final bool isFirst;
  final bool disagree;

  @override
  Widget build(BuildContext context) {
    final quiet = context.type.bodySmall?.copyWith(color: context.shades.text3);
    final (low, high) = (
      Decimal.tryParse('${fact['value']}'),
      Decimal.tryParse('${fact['value_to']}'),
    );
    final isSpan = low != null && high != null;

    return PartsBelow(spacing: Space.one, [
      if (isFirst)
        Row(
          spacing: Space.two,
          children: [
            Expanded(child: Text(name, style: context.type.titleSmall)),
            if (disagree) StateChip(desk.t('disagree'), Signal.danger),
          ],
        ),
      MediaQuery.withClampedTextScaling(
        maxScaleFactor: 1.25,
        child: Text(
          desk.number(fact) ?? desk.notKnown,
          style: (isSpan ? FigureSize.head : FigureSize.lead).style(context),
        ),
      ),
      if (isSpan)
        Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.one),
          // As far as it is sure to reach, on the way to what it may be at most.
          child: ExcludeSemantics(
            child: Bullet(
              value: double.parse('$low'),
              of: double.parse('$high'),
              color: context.hues.sky.hue,
              high: 20,
            ),
          ),
        ),
      if (fact['definition'] case final String what) ProseText(isolated(what)),
      if (fact['offer_key'] case final key?) ProseText(isolated(desk.offer(key))),
      Text(desk.about(fact) ?? desk.t('numbers.noTime'), style: quiet),
      Text(
        desk.formats.facts([
          desk.whose(fact) ?? desk.t('numbers.noSource'),
          amidLine(desk.label(fact['basis'])),
          amidLine(
            desk.t(fact['is_official'] == true ? 'numbers.readOn' : 'numbers.seenOn', {
              'day': desk.day(fact['seen_on']),
            }),
          ),
        ]),
        style: quiet,
      ),
      if (webAddress(fact['address']) case final address?) AddressLine(address),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: WordLink.on(
          desk.strings('strategy.parts.evidence.open'),
          onPressed: () => desk.showWhatFor(context, market, fact, name),
        ),
      ),
    ]);
  }
}

/// One number over its years, a picture for each source. Two sources are never joined into one line. Where nobody
/// measured more than a single year there is none.
class _Years extends StatelessWidget {
  const _Years(this.answer, {required this.desk});

  final Json answer;
  final MarketDesk desk;

  static List<Json> _measured(Object? points) => [
    for (final point in rowsOf(points))
      if (point['value'] != null) point,
  ];

  @override
  Widget build(BuildContext context) {
    final lines = rowsOf(answer['lines']);
    final drawn = [
      for (final line in lines)
        if (_measured(mapOf(line['outlook'])['history']).length > 1) line,
    ];
    final note = context.type.bodySmall?.copyWith(color: context.shades.text3);
    if (drawn.isEmpty) {
      return lines.isEmpty
          ? const SizedBox.shrink()
          : ProseText(desk.t('phone.oneYear'), style: note);
    }

    return PartsBelow(spacing: Space.four, [
      Headline(desk.t('series.title'), about: desk.t('series.subtitle')),
      for (final line in drawn) _line(context, line, answer['unit'], note),
      ProseText(desk.t('series.own'), style: note),
    ]);
  }

  Widget _line(BuildContext context, Json line, Object? unit, TextStyle? note) {
    final outlook = mapOf(line['outlook']);
    final history = _measured(outlook['history']);
    final ahead = _measured(outlook['points']);
    final projection = mapOrNull(outlook['projection']);
    String said(Json point) =>
        desk.number({'value': point['value'], 'unit': unit, 'currency': line['currency']})!;
    String? spanned(Json point) => point['lower'] == null || point['upper'] == null
        ? null
        : desk.number({
            'value': point['lower'],
            'value_to': point['upper'],
            'unit': unit,
            'currency': line['currency'],
          });
    String year(Json point) => named(desk.formats.bucket(point['bucket'] as String?, 'year'));
    // A year between them that nobody measured says so.
    final measured = [
      ...rowsOf(outlook['history'])
          .skipWhile((point) => point['value'] == null)
          .toList()
          .reversed
          .skipWhile((point) => point['value'] == null),
    ];
    final works = projection == null
        ? null
        : projection['available'] == true
        ? 'methodology'
        : 'reason';

    return PartsBelow(spacing: Space.two, [
      Text(
        isolated(line['source_name'] as String? ?? desk.t('series.noSource')),
        style: context.type.titleSmall,
      ),
      if (line['definition'] case final String what) ProseText(isolated(what), style: note),
      ProseText(
        desk.t('phone.seriesSays', {
          'from': said(history.first),
          'start': year(history.first),
          'to': said(history.last),
          'end': year(history.last),
        }),
      ),
      InHue(
        (hues) => hues.sky,
        child: ForecastChart(
          forecast: Forecast.from({
            'data': outlook,
            'meta': const {'grain': 'year'},
          }),
        ),
      ),
      if (ahead.isNotEmpty) ...[
        for (final point in ahead)
          EntryRow(name: year(point), figureText: said(point), under: spanned(point)),
        ProseText(desk.t('series.estimated'), style: note),
        if (ahead.every((point) => spanned(point) == null))
          ProseText(desk.t('phone.noRange'), style: note),
      ],
      if (works != null)
        if (inLanguage(desk.strings, projection![works], projection['${works}_ar']) case final how?)
          ProseText(how, style: note),
      FoldRow(
        name: desk.t('phone.yearsMeasured'),
        figureText: desk.count(history.length),
        within: (_) => PartsBelow(spacing: 0, [
          for (final point in measured)
            EntryRow(
              name: year(point),
              figureText: point['value'] == null ? desk.notKnown : said(point),
            ),
        ]),
      ),
    ]);
  }
}

/// The step that comes next. A market nobody has answered is followed or left; one that is followed is known better;
/// one that was left says why, and may be taken up again. Lime where this reader can take it.
class MarketNext extends StatelessWidget {
  const MarketNext(
    this.one, {
    super.key,
    required this.desk,
    required this.write,
    this.years,
    this.follow,
    this.others = const [],
    this.gaps,
    this.grip,
  });

  final Json one;
  final MarketDesk desk;

  /// The years of its first number, where they came with the page.
  final Json? years;

  /// Writes down what somebody heard or saw.
  final PageAct? write;
  final PageAct? follow;
  final List<PageAct> others;
  final VoidCallback? gaps;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final state = wordOf(one['state']);
    final isFollowed = !const ['suggested', 'set_aside', 'gone'].contains(state);
    final first = isFollowed ? write : follow;
    final by = desk.byAndAt(one['decided_by'], one['decided_at']);
    final title = isFollowed
        ? desk.t(numbersLead(one) ? 'market.hasToHold' : 'numbers.title')
        : state == 'suggested'
        ? desk.t('market.because')
        : desk.label(one['state']) ?? '';

    return Tile(
      rank: first == null || state == 'set_aside' || state == 'gone' ? Rank.usual : Rank.signal,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: Space.three, [
          BesideGrip(grip, child: Text(title, style: context.type.titleMedium)),
          if (isFollowed)
            numbersLead(one) ? ToHold(one, desk: desk) : NumbersRead(one, desk: desk, years: years)
          else ...[
            if (state != 'suggested' && by != null) Text(by, style: context.type.bodySmall),
            if (one['decided_because'] case final String why) QuoteText(why),
            for (final why in sentencesOf(desk.strings, one['because'])) ProseText(why),
          ],
          if (first != null || others.isNotEmpty) ActBar(first: first, others: others),
          if (gaps case final open?)
            Align(
              alignment: AlignmentDirectional.centerStart,
              child: WordLink.on(desk.many('market.gaps', gapsOf(one)), onPressed: open),
            ),
        ]),
      ),
    );
  }
}

/// The prices that were seen there, from the lowest to the highest with the one in the middle cut out of them, and where
/// ours would stand between them.
class PricesSeen extends StatelessWidget {
  const PricesSeen({
    super.key,
    required this.low,
    required this.high,
    this.middle,
    this.ours,
    required this.ends,
    required this.says,
  });

  final Decimal low;
  final Decimal high;
  final Decimal? middle;
  final Decimal? ours;

  /// The lowest and the highest, as they are written.
  final (String, String) ends;
  final String says;

  @override
  Widget build(BuildContext context) {
    final style = context.type.bodySmall?.copyWith(color: context.shades.text3);

    return Semantics(
      container: true,
      label: says,
      child: ExcludeSemantics(
        child: PartsBelow(spacing: Space.one, [
          SizedBox(
            height: 24,
            width: double.infinity,
            child: CustomPaint(painter: _Seen(this, context)),
          ),
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            spacing: Space.three,
            children: [
              Text(ends.$1, style: style),
              Text(ends.$2, style: style),
            ],
          ),
        ]),
      ),
    );
  }
}

class _Seen extends Painted {
  _Seen(this.of, super.context)
    : isTurned = Directionality.of(context) == TextDirection.rtl,
      ground = Theme.of(context).colorScheme.surface;

  final PricesSeen of;
  final bool isTurned;
  final Color ground;

  @override
  List<Object?> get drawn => [of.low, of.high, of.middle, of.ours, isTurned, ground];

  @override
  void paint(Canvas canvas, Size size) {
    double of1(Decimal amount) => double.parse('$amount');
    final (low, high) = (of1(of.low), of1(of.high));
    final ours = of.ours == null ? null : of1(of.ours!);
    final least = ours == null || ours > low ? low : ours;
    final most = ours == null || ours < high ? high : ours;
    double at(double value) {
      final share = most == least ? 0.5 : (value - least) / (most - least);
      final along = 4 + share * (size.width - 8);

      return isTurned ? size.width - along : along;
    }

    final bar = Rect.fromLTRB(at(low) - 4, 6, at(high) + 4, size.height - 6);
    final seen = isTurned ? Rect.fromLTRB(at(high) - 4, 6, at(low) + 4, size.height - 6) : bar;
    canvas.drawRRect(
      RRect.fromRectAndRadius(seen, Radius.circular(seen.height / 2)),
      Paint()..shader = hues.sky.run().createShader(seen),
    );
    void post(double value, double wide, double high, Color color) => canvas.drawRRect(
      RRect.fromRectAndRadius(
        Rect.fromCenter(center: Offset(at(value), size.height / 2), width: wide, height: high),
        Radius.circular(wide / 2),
      ),
      Paint()..color = color,
    );
    if (of.middle case final middle?) post(of1(middle), 2, seen.height, ground);
    if (ours != null) {
      post(ours, 10, size.height, ground);
      post(ours, 6, size.height, hues.violet.hue);
    }
  }
}
