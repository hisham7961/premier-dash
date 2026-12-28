/// One contradiction: what each of the two says, which figures rest on it, and the answer. Neither is overwritten.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../enterprise_page.dart';
import 'trust_words.dart';

class ConflictScreen extends StatelessWidget {
  const ConflictScreen(this.conflict, {super.key, required this.auth, required this.filters});

  final int conflict;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.conflict',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final trust = TrustRepository(subject.desk);

      return [
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}$conflict'),
          rows: 6,
          load: () => trust.conflict(conflict),
          builder: (context, told) => _Conflict(told, trust: trust),
        ),
      ];
    },
  );
}

class _Conflict extends StatelessWidget {
  const _Conflict(this.its, {required this.trust});

  final Json its;
  final TrustRepository trust;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);
    final ways = rowsOf(its['ways']);
    final isOpen = its['state'] == 'open';
    final touches = rowsOf(its['touches']);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        RowsCard(
          title: t('of', {
            'what': wordsOf(strings, its['dataset_title']),
            'key': isolated('${its['key']}'),
          }),
          note: wordsOf(strings, its['kind_title']),
          head: [
            StateChip(
              wordsOf(strings, its['state_title']),
              isOpen && its['is_material'] == true ? Signal.warning : Signal.none,
            ),
            ProseText(wordsOf(strings, its['weight'])),
            if (its['believed_title'] != null)
              FactRow(t('answered'), value: wordsOf(strings, its['believed_title'])),
            if (its['why'] != null) FactRow(t('why'), value: '${its['why']}'),
            if (its['decided_by'] != null) FactRow(t('by'), value: '${its['decided_by']}'),
          ],
          foot: [
            if (its['may_decide'] == true && ways.isNotEmpty)
              ActBar(
                first: askAct(
                  t('answer'),
                  title: t('answerTitle'),
                  body: t('answerMeans'),
                  action: t('keepAnswer'),
                  asks: () async =>
                      (_) => [
                        FormAsk.choice('believed', t('which'), [
                          for (final way in ways)
                            (
                              '${way['key']}',
                              wordsOf(strings, way['title']),
                              wordsOf(strings, way['says']),
                            ),
                        ], required: true),
                        noteAsk('why', t('why'), hint: t('whyHint')),
                      ],
                  send: (answers) =>
                      trust.decide(its, '${answers['believed']}', '${answers['why']}'),
                  done: t('kept'),
                ),
              )
            else if (isOpen)
              ProseText(t('mayNot')),
          ],
        ),
        RowsCard(
          title: t('bothSay'),
          rows: [
            for (final one in rowsOf(its['fields']))
              RowTile(
                title: mapOf(one['title']).containsKey('text')
                    ? wordsOf(strings, one['title'])
                    : namedIn(strings, one['title']),
                lines: [if (one['is_shown'] != true) t('notShown')],
                children: [
                  if (one['is_shown'] == true)
                    for (final side in const ['counts', 'other'])
                      FactRow(
                        t(side),
                        value: one[side] == null
                            ? t('nothing')
                            : isolated(wordsOf(strings, one[side])),
                      ),
                ],
              ),
          ],
        ),
        RowsCard(
          title: t('whoSays'),
          head: [
            FactRow(
              its['other_source'] == null ? t('source') : t('counts'),
              value: '${its['source']}',
            ),
            if (its['other_source'] != null) FactRow(t('other'), value: '${its['other_source']}'),
            if (its['other_key'] != null)
              FactRow(t('number'), value: isolated('${its['other_key']}')),
            if (its['day'] != null) FactRow(t('on'), value: dayIn(strings, its['day'])),
          ],
        ),
        RowsCard(
          title: t('touches'),
          head: [
            if (touches.isEmpty) ProseText(t('noFigure')),
            for (final one in touches) ProseText(namedIn(strings, one)),
          ],
        ),
      ],
    );
  }
}
