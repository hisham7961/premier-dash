/// One source of an account, also of one another company holds: what is read of it, and whose account it is unsaid.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';
import 'reading_parts.dart';

class SourceScreen extends StatelessWidget {
  const SourceScreen(this.id, {super.key, required this.auth, required this.filters});

  final int id;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.source',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final of = ConnectRepository(subject.desk);
      final about = {'source': '$id'};

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$id'),
          rows: 8,
          load: () => of.source(id),
          builder: (context, source) {
            final strings = Strings.of(context);
            String t(String key) => centerSay(strings, key);

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                RowsCard(
                  title: isolated('${source['name']}'),
                  note: source['account'] == null ? t('source.subtitle') : null,
                  head: [
                    FactRow(t('stops.what'), value: wordOf(strings, source, 'kind_label')),
                    FactRow(t('source.key'), value: isolated('${source['key']}')),
                    FactRow(t('steps.currency'), value: '${source['currency'] ?? ''}'),
                    FactRow(t('steps.zone'), value: isolated('${source['zone'] ?? ''}')),
                    if (wordOf(strings, source, 'held_back_why') case final why?)
                      FactRow(t('account.heldBack'), value: why),
                  ],
                ),
                StreamsOf(source, of: of, isAlone: true),
                RunsOf(about, of: of),
                RefusedOf(about, of: of),
              ],
            );
          },
        ),
      ];
    },
  );
}
