/// What contradicts, those that touch a figure first, and what changed at a source: both wait for somebody to look.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/trust_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/company_words.dart' show dayIn;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../enterprise_links.dart';
import '../enterprise_page.dart';
import 'trust_words.dart';

class QuestionsScreen extends StatefulWidget {
  const QuestionsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state` and `dataset`, as a link named them.
  final Map<String, String> start;

  @override
  State<QuestionsScreen> createState() => _QuestionsScreenState();
}

class _QuestionsScreenState extends State<QuestionsScreen> {
  List<Json> _datasets = const [];

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.questions',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final trust = TrustRepository(subject.desk);
      String t(String key, [Map<String, Object?>? args]) => trustSay(strings, key, args);

      return [
        ProseText(t('questionsSay')),
        CenterList(
          title: t('conflicts'),
          start: widget.start,
          filters: [
            FormAsk.choice('state', t('state'), [('settled', t('settled'), null)]),
            FormAsk.choice('dataset', t('what'), [
              for (final one in _datasets) ('${one['key']}', wordsOf(strings, one['title']), null),
            ]),
          ],
          ask: (narrowed, page) async {
            final answer = await trust.conflicts(narrowed, page);
            if (mounted) {
              setState(() => _datasets = rowsOf(mapOf(answer['meta'])['datasets']));
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'noConflicts'),
          row: (one) => RowTile(
            title: t('of', {
              'what': wordsOf(strings, one['dataset_title']),
              'key': isolated('${one['key']}'),
            }),
            chips: [
              StateChip(
                wordsOf(strings, one['state_title']),
                one['state'] == 'open' && one['is_material'] == true ? Signal.warning : Signal.none,
              ),
            ],
            lines: [
              wordsOf(strings, one['kind_title']),
              one['other_source'] == null || one['other_source'] == one['source']
                  ? t('within', {'one': isolated('${one['source']}')})
                  : t('between', {
                      'one': isolated('${one['source']}'),
                      'other': isolated('${one['other_source']}'),
                    }),
              if (one['day'] != null) t('onDay', {'day': dayIn(strings, one['day'])}),
              wordsOf(strings, one['weight']),
            ],
            onTap: enterpriseLink(
              context,
              '/enterprise/questions/conflicts/${one['id']}?entity=${subject.companies.single['id']}',
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        ),
        AsyncSection<Json>(
          key: ValueKey('${subject.desk}drifts'),
          rows: 3,
          load: trust.drifts,
          builder: (context, told) {
            final found = rowsOf(told['data']);
            final mayLook = mapOf(told['meta'])['may_decide'] == true;

            return RowsCard(
              title: t('drifts'),
              empty: t('noDrifts'),
              rows: [
                for (final one in found)
                  RowTile(
                    title: wordsOf(strings, one['says']),
                    chips: [StateChip(wordsOf(strings, one['state_title']), Signal.warning)],
                    lines: [
                      '${isolated('${one['source']}')} · ${wordsOf(strings, one['dataset_title'])}',
                      t('since', {'day': dayIn(strings, one['day'])}),
                      restsOnIt(strings, rowsOf(one['touches'])),
                      wordsOf(strings, one['mend']),
                    ],
                    children: [
                      if (mayLook && one['may_look'] == true)
                        ActBar(
                          others: [
                            askAct(
                              t('lookedAt'),
                              title: t('lookTitle'),
                              body: t('lookMeans'),
                              asks: () async =>
                                  (_) => [noteAsk('why', t('why'), hint: t('whyHint'))],
                              send: (answers) => trust.looked(one['id'], '${answers['why']}'),
                              done: t('kept'),
                            ),
                          ],
                        ),
                    ],
                  ),
              ],
            );
          },
        ),
      ];
    },
  );
}
