/// The books of the invented company, in full: what every exercise is worked out from, so that the right answer can
/// be reckoned by hand beforehand. Nothing here is a figure of the reader's company.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart' show QuietLine;
import '../parts/moments.dart';
import 'academy_words.dart';

class PracticeBooks extends StatelessWidget {
  const PracticeBooks(this.academy, {super.key});

  final AcademyRepository academy;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: academySay(Strings.of(context), 'exercises.books'),
    load: () => academy.practice(),
    panel: true,
    builder: (context, told) => BooksCard(told),
  );
}

/// The books [told] with the answer about them, folded by company.
class BooksCard extends StatelessWidget {
  const BooksCard(this.told, {super.key});

  final Json told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: academySay(strings, 'exercises.books'),
      note: academySay(strings, 'exercises.booksNote'),
      rows: [
        for (final company in rowsOf(told['companies']))
          Folded(
            title: _called(strings, company['name']),
            subtitle: QuietLine(isolated('${company['currency']}')),
            children: [
              for (final product in rowsOf(company['products']))
                FactRow(
                  '${_called(strings, product['name'])} ${isolated('${product['code'] ?? ''}')}',
                  value: together(strings, [
                    '${academySay(strings, 'exercises.price')} ${isolated('${product['price']}')}',
                    if (product['cost'] != null)
                      '${academySay(strings, 'exercises.cost')} ${isolated('${product['cost']}')}',
                  ]),
                ),
              for (final row in rowsOf(company['rows']))
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 6),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Wrap(
                        spacing: 12,
                        alignment: WrapAlignment.spaceBetween,
                        children: [
                          QuietLine(dayOf(context, row['on'])),
                          if (row['amount'] != null)
                            Text(
                              isolated('${row['amount']}'),
                              style: Theme.of(context).textTheme.titleSmall,
                            ),
                        ],
                      ),
                      ProseText(
                        _called(strings, row['what']),
                        style: Theme.of(context).textTheme.bodyMedium,
                      ),
                    ],
                  ),
                ),
            ],
          ),
      ],
    );
  }

  static String _called(Strings strings, Object? said) => switch (said) {
    final Map<dynamic, dynamic> both => written(wordOf(strings, both) ?? ''),
    null => '',
    final words => written('$words'),
  };
}
