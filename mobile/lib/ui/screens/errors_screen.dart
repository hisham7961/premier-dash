/// The fault explorer on the handset — V4-OPS.
///
/// The owner asked to see what is breaking. This reads THIS platform's own store rather than a
/// provider's API, so it answers when monitoring is off, was never configured, or the fault
/// predates it — and it shows a shape rather than a record, because the capturer removed
/// identifiers, figures, hostnames and names before the row was stored.
///
/// ## Why this screen is not read-only, when the Odoo one is
///
/// [OdooAccountsScreen] is read-only on a stated reason: a handset should not be the thing that
/// first sends a credential to a third party. That reason does not reach here. Triage changes a
/// state and a note on this platform's own row, contacts nothing outside, and is exactly the act
/// somebody performs while standing in a warehouse being told their screen is broken. Making them
/// wait until they are at a desk is how a live problem goes unacknowledged for a day.
///
/// Configuring a provider — a DSN, a token, what may leave the platform with a fault — stays on the
/// web for the Odoo screen's own reason. There is no integration screen here, and that is the
/// decision rather than the gap.
///
/// ## Two counts, and the second is the one that matters
///
/// "Open" is how much is broken. "Came back" is how much was declared fixed and has been seen
/// since — and a fault nobody is being told about is worse than one on a list. Both are computed by
/// the server over the whole store, not over the page: *is anything broken right now* is not a
/// question about the first fifty rows.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../core/money.dart' show Decimal;
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show inLanguage, together;
import '../../models/platform_errors.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/choice_menu.dart' show showChoiceSheet;
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'legal/act_sheet.dart' show formatsOf;
import 'legal/work_health.dart';

/// What is asked for together: the whole house for the piece that leads, what came back, and the faults as they are
/// narrowed.
typedef _Faults = ({
  PlatformErrorList house,
  List<PlatformErrorGroup> cameBack,
  PlatformErrorList shown,
});

class ErrorsScreen extends StatefulWidget {
  const ErrorsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<ErrorsScreen> createState() => _ErrorsScreenState();
}

class _ErrorsScreenState extends State<ErrorsScreen> {
  final _view = GlobalKey<AsyncViewState<_Faults>>();

  PlatformErrorRepository get _repository => PlatformErrorRepository(widget.auth.api);

  /// Where the screen opens: the server's own name for "open or acknowledged". A list whose first
  /// screen is last year is a list nobody opens twice.
  static const _usual = 'open_ish';

  String _state = _usual;
  String _surface = '';

  /// How often the page was pulled down. The legal work is counted again with it, and not each time
  /// the faults are narrowed.
  int _pulled = 0;

  /// The server files a fault that came back as resolved, so those are asked for by that name, and only where its
  /// count says that there are any.
  Future<_Faults> _load() async {
    final isNarrowed = _state != _usual || _surface.isNotEmpty;
    final shown = await _repository.list(state: _state, surface: _surface);
    final house = isNarrowed ? await _repository.list(state: _usual, surface: '') : shown;
    var cameBack = const <PlatformErrorGroup>[];
    if (house.regressedTotal > 0) {
      try {
        final filed = await _repository.list(state: 'resolved', surface: '');
        cameBack = [
          for (final one in filed.groups)
            if (one.isRegressed) one,
        ];
      } on ApiException {
        // Their number stands all the same, with the way to the list they are in.
      }
    }

    return (house: house, cameBack: cameBack, shown: shown);
  }

  void _filter({String? state, String? surface}) {
    setState(() {
      if (state != null) _state = state;
      if (surface != null) _surface = surface;
    });
    _view.currentState?.refresh();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('errors.title'))),
    body: AsyncView<_Faults>(
      key: _view,
      load: _load,
      builder: (context, faults, state) => RefreshIndicator(
        onRefresh: () async {
          setState(() => _pulled += 1);
          await _view.currentState?.refresh();
        },
        child: ListView(
          padding: pageRoom(context, hasSides: true),
          children: [_page(context, faults)],
        ),
      ),
    ),
  );

  Widget _page(BuildContext context, _Faults faults) {
    final cameBack = faults.house.regressedTotal > 0;
    final work = LegalWorkHealth(key: ValueKey(_pulled), auth: widget.auth);
    Widget lead(Cuts? grip) => _Lead(faults.house, grip: grip);
    Widget back(Cuts? grip) => _back(context, faults, grip);
    Widget list(Cuts? grip) => _list(context, faults.shown, grip);

    if (MediaQuery.sizeOf(context).width >= Sides.window) {
      return Sides([lead(null), if (cameBack) Aside(back(null)), list(null), Aside(work)]);
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (Gripping.isFor(context))
          Gripping(above: lead, below: cameBack ? back : list)
        else ...[
          lead(null),
          if (cameBack) back(null),
        ],
        if (cameBack || !Gripping.isFor(context)) list(null),
        work,
      ],
    );
  }

  Widget _row(
    PlatformErrorGroup group,
    PlatformErrorList list, {
    bool isOpen = false,
    bool isSignal = false,
  }) => _FaultRow(
    key: ValueKey((group.id, group.state, isSignal)),
    group: group,
    states: list.states,
    repository: _repository,
    /*
     * Hiding a control the server would refuse anyway. The decision is the
     * server's: moving a fault to `ignored` is checked there, on every request,
     * and this only keeps a button off a row that would answer 403.
     */
    canTriage: _mayTriage,
    isOpen: isOpen && _mayTriage,
    isSignal: isSignal,
    onChanged: () => _view.currentState?.refresh(),
  );

  bool get _mayTriage => widget.auth.user?.can('admin.triage_errors') ?? false;

  /// Those that were taken for fixed. On lime where this reader can do something about them.
  Widget _back(BuildContext context, _Faults faults, Cuts? grip) {
    final strings = Strings.of(context);
    final missing = faults.cameBack.length < faults.house.regressedTotal;

    return Tile(
      rank: _mayTriage ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('errors.regressedTotal'),
                about: strings('errors.regressedBody'),
                beside: Digits(
                  Decimal.tryParse(faults.house.regressedTotal),
                  style: FigureSize.head.style(context),
                ),
              ),
            ),
            for (final (at, one) in faults.cameBack.take(3).indexed)
              _row(one, faults.house, isOpen: at == 0, isSignal: true),
            if (missing || faults.cameBack.length > 3)
              WordLink.on(
                strings('errors.states.resolved'),
                onPressed: () => _filter(state: 'resolved', surface: ''),
              ),
          ],
        ),
      ),
    );
  }

  Widget _list(BuildContext context, PlatformErrorList list, Cuts? grip) {
    final strings = Strings.of(context);
    // The piece that leads says already that nothing is broken, where nothing narrows the list.
    final isSaid = _state == _usual && _surface.isEmpty && list.openTotal == 0;
    final note = inLanguage(strings, list.note, list.noteAr);

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(grip, child: Headline(strings('errors.show'))),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              ScopePick(
                label: strings('errors.show'),
                value: strings('errors.states.$_state'),
                onTap: () => _choose(
                  strings('errors.show'),
                  _state,
                  [_usual, ...list.states, 'any'],
                  (one) => strings('errors.states.$one'),
                  (one) => _filter(state: one),
                ),
              ),
              ScopePick(
                label: strings('errors.surface'),
                value: _surface.isEmpty ? strings('app.all') : strings('errors.surfaces.$_surface'),
                onTap: () => _choose(
                  strings('errors.surface'),
                  _surface,
                  ['', ...list.surfaces],
                  (one) => one.isEmpty ? strings('app.all') : strings('errors.surfaces.$one'),
                  (one) => _filter(surface: one),
                ),
              ),
            ],
          ),
          if (list.groups.isEmpty && isSaid)
            ProseText(strings('errors.emptyBody'), style: context.type.bodyMedium)
          else if (list.groups.isEmpty)
            Blank(
              title: strings('errors.empty'),
              body: strings('errors.emptyBody'),
              sign: Signs.checkCircle,
            )
          else
            for (final (at, group) in list.groups.indexed) _row(group, list, isOpen: at == 0),
          if (note != null) ProseText(note, style: context.type.bodySmall),
        ],
      ),
    );
  }

  Future<void> _choose(
    String title,
    String value,
    List<String> options,
    String Function(String one) says,
    ValueChanged<String> onChosen,
  ) async {
    final chosen = await showChoiceSheet<String>(
      context,
      title: title,
      value: value,
      choices: [for (final one in options) (one, says(one), null)],
    );
    if (chosen != null && mounted) onChosen(chosen);
  }
}

/// How much is broken now, and since when: a rope for each fault from the day it was first seen to the last, coral where
/// several people met it. It tells of the whole house, whatever the list under it is narrowed to.
class _Lead extends StatelessWidget {
  const _Lead(this.house, {required this.grip});

  final PlatformErrorList house;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final now = DateTime.now();
    final lives = [
      // Those the figure counts, and not what somebody has taken on.
      for (final one in house.groups.where((one) => one.state == 'open'))
        if ((DateTime.tryParse('${one.firstSeenAt}'), DateTime.tryParse('${one.lastSeenAt}')) case (
          final first?,
          final last?,
        ))
          (from: first, to: last, isMany: one.isWidespread, times: one.occurrences),
    ].take(14).toList();
    // A week at the least, or a fault of this morning fills the line as one of the whole year would.
    final begins = [
      now.subtract(const Duration(days: 7)),
      for (final one in lives) one.from,
    ].reduce((a, b) => a.isBefore(b) ? a : b);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('errors.now'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            // What somebody has taken on is still broken, and what came back is filed as resolved: with either of them
            // here none of it may be said to be whole.
            if (house.openTotal == 0 && house.groups.isEmpty && house.regressedTotal == 0)
              Text(strings('errors.empty'), style: FigureSize.head.words(context))
            else
              MergeSemantics(
                child: Wrap(
                  spacing: Space.three,
                  crossAxisAlignment: WrapCrossAlignment.end,
                  children: [
                    Digits(
                      Decimal.tryParse(house.openTotal),
                      style: FigureSize.lead.style(context),
                    ),
                    Padding(
                      padding: const EdgeInsets.only(bottom: Space.two),
                      child: Text(strings('errors.openTotal'), style: context.type.titleSmall),
                    ),
                  ],
                ),
              ),
            if (lives.isNotEmpty) ...[
              const SizedBox(height: Space.three),
              ExcludeSemantics(
                child: SizedBox(
                  height: math.max(56, lives.length * 15 + 8),
                  child: CustomPaint(
                    size: Size.infinite,
                    painter: _Ropes(
                      lives,
                      begins: begins,
                      now: now,
                      many: context.hues.coral,
                      few: context.hues.amber,
                      rule: context.shades.edge,
                    ),
                  ),
                ),
              ),
              const SizedBox(height: Space.one),
              // Days run from left to right in both languages.
              Row(
                textDirection: TextDirection.ltr,
                mainAxisAlignment: MainAxisAlignment.spaceBetween,
                children: [
                  Text(
                    formats.dayInList(begins.toIso8601String()),
                    textDirection: Directionality.of(context),
                    style: context.type.bodySmall,
                  ),
                  Text(strings('errors.now'), style: context.type.bodySmall),
                ],
              ),
            ],
            const SizedBox(height: Space.two),
            AboveGrip(
              grip,
              child: house.regressedTotal == 0
                  ? Text(
                      '${strings('errors.regressedTotal')}: ${isolated(formats.count(0))}',
                      style: context.type.bodySmall,
                    )
                  : null,
            ),
          ],
        ),
      ),
    );
  }
}

typedef _Life = ({DateTime from, DateTime to, bool isMany, int times});

class _Ropes extends CustomPainter {
  const _Ropes(
    this.lives, {
    required this.begins,
    required this.now,
    required this.many,
    required this.few,
    required this.rule,
  });

  final List<_Life> lives;
  final DateTime begins;
  final DateTime now;
  final HueStep many;
  final HueStep few;
  final Color rule;

  @override
  void paint(Canvas canvas, Size size) {
    final whole = math.max(1, now.difference(begins).inSeconds);
    double at(DateTime moment) =>
        8 + (moment.difference(begins).inSeconds / whole).clamp(0, 1) * (size.width - 16);
    final days = now.difference(begins).inDays;
    final every = math.max(1, (days / 14).ceil());

    for (var day = 0; day <= days; day += every) {
      final x = at(begins.add(Duration(days: day)));
      canvas.drawLine(
        Offset(x, 0),
        Offset(x, size.height),
        Paint()
          ..color = rule
          ..strokeWidth = 1,
      );
    }

    final step = size.height / lives.length;
    for (final (row, one) in lives.indexed) {
      final y = step * (row + .5);
      final hue = one.isMany ? many : few;
      // The more often, the thicker, and never so thick that two touch.
      final thick = math.min(4 + math.log(math.max(1, one.times)) * 1.6, 11).toDouble();
      canvas
        ..drawLine(
          Offset(at(one.from), y),
          Offset(at(one.to), y),
          Paint()
            ..color = hue.deep
            ..strokeWidth = thick * .6
            ..strokeCap = StrokeCap.round,
        )
        ..drawCircle(Offset(at(one.to), y), thick * .6 + 2, Paint()..color = hue.hue);
    }
  }

  @override
  bool shouldRepaint(_Ropes old) => lives != old.lives || many != old.many || rule != old.rule;
}

/// One fault: what it says, how often, its state where that is news. Opened, whom it met, when last, where in the code,
/// and what this reader can do with it.
class _FaultRow extends StatefulWidget {
  const _FaultRow({
    super.key,
    required this.group,
    required this.states,
    required this.repository,
    required this.canTriage,
    required this.onChanged,
    this.isOpen = false,
    this.isSignal = false,
  });

  final PlatformErrorGroup group;
  final List<String> states;
  final PlatformErrorRepository repository;
  final bool canTriage;
  final VoidCallback onChanged;
  final bool isOpen;

  /// It stands on lime, as one that came back.
  final bool isSignal;

  @override
  State<_FaultRow> createState() => _FaultRowState();
}

class _FaultRowState extends State<_FaultRow> {
  bool _busy = false;
  String? _problem;

  /// A fault that came back outranks the state it sits on: a group reading "resolved" while still
  /// breaking a screen is what this list exists to stop.
  NewsMark _state(Strings strings) {
    final group = widget.group;
    if (group.isRegressed) {
      return NewsMark(strings('errors.states.regressed'), news: News.critical);
    }

    return NewsMark(
      strings('errors.states.${group.state}'),
      news: switch (group.state) {
        'open' => News.critical,
        'acknowledged' => News.watch,
        'resolved' => News.good,
        _ => News.calm,
      },
    );
  }

  Future<void> _move(String next) async {
    final strings = Strings.of(context);

    /*
     * Asked for, not discovered. The server refuses `ignored` without a written reason — it is the
     * one move that silences something nobody has fixed — and learning that by refusal, on the one
     * destructive action on this row, is a worse way to meet the rule than being asked.
     */
    String? note;

    if (next == 'ignored') {
      note = await openSheet<String>(
        context,
        title: strings('errors.moves.ignored'),
        about: widget.group.title,
        fits: true,
        builder: (_) => const _Reason(),
      );
      if (note == null || note.trim().isEmpty) return;
    }
    if (!mounted) return;

    setState(() {
      _busy = true;
      _problem = null;
    });

    try {
      await widget.repository.triage(widget.group.id, next, note: note?.trim());
      if (!mounted) return;
      widget.onChanged();
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(
        () => _problem = strings.or(
          'errors.problems.${error.code}',
          strings('errors.problems.request_failed'),
        ),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final group = widget.group;
    final moves = [
      for (final next in widget.states)
        if (next != group.state) next,
    ];

    return FoldRow(
      name: group.title,
      about: together(strings, [
        strings('errors.surfaces.${group.surface}'),
        if (group.lastSeenAt case final last?) isolated(formats.momentInList(last)),
      ]),
      state: _state(strings),
      isOpen: widget.isOpen,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          // Forty times to one person and forty times to forty people are different problems with
          // the same count, and the second needs somebody tonight.
          Text(
            strings('errors.timesAndPeople', {
              'times': strings.plural('errors.times', group.occurrences),
              'people': strings.plural('errors.people', group.affectedUsers),
            }),
            style: group.isWidespread ? context.type.titleMedium : context.type.titleSmall,
          ),
          if (group.topFrame case final frame?)
            // An identifier reads left to right even inside an Arabic layout, and not in a family
            // asked for by name: that draws a row of empty boxes on iOS.
            Text(
              frame,
              textDirection: TextDirection.ltr,
              style: context.type.bodySmall?.copyWith(
                fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
              ),
            ),
          if (group.stateNote case final note?)
            ProseText('${strings('errors.stateNote')}: $note', style: context.type.bodyMedium),
          if (_problem case final problem?)
            Semantics(liveRegion: true, child: NewsMark(problem, news: News.critical)),
          if (widget.canTriage)
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                for (final (at, next) in moves.indexed)
                  Act(
                    strings('errors.moves.$next'),
                    kind: widget.isSignal && at == 0 ? ActKind.main : ActKind.usual,
                    onPressed: _busy ? null : () => _move(next),
                  ),
              ],
            ),
        ],
      ),
    );
  }
}

/// Why a fault nobody fixed is no longer to be told of.
class _Reason extends StatefulWidget {
  const _Reason();

  @override
  State<_Reason> createState() => _ReasonState();
}

class _ReasonState extends State<_Reason> {
  final _words = TextEditingController();

  @override
  void dispose() {
    _words.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        ProseText(strings('errors.noteHint'), style: context.type.bodyMedium),
        TextField(
          controller: _words,
          autofocus: true,
          maxLength: 2000,
          maxLines: 3,
          buildCounter: roomLeft,
          decoration: InputDecoration(labelText: strings('errors.notePlaceholder')),
        ),
        ListenableBuilder(
          listenable: _words,
          builder: (context, _) => Act(
            strings('errors.moves.ignored'),
            kind: ActKind.main,
            isWide: true,
            onPressed: _words.text.trim().isEmpty
                ? null
                : () => Navigator.of(context).pop(_words.text),
          ),
        ),
        Act(
          strings('app.cancel'),
          kind: ActKind.plain,
          isWide: true,
          onPressed: () => Navigator.of(context).pop(),
        ),
      ],
    );
  }
}
