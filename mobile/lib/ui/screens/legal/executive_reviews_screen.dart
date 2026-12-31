/// The reviews the executives made of one legal entity together: what the last of them concludes, asking for the next
/// gripping into it, and those before it. A review is made behind the scenes, so one that has begun is followed until it is over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart' show AsyncSection;
import 'act_sheet.dart';
import 'adviser_acts.dart' show dayIn;
import 'area_pieces.dart' show LeadsOn, SmallWords, gripped;
import 'audit_pieces.dart' show Following;
import 'choosing.dart';
import 'compliance_pieces.dart' show newsOfSignal;
import 'executive_review_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show openAndReturn;
import 'paper_pieces.dart';
import 'review_pieces.dart';
import 'searched_list.dart' show PagedRows;

class ExecutiveReviewsScreen extends StatelessWidget {
  const ExecutiveReviewsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.workspace,
    page: 'legal.reviews',
    title: Strings.of(context)('legal.workspace.tabs.reviews'),
    auth: auth,
    filters: filters,
    entity: true,
    hasSides: true,
    regions: (context, subject) {
      final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
      final api = WorkspaceRepository(auth.api, subject.entityId);

      return [
        AsyncSection<Json>(
          rows: 5,
          load: api.reviews,
          builder: (context, answer) => _Reviews(desk: desk, api: api, first: answer),
        ),
      ];
    },
  );
}

class _Reviews extends StatefulWidget {
  const _Reviews({required this.desk, required this.api, required this.first});

  final Desk desk;
  final WorkspaceRepository api;
  final Json first;

  @override
  State<_Reviews> createState() => _ReviewsState();
}

class _ReviewsState extends State<_Reviews> {
  String _said(String key, [Json? values]) =>
      Strings.of(context)('legal.workspace.reviews.$key', values);

  Future<void> _open(Json review) =>
      openAndReturn(context, ExecutiveReviewScreen(desk: widget.desk, id: idOf(review['id'])));

  Future<void> _ask() async {
    final asked = await showSheet<Json>(context, _asking());
    if (asked == null || !mounted) return;

    sayDone(context, _said('asked'));
    await _open(asked);
  }

  Widget _asking() {
    final strings = Strings.of(context);
    final meta = mapOf(widget.first['meta']);
    final ahead = mapOf(meta['days_ahead']);
    String days(String name) => isolated(formatsOf(context).count(ahead[name] as num?));

    return AskSheet(
      title: _said('askTitle'),
      body: _said('askBody'),
      action: _said('ask'),
      held: {'days_ahead': '${ahead['usual'] ?? ''}', 'with_words': false},
      asks: (answers) => [
        FormAsk.day('from', _said('from'), hint: _said('periodHint')),
        FormAsk.day('to', _said('to'), from: dayIn(answers['from'])),
        FormAsk.words(
          'days_ahead',
          _said('days'),
          hint: _said('daysHint', {'least': days('least'), 'most': days('most')}),
          number: true,
        ),
        if (meta['may_have_words'] == true)
          yesNoAsk(strings, 'with_words', _said('words'), hint: _said('wordsHint'), required: true),
      ],
      send: widget.api.askForReview,
    );
  }

  @override
  Widget build(BuildContext context) {
    final rows = rowsOf(widget.first['data']);

    return Following(
      going: rows.any((one) => one['is_over'] == false),
      child: rows.isEmpty
          ? Tile(
              rank: Rank.signal,
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    ConclusionWord(_said('none'), about: _said('noneBody')),
                    SmallWords([_said('body')]),
                    Act(_said('ask'), kind: ActKind.main, isWide: true, onPressed: _ask),
                  ],
                ),
              ),
            )
          : Sides([
              ...gripped(
                context,
                above: (grip) => _latest(rows.first, grip),
                below: (grip) => _asks(grip),
              ),
              if (rows.length > 1 || idOf(mapOf(widget.first['meta'])['last_page'] ?? 1) > 1)
                Aside(
                  RowPanel(
                    title: _said('before'),
                    children: [
                      PagedRows(
                        first: {...widget.first, 'data': rows.skip(1).toList()},
                        page: (page) => widget.api.reviews(page: page),
                        row: _row,
                      ),
                    ],
                  ),
                ),
            ]),
    );
  }

  /// The last of them by what it concludes: a bead for each thing it found open, a ring for each it could not find out.
  Widget _latest(Json review, Cuts? grip) {
    final strings = Strings.of(context);
    final told = standingOf(strings, review);
    final conclusion = mapOf(review['conclusion']);
    final (open, unsure) = (
      rowsOf(conclusion['open']).length,
      rowsOf(conclusion['because']).length,
    );
    final marks = [
      if (open > 0) (strings('legal.workspace.review.open'), open, false),
      if (unsure > 0) (strings('legal.workspace.review.because'), unsure, true),
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              strings('legal.workspace.review.label'),
              about: together(strings, [_asked(review), _whyMade(review)]),
            ),
            ConclusionWord(told.word, about: told.why),
            if (marks.isNotEmpty) ...[
              CountDots(
                [
                  for (final (name, count, isUnsure) in marks)
                    (name, count, (hues) => isUnsure ? hues.amber : hues.coral),
                ],
                unsure: {
                  for (final (at, (_, _, isUnsure)) in marks.indexed)
                    if (isUnsure) at,
                },
                says: together(strings, [
                  for (final (name, count, _) in marks) countedOf(strings, name, '$count'),
                ]),
              ),
              Wrap(
                spacing: Space.five,
                runSpacing: Space.two,
                children: [
                  for (final (name, count, isUnsure) in marks)
                    BeadKey(name, count: count, isUnsure: isUnsure),
                ],
              ),
            ],
            SmallWords([_over(review)]),
            AboveGrip(grip, child: LeadsOn(_said('read'), () => _open(review))),
          ],
        ),
      ),
    );
  }

  Widget _asks(Cuts? grip) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Headline(_said('title'))),
          ProseText(_said('body'), style: context.type.bodyMedium),
          Act(_said('ask'), kind: ActKind.main, isWide: true, onPressed: _ask),
        ],
      ),
    ),
  );

  String _asked(Json review) =>
      isolated(formatsOf(context).dateTime(review['asked_at'] as String?));

  /// What made it, and who asked where somebody did.
  String _whyMade(Json review) {
    final strings = Strings.of(context);
    final cause = mapOf(review['cause']);

    return together(strings, [
      saidOf(strings, cause),
      if (cause['code'] == 'asked') named(review['asked_by']),
    ]);
  }

  String _over(Json review) {
    final period = mapOf(review['period']);

    return countedOf(
      Strings.of(context),
      _said('period'),
      formatsOf(context).range(period['from'] as String?, period['to'] as String?) ?? '',
    );
  }

  Widget _row(Json review) {
    final strings = Strings.of(context);
    final state = mapOf(review['state']);

    return EntryRow(
      name: _asked(review),
      about: [
        saidOf(strings, review['conclusion']) ?? _said('notYet'),
        _whyMade(review),
        _over(review),
      ].join('\n'),
      // One that ended as it should has no word.
      state: state['code'] == 'finished'
          ? null
          : NewsMark(saidOf(strings, state) ?? '', news: newsOfSignal(reviewSignal(state['code']))),
      goesOn: true,
      onTap: () => _open(review),
    );
  }
}
