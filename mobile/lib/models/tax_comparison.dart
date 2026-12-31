/// What a set of books recorded of a tax beside what the approved rules come to, measure by measure.
///
/// Every figure is the server's. Nothing here adds, converts or rounds.
library;

import '../core/money.dart';
import 'json.dart';
import 'metric.dart';
import 'papers.dart' show Json, rowsOf;

/// One measure of a comparison. A side nobody works out is null; one that is not known says why.
class ComparedMeasure {
  ComparedMeasure(this.said);

  final Json said;

  String get key => '${said['key']}';
  Metric? _figure(String of) => said[of] == null ? null : Metric.from(said[of]);

  late final Metric recorded = _figure('recorded') ?? Metric.missing;

  /// The same in the currency of the law, where the books are kept in another.
  late final Metric? restated = _figure('restated');
  late final Metric? modelled = _figure('modelled');
  late final Metric? difference = _figure('difference');

  /// What the books hold in the money the rules are worked out in: two currencies never share a scale.
  Metric get comparable => restated ?? recorded;
  bool get isApart => difference?.isAvailable ?? false;

  /// The figure the authority will ask for, where there is one.
  Metric get large => modelled?.isAvailable ?? false ? modelled! : recorded;

  Iterable<Metric> get figures => [recorded, restated, modelled].nonNulls;
}

double lengthOf(Metric? metric) =>
    metric == null || !metric.isAvailable ? 0 : double.tryParse('${metric.raw}')?.abs() ?? 0;

/// One set of books held against the rules.
class ComparedBook {
  ComparedBook(this.said);

  final Json said;

  late final measures = [for (final one in rowsOf(said['measures'])) ComparedMeasure(one)];
  ComparedMeasure? measure(String key) => measures.where((one) => one.key == key).firstOrNull;

  /// The entries of a company's own books say nothing of tax: one reason, and nothing to hold against each other.
  bool get saysTax => mapOf(said['company'])['id'] != null;

  /// Those that are held against each other under the first window. The liability, what was paid of it and what is still
  /// owed stand in it.
  late final rest = [
    for (final one in measures)
      if (!const ['net', 'paid', 'outstanding'].contains(one.key)) one,
  ];

  /// From what the books come to, to what the rules come to: the tax on sales moves it one way, what may be recovered the
  /// other. What is the same on both sides is no step. Empty where a part of it is not known.
  late final List<({ComparedMeasure measure, Decimal by})> way = () {
    final [net, charged, back] = [
      for (final key in ['net', 'charged', 'recoverable']) measure(key),
    ];
    final isKnown = [
      net?.recorded,
      net?.modelled,
      charged?.difference,
      back?.difference,
    ].every((one) => one?.decimal != null && one!.isAvailable);
    if (!isKnown || net!.restated != null) return const <({ComparedMeasure measure, Decimal by})>[];

    return [
      for (final (one, by) in [
        (charged!, charged.difference!.decimal!),
        (back!, -back.difference!.decimal!),
      ])
        if (!by.isZero) (measure: one, by: by),
    ];
  }();
}
