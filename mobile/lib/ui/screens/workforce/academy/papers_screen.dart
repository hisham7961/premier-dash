/// Papers the employees of this office are taught from, laid beside each other as far as each is: added, its words
/// confirmed, in use. The next one that waits is moved on where it is named.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/questions.dart' show askInSteps;
import '../workforce_page.dart';
import 'academy_drawings.dart';
import 'academy_words.dart';
import 'add_paper.dart';
import 'led_list.dart';
import 'paper_acts.dart';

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
  VoidCallback? _tap(String? link) =>
      anywhere(context, link, auth: widget.auth, filters: widget.filters);

  void _open(int id) => _tap('/workforce/academy/materials/$id')?.call();

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.materials',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final academy = AcademyRepository(office.desk);
      final strings = Strings.of(context);
      String word(String key) => academySay(strings, 'papers.$key');
      Widget? add(Json meta, {bool firm = false}) => mapOf(meta['may'])['teach'] == true
          ? ActBar(
              firm: firm,
              first: PageAct.asking(
                word('add'),
                (page) => askInSteps(
                  page,
                  AddPaperScreen(auth: widget.auth, filters: widget.filters, onAdded: _open),
                ),
              ),
            )
          : null;

      return [
        LedList(
          academy: academy,
          states: 'states',
          start: widget.start['state'],
          further: [
            (
              key: 'kind',
              name: word('act.kind'),
              choices: 'material_kinds',
              start: widget.start['kind'],
            ),
          ],
          isNarrowed: office.isNarrowed,
          none: word('none'),
          first: (meta) => add(meta, firm: true),
          ask: academy.papers,
          draw: (context, rows, told) => _drawn(context, academy, rows, told, add(told.meta)),
        ),
      ];
    },
  );

  Widget _drawn(
    BuildContext context,
    AcademyRepository academy,
    List<Json> rows,
    ({Json choices, Json meta, Widget Function(int above) line}) told,
    Widget? add,
  ) {
    final strings = Strings.of(context);
    // Approving is the last step of a paper and comes before the first one of another.
    final next =
        rows.where((one) => mapOf(one['may'])['approve'] == true).firstOrNull ??
        rows.where(paperMovesOn).firstOrNull;
    final others = [
      for (final one in rows)
        if (one['id'] != next?['id']) one,
    ];
    Widget lead(Cuts? grip) => _Laid(
      rows,
      grip: grip,
      isAll: countIn(told.meta['total']) == rows.length,
      open: (one) => _tap('/workforce/academy/materials/${one['id']}'),
    );

    return Sides([
      if (next == null)
        lead(null)
      else
        LedPair(
          above: lead,
          below: (grip) => _Next(
            next,
            grip: grip,
            open: _tap('/workforce/academy/materials/${next['id']}'),
            acts: paperActs(
              strings,
              academy,
              // The day it is for this office is said once for the whole list, and stands in the box of the approval.
              {...next, 'today': told.meta['today']},
              auth: widget.auth,
              filters: widget.filters,
              onAdded: _open,
            ),
          ),
        ),
      Aside(
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            told.line(rows.length - others.length),
            if (others.isEmpty)
              ?add
            else
              RowPanel(foot: add, children: [for (final one in others) _row(context, one)]),
          ],
        ),
      ),
    ]);
  }

  Widget _row(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final stands = standsOf(one);
    return EntryRow(
      lead: ExcludeSemantics(
        child: InHue(
          (hues) => hues.sky,
          child: Builder(
            builder: (context) => PaperSheet(
              stands: stands,
              hasLines: false,
              fold: 11,
              child: const SizedBox(width: 30, height: 38),
            ),
          ),
        ),
      ),
      name: isolated('${one['title']}'),
      about: together(strings, [
        ..._heldFor(context, one),
        wordOf(strings, one['kind']),
        forWhom(strings, one),
        if (countIn(one['version']) > 1) academySay(strings, 'version', {'n': one['version']}),
        if (one['ended_why'] == 'replaced') academySay(strings, 'replaced'),
        if (one['ended_why'] case final String why when why != 'replaced') isolated(why),
      ]),
      state: stands == PaperStands.used ? null : newsMark(strings, 'state', one['standing']),
      beneath: switch ((
        ordersLine(strings, one['attempts_to_give_orders']),
        one['waits_for_another'] == true,
        one['by_one_person'] == true,
      )) {
        (null, false, false) => null,
        (final orders, final waits, final byOne) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ?orders,
            if (waits) Quiet(academySay(strings, 'anotherApproves')),
            if (byOne) Quiet(academySay(strings, 'onePerson')),
          ],
        ),
      },
      goesOn: true,
      onTap: _tap('/workforce/academy/materials/${one['id']}'),
    );
  }
}

/// From when it holds and until when, as far as anybody said.
List<String> _heldFor(BuildContext context, Json one) => [
  ?dayLine(context, 'from', one['effective_from']),
  if (dayLine(context, 'until', one['until']) case final until?)
    one['effective_from'] == null ? until : amidLine(until),
];

/// The papers of the list as they lie on the desk, how many of them are in use, and what the one under the finger is.
class _Laid extends StatefulWidget {
  const _Laid(this.papers, {required this.isAll, required this.open, this.grip});

  final List<Json> papers;

  /// Every paper there is lies here, so that those in use can be counted.
  final bool isAll;
  final VoidCallback? Function(Json one) open;
  final Cuts? grip;

  @override
  State<_Laid> createState() => _LaidState();
}

class _LaidState extends State<_Laid> {
  Object? _held;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final papers = widget.papers;
    final used = papers.where((one) => standsOf(one) == PaperStands.used).length;
    final found = papers.indexWhere((one) => one['id'] == _held);
    // The first one that is in use is what the employees learn from now.
    final first = papers.indexWhere((one) => standsOf(one) == PaperStands.used);
    final at = found >= 0
        ? found
        : first >= 0
        ? first
        : 0;
    final one = papers[at];
    final title = '${one['title']}';
    final open = widget.open(one);

    return Tile(
      title: academySay(strings, 'pages.materials'),
      rank: Rank.lead,
      grip: widget.grip,
      onOpen: open == null ? null : (_) => open(),
      openSays: '${strings('kit.open')}: $title',
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              if (widget.isAll)
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      isolated('$used / ${papers.length}'),
                      textDirection: TextDirection.ltr,
                      textAlign: readersEdge(context),
                      style: FigureSize.lead.style(context),
                    ),
                    Quiet(strings('workforce.phone.academy.papersUsed')),
                  ],
                ),
              PapersLaid(
                [for (final paper in papers) standsOf(paper)],
                chosen: at,
                onChoose: (at) => setState(() => _held = papers[at]['id']),
              ),
              InFoot(
                widget.grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      textDirection: directionOf(title),
                      textAlign: readersEdge(context),
                      style: context.type.titleMedium,
                    ),
                    newsMark(strings, 'state', one['standing']),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// The paper this reader can move on, what that means, and the button.
class _Next extends StatelessWidget {
  const _Next(this.one, {required this.acts, required this.open, this.grip});

  final Json one;
  final List<PageAct> acts;
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final title = '${one['title']}';

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Headline(
            academySay(
              strings,
              'papers.step.${mapOf(one['may'])['approve'] == true ? 'used' : 'read'}',
            ),
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              Text(
                title,
                textDirection: directionOf(title),
                textAlign: readersEdge(context),
                style: context.type.titleLarge,
              ),
              Quiet(
                together(strings, [
                  wordOf(strings, one['kind']),
                  forWhom(strings, one),
                  if (countIn(one['version']) > 1)
                    academySay(strings, 'version', {'n': one['version']}),
                ]),
              ),
              Quiet(academySay(strings, 'papers.way.${mapOf(one['state'])['key']}')),
              ?ordersLine(strings, one['attempts_to_give_orders']),
              ActBar(first: acts.first, others: acts.sublist(1)),
              if (open case final open?) WayOn(strings('kit.open'), open),
            ],
          );
        },
      ),
    );
  }
}
