/// The plans of a company for the day something is gone, and the way to write one.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import '../links/match_parts.dart' show saidBy;
import 'keep_parts.dart';

const _signals = {
  'tried': Signal.positive,
  'never_tried': Signal.warning,
  'due': Signal.danger,
  'not_agreed': Signal.warning,
};

class PlansScreen extends StatelessWidget {
  const PlansScreen({super.key, required this.auth, required this.filters, this.thing});

  final AuthController auth;
  final FiltersController filters;

  /// What a plan is to be written for, where a link came from it.
  final int? thing;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.plans',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final keep = KeepRepository(subject.desk);

      return [
        ProseText(keepSay(Strings.of(context), 'plansSay')),
        AsyncSection<(Json, Json)>(
          key: ValueKey('${subject.desk}'),
          rows: 5,
          load: () => (keep.plans(), keep.things()).wait,
          builder: (context, told) => _list(context, told.$1, told.$2, keep),
        ),
      ];
    },
  );

  Widget _list(BuildContext context, Json told, Json needed, KeepRepository keep) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => keepSay(strings, key, args);
    final things = [
      for (final one in rowsOf(mapOf(needed['data'])['things']))
        if (one['state'] == 'stands') ('${one['id']}', saidBy(strings, one['name']) ?? '', null),
    ];
    final from = things.any((one) => one.$1 == '$thing') ? thing : null;

    return RowsCard(
      title: t('pages.plans'),
      empty: t(things.isEmpty ? 'noPlansNoThings' : 'noPlans'),
      head: [
        if (mapOf(told['meta'])['may_keep'] == true && things.isNotEmpty)
          ActBar(first: PlanForm(strings, keep).begin(things, thing: from)),
      ],
      rows: [
        for (final one in rowsOf(told['data']))
          RowTile(
            title: isolated('${one['name']}'),
            onTap: enterpriseLink(
              context,
              '/enterprise/excellence/plans/${one['id']}',
              auth: auth,
              filters: filters,
            ),
            chips: [
              StateChip(
                saidBy(strings, one['state_title']) ?? '',
                _signals[one['state']] ?? Signal.none,
              ),
            ],
            lines: [
              t('forWhat', {'what': isolated(saidBy(strings, one['for']) ?? '')}),
              if (one['owner'] != null) t('ownedBy', {'name': isolated('${one['owner']}')}),
              if (one['version'] != null)
                t('aims', {
                  'back': span(strings, one['back_within_minutes']),
                  'loses': span(strings, one['loses_at_most_minutes']),
                }),
              if (one['last_tried'] != null)
                t('lastTried', {
                  'day': dayIn(strings, one['last_tried']),
                  'how': saidBy(strings, one['last_outcome']),
                })
              else if (one['version'] != null)
                t('neverTried'),
              if (one['review_on'] != null)
                t('reviewLine', {'day': dayIn(strings, one['review_on'])}),
              if (one['waits'] == true) t('waits') else if (one['has_draft'] == true) t('hasDraft'),
            ],
          ),
      ],
    );
  }
}
