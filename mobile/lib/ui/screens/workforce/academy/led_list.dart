/// A list of the academy that one of its own leads: what leads and what waits grip into each other, then the one line
/// with how many there are and the state they are narrowed to, then the others. Remarks and lessons are read this way.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/academy_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide Choice;
import '../../../widgets/states.dart';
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
  /// the line that belongs over the rows after what leads.
  final Widget Function(
    BuildContext context,
    List<Json> rows,
    ({Json choices, Json meta, Widget line}) about,
  )
  draw;

  /// Said where nothing was ever written, with the act that begins it.
  final String none;
  final Widget? Function(Json meta)? first;

  /// The state a link narrows it to.
  final String? start;

  /// It is narrowed by the page itself as well.
  final bool isNarrowed;

  /// What is to be known before the rows are read, and the press that answers it.
  final List<Caution> Function(Json meta)? cautions;
  final Widget? act;

  @override
  State<LedList> createState() => _LedListState();
}

class _LedListState extends State<LedList> {
  late String? _state = widget.start;

  /// The words to choose from do not change while the page is open.
  Json? _choices;

  Map<String, String> get _narrowed => {'state': ?_state};

  Future<(Json, Json)> _load() async {
    final choices = _choices ??= await widget.academy.choices();
    // A link can name something that is no state of this list.
    if (!rowsOf(choices[widget.states]).any((one) => one['key'] == _state)) _state = null;

    return (choices, await widget.ask(_narrowed, 1));
  }

  Future<void> _choose(Json choices) {
    final strings = Strings.of(context);

    return openSheet<void>(
      context,
      title: strings('workforce.academy.state'),
      builder: (sheet) => Choices<String>(
        choices: [
          ('', strings('legal.view.everything'), null),
          ...choicesOf(strings, choices[widget.states]),
        ],
        chosen: _state ?? '',
        onChoose: (value) {
          Navigator.of(sheet).pop();
          setState(() => _state = value.isEmpty ? null : value);
        },
      ),
    );
  }

  Widget _line(Json choices, Json answer, int shown) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final total = countIn(meta['total']);
    final name = strings('workforce.academy.state');
    final chosen = rowsOf(choices[widget.states]).where((one) => one['key'] == _state).firstOrNull;

    return RegisterLine(
      shown: shown,
      total: total,
      counts: total == 0 ? null : strings.plural('list.count', total),
      picks: [
        ScopePick(
          label: name,
          value: wordOf(strings, chosen) ?? name,
          onClear: chosen == null ? null : () => setState(() => _state = null),
          onTap: () => _choose(choices),
        ),
      ],
      cautions: widget.cautions?.call(meta) ?? const [],
      act: widget.act,
    );
  }

  @override
  Widget build(BuildContext context) => AsyncSection<(Json, Json)>(
    // Narrowed to another state it keeps what is here until the answer has come.
    beside: _state,
    load: _load,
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
        page: (page) => widget.ask(_narrowed, page),
        line: (_) => const SizedBox.shrink(),
        row: (_) => const SizedBox.shrink(),
        empty: _state == null && !widget.isNarrowed
            ? Tile(
                rank: Rank.lead,
                child: Blank(
                  title: widget.none,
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
                  Blank(title: academySay(Strings.of(context), 'nothingFits'), sign: Signs.search),
                ],
              ),
        together: (rows) => widget.draw(context, rows, (
          choices: choices,
          meta: meta,
          line: _line(choices, answer, rows.length),
        )),
      );
    },
  );
}

/// What leads such a list and what waits: gripping into each other where there is room for it.
class LedPair extends StatelessWidget {
  const LedPair({super.key, required this.above, required this.below});

  final Widget Function(Cuts? grip) above;
  final Widget Function(Cuts? grip) below;

  @override
  Widget build(BuildContext context) => Gripping.isFor(context)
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
