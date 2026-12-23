/// A tax credit in words, as the register and the pages of a tax show it: where the tax was paid, on
/// what, what proves it, and what an approved rule lets come off. The web's `lib/taxCredits.js`.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart' show Signal;
import '../../../models/cross_border.dart' show amountText;
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/other_taxes.dart' show CreditStanding, TaxCredits;
import '../../../models/papers.dart';
import '../../widgets/figures.dart';
import '../../widgets/metrics.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'document_screen.dart';
import 'market_pieces.dart' show RecordRow;
import 'paper_pieces.dart';
import 'risk_words.dart' show amountIn;
import 'tax_pieces.dart' show TaxDesk, remarksOf;

/// An amount of a document or a credit inside a sentence, to the last place it was kept in.
String keptAmount(Strings strings, Object? value, Object? currency) {
  final written = '${value ?? ''}';
  final point = written.indexOf('.');

  return amountText(strings, {
    'amount': written,
    'currency': currency,
    'decimals': point < 0 ? 0 : written.length - point - 1,
  });
}

String _country(Strings strings, Object? place) => isolated(nameOf(strings, place) ?? '');

/// What a credit of the register says about tax paid in another country, a sentence each.
List<String> paidAbroad(Strings strings, Json credit) {
  final place = mapOrNull(credit['taxed_in']);
  if (place == null) return const [];

  final documents = (credit['documents'] as num?)?.toInt() ?? 0;

  return [
    strings('legal.taxEntry.credits.paid.${credit['taxed_on']}', {
      'place': _country(strings, place),
    }),
    if (credit['income'] case final income?)
      strings('legal.taxEntry.credits.income', {
        'amount': keptAmount(strings, income, credit['currency']),
      }),
    // To a reader of the documents themselves they are listed beneath.
    if (documents > 0 && listOf(credit['withheld_from']).isEmpty)
      strings.plural('legal.taxEntry.credits.madeFrom', documents),
  ];
}

/// What proves one credit of the register: its paper, and the documents of the books it was made from,
/// to whoever may read those.
List<Widget> proofOf(BuildContext context, TaxDesk desk, Json credit) {
  final strings = Strings.of(context);
  final paper = mapOrNull(credit['paper']);
  final documents = rowsOf(credit['withheld_from']);

  return [
    if (paper != null && paper['withheld'] != true)
      LinkText(
        titleOf(strings, paper) ?? '',
        onTap: desk.desk.into(
          'documents',
          () => openPage<void>(context, DocumentScreen(desk: desk.desk, id: idOf(paper['id']))),
        ),
      ),
    if (documents.isNotEmpty)
      FoldedPart(
        title: strings.plural('legal.taxEntry.credits.documents', documents.length),
        inset: 0,
        children: [
          for (final one in documents)
            DocumentHeldBack(
              name: '${one['name']}',
              on: '${one['on']}',
              tax: one['tax'],
              income: one['income'],
              currency: '${credit['currency']}',
            ),
        ],
      ),
  ];
}

/// One document of the books and the tax held back on it.
class DocumentHeldBack extends StatelessWidget {
  const DocumentHeldBack({
    super.key,
    required this.name,
    required this.on,
    required this.tax,
    required this.income,
    required this.currency,
    this.lines = const [],
  });

  final String name;
  final String on;
  final Object? tax;
  final Object? income;
  final String currency;

  /// What else is known of it: whom it was made out to, whether it is on the register already.
  final List<String?> lines;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 2,
        children: [
          FigureRow(
            start: Text(named(name), style: Theme.of(context).textTheme.titleSmall),
            end: MoneyText(tax, currency: currency),
          ),
          ...remarksOf(context, [
            isolated(formatsOf(context).date(on)),
            ...lines,
            strings('legal.taxEntry.credits.ofIncome', {
              'amount': keptAmount(strings, income, currency),
            }),
          ]),
        ],
      ),
    );
  }
}

/// What the credits on the register do to one tax: what was taken and what is left, each credit with
/// why it counts or does not, and the limit a rule sets for tax paid in other countries.
class CreditsHeld extends StatelessWidget {
  const CreditsHeld(this.credits, {super.key, this.tax, this.open});

  final TaxCredits credits;

  /// Whose credits they are, where a page shows those of more than one tax.
  final String? tax;

  /// The register of them. Null for a reader it stays closed to.
  final VoidCallback? open;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (each, limits) = (credits.each, credits.limits);
    final way = open;
    String said(String key, [Json? args]) => strings('legal.otherTax.credit.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 14,
      children: [
        FigureStrip(
          title: tax == null
              ? strings('legal.otherTax.credits')
              : strings('legal.otherTax.creditsOf', {'tax': tax}),
          basis: true,
          figures: [
            Figure(strings('legal.otherTax.creditsApplied'), credits.applied),
            Figure(strings('legal.otherTax.afterCredits'), credits.after),
            Figure(strings('legal.otherTax.creditUnused'), credits.unused),
          ],
        ),
        if (each.isNotEmpty || limits.isNotEmpty)
          Panel(
            title: said('each'),
            rows: [
              for (final (standing, credit) in each) _credit(context, strings, standing, credit),
              for (final limit in limits) _limit(strings, limit),
            ],
            foot: way == null ? null : LinkText(said('open'), onTap: way),
          ),
      ],
    );
  }

  Widget _credit(BuildContext context, Strings strings, CreditStanding standing, Json credit) {
    final place = mapOrNull(credit['taxed_in']);
    final span = mapOf(credit['period']);

    return RecordRow(
      title: place == null
          ? strings('legal.otherTax.credit.any')
          : strings('legal.otherTax.credit.paidIn', {'place': _country(strings, place)}),
      end: MetricText(Metric.from(credit['amount']), strong: true),
      lines: [
        if (span['from'] != null)
          isolated(formatsOf(context).range('${span['from']}', '${span['to']}') ?? ''),
        for (final reason in rowsOf(credit['reasons']))
          inLanguage(strings, reason['reason'], reason['reason_ar']),
        inLanguage(strings, credit['remark'], credit['remark_ar']),
      ],
      chips: [
        StateChip(strings('legal.otherTax.credit.${standing.name}'), switch (standing) {
          CreditStanding.counted => Signal.positive,
          CreditStanding.review => Signal.warning,
          CreditStanding.aside => Signal.none,
        }),
      ],
    );
  }

  Widget _limit(Strings strings, Json limit) {
    final place = mapOrNull(limit['country']);

    return RecordRow(
      title: place == null
          ? strings('legal.otherTax.credit.limitOfAll')
          : strings('legal.otherTax.credit.limitOf', {'place': _country(strings, place)}),
      end: MetricText(Metric.from(limit['limit']), strong: true),
      lines: [
        strings('legal.otherTax.credit.within', {
          'claimed': amountIn(strings, limit['claimed']),
          'counted': amountIn(strings, limit['counted']),
        }),
        inLanguage(strings, limit['how'], limit['how_ar']),
      ],
    );
  }
}
