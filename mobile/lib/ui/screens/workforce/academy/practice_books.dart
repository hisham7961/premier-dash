/// The books of the invented company, in full: what every exercise is worked out from, so that the right answer can
/// be reckoned by hand beforehand. Nothing here is a figure of the reader's company.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated, written;
import '../../../widgets/states.dart';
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

    return RowPanel(
      title: academySay(strings, 'exercises.books'),
      about: academySay(strings, 'exercises.booksNote'),
      children: [
        for (final company in rowsOf(told['companies']))
          FoldRow(
            name: _called(strings, company['name']),
            about: isolated('${company['currency']}'),
            within: (context) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                for (final product in rowsOf(company['products']))
                  EntryRow(
                    name: _called(strings, product['name']),
                    about: together(strings, [
                      isolated('${product['code'] ?? ''}'),
                      if (product['cost'] != null)
                        '${academySay(strings, 'exercises.cost')} ${isolated('${product['cost']}')}',
                    ]),
                    figureText: '${product['price']}',
                    under: academySay(strings, 'exercises.price'),
                  ),
                for (final row in rowsOf(company['rows']))
                  EntryRow(
                    name: _called(strings, row['what']),
                    about: dayOf(context, row['on']),
                    figureText: row['amount'] == null ? null : '${row['amount']}',
                  ),
              ],
            ),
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
