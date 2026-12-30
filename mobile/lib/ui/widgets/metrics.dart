/// Tiles, banners and charts — the parts that put a figure in front of a reader.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/formats.dart';
import '../../core/money.dart';
import '../../l10n/strings.dart';
import '../../models/freshness.dart';
import '../../models/metric.dart';
import '../kit/kit.dart';
import 'metric_hint.dart';
import 'primitives.dart';

export '../kit/figure.dart' show MetricKind, quantityText;
export 'supposed_figures.dart';

/// One metric as a figure: a list row's, a pair's, or the one a page leads with.
///
/// An estimate carries its mark, a figure known only between two bounds shows both, and one there
/// is not says so in two words. Why there is none is for the region around it to say
/// (`figures.dart`).
class MetricText extends StatelessWidget {
  const MetricText(
    this.metric, {
    super.key,
    this.strong = false,
    this.kind = MetricKind.money,
    this.signed = false,
    this.style,
  });

  final Metric metric;
  final bool strong;
  final MetricKind kind;
  final bool signed;

  /// A row's own type where nothing is said.
  final TextStyle? style;

  @override
  Widget build(BuildContext context) => Figure(
    metric,
    kind: kind,
    signed: signed,
    tone: style?.color,
    style:
        style ??
        FigureSize.row
            .style(context)
            .copyWith(fontWeight: strong ? FontWeight.w500 : FontWeight.w400),
  );
}

/// One figure with its label and, when there is one, its change.
///
/// A metric the backend could not compute is shown as the reason it could not, never as a
/// zero and never as a blank. That is the single rule this whole app is arranged around.
///
/// [metricKey] names the figure in the server's dictionary, and naming it puts a ⓘ beside
/// the label that opens that figure's own entry — the hint the web has carried under every
/// finance section since §29, which the handset published only as a separate index screen.
/// See `metric_hint.dart`. A key the reader's permissions hide has no entry and therefore no
/// marker; so does a tile on a screen that installs no [MetricDictionaryScope], which is why
/// naming the key is safe everywhere and changes nothing on its own.
class MetricTile extends StatelessWidget {
  const MetricTile({
    super.key,
    required this.label,
    required this.metric,
    this.metricKey,
    this.change,
    this.previous,
    this.verdict,
    this.dense = false,
    this.onTap,
  });

  final String label;
  final Metric metric;

  /// The figure's key in `GET /api/v1/kpis/definitions`, e.g. `gross_profit`.
  final String? metricKey;

  /// How the figure moved, with the server's word on whether that is good news.
  final MetricSeries? change;
  final Metric? previous;

  /// The server's word on whether a distance from plan is welcome. Over and under are not good and
  /// bad, so it colours the figure, stands beneath it in words, and the sign does neither.
  final bool? verdict;
  final bool dense;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final small = context.type.bodySmall;
    final cell = _Cell.of(context);
    final isRow = cell?.isRow ?? false;
    // A grid says it under all of its figures.
    final basisNote = cell == null ? _basisNote(strings) : null;
    final explained = MetricDictionaryScope.entryOf(context, metricKey) != null;
    final name = Text(
      label,
      style: (isRow ? context.type.bodyMedium : small)?.copyWith(color: context.shades.text2),
    );
    final value = metric.isAvailable ? _value(context, cell) : _unavailable(context, strings);
    // In a tile the marker shares the figure's line, not the label's: a label cut short is a different figure's
    // name, and the figure gives way by its size alone. In a row it stands behind the name, so that the figures
    // under one another begin and end alike. Without an entry there is no marker.
    Widget marked(Widget one, {required bool fills}) => !explained
        ? one
        : Row(
            mainAxisSize: fills ? MainAxisSize.max : MainAxisSize.min,
            children: [
              if (fills) Expanded(child: one) else Flexible(child: one),
              MetricHint(metricKey: metricKey),
            ],
          );
    final words = [
      if (verdict != null && metric.isAvailable)
        Text(
          strings(verdict! ? 'budgets.favourable' : 'budgets.unfavourable'),
          style: small?.copyWith(color: _verdictColor(context)),
        ),
      if (change?.movement != null)
        ChangeBadge(
          change!.percent,
          points: change!.points,
          direction: change!.direction,
          favourable: change!.favourable,
          compact: dense,
        ),
      if (previous != null && previous!.isAvailable)
        // Wrapped, not a Row: a tile is a third of a phone wide and the previous period's amount does
        // not share that line with its own label.
        Wrap(
          spacing: Space.one,
          children: [
            Text(
              strings('metric.previous'),
              style: small?.copyWith(color: context.shades.text3, fontSize: TypeStep.zero),
            ),
            // With its code, like the current value above it. A bare comparison figure under a figure
            // that carries one does not say what it is in.
            MoneyText(
              previous!.decimal,
              currency: previous!.currency,
              decimals: previous!.decimals,
              style: small?.copyWith(color: context.shades.text3, fontSize: TypeStep.zero),
            ),
            if (previous!.isEstimate) EstimateMark(strings('metric.estimate')),
          ],
        ),
      if (metric.isPartial) NewsMark(strings('metric.partial'), news: News.watch),
      // An estimate is shown like any other figure, and never without saying so.
      if (metric.isEstimate) ...[
        // The mark of the movement has said it already where the movement is an estimate as well.
        if (change?.percent.isEstimate != true) EstimateMark(strings('metric.estimate')),
        if (basisNote != null)
          ProseText(
            basisNote,
            style: small?.copyWith(color: context.shades.text3, fontSize: TypeStep.zero),
          ),
      ],
    ];

    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: cell?.room ?? EdgeInsets.all(dense ? 12 : 14),
        child: Column(
          crossAxisAlignment: isRow ? CrossAxisAlignment.stretch : CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            if (isRow)
              FigureRow(start: marked(name, fills: false), end: value)
            else ...[
              name,
              const SizedBox(height: 6),
              marked(value, fills: true),
            ],
            if (words.isNotEmpty) const SizedBox(height: Space.one),
            if (isRow)
              Wrap(
                spacing: Space.three,
                runSpacing: 2,
                crossAxisAlignment: WrapCrossAlignment.center,
                children: words,
              )
            else
              for (final (at, one) in words.indexed)
                Padding(
                  padding: EdgeInsets.only(top: at == 0 ? 0 : 3),
                  child: one,
                ),
          ],
        ),
      ),
    );
  }

  String? _basisNote(Strings strings) => metric.isAvailable && metric.isEstimate
      ? metric.basisText(strings.isArabic, strings.or, strings('metric.estimate'))
      : null;

  Color? _verdictColor(BuildContext context) => switch (verdict) {
    true => context.shades.inflow,
    false => context.shades.outflow,
    null => null,
  };

  /// A count is a count; only an amount carries a currency and decimals.
  bool get _isCount => metric.currency == null && metric.raw is int;

  Widget _value(BuildContext context, _Cell? cell) => FittedBox(
    fit: BoxFit.scaleDown,
    alignment: AlignmentDirectional.centerStart,
    child: Digits(
      metric.decimal,
      written: _isCount
          ? Formats(Localizations.localeOf(context).languageCode).count(metric.count)
          : null,
      currency: metric.currency,
      decimals: _isCount ? 0 : metric.displayDecimals,
      unit: metric.isPercent && !_isCount ? '%' : '',
      signed: verdict != null,
      style: _size(cell).style(context).copyWith(color: _verdictColor(context)),
    ),
  );

  static FigureSize _size(_Cell? cell) => switch (cell) {
    _Cell(isRow: true) => FigureSize.row,
    _Cell(isAlone: true) => FigureSize.high,
    _ => FigureSize.head,
  };

  /// How wide its figure would stand in a cell of a grid.
  double _widthIn(BuildContext context) {
    if (!metric.isAvailable) return 0;
    final amount = _isCount
        ? Formats(Localizations.localeOf(context).languageCode).count(metric.count)
        : const MoneyFormat().format(metric.decimal!, decimals: metric.displayDecimals);
    final line = TextPainter(
      text: TextSpan(
        text: amount,
        style: FigureSize.head.style(context).copyWith(fontFeatures: tabular),
        children: [
          if (metric.currency case final code?)
            TextSpan(
              text: ' $code',
              style: const TextStyle(fontSize: TypeStep.zero),
            ),
        ],
      ),
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
    )..layout();
    final width = line.width;
    line.dispose();

    return width + (MetricDictionaryScope.entryOf(context, metricKey) == null ? 0 : 24);
  }

  Widget _unavailable(BuildContext context, Strings strings) {
    final key = switch (metric.state) {
      MetricState.notConfigured => 'metric.notConfigured',
      MetricState.noData => 'metric.noData',
      _ => 'metric.unavailable',
    };

    // `reason` is the server's machine code, and the sentence is what a reader is given for it: from the
    // dictionary of the app first, and the server's own where it has none.
    final why = metric.reasonText(strings.isArabic, strings.or, '');
    final quiet = context.shades.text3;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(strings(key), style: context.type.bodyLarge?.copyWith(color: quiet)),
        // Whole, however narrow the tile: cut at two lines, a reason stopped before the part
        // that says what would put it right.
        if (why != null)
          Padding(
            padding: const EdgeInsets.only(top: 2),
            child: ProseText(
              why,
              style: context.type.bodySmall?.copyWith(color: quiet, fontSize: TypeStep.zero),
            ),
          ),
      ],
    );
  }
}

/// Where a tile stands in its grid: how much room it keeps, and whether it is a line of a sheet.
class _Cell extends InheritedWidget {
  const _Cell({required this.room, required super.child, this.isRow = false, this.isAlone = false});

  final EdgeInsetsGeometry room;
  final bool isRow;
  final bool isAlone;

  static _Cell? of(BuildContext context) => context.dependOnInheritedWidgetOfExactType<_Cell>();

  @override
  bool updateShouldNotify(_Cell old) =>
      old.room != room || old.isRow != isRow || old.isAlone != isAlone;
}

/// Several figures on one ground, ruled and not boxed. Side by side while every one of them stands there
/// whole, and as the lines of a sheet, name and figure, where a long amount would have to shrink.
class MetricGrid extends StatelessWidget {
  const MetricGrid({super.key, required this.children, this.minTileWidth = 164});

  final List<Widget> children;
  final double minTileWidth;

  @override
  Widget build(BuildContext context) {
    if (children.isEmpty) return const SizedBox.shrink();
    final isWithin = Ground.isUnder(context);

    final grid = LayoutBuilder(
      builder: (context, room) => _ruled(context, room.maxWidth, isWithin ? 0 : 18),
    );
    final notes = _notes(context);
    if (notes.isEmpty) return Tile(padding: EdgeInsets.zero, child: grid);

    // What estimates rest on is often one sentence for several of them. It is said once, under the figures.
    return Tile(
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          grid,
          Padding(
            padding: isWithin
                ? const EdgeInsets.only(top: Space.two)
                : const EdgeInsets.fromLTRB(18, 0, 18, 18),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                for (final MapEntry(key: note, value: labels) in notes.entries)
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Text(
                        Formats(Localizations.localeOf(context).languageCode).list(labels),
                        style: context.type.labelSmall?.copyWith(color: context.shades.text2),
                      ),
                      ProseText(
                        note,
                        style: context.type.labelSmall?.copyWith(
                          color: context.shades.text3,
                          fontWeight: FontWeight.w400,
                        ),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// What the estimates here rest on, each sentence once with the figures it is about.
  Map<String, List<String>> _notes(BuildContext context) => Basis.of(Strings.of(context), [
    for (final one in children.whereType<MetricTile>()) (one.label, one.metric),
  ]);

  Widget _ruled(BuildContext context, double wide, double edge) {
    const inner = 14.0;
    final columns = math.min((wide / minTileWidth).floor().clamp(2, 4), children.length);
    final cell = wide / columns;
    // The room a figure has in the narrowest cell of a line: one between two others.
    final narrow = cell - (columns > 2 ? 2 * inner : inner + edge);
    final isSheet =
        columns > 1 &&
        children.whereType<MetricTile>().any((one) => one._widthIn(context) > narrow);
    if (isSheet) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Held apart by the room between them, not by a rule: a sheet is no ledger page (`SYSTEM.md`, 28 December).
          for (final (at, child) in children.indexed) ...[
            if (at > 0) const SizedBox(height: Space.one),
            _Cell(
              isRow: true,
              room: EdgeInsets.symmetric(horizontal: edge, vertical: 11),
              child: child,
            ),
          ],
        ],
      );
    }

    // The last line spreads over the width when it has fewer.
    return Column(
      children: [
        for (var from = 0; from < children.length; from += columns)
          _line(
            context,
            children.sublist(from, math.min(from + columns, children.length)),
            isFirst: from == 0,
            edge: edge,
            inner: inner,
          ),
      ],
    );
  }

  Widget _line(
    BuildContext context,
    List<Widget> cells, {
    required bool isFirst,
    required double edge,
    required double inner,
  }) {
    final line = BorderSide(color: context.shades.line);

    // A table gives the cells of a line one height without asking them for it beforehand.
    return Table(
      border: TableBorder(verticalInside: line, top: isFirst ? BorderSide.none : line),
      children: [
        TableRow(
          children: [
            for (final (at, child) in cells.indexed)
              _Cell(
                isAlone: children.length == 1,
                room: EdgeInsetsDirectional.fromSTEB(
                  at == 0 ? edge : inner,
                  14,
                  at == cells.length - 1 ? edge : inner,
                  14,
                ),
                child: child,
              ),
          ],
        ),
      ],
    );
  }
}

/// The honesty banners: demo data, a dataset never read, a failing sync, data older than
/// expected.
///
/// None of them can be dismissed. A reader who has swiped away "these are demo figures" is
/// a reader who will quote demo figures in a meeting.
///
/// The never-read banner is the one this widget was missing. `never_synced` is matched by
/// neither [Freshness.isFailing] nor [Freshness.isStale], so a screen whose figures had never
/// been measured drew nothing at all while the web client drew a danger banner over the same
/// response. A zero in a money column is a claim — nothing owed, nothing owing, no cash — and
/// a handset is exactly where that claim gets read and repeated.
class FreshnessBanners extends StatelessWidget {
  const FreshnessBanners(this.freshness, {super.key});

  final Freshness freshness;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final warnings = freshness.warnings;
    if (warnings.isEmpty) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.two),
      child: StateLine(cautionsOf(strings, freshness)),
    );
  }

  /// The same for a page that says itself where they stand.
  static List<Caution> cautionsOf(Strings strings, Freshness freshness) => [
    for (final warning in freshness.warnings) _said(strings, warning),
  ];

  static Caution _said(Strings strings, FreshnessWarning warning) {
    final of = warning.of;
    final several = warning.account != null;
    final age = {'age': ageLabel(strings, of.ageSeconds)};

    final (news, icon, title, body) = switch (warning.trouble) {
      FreshnessTrouble.demo => (
        News.watch,
        Signs.flask,
        strings('freshness.demoTitle'),
        strings(several ? 'freshness.demoOfBody' : 'freshness.demoBody'),
      ),
      // The count is stated only when the server named the datasets. `never_synced` with no
      // names at all means nothing has been read whatsoever, which is a different sentence
      // from "two of them" and must never be written as "0 data sets". Beside another account
      // the figures are not blank: they are without what this one holds.
      FreshnessTrouble.neverSynced => (
        News.critical,
        Signs.eyeOff,
        strings('freshness.neverSyncedTitle'),
        switch (of.neverSyncedCount) {
          null => strings(
            several ? 'freshness.neverSyncedOfBodyAll' : 'freshness.neverSyncedBodyAll',
          ),
          final count => strings.plural(
            several ? 'freshness.neverSyncedOfBody' : 'freshness.neverSyncedBody',
            count,
          ),
        },
      ),
      FreshnessTrouble.failing => (
        News.critical,
        Signs.syncOff,
        strings('freshness.failingTitle'),
        strings('freshness.failingBody'),
      ),
      FreshnessTrouble.switchedOff => (
        News.calm,
        Signs.pause,
        strings('freshness.switchedOffTitle'),
        strings('freshness.switchedOffBody', age),
      ),
      FreshnessTrouble.stale => (
        News.calm,
        Signs.clock,
        strings('freshness.staleTitle'),
        strings(several ? 'freshness.staleOfBody' : 'freshness.staleBody', age),
      ),
    };

    return Caution(
      news: news,
      sign: icon,
      // Figures that were never read, or that nothing brings up to date any more, are not to be relied on.
      isGrave: news == News.critical,
      title: several
          ? strings('freshness.ofAccount', {'what': title, 'account': isolated(warning.account!)})
          : title,
      body: body,
    );
  }

  static String ageLabel(Strings strings, int? seconds) {
    if (seconds == null) return '—';
    final (unit, amount) = Formats.age(seconds);
    return switch (unit) {
      'second' => strings.plural('freshness.secondsAgo', amount),
      'minute' => strings.plural('freshness.minutesAgo', amount),
      'hour' => strings.plural('freshness.hoursAgo', amount),
      _ => strings.plural('freshness.daysAgo', amount),
    };
  }
}

/// Something a reader has to know before they read what is under it: a word, a shape and a colour.
class Notice extends StatelessWidget {
  const Notice({
    super.key,
    required this.tone,
    required this.icon,
    required this.title,
    required this.body,
  });

  final Color tone;
  final IconData icon;
  final String title;
  final String body;

  @override
  Widget build(BuildContext context) => StateLine([
    Caution(title: title, body: body, news: News.from(context, tone), sign: icon),
  ], inFull: true);
}

/// How something went, bucket by bucket. The points are the API's own: nothing is interpolated and nothing is
/// smoothed into a shape the data does not have. A bucket without a figure stays empty in its place.
class TrendChart extends StatelessWidget {
  const TrendChart({
    super.key,
    required this.points,
    this.currency,
    this.decimals,
    this.unit,
    this.partialFrom,
    this.grain,
    this.isBalance = false,
    this.isNotYet = false,
    this.goodIsUp,
    this.says = '',
  });

  /// Each entry is `{ bucket, value, count, state }` straight from the API.
  final List<Map<String, dynamic>> points;
  final String? currency;

  /// How many decimals that currency has, as the server states it.
  final int? decimals;

  /// The word after a figure that is not money, such as points of a score.
  final String? unit;

  /// What a bucket is: an hour, a day, a week, a month. A monthly bucket is labelled as a
  /// month, because "1 Dec" twice over on a thirteen-month axis names two different years.
  final String? grain;

  /// Index of the first bucket the period does not cover in full — the current month, this
  /// week. It is hatched, so a fortnight of trade is not read as a collapse.
  final int? partialFrom;

  /// What stood there at the end of each bucket, and not what came together in it: a stepped line.
  final bool isBalance;

  /// All of it lies ahead: a plan, a balance by what is written on paper.
  final bool isNotYet;

  /// Colours what is below nothing: true where that is worse.
  final bool? goodIsUp;

  /// What is drawn, for whoever hears the page.
  final String says;

  /// More than these stand too close for a finger to tell apart, and run together as a line.
  static const _mostColumns = 45;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (points.where((one) => one['value'] != null).length < 2) {
      return Blank(title: strings('metric.noData'), room: Room.row);
    }

    final measure = Measure(
      currency: currency,
      decimals: moneyDecimals([decimals]),
      unit: unit == null ? '' : ' $unit',
    );
    return isBalance || points.length > _mostColumns
        ? Balance(
            daysOf(strings, points, grain: grain, partialFrom: partialFrom, isNotYet: isNotYet),
            says: says,
            measure: measure,
            waitsForFinger: !isBalance,
          )
        : Columns(
            plotsOf(strings, points, grain: grain, partialFrom: partialFrom),
            says: says,
            measure: measure,
            goodIsUp: goodIsUp,
          );
  }
}

/// A ranked list of shares — by company, brand, product or customer.
class BarList extends StatelessWidget {
  const BarList({super.key, required this.rows, this.currency, this.decimals, this.secondaryKey});

  /// `{ key, label, value, share }` as the breakdown endpoints send it.
  final List<Map<String, dynamic>> rows;
  final String? currency;
  final int? decimals;

  /// A field on each row holding one already-written line to print under the label — the
  /// units sold behind a revenue figure, say. Written by the caller, in the caller's
  /// language, because a counted noun is not a number with a word glued on.
  final String? secondaryKey;

  @override
  Widget build(BuildContext context) {
    if (rows.isEmpty) return Blank(title: Strings.of(context)('metric.noData'), room: Room.row);

    return Bars(
      [
        for (final row in rows)
          Bar(
            '${row['label'] ?? row['key']}',
            Decimal.tryParse(row['value']),
            about: secondaryKey == null || row[secondaryKey] == null
                ? null
                : '${row[secondaryKey]}',
            length: double.tryParse('${row['share']}'),
          ),
      ],
      // The breakdown's own currency: a share of revenue is money, and this list is read beside
      // figures that carry their code.
      measure: Measure(currency: currency, decimals: decimals),
      // The share the API gave, or the value against the largest row when it gave none.
      most: rows.any((row) => double.tryParse('${row['share']}') != null) ? 100 : null,
    );
  }
}
