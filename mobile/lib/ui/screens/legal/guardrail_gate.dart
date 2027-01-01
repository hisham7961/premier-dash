/// What a guardrail answers, set at the gate: one operation with why it came as far as it did, and all of them beside
/// each other.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/guardrails.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'guardrail_pieces.dart';
import 'guardrail_why.dart';
import 'law_pieces.dart' show IfAny;

/// Where an outcome, or what a policy does, stands at the gate. What was released went through in the end.
AtGate atGateOf(Object? code) => switch (code) {
  'block' || 'blocked' => AtGate.ends,
  'hold' || 'held' => AtGate.waits,
  'warn' || 'warned' => AtGate.marked,
  _ => AtGate.passes,
};

/// The state of a policy as news. One that is in force, and one that is over, are plain words.
News newsOfPolicy(Object? state) => switch (state) {
  'cannot_run' => News.critical,
  'waiting_for_approval' || 'approved_not_in_force' => News.signal,
  _ => News.calm,
};

/// One operation, or one policy, at its gate: what it comes to in one word, the drawing, and why.
class AtTheGate extends StatelessWidget {
  const AtTheGate({
    super.key,
    required this.name,
    this.about,
    required this.at,
    required this.says,
    this.because = const [],
    this.isTried = false,
    this.isPlan = false,
    this.grip,
  });

  final String name;
  final String? about;
  final AtGate at;

  /// What it comes to, in the server's word.
  final String says;

  /// Why, and what puts it right.
  final List<String?> because;
  final bool isTried;
  final bool isPlan;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    title: name,
    about: about?.ifAny,
    rank: Rank.lead,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Text(says, style: FigureSize.high.words(context)),
          Gate(at, isTried: isTried, isPlan: isPlan),
          for (final (index, words) in because.nonNulls.where((one) => one.isNotEmpty).indexed)
            ProseText(
              words,
              style: index == 0
                  ? context.type.bodyMedium
                  : context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
          if (grip != null) const SizedBox(height: Space.seven),
        ],
      ),
    ),
  );
}

/// Every operation at one gate: a line for each outcome, with the operations that would meet it under its word, and
/// whoever waits now as beads before the post. A line opens on its operations, and each of them on why; the line of one
/// operation alone opens on why at once.
class AllAtTheGate extends StatelessWidget {
  const AllAtTheGate(
    this.desk,
    this.words,
    this.operations, {
    super.key,
    required this.entity,
    this.waiting = const [],
  });

  final GuardrailDesk desk;
  final GuardrailWords words;
  final List<Json> operations;
  final Json entity;

  /// What waits now for this entity.
  final List<Json> waiting;

  /// Whether an answer has a ground worth reading: a policy, or what the platform says of its own accord.
  static bool speaks(Json answer) => answer['policy'] != null || answer['effect'] != 'proceeded';

  @override
  Widget build(BuildContext context) {
    // An operation has an answer for each group of companies a policy treats differently.
    final answers = [
      for (final one in operations)
        for (final answer in rowsOf(one['answers'])) (operation: one, answer: answer),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final effect in const ['held', 'blocked', 'warned', 'released', 'proceeded'])
          if ([
                for (final one in answers)
                  if (one.answer['effect'] == effect) one,
              ]
              case final met when met.isNotEmpty)
            _Lane(this, effect, met),
      ],
    );
  }
}

class _Lane extends StatefulWidget {
  const _Lane(this.all, this.effect, this.met);

  final AllAtTheGate all;
  final String effect;
  final List<({Json operation, Json answer})> met;

  @override
  State<_Lane> createState() => _LaneState();
}

class _LaneState extends State<_Lane> {
  bool _isOpen = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final AllAtTheGate(:words, :waiting) = widget.all;
    final at = atGateOf(widget.effect);
    final policies = {
      for (final one in widget.met)
        switch (mapOrNull(one.answer['policy'])) {
          final policy? => named(policyTitle(strings, policy)),
          null => strings('legal.guardrail.noPolicy'),
        },
    };
    final only = widget.met.length == 1 ? widget.met.single : null;
    final press = only == null
        ? () => setState(() => _isOpen = !_isOpen)
        : AllAtTheGate.speaks(only.answer)
        ? () => _open(only)
        : null;
    final names = {
      for (final one in widget.met) words.operation(strings, one.operation['operation']),
    };
    final queue = [
      for (final hold in waiting)
        if (at.isStopped &&
            widget.met.any((one) => one.operation['operation'] == hold['operation']))
          hold,
    ].length;

    return Unfold(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        mainAxisSize: MainAxisSize.min,
        children: [
          Semantics(
            button: press != null,
            expanded: only == null ? _isOpen : null,
            child: InkWell(
              borderRadius: BorderRadius.circular(Corner.inner),
              onTap: press,
              child: GateLane(
                at,
                count: queue,
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.three),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    spacing: Space.one,
                    children: [
                      Row(
                        spacing: Space.one,
                        children: [
                          Flexible(
                            child: Text(
                              words.word(strings, 'would', widget.effect),
                              style: context.type.titleSmall,
                            ),
                          ),
                          if (press != null)
                            Icon(
                              only != null
                                  ? Signs.onward
                                  : _isOpen
                                  ? Signs.up
                                  : Signs.down,
                              size: 16,
                              color: context.shades.text3,
                            ),
                        ],
                      ),
                      Text(
                        together(strings, names.toList()),
                        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                      ),
                      // The policy they all meet; several stand with their operations.
                      if (policies.length == 1)
                        Text(
                          policies.single,
                          style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ),
          if (_isOpen)
            GateLane(
              null,
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in widget.met)
                    _operation(context, strings, one, isPolicySaid: policies.length == 1),
                ],
              ),
            ),
        ],
      ),
    );
  }

  void _open(({Json operation, Json answer}) one) {
    final AllAtTheGate(:desk, :words, :entity) = widget.all;
    openPage<void>(
      context,
      WhyScreen(
        desk: desk,
        words: words,
        operation: '${one.operation['operation']}',
        answer: one.answer,
        entity: entity,
        decided: one.operation['decided'],
      ),
    );
  }

  /// [isPolicySaid]: every one of them meets the same policy, which stands over them.
  Widget _operation(
    BuildContext context,
    Strings strings,
    ({Json operation, Json answer}) one, {
    required bool isPolicySaid,
  }) {
    final policy = mapOrNull(one.answer['policy']);
    final speaks = AllAtTheGate.speaks(one.answer);

    return EntryRow(
      name: widget.all.words.operation(strings, one.operation['operation']),
      about: together(strings, [
        if (listOf(one.operation['answers']).length > 1)
          namesOf(context, rowsOf(one.answer['companies'])),
        if (!isPolicySaid)
          policy == null
              ? strings('legal.guardrail.noPolicy')
              : named(policyTitle(strings, policy)),
      ]),
      goesOn: speaks,
      onTap: speaks ? () => _open(one) : null,
    );
  }
}
