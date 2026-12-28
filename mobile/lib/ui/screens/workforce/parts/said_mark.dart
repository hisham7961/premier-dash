/// A state that is told as [StateMark] tells one, in words the shared list has not: those of the server, or of
/// a hold and a lent permission. Never by colour alone.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../kit/signs.dart';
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
      style: theme?.copyWith(color: tone, fontWeight: FontWeight.w500),
    );
  }
}

const _signs = <String, Map<String, (Signal, IconData)>>{
  // What was asked to rest does not rest yet, and never looks as if it did.
  'hold': {
    'stopping': (Signal.warning, Signs.hourglass),
    'rests': (Signal.danger, Signs.pause),
    'lifted': (Signal.positive, Signs.play),
  },
  'grant': {
    'asked': (Signal.warning, Signs.clock),
    'in_force': (Signal.positive, Signs.check),
    'refused': (Signal.danger, Signs.close),
    'withdrawn': (Signal.none, Signs.close),
    'taken_back': (Signal.none, Signs.close),
    'ran_out': (Signal.none, Signs.clock),
  },
};

/// The state of a hold or of a lent permission.
SaidMark markOf(Strings strings, String of, Object? state) {
  final (signal, icon) = _signs[of]![state] ?? (Signal.none, Signs.remove);

  return SaidMark(
    strings.or('workforce.parts.states.$of.$state', strings('workforce.parts.states.$of.unknown')),
    signal,
    icon,
  );
}
