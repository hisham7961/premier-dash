/// What could be better, said by a person. It comes filled in where the center saw it, and nothing begins until it is
/// sent.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/improvements_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'assure_parts.dart';
import 'improvement_screen.dart';

class BeginImprovementScreen extends StatelessWidget {
  const BeginImprovementScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.seen = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// What the center saw, out of the address: `title`, `about`, `cause` and `area`.
  final Map<String, String> seen;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.improvement.new',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final navigator = Navigator.of(context);

      return [
        RowsCard(
          title: seen['title'] == null ? null : isolated(seen['title']!),
          head: [ProseText(assureSay(strings, 'beginSays'))],
          foot: [
            ActBar(
              first: _begin(
                strings,
                ImprovementsRepository(subject.desk),
                then: (id) => navigator.pushReplacement(
                  MaterialPageRoute<void>(
                    builder: (_) => ImprovementScreen(id, auth: auth, filters: filters),
                  ),
                ),
              ),
            ),
          ],
        ),
      ];
    },
  );

  PageAct _begin(
    Strings strings,
    ImprovementsRepository repository, {
    required void Function(int id) then,
  }) {
    String t(String key) => assureSay(strings, key);
    int? made;

    return askAct(
      t('write'),
      title: t('pages.begin'),
      action: t('beginDo'),
      held: {
        'kind': 'saving',
        for (final name in const ['title', 'about', 'cause', 'area']) name: ?seen[name],
      },
      asks: () async {
        final offered = await repository.choices();

        return (answers) => [
          FormAsk.words('title', t('title'), required: true),
          FormAsk.choice(
            'kind',
            t('kind'),
            choicesOf(strings, 'kinds', listOf(offered['kinds'])),
            required: true,
          ),
          FormAsk.choice(
            'cause',
            t('cause'),
            choicesOf(strings, 'causes', listOf(offered['causes'])),
            required: true,
          ),
          FormAsk.words('about', t('about'), hint: t('aboutHint'), required: true),
          FormAsk.choice(
            'area',
            t('area'),
            choicesOf(strings, 'areas', listOf(offered['areas'])),
            required: true,
          ),
          FormAsk.day('from_day', t('fromDay'), required: true),
          FormAsk.day('until_day', t('untilDay'), required: true),
          FormAsk.yes('has_estimate', t('hasEstimate')),
          if (answers['has_estimate'] == true) ...worthAsks(strings),
        ];
      },
      send: (answers) async {
        final said = worthSent(answers)..remove('has_estimate');
        made = idOf((await repository.begin(said))['id']);
      },
      done: t('begun'),
      after: () => then(made!),
    );
  }
}
