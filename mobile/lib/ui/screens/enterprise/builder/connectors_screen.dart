/// Connectors written here: what waits for a yes, what is in force, and what somebody is writing on the web.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/builder_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../legal/legal_links.dart' show legalLink;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../trust/trust_words.dart' show namedIn, wordsOf;

/// How the state of a version looks.
const versionSignals = {
  'waiting': Signal.warning,
  'in_force': Signal.positive,
  'refused': Signal.danger,
  'stopped': Signal.danger,
};

class ConnectorsScreen extends StatelessWidget {
  const ConnectorsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.connectors',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final builder = BuilderRepository(subject.desk);

      return [
        ProseText(strings('enterprise.builder.list.says')),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}connectors'),
          rows: 5,
          load: builder.all,
          builder: (context, told) => _Connectors(
            told,
            company: subject.companies.single['id'],
            auth: auth,
            filters: filters,
          ),
        ),
      ];
    },
  );
}

class _Connectors extends StatelessWidget {
  const _Connectors(this.told, {required this.company, required this.auth, required this.filters});

  final Json told;
  final Object? company;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('enterprise.builder.list.$key', args);
    String listed(Json one) =>
        rowsOf(one['datasets'])
            .map((set) => wordsOf(strings, set['label']))
            .join(strings.locale.languageCode == 'ar' ? '، ' : ', ');
    final versions = rowsOf(told['data']);
    List<Json> those(bool Function(Object? state) fits) => [
      for (final one in versions)
        if (fits(one['state'])) one,
    ];
    RowTile row(Json one) => RowTile(
      title: t('versionOf', {
        'name': isolated(namedIn(strings, one['names'])),
        'n': '${one['version']}',
      }),
      chips: [
        StateChip(
          wordsOf(strings, one['state_label']),
          versionSignals[one['state']] ?? Signal.none,
        ),
      ],
      lines: [
        listed(one),
        if (one['written_by'] != null)
          t('writtenBy', {
            'name': isolated('${one['written_by']}'),
            'day': dayIn(strings, one['written_at']),
          }),
        if (one['is_own'] != true) t('ofAnother') else if (one['is_shared'] == true) t('shared'),
        if (one['because'] != null) isolated('${one['because']}'),
      ],
      onTap: enterpriseLink(
        context,
        '/enterprise/connectors/written/${one['id']}?entity=$company',
        auth: auth,
        filters: filters,
      ),
    );
    final waiting = those((state) => state == 'waiting');
    final earlier = those((state) => state != 'waiting' && state != 'in_force');
    final approvals = legalLink(context, '/legal/approvals', auth: auth, filters: filters);
    final writing = rowsOf(told['writing']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (waiting.isNotEmpty)
          RowsCard(
            title: t('waiting'),
            note: t('waitingSays'),
            action: approvals == null
                ? null
                : (strings('legal.shared.openApprovals'), () => approvals()),
            rows: [for (final one in waiting) row(one)],
          ),
        RowsCard(
          title: t('inForce'),
          empty: t('noneInForce'),
          rows: [for (final one in those((state) => state == 'in_force')) row(one)],
        ),
        if (mapOf(told['meta'])['sees_writing'] == true)
          RowsCard(
            title: t('writing'),
            note: strings('enterprise.builder.phone.onTheWeb'),
            empty: t('noneWritten'),
            rows: [
              for (final one in writing)
                RowTile(
                  title: isolated(namedIn(strings, one['names'])),
                  chips: [StateChip(wordsOf(strings, one['state_label']), Signal.none)],
                  lines: [
                    wordsOf(strings, one['came_from']),
                    listed(one),
                    if (one['follows'] != null) t('follows', {'n': '${one['follows']}'}),
                    if (idOf(one['waiting']) case final count when count > 0)
                      strings.plural('enterprise.builder.list.linesWait', count),
                  ],
                ),
            ],
          ),
        if (earlier.isNotEmpty)
          RowsCard(
            title: strings.plural('enterprise.builder.list.earlier', earlier.length),
            rows: [for (final one in earlier) row(one)],
          ),
      ],
    );
  }
}
