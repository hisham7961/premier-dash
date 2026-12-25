/// What came of the work: the last result of each piece of it, those that count told apart from the drafts.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../legal/act_sheet.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../memory/memory_words.dart' show anywhere;
import '../workforce_page.dart';
import 'work_words.dart';

class ResultsScreen extends StatefulWidget {
  const ResultsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, `form`, `from`, `to`, `q`, `who` and `order`, as a link named them.
  final Map<String, String> start;

  @override
  State<ResultsScreen> createState() => _ResultsScreenState();
}

class _ResultsScreenState extends State<ResultsScreen> {
  /// Whose results or those of which work alone, as a link named it, until somebody asks for all.
  late Map<String, String> _only = {
    'who': ?whomIn(widget.start['who']),
    if (workIn(widget.start['order']) case final order?) 'order': '$order',
  };
  Json? _first;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.results',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final only = office.stillFor(_only);
      final strings = Strings.of(context);
      final work = OrdersRepository(office.desk);
      String t(String key) => workSay(strings, 'results.$key');
      final who = mapOf(_first?['who']);

      return [
        if (only.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              ProseText(
                only.containsKey('who')
                    ? '${t('who')}: ${isolated(inLanguage(strings, who['name'], who['name_ar']) ?? workSay(strings, 'list.oneOf'))}'
                    : '${t('ofWork')}: ${isolated('${_first?['title'] ?? workSay(strings, 'pages.order')}')}',
              ),
              TextButton(
                onPressed: () => setState(() => _only = const {}),
                child: Text(t('showAll')),
              ),
            ],
          ),
        CenterList(
          key: ValueKey('$only'),
          title: workSay(strings, 'pages.results'),
          search: t('find'),
          start: {
            for (final name in const ['state', 'form', 'from', 'to', 'q'])
              name: ?widget.start[name],
          },
          isNarrowed: only.isNotEmpty || office.isNarrowed,
          filters: [
            FormAsk.choice('state', workSay(strings, 'result.stands'), [
              for (final state in resultStates)
                (state, strings('workforce.parts.states.result.$state'), null),
            ]),
            FormAsk.choice('form', t('form'), [
              for (final form in resultForms) (form, workSay(strings, 'form.$form'), null),
            ]),
            FormAsk.day('from', t('from')),
            FormAsk.day('to', t('to')),
          ],
          ask: (narrowed, page) async {
            final answer = await work.results({...narrowed, ...only}, page);
            if (mounted && only.isNotEmpty) {
              setState(() => _first = rowsOf(answer['data']).firstOrNull ?? _first);
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none'),
          notes: (answer) {
            final withheld = (mapOf(answer['meta'])['withheld'] as num? ?? 0).toInt();

            return [if (withheld > 0) strings.plural('workforce.work.results.withheld', withheld)];
          },
          row: (row) => ResultRow(
            row,
            tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
          ),
        ),
      ];
    },
  );
}
