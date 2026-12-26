/// Papers the employees of this office are taught from: what each is, for whom, and whether somebody has read and
/// approved it yet.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/asking.dart' show QuietLine;
import '../parts/foot.dart';
import '../parts/questions.dart' show askInSteps;
import '../workforce_page.dart';
import 'academy_words.dart';
import 'add_paper.dart';

class PapersScreen extends StatefulWidget {
  const PapersScreen({super.key, required this.auth, required this.filters, this.start = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// What a link narrows them to: `state` and `kind`.
  final Map<String, String> start;

  @override
  State<PapersScreen> createState() => _PapersScreenState();
}

class _PapersScreenState extends State<PapersScreen> {
  final _foot = FootActs();
  bool _mayAdd = false;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.materials',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      final strings = Strings.of(context);
      String word(String key) => academySay(strings, 'papers.$key');

      return [
        QuietLine(word('subtitle')),
        AsyncSection<Json>(
          load: academy.choices,
          rows: 6,
          panel: true,
          builder: (context, choices) => SaysItsActs(
            _foot,
            acts: [
              if (_mayAdd)
                PageAct.asking(
                  word('add'),
                  (page) => askInSteps(
                    page,
                    AddPaperScreen(
                      auth: widget.auth,
                      filters: widget.filters,
                      onAdded: (id) => _tap('/workforce/academy/materials/$id')?.call(),
                    ),
                  ),
                ),
            ],
            child: CenterList(
              title: academySay(strings, 'pages.materials'),
              start: {
                for (final name in const ['state', 'kind']) name: ?widget.start[name],
              },
              filters: [
                FormAsk.choice(
                  'state',
                  strings('workforce.academy.state'),
                  choicesOf(strings, choices['states']),
                ),
                FormAsk.choice(
                  'kind',
                  word('act.kind'),
                  choicesOf(strings, choices['material_kinds']),
                ),
              ],
              isNarrowed: office.isNarrowed,
              ask: (narrowed, page) async {
                final answer = await academy.papers(narrowed, page);
                final may = mapOf(mapOf(answer['meta'])['may'])['teach'] == true;
                if (mounted && may != _mayAdd) setState(() => _mayAdd = may);

                return answer;
              },
              none: (_, {required isNarrowed}) =>
                  isNarrowed ? strings('workforce.academy.nothingFits') : word('none'),
              row: (row) => RowTile(
                title: isolated('${row['title']}'),
                chips: [markFor(strings, 'state', row['standing'])],
                lines: [
                  ...aboutOwn(strings, row, [wordOf(strings, row['kind'])]),
                  dayLine(context, 'from', row['effective_from']),
                  dayLine(context, 'until', row['until']),
                ],
                quiet: row['ended_at'] != null,
                onTap: _tap('/workforce/academy/materials/${row['id']}'),
                children: [?ordersLine(strings, row['attempts_to_give_orders'])],
              ),
            ),
          ),
        ),
      ];
    },
  );
}
