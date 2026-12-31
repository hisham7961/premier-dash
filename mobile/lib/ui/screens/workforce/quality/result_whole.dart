/// A result as a whole where it is not the matter of the page: beside another, or under what it led to. And how one value
/// of a result is written. A figure that is not known says so and is never nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../strategy/parts/words.dart' show countOf;
import '../cost/cost_words.dart' show amountSaid;
import '../parts/moments.dart';
import '../work/result_parts.dart';
import '../work/result_says.dart';
import 'quality_words.dart' show saidIn;

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('workforce.work.result.$key', args);

/// One value of a result, as its unit says: an amount, a share, a number, a day or a word.
String resultValue(BuildContext context, Object? value, {String kind = 'figure'}) {
  final strings = Strings.of(context);
  if (value is bool) return _say(strings, value ? 'yes' : 'no');
  if (value is! Map) {
    if (value == null) return _say(strings, 'unknownValue');

    return kind == 'day' ? dayOf(context, value) : isolated('$value');
  }
  if (!value.containsKey('value')) {
    return saidIn(strings, value) ?? isolated('${value['title'] ?? ''}');
  }
  final it = value['value'];
  if (it == null || value['unknown'] != null) return _say(strings, 'unknownValue');
  if (value['unit'] == 'money' || value['currency'] != null) {
    return amountSaid(context, it, value['currency'], digits: _digitsOf(it));
  }
  final number = Decimal.tryParse(it);
  if (number == null) return isolated('$it');
  if (value['unit'] == 'percent' || value['unit'] == 'share') {
    return isolated('${formatsOf(context).decimal(number, places: _digitsOf(it))}%');
  }

  return isolated(
    '$it'.contains('.')
        ? formatsOf(context).decimal(number, places: _digitsOf(it))
        : countOf(context, num.tryParse('$it')),
  );
}

/// As many digits behind the point as it came with: an amount has the currency's own, and nothing is rounded.
int _digitsOf(Object it) => switch ('$it'.indexOf('.')) {
  -1 => 0,
  final point => '$it'.length - point - 1,
};

/// All of a result inside another piece or a fold: its answer, what wants a word, what nobody knows, each part with its
/// tables, and what it rests on, of the same pieces its own page is made of.
class ResultInWhole extends StatelessWidget {
  const ResultInWhole(this.result, {super.key, this.tap});

  /// The `content` of a result in a review, which has the shape of `GET results/{id}`.
  final Json result;

  /// Opens what a row of a table names. Without it, or where this app has no such page, nothing is shown.
  final VoidCallback? Function(String? link)? tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final figures = figuresIn(result);
    final untold = untoldIn(strings, result, figures.unknown);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.four,
      children: [
        for (final line in linesIn(strings, result, figures.known))
          Text(line, style: context.type.bodyMedium),
        if (ResultSpeaks.has(result)) ResultSpeaks(result),
        if (untold.isNotEmpty) ResultUntold(untold),
        for (final part in partsIn(strings, result, figures.known, null, _say(strings, 'figures')))
          ResultPart(part.name, part.figures, part.tables, result: result, tap: tap),
        ResultFolds(result),
      ],
    );
  }
}
