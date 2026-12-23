/// The reviews the executives made of one legal entity together, the latest first, and asking for
/// one. A review is made behind the scenes, so one that has begun is followed until it is over.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/workspace_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/executive_reviews.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'adviser_acts.dart' show dayIn;
import 'audit_pieces.dart' show Following;
import 'choosing.dart';
import 'compliance_pieces.dart' show StateChip;
import 'executive_review_screen.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show RecordRow, openAndReturn;
import 'paper_pieces.dart';
import 'searched_list.dart' show PagedRows;

class ExecutiveReviewsScreen extends StatefulWidget {
  const ExecutiveReviewsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<ExecutiveReviewsScreen> createState() => _ExecutiveReviewsScreenState();
}

class _ExecutiveReviewsScreenState extends State<ExecutiveReviewsScreen> {
  final _list = GlobalKey<_ReviewsState>();

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.workspace,
    title: Strings.of(context)('legal.workspace.tabs.reviews'),
    auth: widget.auth,
    filters: widget.filters,
    entity: true,
    floatingAction: FloatingActionButton.extended(
      onPressed: () => _list.currentState?._ask(),
      icon: const Icon(Icons.add_rounded),
      label: Text(Strings.of(context)('legal.workspace.reviews.ask')),
    ),
    regions: (context, subject) {
      final desk = Desk(auth: widget.auth, filters: widget.filters, entity: subject.entity);
      final api = WorkspaceRepository(widget.auth.api, subject.entityId);

      return [
        AsyncSection<Json>(
          rows: 5,
          load: api.reviews,
          builder: (context, answer) => _Reviews(key: _list, desk: desk, api: api, first: answer),
        ),
      ];
    },
  );
}

class _Reviews extends StatefulWidget {
  const _Reviews({super.key, required this.desk, required this.api, required this.first});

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
          ? Padding(
              padding: const EdgeInsets.symmetric(vertical: 28),
              child: StateBlock(
                state: LoadState.empty,
                title: _said('none'),
                body: _said('noneBody'),
              ),
            )
          : Panel(
              title: _said('title'),
              note: _said('body'),
              rows: [
                PagedRows(
                  first: widget.first,
                  page: (page) => widget.api.reviews(page: page),
                  row: _row,
                ),
              ],
            ),
    );
  }

  Widget _row(Json review) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final period = mapOf(review['period']);
    final cause = mapOf(review['cause']);

    return RecordRow(
      title: isolated(formats.dateTime(review['asked_at'] as String?)),
      lines: [
        saidOf(strings, review['conclusion']) ?? _said('notYet'),
        together(strings, [
          saidOf(strings, cause),
          if (cause['code'] == 'asked') named(review['asked_by']),
        ]),
        countedOf(
          strings,
          _said('period'),
          formats.range(period['from'] as String?, period['to'] as String?) ?? '',
        ),
      ],
      chips: [
        StateChip(
          saidOf(strings, review['state']) ?? '',
          reviewSignal(mapOf(review['state'])['code']),
        ),
      ],
      onTap: () => _open(review),
    );
  }
}
