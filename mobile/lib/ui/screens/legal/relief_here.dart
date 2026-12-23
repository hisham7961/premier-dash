/// What this entity's own country gives back of the tax held back on a payment it receives: by which
/// approved rule, out of which tax, and what is left to pay.
///
/// An amount nobody can know has its reason instead, and a reader without the figures still reads which
/// rule speaks to it. The web's `ReliefHere.vue`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart' show amountText, figureOf, percentText;
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';

class ReliefHere extends StatelessWidget {
  const ReliefHere(this.relief, {super.key});

  /// `treaty.residence_relief.at_home` of an answer about a payment.
  final Json relief;

  static const _figures = [
    'tax_here',
    'most',
    'given_back',
    'still_due',
    'off_the_rest',
    'not_given_back',
  ];

  /// Said only where there is something of it.
  static const _onlyIfAny = {'off_the_rest', 'not_given_back'};

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final place = isolated(nameOf(strings, relief['place']) ?? '');
    final rule = mapOrNull(relief['rule']);
    String said(String key, [Json? args]) =>
        strings('legal.crossBorder.withhold.home.$key', {'place': place, ...?args});
    String? words(Object? both) => switch (mapOrNull(both)) {
      final one? => inLanguage(strings, one['en'], one['ar']),
      null => null,
    };
    final figures = [
      for (final key in _figures)
        if (figureOf(relief[key]) case final amount?)
          if (!_onlyIfAny.contains(key) || !(amount.decimal?.isZero ?? true)) (key, amount),
    ];
    final rate = relief['percent'] == null
        ? null
        : relief['costs'] == null
        ? said('ofThePayment', {'rate': percentText(relief['percent'])})
        : said('ofWhatIsLeft', {
            'rate': percentText(relief['percent']),
            'costs': amountText(strings, relief['costs']),
          });

    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 5,
        children: [
          Semantics(header: true, child: Text(said('title'), style: theme.textTheme.titleSmall)),
          for (final (key, amount) in figures) ...[
            FigureRow(
              start: Text(said(key), style: theme.textTheme.bodyMedium),
              end: MetricText(amount, strong: key == 'given_back'),
            ),
            if (key == 'tax_here' && rate != null)
              ProseText(rate, style: theme.textTheme.bodySmall),
          ],
          for (final reason in rowsOf(relief['reasons']))
            if (inLanguage(strings, reason['text'], reason['text_ar']) case final why?)
              ProseText(why, style: theme.textTheme.bodyMedium),
          for (final line in [
            if (rule != null)
              said('by', {'rule': named(inLanguage(strings, rule['title'], rule['title_ar']))}),
            words(relief['says']),
            if (figures.isNotEmpty) words(relief['taken_as']),
          ].nonNulls)
            ProseText(line, style: theme.textTheme.bodySmall),
        ],
      ),
    );
  }
}
