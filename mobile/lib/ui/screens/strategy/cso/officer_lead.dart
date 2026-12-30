/// How the adviser stands, over what it did: its last days as columns, each piece of work one light in the hue of how
/// it ended. A day is chosen with the finger, says what lies in it, and opens.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../ui/screens/strategy/parts/said.dart' show shareOf;
import '../../../kit/kit.dart';
import '../parts/told.dart';
import 'officer_words.dart';

/// What succeeded, what did not or only in part, what asks, what runs. The rest came to nothing and is an outline.
HueStep? hueOfWork(Object? state, Spectrum hues) => switch (state) {
  'waits_for_a_yes' => hues.lime,
  'done' => hues.teal,
  'partly' || 'failed' || 'refused' => hues.coral,
  'at_work' => hues.sky,
  _ => null,
};

/// The days it worked, the oldest first as time runs, and the last of them chosen.
class DaysOfWork extends StatefulWidget {
  const DaysOfWork(this.days, {super.key, required this.desk});

  /// As the server gives them: the last day first.
  final List<Json> days;
  final OfficerDesk desk;

  @override
  State<DaysOfWork> createState() => _DaysOfWorkState();
}

class _DaysOfWorkState extends State<DaysOfWork> {
  Object? _chosen;

  static const _high = 104.0;

  @override
  Widget build(BuildContext context) {
    final days = widget.days;
    final chosen = days.firstWhere((day) => day['id'] == _chosen, orElse: () => days.first);
    int many(Json day) => _statesOf(day).fold(0, (sum, state) => sum + _count(day, state));
    final most = days.fold(1, (most, day) => many(day) > most ? many(day) : most);
    final step = (_high / most).clamp(3.0, 11.0);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Directionality(
          textDirection: TextDirection.ltr,
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              for (final day in days.reversed)
                Expanded(
                  child: _Day(
                    day,
                    step: step,
                    isChosen: identical(day, chosen),
                    onTap: () => setState(() => _chosen = day['id']),
                  ),
                ),
            ],
          ),
        ),
        _Told(chosen, onOpen: widget.desk.opens(context, 'run=${chosen['id']}')),
      ],
    );
  }
}

int _count(Json day, String state) => shareOf(mapOf(day['steps_by_state'])[state])?.toInt() ?? 0;

Iterable<String> _statesOf(Json day) => workStates.where((state) => _count(day, state) > 0);

String _counted(BuildContext context, Json day, String state) =>
    told(context, 'days.counts.$state', {'n': countOf(context, _count(day, state))});

class _Day extends StatelessWidget {
  const _Day(this.day, {required this.step, required this.isChosen, required this.onTap});

  final Json day;
  final double step;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final on = DateTime.tryParse('${day['on_day']}');

    return Semantics(
      button: true,
      selected: isChosen,
      label: [
        dayOf(context, day['on_day']) ?? '',
        for (final state in _statesOf(day)) _counted(context, day, state),
      ].join(Strings.of(context).isArabic ? '، ' : ', '),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: Space.one, vertical: Space.two),
          constraints: const BoxConstraints(minHeight: 48),
          decoration: BoxDecoration(
            color: isChosen ? context.shades.line : null,
            borderRadius: BorderRadius.circular(Corner.inner),
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            mainAxisAlignment: MainAxisAlignment.end,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              for (final state in _statesOf(day))
                for (var one = 0; one < _count(day, state); one++)
                  Padding(
                    padding: EdgeInsets.only(bottom: step * 0.34),
                    child: _Light(state, high: step * 0.66),
                  ),
              const SizedBox(height: Space.one),
              FittedBox(
                fit: BoxFit.scaleDown,
                child: Text(
                  on == null ? '' : countOf(context, on.day),
                  style: context.type.bodySmall?.copyWith(
                    color: isChosen ? context.shades.text : null,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Light extends StatelessWidget {
  const _Light(this.state, {required this.high, this.wide});

  final String state;
  final double high;
  final double? wide;

  @override
  Widget build(BuildContext context) {
    final hue = hueOfWork(state, context.hues);

    return Container(
      height: high,
      width: wide,
      decoration: BoxDecoration(
        color: hue?.hue,
        border: hue == null ? Border.all(color: context.shades.text3) : null,
        borderRadius: BorderRadius.circular(high / 2),
      ),
    );
  }
}

/// The chosen day in words, each count with the light it stands for, and the way into it.
class _Told extends StatelessWidget {
  const _Told(this.day, {required this.onOpen});

  final Json day;
  final VoidCallback? onOpen;

  @override
  Widget build(BuildContext context) => InkWell(
    onTap: onOpen,
    borderRadius: BorderRadius.circular(Corner.inner),
    child: ConstrainedBox(
      constraints: const BoxConstraints(minHeight: 48),
      child: Row(
        spacing: Space.two,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              spacing: Space.one,
              children: [
                Text(dayOf(context, day['on_day']) ?? '', style: context.type.labelLarge),
                Wrap(
                  spacing: Space.three,
                  runSpacing: Space.one,
                  children: [
                    for (final state in _statesOf(day))
                      Row(
                        mainAxisSize: MainAxisSize.min,
                        spacing: Space.one,
                        children: [
                          _Light(state, high: Space.two, wide: Space.two),
                          Flexible(
                            child: Text(
                              _counted(context, day, state),
                              style: context.type.bodySmall,
                            ),
                          ),
                        ],
                      ),
                  ],
                ),
              ],
            ),
          ),
          if (onOpen != null) Icon(Signs.onward, size: 18, color: context.shades.text2),
        ],
      ),
    ),
  );
}
