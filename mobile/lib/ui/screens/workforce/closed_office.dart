/// Why no page of the center stands here: it is off, no office is theirs, a link names one that is not, a
/// company has none yet, or it is off, held in part or not permitted. And what it means that an office rests.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/papers.dart' show Urgency;
import '../../../state/app_state.dart';
import '../../../state/workforce_view.dart';
import '../../widgets/choice_menu.dart' show legalEntityName;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import '../legal/act_sheet.dart' show NoteBox;
import '../legal/paper_pieces.dart' show LinkText;
import 'workforce_links.dart';

enum WhyClosed {
  off(LoadState.off, isTurned: true),
  none(LoadState.empty),
  stranger(LoadState.forbidden),
  unopened(LoadState.empty, isTurned: true),
  offHere(LoadState.off, isTurned: true),
  part(LoadState.forbidden),
  refused(LoadState.forbidden);

  const WhyClosed(this.state, {this.isTurned = false});

  final LoadState state;

  /// Whoever administers the center can change it, in its settings.
  final bool isTurned;
}

/// Why the office in view is closed to its reader, or null where its pages stand open. A page of theirs
/// over all their offices asks only that there is one.
WhyClosed? whyClosed(WorkforceView view, Map<String, dynamic>? office, {bool ofAnOffice = true}) {
  if (!view.isOn) return WhyClosed.off;
  if (view.offices.isEmpty) return WhyClosed.none;
  if (!ofAnOffice) return null;
  if (view.wasRefused || office == null) return WhyClosed.stranger;

  return switch (office) {
    {'why': 'part_of_the_books'} => WhyClosed.part,
    {'why': final String why} when why != 'off' => WhyClosed.refused,
    {'id': null} || {'state': 'none'} => WhyClosed.unopened,
    _ => view.isOpenFor(office) ? null : WhyClosed.offHere,
  };
}

class ClosedOffice extends StatelessWidget {
  const ClosedOffice(this.why, {super.key, this.office, required this.auth, required this.filters});

  final WhyClosed why;
  final Map<String, dynamic>? office;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) =>
        strings('workforce.shell.closed.$key', args);
    final toSettings = why.isTurned
        ? workforceLink(context, '/workforce/settings', auth: auth, filters: filters)
        : null;
    final called = {'office': office == null ? '' : isolated(legalEntityName(strings, office!))};

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 28),
      child: Column(
        spacing: 16,
        children: [
          StateBlock(
            state: why.state,
            title: t('${why.name}Title', called),
            body: t('${why.name}${why.isTurned && toSettings == null ? 'Ask' : 'Body'}'),
          ),
          if (toSettings case final open?)
            OutlinedButton(onPressed: open, child: Text(t('toSettings'))),
          if (why == WhyClosed.stranger)
            OutlinedButton(onPressed: filters.workforce.forgetNamed, child: Text(t('toOwn'))),
        ],
      ),
    );
  }
}

/// The office in view is paused or was stopped: what that means for whoever reads it, why, and where it is
/// lifted.
class HeldNote extends StatelessWidget {
  const HeldNote(this.office, {super.key, required this.auth, required this.filters});

  final Map<String, dynamic> office;
  final AuthController auth;
  final FiltersController filters;

  static bool isHeld(Map<String, dynamic> office) =>
      const {'paused', 'stopped'}.contains(office['state']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Emergency control where it is theirs. The settings of this app lift a pause and a stop as well.
    final emergency = workforceLink(context, '/workforce/emergency', auth: auth, filters: filters);
    final way =
        emergency ??
        (listOfActs(office).contains('lift')
            ? workforceLink(context, '/workforce/settings', auth: auth, filters: filters)
            : null);

    return NoteBox(
      tone: office['state'] == 'stopped' ? Urgency.danger : Urgency.warning,
      lines: [
        '${strings('workforce.shell.held.${office['state']}Name')}. ${strings('workforce.shell.held.${office['state']}')}',
        if (office['state_reason'] case final String why) isolated(why),
      ],
      action: way == null
          ? null
          : LinkText(
              strings(
                emergency != null
                    ? 'workforce.shell.held.way'
                    : 'workforce.shell.closed.toSettings',
              ),
              onTap: way,
            ),
    );
  }
}

/// What the server says somebody may do about [record].
Set<String> listOfActs(Map<String, dynamic> record) => {
  for (final one in (record['may'] as List?) ?? const []) '$one',
};
