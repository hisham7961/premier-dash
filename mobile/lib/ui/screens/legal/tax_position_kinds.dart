/// The kinds of sale the rules told apart, under the rate each of them was given.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/countries.dart';
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart' show Json, amidLine, counted, inLanguage, titleOf;
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show isolateFigure;
import '../../widgets/primitives.dart' show isolated;
import 'area_pieces.dart';
import 'legal_rates.dart' show percentOf;

/// What makes the estimate checkable, and the only place a reader sees why a rule pack left part of a period without a
/// rate. What was not settled stands first and open; a rate with many kinds under it says how many, and opens.
///
/// It takes the ledger apart, so it costs what the recorded figures cost.
class KindsOfSale extends StatelessWidget {
  const KindsOfSale({super.key, required this.classification, required this.dated});

  /// `classification` of the tax position.
  final Json classification;

  /// A rate changed inside the period, so each kind stands for part of it.
  final bool dated;

  /// More kinds than this under one rate are folded: most of a year's sales fall under the usual one.
  static const _inSight = 3;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kinds = [
      for (final kind in listOf(classification['shapes']).whereType<Map<dynamic, dynamic>>())
        kind.cast<String, dynamic>(),
    ];
    final refusal = classification['state'] == 'not_permitted'
        ? inLanguage(strings, classification['reason'], classification['reason_ar']) ?? ''
        : null;

    final under = <String, List<Json>>{};
    for (final kind in kinds) {
      (under[_answerOf(strings, kind)] ??= []).add(kind);
    }
    final isSettled = {
      for (final MapEntry(:key, :value) in under.entries)
        key: value.first['state'] == 'decided' || value.first['state'] == 'relieved',
    };
    final most = [for (final kind in kinds) _sized(kind)].fold(0.0, (a, b) => a > b ? a : b);

    Widget one(Json kind) => _Kind(kind, dated: dated, most: most);

    return RowPanel(
      title: strings('legal.tax.shapes'),
      children: [
        if (refusal != null || kinds.isEmpty)
          SmallWords([refusal ?? strings('legal.tax.noShapes')]),
        for (final isFirst in const [false, true])
          for (final MapEntry(key: answer, value: alike) in under.entries)
            if (isSettled[answer] == isFirst)
              if (alike.length > _inSight && isFirst)
                FoldRow(
                  name: answer,
                  about: strings.plural('legal.tax.kindsUnder', alike.length),
                  within: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [for (final kind in alike) one(kind)],
                  ),
                )
              else ...[
                _Answer(answer, isSettled: isFirst),
                for (final kind in alike) one(kind),
              ],
      ],
    );
  }
}

double _sized(Json kind) => double.tryParse('${Metric.from(kind['base']).raw}')?.abs() ?? 0;

/// What the rules said of a kind of sale: a rate, or in a word why there is none.
String _answerOf(Strings strings, Json kind) =>
    _isRated(kind) ? percentOf(kind['rate']) : strings('legal.tax.state.${kind['state']}');

bool _isRated(Json kind) => kind['state'] == 'decided' && kind['rate'] != null;

/// The answer all kinds under it share.
class _Answer extends StatelessWidget {
  const _Answer(this.words, {required this.isSettled});

  final String words;
  final bool isSettled;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: Space.three, bottom: Space.one),
    child: Align(
      alignment: AlignmentDirectional.centerStart,
      // A state is a word and not only a colour.
      child: isSettled
          ? Text(words, style: FigureSize.head.style(context))
          : NewsMark(words, news: News.watch),
    ),
  );
}

/// A kind of sale by what it carries, how much was sold of it and what is to be known of it.
class _Kind extends StatelessWidget {
  const _Kind(this.kind, {required this.dated, required this.most});

  final Json kind;
  final bool dated;
  final double most;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = Formats(strings.locale.languageCode);
    final base = Metric.from(kind['base']);
    final relief = mapOf(kind['relief']);
    final agreed = [for (final rule in listOf(kind['agreed_with'])) isolated('$rule')];

    final names = <String>[];
    final others = <String>[];
    for (final MapEntry(key: name, :value) in mapOf(kind['attributes']).entries) {
      // A category and a country are known for what they are. A yes, or that nobody recorded it, is not without its name.
      final isKnown = value != null && value != '';
      if (isKnown && (name == 'product_category' || name.endsWith('_country'))) {
        names.add(_valueOf(strings, name, value));
      } else {
        others.add('${strings('legal.tax.attribute.$name')}  ${_valueOf(strings, name, value)}');
      }
    }
    if (names.isEmpty && others.isNotEmpty) names.add(others.removeAt(0));
    final comma = strings.isArabic ? '، ' : ', ';

    return EntryRow(
      name: names.firstOrNull ?? strings('legal.tax.everySale'),
      figure: Figure(base),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          if (most > 0 && base.isAvailable)
            Bullet(
              value: _sized(kind),
              of: most,
              color: context.hues.violet.hue,
              high: 6,
              isNotYet: kind['state'] != 'decided' && kind['state'] != 'relieved',
            ),
          SmallWords([
            [
              if (!_isRated(kind) && kind['rate'] != null) percentOf(kind['rate']),
              ...names.skip(1),
              switch (strings('legal.tax.lines', {
                'n': isolateFigure(formats.count(kind['lines'] as num?)),
              })) {
                final lines when names.length > 1 => amidLine(lines),
                final lines => lines,
              },
            ].join(comma),
            if (others.isNotEmpty) others.join(comma),
            if (dated) formats.range(kind['from'] as String?, kind['to'] as String?),
            if (relief.isNotEmpty)
              // A rule may take the tax off and not say what the sale becomes.
              strings('legal.tax.treatment.${relief['treatment'] ?? 'unsaid'}', {
                'title': isolated(titleOf(strings, relief) ?? '${relief['rule_key']}'),
              }),
            inLanguage(strings, kind['reason'], kind['reason_ar']),
            base.refusalText(strings.isArabic, strings.or, strings('metric.unavailable')),
            if (counted(kind['kind_not_said']).count case final unknown? when unknown > 0)
              strings.plural('legal.tax.linesOfNoKind', unknown),
            if (agreed.isNotEmpty) strings('legal.tax.agreedWith', {'rules': formats.list(agreed)}),
          ]),
        ],
      ),
    );
  }
}

/// What a sale carries, as its reader would say it.
String _valueOf(Strings strings, String attribute, Object? value) => switch (value) {
  null || '' => strings('legal.tax.attributeMissing'),
  final bool answer => strings('legal.crossBorder.${answer ? 'yes' : 'no'}'),
  _ => isolated(
    attribute.endsWith('_country') ? countryName(strings, value) ?? '$value' : '$value',
  ),
};
