/// The talk with one AI employee, wherever they are met: on their page, and as the assistant of whoever reads. It is the
/// one conversation of the app, about this employee: they answer out of their records, and anything else is offered as
/// work, given only after a press.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/assistant.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../assistant_screen.dart' show ConversationAbout, ConversationScreen;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../cost/cost_words.dart' show amountSaid;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../work/give_work.dart' show giveWork;
import '../workforce_page.dart';
import 'talk_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'with.$key', args);

/// ```dart
/// TalkWith(12, office: office, auth: auth, filters: filters)
/// ```
class TalkWith extends StatelessWidget {
  const TalkWith(
    this.employee, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
    this.alone = false,
  });

  /// The number of the deployment: 12 of `d12`.
  final int employee;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  /// Without what stands beside the talk, where the page shows the work itself.
  final bool alone;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: talkSay(Strings.of(context), 'pages.with'),
    rows: 5,
    panel: true,
    load: () => TalkRepository(office.desk).talkWith(employee),
    builder: (context, place) => _Talk(place, its: this),
  );
}

class _Talk extends StatefulWidget {
  const _Talk(this.place, {required this.its});

  final Json place;
  final TalkWith its;

  @override
  State<_Talk> createState() => _TalkState();
}

class _TalkState extends State<_Talk> {
  /// Whether a language model answers. Without one an employee answers out of its records all the same.
  bool _isOutOfRecords = false;

  AuthController get _auth => widget.its.auth;
  bool get _mayAsk => _auth.user?.can('ai.use') ?? false;
  Json get _context => mapOf(widget.place['context']);
  bool get _isMine => _context['kind'] == 'workforce_assistant';

  @override
  void initState() {
    super.initState();
    // The page of the reader's own assistant says it by itself.
    if (_mayAsk && !widget.its.alone) _askWhatAnswers().ignore();
  }

  Future<void> _askWhatAnswers() async {
    final status = await _auth.assistant.status();
    if (mounted) setState(() => _isOutOfRecords = !status.ready);
  }

  String _name(Strings strings) {
    final who = mapOf(widget.place['who']);

    return isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '');
  }

  Future<void> _go({int? conversation, String? first}) async {
    final strings = Strings.of(context);
    final name = _name(strings);
    final begin = _t(strings, _isMine ? 'beginMine' : 'begin', {'name': name});
    await openPage<void>(
      context,
      ConversationScreen(
        auth: _auth,
        filters: widget.its.filters,
        conversation: conversation,
        first: first,
        about: ConversationAbout(
          context: {'kind': _context['kind'], 'id': _context['id']},
          title: name,
          opener: talkPhone(strings, 'speak', {'name': name}),
          body: begin,
          placeholder: _t(strings, 'placeholder', {'name': name}),
          goneTitle: _t(strings, 'gone'),
          goneBody: _t(strings, 'goneBody'),
          foot: ({required hears, required readsOut}) =>
              '${talkPhone(strings, 'rests', {'name': name})} '
              '${heardHere(strings, hears: hears, readsOut: readsOut)}',
          // The server keeps it, and the list beneath finds it there.
          keep: (_) async => true,
        ),
      ),
    );
    if (mounted) await SectionedPage.refresh(context);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final place = widget.place;
    final name = _name(strings);
    final asks = _isMine
        ? const ['waits', 'messages', 'meetings', 'doing']
        : ['doing', 'held', 'results', 'evidence', if (place['cost'] != null) 'cost'];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        SectionCard(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              if (widget.its.alone) WhoLine(place['who'], size: 44),
              if (!_mayAsk)
                QuietLine(_t(strings, 'notPermitted'))
              else ...[
                ProseText(_t(strings, _isMine ? 'beginMine' : 'begin', {'name': name})),
                if (_isOutOfRecords)
                  NoteBox(
                    lines: [
                      talkPhone(strings, 'records', {'name': name}),
                    ],
                  ),
                FilledButton(
                  onPressed: _go,
                  child: Text(
                    talkPhone(strings, 'speak', {'name': name}),
                    textAlign: TextAlign.center,
                  ),
                ),
                QuietLine(talkPhone(strings, 'begin')),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    for (final key in asks)
                      OutlinedButton(
                        style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
                        onPressed: () => _go(first: _t(strings, 'ask.$key')),
                        child: Text(_t(strings, 'ask.$key')),
                      ),
                  ],
                ),
              ],
            ],
          ),
        ),
        if (_mayAsk)
          AsyncSection<List<Conversation>>(
            load: () =>
                _auth.assistant.conversations(about: '${_context['kind']}:${_context['id']}'),
            builder: (context, earlier) => earlier.isEmpty
                ? const SizedBox.shrink()
                : RowsCard(
                    title: strings.plural('workforce.talk.with.earlier', earlier.length),
                    most: 5,
                    rows: [for (final one in earlier) _earlier(context, one)],
                  ),
          ),
        if (!widget.its.alone) ..._beside(context, strings),
      ],
    );
  }

  Widget _earlier(BuildContext context, Conversation one) {
    final strings = Strings.of(context);

    return RowTile(
      // A title that is withheld is not an absent one.
      title: one.titleWithheld
          ? strings('assistant.titleWithheld')
          : one.title.isEmpty
          ? strings('assistant.untitled')
          : isolated(one.title),
      quiet: one.titleWithheld,
      lines: [if (one.lastMessageAt case final last?) momentOf(context, last.toIso8601String())],
      onTap: () => _go(conversation: one.id),
    );
  }

  /// What it works on, what does not go on, what came out last, and what that cost.
  List<Widget> _beside(BuildContext context, Strings strings) {
    final place = widget.place;
    final (auth, filters) = (_auth, widget.its.filters);
    final more = listOf(place['has_more']);
    VoidCallback? tap(String? link) => anywhere(context, link, auth: auth, filters: filters);
    final cost = mapOrNull(place['cost']);
    final whyNot = saidOf(strings, place['why_not']);
    final mayGive = !_isMine && listOf(place['may']).contains('give_work');

    Widget work(String part, Json one) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 4,
        children: [
          LinkText(isolated('${one['title'] ?? ''}'), onTap: tap(one['to'] as String?)),
          if (part == 'done' && one['came_out'] != null)
            CameOut(mapOf(one['came_out']), tap: tap)
          else ...[
            StateMark(StateOf.order, one['stage'], why: sentence(one['why'])),
            if (one['due_on'] != null)
              QuietLine(
                strings('workforce.parts.order.due', {'day': dayOf(context, one['due_on'])}),
              ),
          ],
        ],
      ),
    );

    return [
      for (final part in const ['doing', 'held_up', 'done'])
        if (part == 'doing' || rowsOf(place[part]).isNotEmpty || more.contains(part))
          RowsCard(
            title: _t(strings, 'parts.$part'),
            empty: _t(strings, more.contains(part) ? 'closedNow' : 'nothingNow'),
            rows: [for (final one in rowsOf(place[part])) work(part, one)],
          ),
      if (cost != null)
        SectionCard(
          title: _t(strings, 'parts.cost'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final line in _cost(context, cost)) QuietLine(line)],
          ),
        ),
      if (mayGive)
        ActBar(
          firm: false,
          first: PageAct.taking(
            strings('workforce.work.give.open'),
            (page) =>
                giveWork(page, auth: auth, filters: filters, to: '${mapOf(place['who'])['id']}'),
          ),
        )
      else if (whyNot != null)
        QuietLine(whyNot),
    ];
  }

  List<String> _cost(BuildContext context, Json cost) {
    final strings = Strings.of(context);
    final lines = [
      for (final (from, key) in const [('actual', 'charged'), ('estimated', 'estimated')])
        for (final one in rowsOf(cost[from]))
          if ((num.tryParse('${one['amount']}') ?? 0) != 0)
            _t(strings, key, {'amount': amountSaid(context, one['amount'], one['currency'])}),
    ];

    return cost['unknown'] == true
        ? [...lines, _t(strings, 'costUnknown')]
        : lines.isEmpty
        ? [_t(strings, 'costNone')]
        : lines;
  }
}
