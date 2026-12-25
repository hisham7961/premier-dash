/// A state that is told as [StateMark] tells one, in words the shared list has not: those of the server, or of
/// a hold and a lent permission. Never by colour alone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart' show signalColor;

class SaidMark extends StatelessWidget {
  const SaidMark(this.words, this.signal, this.icon, {super.key});

  final String words;
  final Signal signal;
  final IconData icon;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context).textTheme.bodySmall;
    final tone = signalColor(context, signal) ?? theme?.color;

    return Text.rich(
      TextSpan(
        children: [
          WidgetSpan(
            alignment: PlaceholderAlignment.middle,
            child: Padding(
              padding: const EdgeInsetsDirectional.only(end: 4),
              child: UprightIcon(icon, size: 16, color: tone),
            ),
          ),
          TextSpan(text: words),
        ],
      ),
      style: theme?.copyWith(color: tone, fontWeight: FontWeight.w700),
    );
  }
}

const _signs = <String, Map<String, (Signal, IconData)>>{
  // What was asked to rest does not rest yet, and never looks as if it did.
  'hold': {
    'stopping': (Signal.warning, Icons.hourglass_bottom_rounded),
    'rests': (Signal.danger, Icons.pause_rounded),
    'lifted': (Signal.positive, Icons.play_arrow_rounded),
  },
  'grant': {
    'asked': (Signal.warning, Icons.schedule_rounded),
    'in_force': (Signal.positive, Icons.check_rounded),
    'refused': (Signal.danger, Icons.close_rounded),
    'withdrawn': (Signal.none, Icons.close_rounded),
    'taken_back': (Signal.none, Icons.close_rounded),
    'ran_out': (Signal.none, Icons.schedule_rounded),
  },
};

/// The state of a hold or of a lent permission.
SaidMark markOf(Strings strings, String of, Object? state) {
  final (signal, icon) = _signs[of]![state] ?? (Signal.none, Icons.remove_rounded);

  return SaidMark(
    strings.or('workforce.parts.states.$of.$state', strings('workforce.parts.states.$of.unknown')),
    signal,
    icon,
  );
}
