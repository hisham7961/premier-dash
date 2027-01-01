/// What came of the work: the last result of each piece of it, those that count told apart from the drafts.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/orders_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../strategy/parts/listing.dart' show CenterList;
import '../../strategy/parts/said.dart' show sentenceOf;
import '../academy/led_list.dart' show LedPair;
import '../memory/memory_words.dart' show anywhere;
import '../parts/faced_row.dart' show UsualLine, usualOf;
import '../parts/moments.dart' show momentOf;
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'result_days.dart';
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
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final only = office.stillFor(_only);
      final strings = Strings.of(context);
      final work = OrdersRepository(office.desk);
      String t(String key) => workSay(strings, 'results.$key');
      final who = mapOf(_first?['who']);
      VoidCallback? tap(String? link) =>
          anywhere(context, link, auth: widget.auth, filters: widget.filters);

      final whose = only.containsKey('who')
          ? inLanguage(strings, who['name'], who['name_ar']) ?? workSay(strings, 'list.oneOf')
          : '${_first?['title'] ?? workSay(strings, 'pages.order')}';
      void showAll() => setState(() => _only = const {});

      return [
        // Whose they are or of which work, where a link asked for those alone, with the way back to all of them.
        if (only.isNotEmpty)
          ScopeLine([
            ScopePick(
              label: '${t(only.containsKey('who') ? 'who' : 'ofWork')}. ${t('showAll')}',
              value: '${t(only.containsKey('who') ? 'who' : 'ofWork')}: ${isolated(whose)}',
              sign: Signs.filter,
              onClear: showAll,
              onTap: showAll,
            ),
          ]),
        CenterList(
          key: ValueKey('$only'),
          title: '',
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
          row: (row) => ResultRow(row, tap: tap),
          leads: (context, rows, about) {
            // The newest one whose review opens for this reader stands on lime, and not again beneath.
            final waits = rows
                .where(
                  (one) => one['state'] == 'in_review' && tap(one['to_review'] as String?) != null,
                )
                .firstOrNull;
            Widget lead(Cuts? grip) => _Made(
              rows,
              total: (about.meta['total'] as num? ?? rows.length).toInt(),
              onDay: (day) => about.narrow({'from': day, 'to': day}),
              grip: grip,
            );

            return Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (waits == null)
                  lead(null)
                else
                  LedPair(
                    isBeside: true,
                    above: lead,
                    below: (grip) => _Newest(waits, tap: tap, grip: grip),
                  ),
                about.line(
                  above: waits == null ? 0 : 1,
                  isCounted: rows.length < (about.meta['total'] as num? ?? 0),
                ),
                if (rows.length > 1 || waits == null)
                  _Days([
                    for (final one in rows)
                      if (one != waits) one,
                  ], tap: tap),
              ],
            );
          },
        ),
      ];
    },
  );
}

/// How many there are, and a disc for each of those that are here over its day.
class _Made extends StatelessWidget {
  const _Made(this.rows, {required this.total, required this.onDay, this.grip});

  final List<Json> rows;
  final int total;

  final void Function(String day) onDay;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          Figure(counted(total), kind: MetricKind.count, size: FigureSize.lead),
          ResultDays(rows, total: total, onDay: onDay, grip: grip),
        ],
      ),
    ),
  );
}

/// The newest draft this reader can look at: what it says, who made it, and the way to its review.
class _Newest extends StatelessWidget {
  const _Newest(this.result, {required this.tap, this.grip});

  final Json result;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final says = mapOf(result['first_line']);
        final who = Somebody.from(result['who']);
        final name = Headline(workPhone(strings, 'results.waits'));

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: name) else name,
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.three,
              children: [
                if (who != null) WhoFace(who, size: 44, isMarked: false),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      NameText(
                        isolated('${result['title'] ?? ''}'),
                        style: context.type.titleLarge,
                      ),
                      if (inLanguage(strings, says['text'], says['text_ar']) case final said?)
                        ProseText(said, style: context.type.bodyMedium),
                      Text(
                        together(strings, [
                          if (who != null) isolated(who.name(strings)),
                          strings.or('workforce.work.form.${result['form']}', ''),
                          if (result['is_of_a_former_aim'] == true)
                            workSay(strings, 'results.former'),
                          momentOf(context, result['at']),
                        ]),
                        style: context.type.bodySmall,
                      ),
                      if (sentenceOf(strings, result['why']) case final why?)
                        ProseText(why, style: context.type.bodyMedium),
                    ],
                  ),
                ),
              ],
            ),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.one,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: [
                Act(
                  workSay(strings, 'yours.act.to_review'),
                  kind: ActKind.main,
                  onPressed: tap(result['to_review'] as String?),
                ),
                WordLink.on(
                  workPhone(strings, 'results.read'),
                  onPressed: tap(result['to'] as String?),
                ),
              ],
            ),
          ],
        );
      },
    ),
  );
}

/// The rows, each under the number of its day. How nearly all of them stand is said once beneath.
class _Days extends StatelessWidget {
  const _Days(this.rows, {required this.tap});

  final List<Json> rows;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final usual = usualOf([for (final row in rows) row['state']]);

    return Tile(
      padding: const EdgeInsets.symmetric(vertical: Space.one),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (day, some) in byTheirDay(context, rows)) ...[
            if (day != null) DayHead(day),
            for (final row in some)
              ResultRow(row, tap: tap, isOfItsDay: day != null, usualState: usual),
          ],
          if (usual != null)
            Padding(
              padding: const EdgeInsets.fromLTRB(18, Space.two, 18, Space.three),
              child: UsualLine([stateWord(strings, StateOf.result, usual)]),
            ),
        ],
      ),
    );
  }
}
