/// A list of the academy that one of its own leads: what leads and what waits grip into each other, then the one line
/// with how many there are and the state they are narrowed to, then the others. Remarks and lessons are read this way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/choice_menu.dart';
import '../../../widgets/states.dart';
import '../../legal/law_pieces.dart' show IfAny;
import '../../legal/searched_list.dart' show PagedRows;
import 'academy_words.dart';

class LedList extends StatefulWidget {
  const LedList({
    super.key,
    required this.academy,
    required this.states,
    required this.ask,
    required this.draw,
    required this.none,
    this.start,
    this.further = const [],
    this.isNarrowed = false,
    this.cautions,
    this.act,
    this.first,
  });

  final AcademyRepository academy;

  /// Which of the choices of the academy are its states: `feedback_states`, `lesson_states`.
  final String states;

  /// One page of it, in one state or in any.
  final Future<Json> Function(Map<String, String> narrowed, int page) ask;

  /// The whole list, given the rows that are here, the choices of the academy, what the server said beside them, and
  /// the line that belongs over the rows after what leads. The line is told how many stand over it already, so that it
  /// says how many more there are and never a count its own rows do not reach.
  final Widget Function(
    BuildContext context,
    List<Json> rows,
    ({Json choices, Json meta, Widget Function(int above) line}) about,
  )
  draw;

  /// Said where nothing was ever written, with the act that begins it.
  final String none;
  final Widget? Function(Json meta)? first;

  /// The state a link narrows it to.
  final String? start;

  /// What else it is narrowed by, each a pick of its own: how the server calls it, its name, which of the choices of the
  /// academy, and what a link set it to.
  final List<({String key, String name, String choices, String? start})> further;

  /// It is narrowed by the page itself as well.
  final bool isNarrowed;

  /// What is to be known before the rows are read, and the press that answers it.
  final List<Caution> Function(Json meta)? cautions;
  final Widget? act;

  @override
  State<LedList> createState() => _LedListState();
}

class _LedListState extends State<LedList> {
  late final Map<String, String> _narrowed = {
    'state': ?widget.start,
    for (final one in widget.further) one.key: ?one.start,
  };

  List<({String key, String name, String choices, String? start})> get _picks => [
    (
      key: 'state',
      name: Strings.of(context)('workforce.academy.state'),
      choices: widget.states,
      start: null,
    ),
    ...widget.further,
  ];

  /// Another one with every pick, so that the list is asked for again.
  Object _asked = Object();

  /// The words to choose from do not change while the page is open.
  Json? _choices;

  Future<(Json, Json)> _load() async {
    final choices = _choices ??= await widget.academy.choices();
    // A link can name something that is no state of this list.
    for (final pick in _picks) {
      if (!rowsOf(choices[pick.choices]).any((one) => one['key'] == _narrowed[pick.key])) {
        _narrowed.remove(pick.key);
      }
    }

    return (choices, await widget.ask({..._narrowed}, 1));
  }

  void _set(String key, String? value) => setState(() {
    value == null ? _narrowed.remove(key) : _narrowed[key] = value;
    _asked = Object();
  });

  Future<void> _choose(
    ({String key, String name, String choices, String? start}) pick,
    Json here,
  ) async {
    final strings = Strings.of(context);
    final chosen = await showChoiceSheet<String>(
      context,
      title: pick.name,
      value: _narrowed[pick.key] ?? '',
      choices: [
        ('', strings('legal.view.everything'), null),
        ...choicesOf(strings, here[pick.choices]),
      ],
    );
    if (chosen != null && mounted) _set(pick.key, chosen.isEmpty ? null : chosen);
  }

  Widget _line(Json choices, Json answer, int shown, {int above = 0}) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final total = countIn(meta['total']) - above;
    String? chosen(String key, String of) => wordOf(
      strings,
      rowsOf(choices[of]).where((one) => one['key'] == _narrowed[key]).firstOrNull,
    );

    return RegisterLine(
      shown: shown - above,
      total: total,
      counts: total <= 0 ? null : strings.plural(above == 0 ? 'list.count' : 'search.more', total),
      picks: [
        for (final pick in _picks)
          ScopePick(
            label: pick.name,
            value: chosen(pick.key, pick.choices) ?? pick.name,
            onClear: chosen(pick.key, pick.choices) == null ? null : () => _set(pick.key, null),
            onTap: () => _choose(pick, choices),
          ),
      ],
      cautions: widget.cautions?.call(meta) ?? const [],
      act: widget.act,
    );
  }

  @override
  Widget build(BuildContext context) => AsyncSection<(Json, Json)>(
    // Narrowed to another state it keeps what is here until the answer has come.
    beside: _asked,
    load: _load,
    // Opened on some of them it keeps the way to all of them where its rows do not come.
    over: switch (widget.act) {
      final act? => (_) => RegisterLine(shown: 0, total: 0, act: act),
      _ => null,
    },
    shape: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [const LeadShape(hasDrawing: false), Shape.rows(4)],
    ),
    builder: (context, told) {
      final (choices, answer) = told;
      final meta = mapOf(answer['meta']);

      return PagedRows(
        first: answer,
        page: (page) => widget.ask({..._narrowed}, page),
        line: (_) => const SizedBox.shrink(),
        row: (_) => const SizedBox.shrink(),
        empty: _narrowed.isEmpty && !widget.isNarrowed
            ? Tile(
                rank: Rank.lead,
                child: Blank(
                  title: widget.none,
                  // Whoever sees only a part of it is told so here as well.
                  body: [
                    for (final one in widget.cautions?.call(meta) ?? const <Caution>[]) one.title,
                  ].join(' ').ifAny,
                  // In the middle, under its sentence.
                  act: switch (widget.first?.call(meta)) {
                    final act? => IntrinsicWidth(child: act),
                    _ => null,
                  },
                ),
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _line(choices, answer, 0),
                  Blank(
                    title: academySay(Strings.of(context), 'nothingFits'),
                    sign: Signs.search,
                    // Another one can be begun whatever the list is narrowed to.
                    act: switch (widget.first?.call(meta)) {
                      final act? => IntrinsicWidth(child: act),
                      _ => null,
                    },
                  ),
                ],
              ),
        together: (rows) => widget.draw(context, rows, (
          choices: choices,
          meta: meta,
          line: (above) => _line(choices, answer, rows.length, above: above),
        )),
      );
    },
  );
}

/// What leads such a list and what waits: gripping into each other where there is room for it.
class LedPair extends StatelessWidget {
  const LedPair({super.key, required this.above, required this.below, this.isBeside = false});

  /// In a wide window they stand beside each other, on a page that has two columns (`WorkforcePage(hasSides: true)`).
  final bool isBeside;

  final Widget Function(Cuts? grip) above;
  final Widget Function(Cuts? grip) below;

  @override
  Widget build(BuildContext context) => isBeside && MediaQuery.sizeOf(context).width >= Sides.window
      ? Sides([above(null), Aside(below(null))])
      : Gripping.isFor(context)
      ? Gripping(above: above, below: below)
      : Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [above(null), below(null)],
        );
}

/// The foot of the upper piece keeps half of its width where the next one grips into it.
class InFoot extends StatelessWidget {
  const InFoot(this.grip, {super.key, required this.child});

  final Cuts? grip;
  final Widget child;

  @override
  Widget build(BuildContext context) => FractionallySizedBox(
    widthFactor: grip == null ? 1 : 0.46,
    alignment: AlignmentDirectional.centerStart,
    // As high as the head that grips into it, so that nothing drawn over the foot is cut by it.
    child: ConstrainedBox(
      constraints: BoxConstraints(minHeight: grip == null ? 0 : 52),
      child: child,
    ),
  );
}
