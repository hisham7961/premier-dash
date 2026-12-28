/// Who may do what in the center for this company, as each right would be asked of them now.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/connect_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';
import 'connect_parts.dart';

class HoldersScreen extends StatelessWidget {
  const HoldersScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.holders',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final of = ConnectRepository(subject.desk);
      String t(String key, [Map<String, Object?>? args]) =>
          centerSay(strings, 'holders.$key', args);
      String names(Object? people) => formats.list([
        for (final one in rowsOf(people))
          one['is_from_outside'] == true
              ? '${isolated('${one['name']}')} (${t('outside')})'
              : isolated('${one['name']}'),
      ]);

      return [
        ProseText(
          t('subtitle', {
            'company': isolated(
              inLanguage(
                    strings,
                    subject.companies.single['name'],
                    subject.companies.single['name_ar'],
                  ) ??
                  '',
            ),
          }),
        ),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}'),
          rows: 10,
          load: of.holders,
          builder: (context, now) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              RowsCard(
                title: t('owners'),
                note: t('ownersSay'),
                head: [ProseText(names(now['owners']))],
              ),
              RowsCard(
                title: t('right'),
                rows: [
                  for (final right in rowsOf(now['rights']))
                    RowTile(
                      title: namedOf(strings, right),
                      chips: [
                        if (right['is_sensitive'] == true)
                          StateChip(t('sensitive'), Signal.warning),
                      ],
                      lines: [
                        rowsOf(right['people']).isEmpty ? t('nobody') : names(right['people']),
                        wordOf(strings, right, 'says'),
                      ],
                    ),
                ],
              ),
            ],
          ),
        ),
      ];
    },
  );
}
