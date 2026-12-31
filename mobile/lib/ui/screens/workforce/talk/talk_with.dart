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
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show ProseText, isolated;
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
  });

  /// The number of the deployment: 12 of `d12`.
  final int employee;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    title: talkSay(Strings.of(context), 'pages.with'),
    rows: 5,
    panel: true,
    load: () => TalkRepository(office.desk).talkWith(employee),
    builder: (context, place) => _Talk(place, its: this),
  );
}

/// Opens the one conversation of the app about this employee, and reads the page again when it is left.
Future<void> speakWith(
  BuildContext context, {
  required Json who,
  required Json about,
  required AuthController auth,
  required FiltersController filters,
  int? conversation,
  String? first,
}) async {
  final strings = Strings.of(context);
  final name = isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '');
  await openPage<void>(
    context,
    ConversationScreen(
      auth: auth,
      filters: filters,
      conversation: conversation,
      first: first,
      about: ConversationAbout(
        context: {'kind': about['kind'], 'id': about['id']},
        title: name,
        opener: talkPhone(strings, 'speak', {'name': name}),
        body: _t(strings, about['kind'] == 'workforce_assistant' ? 'beginMine' : 'begin', {
          'name': name,
        }),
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
  if (context.mounted) await SectionedPage.refresh(context);
}

/// What was said with this employee before, the latest first. Where there is none it takes no room.
class EarlierTalks extends StatelessWidget {
  const EarlierTalks({super.key, required this.about, required this.auth, required this.open});

  final Json about;
  final AuthController auth;
  final ValueChanged<int> open;

  @override
  Widget build(BuildContext context) => AsyncSection<List<Conversation>>(
    load: () => auth.assistant.conversations(about: '${about['kind']}:${about['id']}'),
    builder: (context, earlier) => earlier.isEmpty
        ? const SizedBox.shrink()
        : RowsCard(
            title: Strings.of(context).plural('workforce.talk.with.earlier', earlier.length),
            most: 5,
            rows: [for (final one in earlier) _row(context, one)],
          ),
  );

  Widget _row(BuildContext context, Conversation one) {
    final strings = Strings.of(context);

    return RowTile(
      // A title that is withheld is not an absent one.
      title: one.titleWithheld
          ? strings('assistant.titleWithheld')
          : one.title.isEmpty
          ? strings('assistant.untitled')
          : isolated(one.title),
      quiet: one.titleWithheld,
      lines: [
        if (one.lastMessageAt case final last?)
          isolated(formatsOf(context).momentInList(last.toIso8601String())),
      ],
      onTap: () => open(one.id),
    );
  }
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
    if (_mayAsk) _askWhatAnswers().ignore();
  }

  Future<void> _askWhatAnswers() async {
    final status = await _auth.assistant.status();
    if (mounted) setState(() => _isOutOfRecords = !status.ready);
  }

  String _name(Strings strings) {
    final who = mapOf(widget.place['who']);

    return isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '');
  }

  Future<void> _go({int? conversation, String? first}) => speakWith(
    context,
    who: mapOf(widget.place['who']),
    about: _context,
    auth: _auth,
    filters: widget.its.filters,
    conversation: conversation,
    first: first,
  );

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
        // What they say leads, and each question under it begins the talk by itself.
        Tile(
          rank: _mayAsk ? Rank.signal : Rank.usual,
          child: _mayAsk
              ? Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.four,
                    children: [
                      MediaQuery.withClampedTextScaling(
                        maxScaleFactor: 1.25,
                        child: ProseText(
                          _t(strings, _isMine ? 'beginMine' : 'begin', {'name': name}),
                          style: FigureSize.row.words(context),
                        ),
                      ),
                      if (_isOutOfRecords)
                        ProseText(
                          talkPhone(strings, 'records', {'name': name}),
                          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                        ),
                      Text(talkPhone(strings, 'begin'), style: context.type.titleSmall),
                      Wrap(
                        spacing: Space.two,
                        runSpacing: Space.two,
                        children: [
                          for (final key in asks)
                            Act(
                              _t(strings, 'ask.$key'),
                              onPressed: () => _go(first: _t(strings, 'ask.$key')),
                            ),
                        ],
                      ),
                      Act(
                        talkPhone(strings, 'speak', {'name': name}),
                        kind: ActKind.main,
                        isWide: true,
                        onPressed: _go,
                      ),
                    ],
                  ),
                )
              : QuietLine(_t(strings, 'notPermitted')),
        ),
        if (_mayAsk)
          EarlierTalks(
            about: _context,
            auth: _auth,
            open: (one) => _go(conversation: one),
          ),
        ..._beside(context, strings),
      ],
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
        Tile(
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
