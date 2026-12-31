/// What the pages of the files on prices between related parties draw alike.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../models/legal_products.dart' show plainDecimal;
import '../../kit/kit.dart';

/// What a file is about: the agreement it prices, or the kind of thing the two dealt in, which is
/// also what is said of an agreement whose name this reader is not told.
String pricingName(Strings strings, Json file) => switch (mapOf(file['arrangement'])['title']) {
  final String name when name.isNotEmpty => named(name),
  _ => strings('legal.crossBorder.pricing.category.${file['category']}'),
};

/// By which method it was tested and what came of it, or that nobody stated one.
String testedSaid(Strings strings, Json file) => file['method'] == null
    ? '${strings('legal.crossBorder.pricing.methodLabel')}: '
          '${strings('legal.crossBorder.pricing.notStated')}'
    : together(strings, [
        strings('legal.crossBorder.pricing.method.${file['method']}'),
        measured(file['tested_result'], file['range_unit']),
      ]);

/// The range others were found to stand in, whole because a study found it, with a post where this price stands.
class PriceInRange extends StatelessWidget {
  const PriceInRange(this.file, {super.key, this.isToldBeside = false});

  final Json file;

  /// The result stands large beside it, so the post has no figure of its own.
  final bool isToldBeside;

  static Decimal? _of(Object? value) =>
      value == null ? null : Decimal.tryParse(plainDecimal(value));

  static Measure measureOf(Json file) => Measure(
    unit: switch (file['range_unit']) {
      null => '',
      'percent' => '%',
      final unit => ' $unit',
    },
  );

  /// The result that was tested, null where nobody stated one.
  static Decimal? resultOf(Json file) => _of(file['tested_result']);

  /// Both ends and the result are stated, so there is something to draw.
  static bool isFor(Json file) =>
      [file['range_low'], file['range_high'], file['tested_result']].every((at) => _of(at) != null);

  @override
  Widget build(BuildContext context) => Reach(
    low: _of(file['range_low'])!,
    high: _of(file['range_high'])!,
    likely: _of(file['tested_result']),
    measure: measureOf(file),
    tellsLikely: !isToldBeside,
    says: Strings.of(context)('legal.crossBorder.pricing.range'),
    isFound: true,
  );
}
