/// A record of one company on a page where another company can be chosen: under that one the server has nothing by its
/// number, and "it is not here" would be said of something that stands untouched. So it is said whose it is, with the
/// way back to it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/api_client.dart' show ApiException;
import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../kit/kit.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart' show isolated;
import '../../widgets/states.dart';
import 'enterprise_page.dart';

/// Whose the record of a page is, as it was read last, for as long as the page is open.
class RecordOf {
  RecordOf(this._choose);

  final void Function(int company) _choose;
  Map<String, dynamic>? company;

  void seeAgain() => _choose(idOf(company?['id']));
}

class RecordSection<T> extends StatelessWidget {
  const RecordSection(
    this.subject, {
    super.key,
    required this.record,
    required this.load,
    required this.builder,
    this.rows = 6,
    this.gone,
    this.beside,
  });

  final EnterpriseSubject subject;

  /// What tells it from every other one on this page; whatever makes it be read anew belongs to it.
  final Object record;
  final Future<T> Function() load;
  final Widget Function(BuildContext context, T told) builder;
  final int rows;

  /// What stands here where nobody has it any more. Without it the answer of the server is said as it is.
  final WidgetBuilder? gone;

  /// One more way on, under the way back to the company that has it.
  final Widget? beside;

  bool get _isOfAnother => switch (subject.record.company) {
    final its? => its['id'] != subject.companies.single['id'],
    _ => false,
  };

  @override
  Widget build(BuildContext context) => AsyncSection<({T told})?>(
    key: ValueKey('${subject.desk}$record'),
    rows: rows,
    panel: true,
    load: () async {
      try {
        final told = await load();
        subject.record.company = subject.companies.single;

        return (told: told);
      } on ApiException catch (cause) {
        if (cause.status == 404 && (gone != null || _isOfAnother)) return null;
        rethrow;
      }
    },
    builder: (context, answer) => answer != null
        ? builder(context, answer.told)
        : _isOfAnother
        ? _OfAnother(subject.record, beside: beside)
        : gone!(context),
  );
}

class _OfAnother extends StatelessWidget {
  const _OfAnother(this.record, {this.beside});

  final RecordOf record;
  final Widget? beside;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Tile(
      child: Blank(
        sign: Signs.building,
        title: strings('enterprise.ground.phone.ofAnother', {
          'company': isolated(legalEntityName(strings, record.company!)),
        }),
        act: Column(
          mainAxisSize: MainAxisSize.min,
          spacing: Space.two,
          children: [
            Act(
              strings('enterprise.ground.phone.ofAnotherAgain'),
              kind: ActKind.main,
              onPressed: record.seeAgain,
            ),
            ?beside,
          ],
        ),
      ),
    );
  }
}
