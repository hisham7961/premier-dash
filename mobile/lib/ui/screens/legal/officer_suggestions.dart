/// What the legal officer put forward for one company: the ones that wait, one after another on the signal, and
/// each of the lists of them in a fold.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show LeadsOn, SmallWords;
import 'choosing.dart';
import 'compliance_pieces.dart' show newsOfSignal;
import 'form_asks.dart' show partOfOne;
import 'legal_links.dart';
import 'paper_pieces.dart';
import 'work_rows.dart' show WorkTurn;

String _said(Strings strings, String key, [Json? values]) =>
    strings('legal.officer.suggestions.$key', values);

/// How one of them is told, decided and followed, wherever it stands. Taking one up puts work on the task list or a
/// risk on the register, as the person who takes it up says, and declining it says why.
class Suggested {
  const Suggested({required this.desk, required this.api});

  final Desk desk;
  final OfficerRepository api;

  String title(Strings strings, Json row) =>
      inLanguage(strings, row['title'], row['title_ar']) ?? '';
  String? act(Strings strings, Json row) => inLanguage(strings, row['act'], row['act_ar']);
  static bool _isRisk(Json row) => mapOf(row['kind'])['code'] == 'risk';

  List<RecordAct?> acts(Strings strings, Json row, Json meta) => [
    if (row['may_decide'] == true) ...[
      RecordAct.asking(
        _said(strings, 'accept'),
        () => _accepting(strings, row, meta, isRisk: _isRisk(row)),
      ),
      RecordAct.asking(_said(strings, 'decline'), () => _declining(strings, row), quiet: true),
    ],
  ];

  /// Where it leads: what it is about, what became of it, the run that found it. What is done there may have changed
  /// what stands here, so the page is asked again after it.
  Widget ways(BuildContext context, Json row) {
    final strings = Strings.of(context);
    Widget? to(String label, Object? address) {
      final open = legalLink(context, address as String?, auth: desk.auth, filters: desk.filters);

      return open == null
          ? null
          : LeadsOn(
              label,
              () => open().then((_) => context.mounted ? SectionedPage.refresh(context) : null),
            );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ?to(_said(strings, 'about'), row['about']),
        ?to(_said(strings, _isRisk(row) ? 'openRisk' : 'openTask'), mapOf(row['became'])['to']),
        ?to(strings('legal.officer.last.open'), mapOf(row['run'])['to']),
      ],
    );
  }

  /// For a risk what any risk on record says of itself, for work who and by when.
  Widget _accepting(Strings strings, Json row, Json meta, {required bool isRisk}) {
    String ofRisk(String key) => strings('legal.risk.form.$key');
    List<Choice> from(Object? codes, String family) => [
      for (final code in listOf(codes)) ('$code', strings('legal.risk.$family.$code'), null),
    ];

    return ReadySheet<List<Json>>(
      // Whoever is put in charge of a risk has to be able to open it.
      load: () => desk.holders(isRisk ? 'risk_corrective_action' : 'general'),
      builder: (context, people) => AskSheet(
        title: _said(strings, isRisk ? 'riskTitle' : 'taskTitle'),
        body: _said(strings, isRisk ? 'riskBody' : 'taskBody'),
        action: _said(strings, 'accept'),
        asks: (_) => isRisk
            ? [
                pickAsk(
                  'severity',
                  _said(strings, 'severity'),
                  choices: from(meta['severities'], 'severity'),
                  required: true,
                ),
                pickAsk(
                  'likelihood',
                  _said(strings, 'likelihood'),
                  choices: from(meta['likelihoods'], 'likelihood'),
                  required: true,
                ),
                FormAsk.words(
                  'confidence',
                  strings('legal.risk.confidenceLabel'),
                  hint: ofRisk('confidenceHint'),
                  number: true,
                ),
                pickAsk('assigned_to', ofRisk('responsible'), choices: peopleChoices(people)),
                FormAsk.day(
                  'statutory_deadline',
                  strings('legal.risk.deadline'),
                  hint: ofRisk('deadlineHint'),
                ),
                FormAsk.words('remediation_plan', ofRisk('plan'), lines: 3),
                severalAsk(
                  'required_closure_documents',
                  ofRisk('neededToClose'),
                  from(meta['evidence_kinds'], 'evidenceKind'),
                ),
              ]
            : [
                pickAsk('assigned_to', _said(strings, 'who'), choices: peopleChoices(people)),
                FormAsk.day('target_on', _said(strings, 'by')),
              ],
        send: (body) => api
            .accept(idOf(row['id']), {
              ...body,
              if (body['confidence'] case final sure?) 'confidence': partOfOne(sure),
            })
            .then((_) => _said(strings, 'taken')),
      ),
    );
  }

  Widget _declining(Strings strings, Json row) => FormSheet(
    title: _said(strings, 'declineTitle'),
    body: _said(strings, 'declineBody'),
    action: _said(strings, 'decline'),
    asks: (_) => [FormAsk.words('note', _said(strings, 'note'), lines: 3)],
    send: (answers) => api
        .decline(idOf(row['id']), '${answers['note'] ?? ''}'.trim())
        .then((_) => _said(strings, 'declined')),
  );
}

/// Those that wait for a decision, one at a time, each answered where it stands. The one a link named comes first.
class SuggestionsInTurn extends StatelessWidget {
  const SuggestionsInTurn(this.told, {super.key, required this.waiting, this.followed, this.grip});

  final Suggested told;
  final int waiting;
  final int? followed;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    rows: 4,
    panel: true,
    load: () => told.api.suggestions('proposed'),
    builder: (context, answer) {
      final strings = Strings.of(context);
      final all = rowsOf(answer['data']);
      final rows = [
        ...all.where((row) => row['id'] == followed),
        ...all.where((row) => row['id'] != followed),
      ];
      final isGone = followed != null && !all.any((row) => row['id'] == followed);
      final words = isGone ? _said(strings, 'gone') : _said(strings, 'none');
      if (rows.isEmpty) {
        return Tile(
          grip: grip,
          child: BesideGrip(grip, child: SmallWords([words])),
        );
      }

      return WorkTurn(
        grip: grip,
        // On the signal only for whoever may decide.
        rank: rows.any((row) => row['may_decide'] == true) ? Rank.signal : Rank.usual,
        keys: [for (final row in rows) '${row['id']}'],
        isCounted: rows.length >= waiting,
        title: (_) => _said(strings, 'view.proposed'),
        builder: (context, at) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            // Followed to nowhere, it must not be looked for in silence.
            if (isGone) SmallWords([words]),
            MediaQuery.withClampedTextScaling(
              maxScaleFactor: 1.25,
              child: NameText(told.title(strings, rows[at]), style: context.type.titleLarge),
            ),
            if (told.act(strings, rows[at]) case final act?)
              ProseText(act, style: context.type.bodyMedium),
            SmallWords([
              kindAndDay(context, rows[at]),
              if (rows[at]['may_decide'] != true) _said(strings, 'notYours'),
            ]),
          ],
        ),
        act: (at) => told.acts(strings, rows[at], mapOf(answer['meta'])),
        foot: (context, at) => told.ways(context, rows[at]),
      );
    },
  );

  static String kindAndDay(BuildContext context, Json row) =>
      _said(Strings.of(context), 'kindAndDay', {
        'kind': saidOf(Strings.of(context), row['kind']) ?? '',
        'date': isolated(formatsOf(context).date(row['found_at'] as String?)),
      });
}

/// Every list of them in a fold of its own, asked for as it is opened: those that wait, and what became of the others.
class SuggestionLists extends StatelessWidget {
  const SuggestionLists(this.told, {super.key});

  static const _views = ['proposed', 'accepted', 'declined', 'lapsed'];

  final Suggested told;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _said(strings, 'title'),
      children: [
        for (final view in _views)
          FoldRow(
            name: _said(strings, 'view.$view'),
            within: (_) => AsyncSection<Json>(
              load: () => told.api.suggestions(view),
              builder: (context, answer) {
                final rows = rowsOf(answer['data']);

                return rows.isEmpty
                    ? SmallWords([_said(strings, view == 'proposed' ? 'none' : 'noneOfThese')])
                    : Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          for (final row in rows) _row(context, row, mapOf(answer['meta'])),
                        ],
                      );
              },
            ),
          ),
      ],
    );
  }

  Widget _row(BuildContext context, Json row, Json meta) {
    final strings = Strings.of(context);
    final decided = mapOf(row['decided_by'])['name'];
    final state = mapOf(row['state']);

    return FoldRow(
      name: told.title(strings, row),
      about: decided == null
          ? SuggestionsInTurn.kindAndDay(context, row)
          : _said(strings, 'decided', {
              'state': saidOf(strings, state) ?? '',
              'name': named(decided),
              'date': isolated(formatsOf(context).date(row['decided_at'] as String?)),
            }),
      state: switch (newsOfSignal(suggestionSignal(state['code']))) {
        News.watch || News.critical => NewsMark(
          saidOf(strings, state) ?? '',
          news: newsOfSignal(suggestionSignal(state['code'])),
        ),
        _ => null,
      },
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (told.act(strings, row) case final act?)
            ProseText(act, style: context.type.bodyMedium),
          if (row['decision_note'] case final String note) QuoteText(note),
          SmallWords([
            if (decided != null) SuggestionsInTurn.kindAndDay(context, row),
            if (state['code'] == 'proposed' && row['may_decide'] != true)
              _said(strings, 'notYours'),
          ]),
          if (row['may_decide'] == true)
            ActRow(told.acts(strings, row, meta), done: (words) => settled(context, words)),
          told.ways(context, row),
        ],
      ),
    );
  }
}

/// Says what was done, and asks the page again.
Future<void> settled(BuildContext context, Object said) async {
  if (said case final String words) sayDone(context, words);
  await SectionedPage.refresh(context);
}
