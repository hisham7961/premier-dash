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
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show ProseText, isolated;
import '../../../widgets/states.dart';
import '../../assistant_screen.dart' show ConversationAbout, ConversationScreen;
import '../../legal/compliance_pieces.dart';
import '../../legal/act_sheet.dart';
import '../../strategy/parts/said.dart' show sentenceOf;
import '../cost/cost_words.dart' show amountSaid;
import '../memory/memory_words.dart' show anywhere;
import '../people/employee_lead.dart' show WhoseHead;
import '../parts/asking.dart';
import '../parts/faced_row.dart';
import '../parts/states.dart';
import '../parts/work.dart' show OrderRow;
import '../workforce_page.dart';
import 'talk_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    talkSay(strings, 'with.$key', args);

/// Who it is and what they say of themselves lead, the questions that begin the talk grip into it, and under both stands
/// what they would tell of: what is in their hands, what came of it and what it cost.
///
/// ```dart
/// TalkWith(12, one: employee, office: office, auth: auth, filters: filters)
/// ```
class TalkWith extends StatefulWidget {
  const TalkWith(
    this.id, {
    super.key,
    required this.one,
    required this.office,
    required this.auth,
    required this.filters,
  });

  /// The number of the deployment: 12 of `d12`.
  final int id;

  /// The deployment, as its own page has read it.
  final Json one;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<TalkWith> createState() => _TalkWithState();
}

class _TalkWithState extends State<TalkWith> {
  /// What the server says of them, once it is here.
  Json? _place;

  /// Whether a language model answers. Without one an employee answers out of its records all the same.
  bool _isOutOfRecords = false;

  AuthController get _auth => widget.auth;
  bool get _mayAsk => _auth.user?.can('ai.use') ?? false;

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
    final who = mapOrNull(_place?['who']) ?? widget.one;

    return isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '');
  }

  @override
  Widget build(BuildContext context) => _mayAsk && Gripping.isFor(context)
      ? Gripping(above: (grip) => _says(context, grip), below: _asks, beneath: _beneath(context))
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [_says(context, null), _asks(null), ..._beneath(context)],
        );

  Widget _says(BuildContext context, Cuts? grip) => Tile(
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final name = _name(strings);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            WhoseHead(widget.one),
            if (_mayAsk) ...[
              MediaQuery.withClampedTextScaling(
                maxScaleFactor: 1.25,
                child: ProseText(
                  _t(strings, 'begin', {'name': name}),
                  style: FigureSize.row.words(context),
                ),
              ),
              if (_isOutOfRecords)
                AboveGrip(
                  grip,
                  child: ProseText(
                    talkPhone(strings, 'records', {'name': name}),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                  ),
                ),
            ] else
              AboveGrip(grip, child: QuietLine(_t(strings, 'notPermitted'))),
          ],
        );
      },
    ),
  );

  Widget _asks(Cuts? grip) => AsyncSection<Json>(
    called: Strings.of(context)('workforce.people.employee.part.talk'),
    grip: grip,
    rows: 4,
    panel: true,
    load: () async {
      final place = await TalkRepository(widget.office.desk).talkWith(widget.id);
      if (mounted) setState(() => _place = place);

      return place;
    },
    builder: (context, place) => _Asks(
      place,
      grip: grip,
      office: widget.office,
      auth: _auth,
      filters: widget.filters,
      mayAsk: _mayAsk,
    ),
  );

  /// What it works on, what does not go on, what came out last, and what that cost.
  List<Widget> _beneath(BuildContext context) {
    final place = _place;
    if (place == null) return const [];
    final strings = Strings.of(context);
    final more = listOf(place['has_more']);
    final cost = mapOrNull(place['cost']);
    final whyNot = saidOf(strings, place['why_not']);

    return [
      for (final part in const ['doing', 'held_up'])
        if (part == 'doing' || rowsOf(place[part]).isNotEmpty || more.contains(part))
          _inHand(context, part, rowsOf(place[part]), isClosed: more.contains(part)),
      if (rowsOf(place['done']).isNotEmpty || more.contains('done'))
        _cameOut(context, rowsOf(place['done']), isClosed: more.contains('done')),
      if (cost != null)
        Tile(
          title: _t(strings, 'parts.cost'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [for (final line in _cost(context, cost)) QuietLine(line)],
          ),
        ),
      // Giving work stands under the thumb of the page. Here is said why it does not.
      if (whyNot != null) Tile(child: QuietLine(whyNot)),
    ];
  }

  VoidCallback? _tap(BuildContext context, String? link) =>
      anywhere(context, link, auth: _auth, filters: widget.filters);

  /// Work as it stands on every page of an employee: what most of it agrees on is said once.
  Widget _inHand(BuildContext context, String part, List<Json> all, {required bool isClosed}) {
    final strings = Strings.of(context);
    final orders = [
      for (final one in all)
        {...one, 'why': sentence(one['why']), 'due': one['due_on'], 'no_steps': true},
    ];
    final stage = usualOf<Object>([for (final order in orders) order['stage']]);
    final why = usualOf([for (final order in orders) sentenceOf(strings, order['why'])]);

    return RowPanel(
      title: _t(strings, 'parts.$part'),
      foot: stage == null && why == null
          ? null
          : Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: UsualLine([if (stage != null) stateWord(strings, StateOf.order, stage), why]),
            ),
      children: [
        if (orders.isEmpty)
          Blank(title: _t(strings, isClosed ? 'closedNow' : 'nothingNow'), room: Room.row),
        for (final order in orders)
          OrderRow(
            order,
            isOwn: true,
            tap: (link) => _tap(context, link),
            usualStage: stage,
            usualWhy: why,
          ),
      ],
    );
  }

  /// What came out of the work it ended last, each read in full where it is opened.
  Widget _cameOut(BuildContext context, List<Json> done, {required bool isClosed}) {
    final strings = Strings.of(context);

    return RowPanel(
      title: _t(strings, 'parts.done'),
      children: [
        if (done.isEmpty)
          Blank(title: _t(strings, isClosed ? 'closedNow' : 'nothingNow'), room: Room.row),
        for (final one in done)
          FacedRow(
            name: isolated('${one['title'] ?? ''}'),
            sign: null,
            onTap: _tap(context, one['to'] as String?),
            states: [
              if (one['came_out'] == null)
                StateMark(StateOf.order, one['stage'], why: sentence(one['why'])),
            ],
            children: [
              if (one['came_out'] != null)
                CameOut(
                  mapOf(one['came_out']),
                  isOfSeveral: done.length > 1,
                  tap: (link) => _tap(context, link),
                ),
            ],
          ),
      ],
    );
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

/// The questions that begin the talk, and what was said before.
class _Asks extends StatelessWidget {
  const _Asks(
    this.place, {
    required this.grip,
    required this.office,
    required this.auth,
    required this.filters,
    required this.mayAsk,
  });

  final Json place;
  final Cuts? grip;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;
  final bool mayAsk;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = mapOf(place['who']);
    final about = mapOf(place['context']);
    final name = isolated(inLanguage(strings, who['name'], who['name_ar']) ?? '');
    Future<void> go({int? conversation, String? first}) => speakWith(
      context,
      who: who,
      about: about,
      auth: auth,
      filters: filters,
      conversation: conversation,
      first: first,
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (mayAsk) ...[
          Tile(
            rank: Rank.signal,
            grip: grip,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.three,
                children: [
                  BesideGrip(grip, child: Headline(talkPhone(strings, 'begin'))),
                  Wrap(
                    spacing: Space.two,
                    runSpacing: Space.two,
                    children: [
                      for (final key in [
                        'doing',
                        'held',
                        'results',
                        'evidence',
                        if (place['cost'] != null) 'cost',
                      ])
                        Act(
                          _t(strings, 'ask.$key'),
                          onPressed: () => go(first: _t(strings, 'ask.$key')),
                        ),
                    ],
                  ),
                  Act(
                    talkPhone(strings, 'speak', {'name': name}),
                    kind: ActKind.main,
                    isWide: true,
                    onPressed: go,
                  ),
                ],
              ),
            ),
          ),
          EarlierTalks(
            about: about,
            auth: auth,
            open: (one) => go(conversation: one),
            room: Space.two,
          ),
        ],
      ],
    );
  }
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
  const EarlierTalks({
    super.key,
    required this.about,
    required this.auth,
    required this.open,
    this.room = 0,
  });

  final Json about;
  final AuthController auth;
  final ValueChanged<int> open;

  /// What parts it from the piece above, where nothing else does: there is none while there are no talks.
  final double room;

  @override
  Widget build(BuildContext context) => AsyncSection<List<Conversation>>(
    load: () => auth.assistant.conversations(about: '${about['kind']}:${about['id']}'),
    builder: (context, earlier) => earlier.isEmpty
        ? const SizedBox.shrink()
        : Padding(
            padding: EdgeInsets.only(top: room),
            child: FirstFew(
              count: earlier.length,
              most: 5,
              builder: (context, shown, more) => RowPanel(
                title: Strings.of(context).plural('workforce.talk.with.earlier', earlier.length),
                foot: more.isEmpty ? null : Column(children: more),
                children: [for (final one in earlier.take(shown)) _row(context, one)],
              ),
            ),
          ),
  );

  Widget _row(BuildContext context, Conversation one) {
    final strings = Strings.of(context);

    return EntryRow(
      // A title that is withheld is not an absent one.
      name: one.titleWithheld
          ? strings('assistant.titleWithheld')
          : one.title.isEmpty
          ? strings('assistant.untitled')
          : isolated(one.title),
      about: switch (one.lastMessageAt) {
        final last? => isolated(formatsOf(context).momentInList(last.toIso8601String())),
        null => null,
      },
      goesOn: true,
      onTap: () => open(one.id),
    );
  }
}
