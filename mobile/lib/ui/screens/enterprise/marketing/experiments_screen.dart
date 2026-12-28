/// What was tried in advertising: what runs first, with how it was compared beside what was seen.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'experiment_parts.dart';

class ExperimentsScreen extends StatelessWidget {
  const ExperimentsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, as a link named it.
  final Map<String, String> start;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.experiments',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final desk = AdvertisingRepository(subject.desk);
      final entity = subject.companies.single['id'];
      String t(String key) => adSay(strings, key);

      return [
        ProseText(t('subtitle')),
        ActBar(
          first: (auth.user?.can('enterprise.improve') ?? false)
              ? ExperimentActs(strings, desk).write()
              : null,
        ),
        CenterList(
          title: t('pages.experiments'),
          start: start,
          filters: [
            FormAsk.choice('state', t('state'), [
              for (final one in const ['running', 'ended', 'drafted', 'read'])
                (one, t('states.$one'), null),
            ]),
          ],
          ask: desk.experiments,
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'nothingTried'),
          notes: (_) => [t('chanceOnly')],
          row: (one) => RowTile(
            title: isolated('${one['title']}'),
            chips: [experimentChip(strings, one)],
            lines: [
              if (one['verdict'] != null) t('verdicts.${one['verdict']}'),
              if (hasEndedEarly(one)) t('endedBefore'),
              together(strings, [
                daysOf(context, one),
                t(
                  one['result'] == null ? 'controls.${one['control']}' : 'results.${one['result']}',
                ),
              ]),
            ],
            onTap: enterpriseLink(
              context,
              '/enterprise/marketing/experiments/${one['id']}?entity=$entity',
              auth: auth,
              filters: filters,
            ),
          ),
        ),
      ];
    },
  );
}
