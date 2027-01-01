/// Whose records a page of the center reads: the company under the name of the page, the sheet it is changed in, and what
/// stands behind it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/filing_period.dart';
import '../../../state/legal_scope.dart';
import '../../kit/scope.dart';
import '../../widgets/choice_menu.dart';
import '../../widgets/primitives.dart';
import '../center/title_of_whom.dart' show HeadChoice;

/// Whether all of the companies are being read, whether they can be here, whether there is more than one
/// for this reader to choose, and whether they were asked for.
typedef Several = ({bool every, bool here, bool offered, bool asked});

/// Stands for all of them in the list of companies, where every other choice is a number of its own.
const _everyCompany = 0;

class WhoseCompany {
  const WhoseCompany({
    required this.entity,
    required this.entities,
    required this.several,
    required this.scope,
  });

  /// The company that is read, or null where all of them are.
  final Map<String, dynamic>? entity;
  final List<Map<String, dynamic>> entities;
  final Several several;
  final LegalScope scope;

  /// What stands under the name of the page, and changes it.
  HeadChoice inHead(BuildContext context) {
    final strings = Strings.of(context);

    return (
      label: strings('legal.frame.entity'),
      value: several.every
          ? strings('legal.frame.everyCompany')
          : [
              isolated(legalEntityName(strings, entity!)),
              if (!_hasBooks) strings('legal.frame.without.${_lack(entity!)}'),
            ].join(strings.isArabic ? '، ' : ', '),
      onTap: entities.length > (several.every ? 0 : 1) || (several.offered && !several.every)
          ? () => _choose(context, strings)
          : null,
    );
  }

  /// What has to be known before the page is read: that one company is shown where all were asked for.
  String? before(Strings strings) => several.every || !several.asked
      ? null
      : strings(several.here ? 'legal.frame.everyCompanyNotYours' : 'legal.frame.oneAtATime', {
          'company': isolated(legalEntityName(strings, entity!)),
        });

  /// What stands at the foot of the page: whose books the one is read from or why there are none, or that nothing is added
  /// up over all of them. [isSaid] holds for a page that leads with why there are none.
  String? after(Strings strings, {bool isSaid = false}) => several.every
      ? strings('legal.frame.everyCompanyNote')
      : isSaid && !_hasBooks
      ? null
      : _books(strings, entity!);

  /// Figures can stand on the page at all.
  bool get _hasBooks =>
      entity!['kind'] != 'planned' &&
      (booksOf(entity!).isNotEmpty || !booksAreKept(entity!) && readsOwnEntries(entity!));

  /// Why there are none, as one word beside the name.
  static String _lack(Map<String, dynamic> entity) => entity['kind'] == 'planned'
      ? 'planned'
      : booksAreKept(entity)
      ? 'closed'
      : 'none';

  /// A legal entity and an Odoo company are different things: one with no verified link has no
  /// figures at all, and a reader who is not told that takes the page for a broken one.
  static String _books(Strings strings, Map<String, dynamic> entity) {
    if (entity['kind'] == 'planned') return strings('legal.frame.planned');

    final names = booksOf(entity);
    if (names.isEmpty) {
      return strings(switch (entity) {
        _ when booksAreKept(entity) => 'legal.frame.closedBooks',
        _ when readsOwnEntries(entity) => 'legal.frame.ownBooks',
        _ => 'legal.frame.noBooks',
      });
    }

    return strings('legal.frame.books', {
      'companies': Formats(strings.locale.languageCode)
          .list([for (final name in names) isolated(name)]),
    });
  }

  /// Every company is the first choice where the page can be read over all of them. Where it cannot,
  /// the list says so in its place.
  Future<void> _choose(BuildContext context, Strings strings) async {
    final chosen = await showChoiceSheet<int>(
      context,
      title: strings('legal.frame.entity'),
      note: several.offered && !several.here ? strings('legal.frame.everyCompanyNotHere') : null,
      value: several.every ? _everyCompany : (entity!['id'] as num).toInt(),
      choices: [
        if (several.offered && several.here)
          (_everyCompany, strings('legal.frame.everyCompany'), null),
        for (final row in entities)
          ((row['id'] as num).toInt(), legalEntityName(strings, row), _books(strings, row)),
      ],
    );
    if (chosen == null) return;
    chosen == _everyCompany ? scope.chooseEvery() : scope.chooseEntity(chosen);
  }
}

/// The filing period a page answers for, in the row of the pages.
class PeriodPick extends StatelessWidget {
  const PeriodPick({super.key, required this.scope, required this.periods});

  final LegalScope scope;
  final List<FilingPeriod> periods;

  Future<void> _choose(BuildContext context, Strings strings, FilingPeriod period) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: strings('legal.frame.period'),
      value: period.key,
      choices: [for (final row in periods) (row.key, row.label(strings), null)],
    );
    if (chosen != null) scope.choosePeriod(chosen);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final period = scope.periodIn(periods);

    return ScopePick(
      label: strings('legal.frame.period'),
      value: period.label(strings),
      onTap: () => _choose(context, strings, period),
    );
  }
}
