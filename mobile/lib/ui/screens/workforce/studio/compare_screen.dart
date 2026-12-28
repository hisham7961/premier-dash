/// What a version changes beside another one, which of it has to be tested and approved anew, and what happened to
/// the employee so far.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../legal/act_sheet.dart' show ChoiceField;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart';
import '../../../widgets/primitives.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../people/history_part.dart';
import '../workforce_links.dart';
import '../workforce_page.dart';
import 'step_asks.dart';
import 'studio_parts.dart';

class CompareScreen extends StatefulWidget {
  const CompareScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.version,
  });

  final AuthController auth;
  final FiltersController filters;
  final int version;

  @override
  State<CompareScreen> createState() => _CompareScreenState();
}

class _CompareScreenState extends State<CompareScreen> {
  /// The number of the other version. Nothing chosen is the one in force, or the one before.
  int? _beside;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.compare',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        RecordSection(
          key: ValueKey(_beside),
          load: () async {
            final told = await studio.compare(widget.version, beside: _beside);

            return {...told, 'all': await studio.versions(idOf(mapOf(told['employee'])['id']))};
          },
          missing: studioSay(strings, 'build.notThere'),
          builder: (context, told) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              ..._told(context, told),
              HistoryPart(
                desk: subject.desk,
                deployment: idOf(mapOf(told['employee'])['id']),
                tap: (link) =>
                    workforceLink(context, link, auth: widget.auth, filters: widget.filters),
              ),
            ],
          ),
        ),
      ];
    },
  );

  List<Widget> _told(BuildContext context, Json told) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) =>
        studioSay(strings, 'compare.$key', args);
    final (version, other) = (mapOf(told['version']), mapOrNull(told['with']));
    final changes = rowsOf(told['changes']);
    final others = [
      for (final one in rowsOf(told['all']))
        if (one['id'] != version['id']) one,
    ];
    String? by(Json one, String key, String who, String at) => one[who] == null
        ? null
        : word(key, {
            'name': isolated(ownWords(strings, one[who]) ?? ''),
            'when': dayOf(context, one[at]),
          });

    return [
      RowsCard(
        title: word('of', {'name': isolated(ownWords(strings, told['employee']) ?? '')}),
        rows: [
          for (final one in [?other, version])
            RowTile(
              title: word('version', {'n': one['number']}),
              lines: [
                by(one, 'madeBy', 'made_by', 'made_at'),
                by(one, 'approvedBy', 'approved_by', 'approved_at'),
              ],
              children: [StateMark(StateOf.version, one['state'])],
            ),
        ],
        foot: [
          if (others.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 8, bottom: 4),
              child: ChoiceField(
                label: word('beside'),
                hint: word('usual'),
                value: _beside?.toString(),
                choices: [
                  for (final one in others)
                    (
                      '${one['number']}',
                      word('one', {
                        'n': one['number'],
                        'state': stateWord(strings, StateOf.version, one['state']),
                      }),
                      null,
                    ),
                ],
                onChanged: (n) => setState(() => _beside = n == null ? null : int.parse(n)),
              ),
            ),
        ],
      ),
      linesCard(
        other == null
            ? word('first')
            : word('changes', {'n': version['number'], 'with': other['number']}),
        [if (changes.isNotEmpty) VersionChanges(changes, isFirst: other == null)],
        subtitle: word(
          other == null
              ? 'firstNote'
              : changes.isEmpty
              ? 'same'
              : told['material'] == true
              ? 'material'
              : 'light',
        ),
      ),
    ];
  }
}
