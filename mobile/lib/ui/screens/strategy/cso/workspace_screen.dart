/// The strategic workspace: the one assistant with one company of the center in view, the questions it can begin
/// with, and what this reader asked about that company before. A question is asked on the assistant's own page, and
/// nothing is kept here. Without a model, or without the right, it says which of them is missing and what is open
/// without the assistant.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/assistant.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../assistant_screen.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asking.dart' show LinkStart;
import '../parts/told.dart';
import '../parts/words.dart' show PartsBelow, beside;
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import 'officer_words.dart' show OfficerDesk;

/// What says something about the company without anybody being asked.
const _open = {
  '/strategy': 'office.pages.tower',
  '/strategy/briefings': 'office.pages.briefings',
  '/strategy/plans': 'plans.pages.plans',
  '/strategy/decisions': 'board.pages.decisions',
  '/strategy/officer': 'cso.pages.officer',
};

String _t(BuildContext context, String key, [Map<String, Object?>? args]) =>
    Strings.of(context)('strategy.cso.workspace.$key', args);

class WorkspaceScreen extends StatefulWidget {
  const WorkspaceScreen({super.key, required this.auth, required this.filters, this.at = const {}});

  final AuthController auth;
  final FiltersController filters;

  /// `{'conversation': '7'}` where a link names one of the reader's own.
  final Map<String, String> at;

  @override
  State<WorkspaceScreen> createState() => _WorkspaceScreenState();
}

class _WorkspaceScreenState extends State<WorkspaceScreen> {
  late final _start = LinkStart(widget.at);

  /// The conversation a link led to is opened once, and not again after another company was looked at.
  bool _isTakenUp = false;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: 'strategy.workspace',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final desk = OfficerDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        ProseText(_t(context, 'subtitle'), style: Theme.of(context).textTheme.bodySmall),
        AsyncSection<Json>(
          load: desk.repository.workspace,
          rows: 8,
          panel: true,
          builder: (context, place) => _Workspace(
            place,
            desk: desk,
            named: _isTakenUp ? null : numberIn(_start.of(subject), 'conversation'),
            onTakenUp: () => _isTakenUp = true,
          ),
        ),
      ];
    },
  );
}

class _Workspace extends StatefulWidget {
  const _Workspace(this.place, {required this.desk, required this.named, required this.onTakenUp});

  final Json place;
  final OfficerDesk desk;

  /// The conversation a link leads to. It opens once, over this page.
  final int? named;
  final VoidCallback onTakenUp;

  @override
  State<_Workspace> createState() => _WorkspaceState();
}

class _WorkspaceState extends State<_Workspace> {
  OfficerDesk get _desk => widget.desk;
  Json get _place => widget.place;
  bool get _isClosed => _place['may_ask'] != true;

  @override
  void initState() {
    super.initState();
    if (widget.named case final conversation?) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        widget.onTakenUp();
        _go(conversation: conversation);
      });
    }
  }

  String _about(BuildContext context) => _t(context, 'about', {
    'name': isolated(nameOf(Strings.of(context), _place['company']) ?? ''),
  });

  String? _whyNot(BuildContext context) =>
      _isClosed ? saidOf(Strings.of(context), _place['why_not']) ?? _t(context, 'closed') : null;

  /// The assistant's own page with this company in view. Which records are read goes with every question.
  Future<void> _go({int? conversation, String? first}) async {
    await openPage<void>(
      context,
      ConversationScreen(
        auth: _desk.auth,
        filters: _desk.filters,
        conversation: conversation,
        first: first,
        about: ConversationAbout(
          context: mapOf(_place['subject']),
          inView: mapOf(_place['in_view']),
          title: _about(context),
          opener: _about(context),
          body: _t(context, 'body'),
          placeholder: _t(context, 'placeholder'),
          goneTitle: _t(context, 'gone'),
          goneBody: _t(context, 'goneBody'),
          closed: _whyNot(context),
          // The assistant keeps it. An answer can come after the reader went back, and stands in the list then.
          keep: (_) async {
            if (mounted) SectionedPage.refresh(context).ignore();

            return true;
          },
        ),
      ),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final assistant = _desk.auth.assistant;
    final (kind, id) = (mapOf(_place['subject'])['kind'], mapOf(_place['subject'])['id']);

    return PartsBelow([
      if (_whyNot(context) case final why?) _shut(context, why),
      SectionCard(
        title: _about(context),
        child: PartsBelow(spacing: 12, [
          ProseText(_t(context, 'body'), style: Theme.of(context).textTheme.bodyMedium),
          if (!_isClosed) FilledButton(onPressed: _go, child: Text(_t(context, 'placeholder'))),
        ]),
      ),
      RowsCard(
        title: strings('strategy.cso.phone.begin'),
        rows: [
          for (final one in rowsOf(_place['questions']))
            if (saidOf(strings, one) case final words?)
              RowTile(
                title: words,
                quiet: _isClosed,
                onTap: _isClosed ? null : () => _go(first: words),
              ),
        ],
      ),
      AsyncSection<List<Conversation>>(
        load: () => assistant.conversations(about: '$kind:$id'),
        rows: 3,
        builder: (context, earlier) => RowsCard(
          title: _t(context, 'earlier'),
          empty: _t(context, 'earlierNone'),
          most: 8,
          rows: [for (final one in earlier) _earlier(context, one)],
        ),
      ),
      SectionCard(
        child: PartsBelow(spacing: 0, [
          if (_desk.opens(context, '') case final open?) LinkLine(_t(context, 'officer'), open),
          if (_desk.auth.opensPage('assistant'))
            LinkLine(
              _t(context, 'full'),
              () => openPage<void>(
                context,
                AssistantScreen(auth: _desk.auth, filters: _desk.filters),
              ),
            ),
        ]),
      ),
    ]);
  }

  /// Which of a right and a model is missing, and what needs neither.
  Widget _shut(BuildContext context, String why) {
    final company = _desk.subject.company['id'];
    final ways = [
      for (final MapEntry(key: address, value: name) in _open.entries)
        if (_desk.tap(context, '$address?entity=$company') case final open?)
          LinkLine(Strings.of(context)('strategy.$name'), open),
    ];

    return PartsBelow([
      NoteBox(tone: Urgency.warning, title: _t(context, 'closed'), lines: [why]),
      if (ways.isNotEmpty)
        SectionCard(child: PartsBelow(spacing: 0, [ProseText(_t(context, 'without')), ...ways])),
    ]);
  }

  Widget _earlier(BuildContext context, Conversation one) {
    final strings = Strings.of(context);

    return RowTile(
      // A title that is withheld is not an absent one.
      title: one.titleWithheld
          ? strings('assistant.titleWithheld')
          : one.title.isEmpty
          ? strings('assistant.untitled')
          : one.title,
      quiet: one.titleWithheld,
      lines: [
        beside(strings, [
          if (moment(context, one.lastMessageAt?.toIso8601String()) case final last?)
            isolated(last),
          strings.plural('strategy.cso.workspace.turns', one.messageCount),
        ]),
      ],
      onTap: () => _go(conversation: one.id),
    );
  }
}
