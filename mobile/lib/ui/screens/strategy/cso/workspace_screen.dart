/// The strategic workspace: the one assistant with one company of the center in view. The page is the box a question
/// is written in, what this reader asked last grips into it, and the questions it can begin with stand under both. A
/// question is asked on the assistant's own page, and nothing is kept here. Without a model, or without the right, it says which of them is missing and what is open
/// without the assistant.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/assistant.dart';
import '../../../../models/duties.dart' show saidOf;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show ProseText, directionOf, isolated;
import '../../../widgets/states.dart';
import '../../assistant_screen.dart';
import '../parts/asking.dart' show LinkStart;
import '../parts/told.dart';
import '../parts/words.dart' show beside;
import '../strategy_modules.dart' show numberIn;
import '../strategy_page.dart';
import 'officer_words.dart' show OfficerDesk;

/// What says something about the company without anybody being asked.
const _open = {
  '/strategy': ('office.pages.tower', Signs.radar),
  '/strategy/briefings': ('office.pages.briefings', Signs.paper),
  '/strategy/plans': ('plans.pages.plans', Signs.target),
  '/strategy/decisions': ('board.pages.decisions', Signs.stamp),
  '/strategy/officer': ('cso.pages.officer', Signs.robot),
};

/// What each question is about, in its sign and its hue: inside the company, outside it, and what nobody knows.
const _signs = <String, (IconData, HueStep Function(Spectrum hues)?)>{
  'overview': (Signs.scale, _inside),
  'waiting': (Signs.stamp, _waits),
  'changes': (Signs.history, _inside),
  'competitors': (Signs.flag, _outside),
  'markets': (Signs.map, _outside),
  'opportunities': (Signs.idea, _earns),
  'plans': (Signs.target, _inside),
  'missing': (Signs.help, null),
};

HueStep _inside(Spectrum hues) => hues.teal;
HueStep _waits(Spectrum hues) => hues.amber;
HueStep _outside(Spectrum hues) => hues.sky;
HueStep _earns(Spectrum hues) => hues.violet;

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
    hasSides: true,
    regions: (context, subject) {
      final desk = OfficerDesk(auth: widget.auth, filters: widget.filters, subject: subject);

      return [
        AsyncSection<Json>(
          load: desk.repository.workspace,
          shape: const Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [LeadShape(), _Coming(null)],
          ),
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

  final _words = TextEditingController();
  final _box = FocusNode();

  /// What was asked about this company before. It is on its way without holding the box back.
  List<Conversation>? _earlier;
  bool _isMissing = false;

  @override
  void initState() {
    super.initState();
    _read();
    if (widget.named case final conversation?) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (!mounted) return;
        widget.onTakenUp();
        _go(conversation: conversation);
      });
    }
  }

  @override
  void didUpdateWidget(_Workspace oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (!identical(oldWidget.place, widget.place)) _read();
  }

  @override
  void dispose() {
    _words.dispose();
    _box.dispose();
    super.dispose();
  }

  Future<void> _read() async {
    final place = _place;
    final subject = mapOf(place['subject']);
    List<Conversation>? found;
    try {
      found = await _desk.auth.assistant.conversations(
        about: '${subject['kind']}:${subject['id']}',
      );
    } on ApiException catch (cause) {
      // Said where they would stand, and a question is asked without them. Who may not read them has none.
      if (cause.status == 403) found = const [];
    }
    if (!mounted || !identical(place, _place)) return;
    setState(() {
      _isMissing = found == null;
      if (found != null) _earlier = found;
    });
  }

  /// Asks what stands in the box. With nothing in it the box is what is missing.
  void _ask() {
    final words = _words.text.trim();
    if (words.isEmpty) return _box.requestFocus();
    _words.clear();
    _box.unfocus();
    _go(first: words);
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
    final last = _earlier?.firstOrNull;
    final questions = [
      for (final one in rowsOf(_place['questions']))
        if (saidOf(strings, one) case final words?) (key: '${one['key']}', words: words),
    ];
    // What was asked last goes on from the box. Where nothing was asked yet, the first question does.
    final beginsAtOnce = !_isClosed && last == null && (_earlier != null || _isMissing);
    final rest = beginsAtOnce ? questions.skip(1).toList() : questions;
    Widget lead([Cuts? grip]) => _isClosed ? _shut(context, grip) : _boxed(context, grip);
    Widget? next([Cuts? grip]) => last != null
        ? _goOn(context, last, grip)
        : _isClosed
        ? null
        : beginsAtOnce && questions.isNotEmpty
        ? _begin(context, questions.first.words, grip)
        : _Coming(grip);

    return Sides([
      if (next() == null)
        lead()
      else if (Gripping.isFor(context))
        Gripping(above: lead, below: (grip) => next(grip)!, share: 0.58)
      else ...[
        lead(),
        next()!,
      ],
      if (_isClosed) ...[
        ?_without(context),
        if (questions.isNotEmpty)
          RowPanel(
            children: [
              FoldRow(
                name: strings('strategy.phone.workspace.couldBeAsked'),
                within: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [for (final one in questions) ProseText(one.words)],
                ),
              ),
            ],
          ),
      ] else if (rest.isNotEmpty)
        Aside(_questions(context, rest, isMore: beginsAtOnce)),
      _before(context),
      if (_ways(context) case final ways when ways.isNotEmpty) RowPanel(children: ways),
    ]);
  }

  /// The box: the words large, what an answer covers, and the act under the thumb.
  Widget _boxed(BuildContext context, Cuts? grip) {
    final notch = grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      padding: notch == null ? Tile.room : Tile.room.copyWith(bottom: 0),
      child: Builder(
        builder: (context) {
          final large = context.type.headlineSmall;
          final hint = _t(context, 'placeholder');

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Semantics(
                label: hint,
                child: TextField(
                  controller: _words,
                  focusNode: _box,
                  minLines: 3,
                  maxLines: 8,
                  style: large,
                  cursorColor: context.hues.lime.hue,
                  textInputAction: TextInputAction.send,
                  onSubmitted: (_) => _ask(),
                  decoration: InputDecoration(
                    hintText: hint,
                    hintMaxLines: 3,
                    hintStyle: large?.copyWith(color: context.shades.text2),
                    border: InputBorder.none,
                    enabledBorder: InputBorder.none,
                    focusedBorder: InputBorder.none,
                    filled: false,
                    contentPadding: EdgeInsets.zero,
                  ),
                ),
              ),
              const SizedBox(height: Space.three),
              ProseText(_t(context, 'body'), style: context.type.bodySmall),
              Container(
                constraints: BoxConstraints(
                  minHeight: notch == null ? 0 : notch.height + Space.two,
                ),
                alignment: AlignmentDirectional.centerStart,
                padding: EdgeInsetsDirectional.only(
                  top: Space.three,
                  bottom: notch == null ? 0 : Space.three,
                  end: notch?.width ?? 0,
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  spacing: Space.two,
                  children: [
                    Flexible(
                      child: Act(
                        Strings.of(context)('assistant.send'),
                        kind: ActKind.main,
                        onPressed: _ask,
                      ),
                    ),
                    RoundAct(
                      Signs.grow,
                      says: Strings.of(context)('ask.openFull'),
                      size: 48,
                      onPressed: _go,
                    ),
                  ],
                ),
              ),
            ],
          );
        },
      ),
    );
  }

  Widget _onTeal(Cuts? grip, String name, Widget Function(BuildContext context) within) => Tile(
    block: (hues) => hues.teal,
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Semantics(header: true, child: Text(name, style: context.type.labelLarge)),
          ),
          within(context),
        ],
      ),
    ),
  );

  Widget _goOn(BuildContext context, Conversation one, Cuts? grip) =>
      _onTeal(grip, Strings.of(context)('strategy.phone.workspace.goOn'), (context) {
        final title = _titleOf(context, one);

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Text(title, style: context.type.titleLarge, textDirection: directionOf(title)),
            _At(
              Text(_turns(context, one), style: context.type.bodySmall),
              act: Act(
                Strings.of(context)('kit.open'),
                kind: ActKind.bone,
                onPressed: () => _go(conversation: one.id),
              ),
            ),
          ],
        );
      });

  Widget _begin(BuildContext context, String words, Cuts? grip) => _onTeal(
    grip,
    Strings.of(context)('strategy.phone.workspace.begin'),
    (context) => Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.four,
      children: [
        Text(words, style: context.type.titleLarge),
        Act(
          Strings.of(context)('assistant.send'),
          kind: ActKind.bone,
          onPressed: () => _go(first: words),
        ),
      ],
    ),
  );

  Widget _questions(
    BuildContext context,
    List<({String key, String words})> all, {
    required bool isMore,
  }) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(Space.three, Space.three, Space.three, Space.two),
        child: Semantics(
          header: true,
          child: Text(
            Strings.of(context)(
              isMore ? 'strategy.phone.workspace.more' : 'strategy.cso.phone.begin',
            ),
            style: context.type.titleSmall,
          ),
        ),
      ),
      Bento([
        for (final (at, one) in all.indexed)
          // The last of an odd number has the whole line.
          Span(
            at == all.length - 1 && all.length.isOdd ? Wide.whole : Wide.pair,
            child: _Question(
              one.key,
              one.words,
              isAlone: at == all.length - 1 && all.length.isOdd,
              onTap: () => _go(first: one.words),
            ),
          ),
      ]),
    ],
  );

  /// Which of a right and a model is missing.
  Widget _shut(BuildContext context, Cuts? grip) {
    final notch = grip?.bottomEnd;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SignMark(Signs.pause),
            const SizedBox(height: Space.three),
            Semantics(
              header: true,
              child: Text(_t(context, 'closed'), style: context.type.headlineSmall),
            ),
            const SizedBox(height: Space.two),
            ProseText(_whyNot(context) ?? '', style: context.type.bodyMedium),
            if (notch != null) SizedBox(height: notch.height),
          ],
        ),
      ),
    );
  }

  /// What needs neither of them.
  Widget? _without(BuildContext context) {
    final company = _desk.subject.company['id'];
    final ways = [
      for (final MapEntry(key: address, value: (name, sign)) in _open.entries)
        if (_desk.tap(context, '$address?entity=$company') case final open?)
          EntryRow(
            name: Strings.of(context)('strategy.$name'),
            lead: SignMark(sign, hue: _inside),
            goesOn: true,
            onTap: open,
          ),
    ];

    return ways.isEmpty ? null : RowPanel(title: _t(context, 'without'), children: ways);
  }

  /// What was asked before, but for the one that stands above.
  Widget _before(BuildContext context) {
    final earlier = _earlier;
    if (earlier == null && !_isMissing) return const SizedBox.shrink();
    if (earlier == null) {
      return Tile(
        title: _t(context, 'earlier'),
        child: StateBlock(state: LoadState.error, onRetry: _read),
      );
    }
    if (earlier.length < 2) {
      return earlier.isEmpty && !_isClosed
          ? Tile(
              padding: const EdgeInsets.symmetric(horizontal: 20, vertical: Space.three),
              child: ProseText(_t(context, 'earlierNone'), style: context.type.bodySmall),
            )
          : const SizedBox.shrink();
    }

    return RowPanel(
      title: _t(context, 'earlier'),
      children: [
        ShortList(first: 5, [
          for (final one in earlier.skip(1))
            EntryRow(
              name: _titleOf(context, one),
              about: _turns(context, one),
              goesOn: true,
              onTap: () => _go(conversation: one.id),
            ),
        ]),
      ],
    );
  }

  List<Widget> _ways(BuildContext context) => [
    if (_desk.auth.opensPage('assistant'))
      EntryRow(
        name: _t(context, 'full'),
        lead: const SignMark(Signs.talk),
        goesOn: true,
        onTap: () =>
            openPage<void>(context, AssistantScreen(auth: _desk.auth, filters: _desk.filters)),
      ),
    // Where nothing can be asked it stands among what needs no assistant.
    if (!_isClosed)
      if (_desk.opens(context, '') case final open?)
        EntryRow(
          name: _t(context, 'officer'),
          lead: const SignMark(Signs.robot),
          goesOn: true,
          onTap: open,
        ),
  ];

  /// A title that is withheld is not an absent one.
  String _titleOf(BuildContext context, Conversation one) => one.titleWithheld
      ? Strings.of(context)('assistant.titleWithheld')
      : one.title.isEmpty
      ? Strings.of(context)('assistant.untitled')
      : one.title;

  String _turns(BuildContext context, Conversation one) => beside(Strings.of(context), [
    if (moment(context, one.lastMessageAt?.toIso8601String()) case final last?) isolated(last),
    Strings.of(context).plural('strategy.cso.workspace.turns', one.messageCount),
  ]);
}

/// What is quiet about a piece beside its act, or under it where they have no room beside each other.
class _At extends StatelessWidget {
  const _At(this.about, {required this.act});

  final Widget about;
  final Widget act;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.three,
    runSpacing: Space.two,
    crossAxisAlignment: WrapCrossAlignment.center,
    children: [act, about],
  );
}

/// What grips into the box while it is not known yet whether anything was asked before.
class _Coming extends StatelessWidget {
  const _Coming(this.grip);

  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    grip: grip,
    padding: Tile.room.copyWith(top: grip == null ? null : 0),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.three,
      children: [
        BesideGrip(grip, child: const Shape(width: 96)),
        const Shape(height: 22),
        const Shape(height: 22, width: 180),
        const Shape(height: 44, width: 88, radius: Corner.inner),
      ],
    ),
  );
}

/// A question to begin with: its sign in the hue of what it is about, and its words. The whole of it is pressed.
class _Question extends StatelessWidget {
  const _Question(this.about, this.words, {required this.isAlone, required this.onTap});

  final String about;
  final String words;

  /// It has the line to itself, and its words stand beside the sign.
  final bool isAlone;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final (sign, hue) = _signs[about] ?? (Signs.talk, null);

    return Semantics(
      button: true,
      child: Tile(
        padding: EdgeInsets.zero,
        child: Material(
          type: MaterialType.transparency,
          child: InkWell(
            onTap: onTap,
            borderRadius: BorderRadius.circular(Corner.tile),
            child: Padding(
              padding: const EdgeInsets.all(Space.four),
              child: Flex(
                direction: isAlone ? Axis.horizontal : Axis.vertical,
                crossAxisAlignment: isAlone ? CrossAxisAlignment.center : CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  SignMark(sign, hue: hue),
                  if (isAlone)
                    Expanded(child: Text(words, style: context.type.titleSmall))
                  else
                    Text(words, style: context.type.titleSmall),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
