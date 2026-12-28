/// The first question of taking somebody in: out of a role of the catalogue, a template of the office, like
/// somebody here, a shared employee, or nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/searched_list.dart' show SearchField;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../parts/asking.dart' show QuietLine;
import '../parts/who.dart';
import '../skills/skill_words.dart' show saysAll;
import 'step_asks.dart';
import 'studio_parts.dart' show WhoRow;

class BeginWith extends StatefulWidget {
  const BeginWith(this.studio, {super.key, required this.onChosen});

  final StudioRepository studio;

  /// Told what the beginning is asked with.
  final ValueChanged<Json> onChosen;

  @override
  State<BeginWith> createState() => _BeginWithState();
}

class _BeginWithState extends State<BeginWith> {
  static const _ways = ['role', 'template', 'copy', 'shared', 'own'];
  var _way = 'role';

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'new.$key', args);
    Widget listOf(
      Future<List<Json>> Function() load,
      Widget Function(Json one) row, {
      required String none,
    }) => AsyncSection<List<Json>>(
      key: ValueKey(_way),
      load: load,
      rows: 5,
      panel: true,
      builder: (context, all) => RowsCard(
        title: word('ways.$_way'),
        note: word('why.$_way'),
        empty: word(none),
        rows: [for (final one in all) row(one)],
      ),
    );
    Widget who(Json one, String key) =>
        WhoRow({...one, 'being': 'ai'}, onTap: () => widget.onChosen({key: idOf(one['id'])}));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 4,
          children: [
            QuietLine('${word('of', {'n': 1})}. ${word('subtitle')}'),
            Semantics(
              header: true,
              child: Text(word('whomToBegin'), style: Theme.of(context).textTheme.headlineSmall),
            ),
          ],
        ),
        CenterTabs(
          tabs: [for (final way in _ways) (way, word('ways.$way'))],
          value: _way,
          onChanged: (way) => setState(() => _way = way),
        ),
        switch (_way) {
          'role' => AsyncSection<List<Json>>(
            key: const ValueKey('role'),
            load: widget.studio.roles,
            rows: 8,
            panel: true,
            builder: (context, roles) => _Roles(roles, onChosen: _role),
          ),
          'template' => listOf(
            widget.studio.templates,
            (one) => RowTile(
              title: ownWords(strings, one, 'title') ?? '',
              lines: [ownWords(strings, one, 'about') ?? ownWords(strings, one['role'])],
              onTap: () => widget.onChosen({'template_id': idOf(one['id'])}),
            ),
            none: 'noTemplates',
          ),
          'copy' => listOf(
            // An assistant belongs to one person, and is no pattern for another.
            () async => [
              for (final one in await widget.studio.employees())
                if (one['kind'] != 'personal') one,
            ],
            (one) => who(one, 'copy_of_deployment_id'),
            none: 'nobodyYet',
          ),
          'shared' => listOf(
            widget.studio.pool,
            (one) => who(one, 'shared_employee_id'),
            none: 'nobodyShared',
          ),
          _ => SectionCard(
            title: word('ways.own'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                ProseText(word('why.own')),
                FilledButton(
                  onPressed: () => widget.onChosen(const {}),
                  child: Text(word('beginBlank')),
                ),
              ],
            ),
          ),
        },
      ],
    );
  }

  /// A role made for one person asks whose assistant it is to be.
  Future<void> _role(Json role) async {
    final from = <String, dynamic>{'role': role['key']};
    if (role['for_one_person'] != true) return widget.onChosen(from);
    final strings = Strings.of(context);
    final people = await widget.studio.people();
    if (!mounted) return;
    final whose = await showSheet<int>(
      context,
      FormSheet(
        title: studioSay(strings, 'new.whose'),
        body: studioSay(strings, 'new.whoseBody'),
        action: studioSay(strings, 'new.goOn'),
        asks: (_) => [
          FormAsk.choice('who', studioSay(strings, 'new.whom'), [
            for (final one in people)
              ('${one['id']}', isolated(ownWords(strings, one) ?? ''), null),
          ], required: true),
        ],
        send: (answers) async => idOf(answers['who']),
      ),
    );
    if (whose != null && mounted) widget.onChosen({...from, 'for_user_id': whose});
  }
}

/// The roles as they stand here. Those made for what the company does come first, and what one lacks stands
/// under its name before it is chosen.
class _Roles extends StatefulWidget {
  const _Roles(this.roles, {required this.onChosen});

  final List<Json> roles;
  final Future<void> Function(Json role) onChosen;

  @override
  State<_Roles> createState() => _RolesState();
}

class _RolesState extends State<_Roles> with Acts {
  var _words = '';
  String? _department;

  /// One that fits and nobody has comes before one that is here already, and one made for something else
  /// comes last.
  static int _weight(Json role) {
    final here = mapOf(role['here']);

    return (here['fits'] == false
            ? 4
            : here['there'] == false
            ? 2
            : 0) +
        (listOf(role['employees']).isEmpty ? 0 : 1);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, 'roles.$key');
    final departments = {
      for (final one in widget.roles) '${mapOf(one['department'])['key']}': one['department'],
    };
    final found = [
      for (final one in widget.roles)
        if (_department == null || mapOf(one['department'])['key'] == _department)
          if (saysAll(_words, [
            one['title'],
            one['title_ar'],
            one['about'],
            one['about_ar'],
            mapOf(one['department'])['name'],
            mapOf(one['department'])['name_ar'],
          ]))
            one,
    ];
    final sorted = [
      for (final weight in const [0, 1, 2, 3, 4, 5])
        for (final one in found)
          if (_weight(one) == weight) one,
    ];

    return RowsCard(
      // Another search begins at its first rows again.
      key: ValueKey(_department),
      title: studioSay(strings, 'new.ways.role'),
      note: studioSay(strings, 'new.why.role'),
      most: 12,
      empty: word('noneFound'),
      head: [
        Padding(
          padding: const EdgeInsets.only(top: 4, bottom: 12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: 12,
            children: [
              SearchField(
                label: word('find'),
                hint: '',
                value: _words,
                onChanged: (words) => setState(() => _words = words),
              ),
              ChoiceField(
                label: word('department'),
                value: _department,
                choices: [
                  for (final MapEntry(:key, :value) in departments.entries)
                    (key, ownWords(strings, value) ?? key, null),
                ],
                onChanged: (key) => setState(() => _department = key),
              ),
              if (refusals.isNotEmpty) RefusalNote(refusals),
            ],
          ),
        ),
      ],
      rows: [for (final one in sorted) _role(context, one)],
    );
  }

  Widget _role(BuildContext context, Json role) {
    final strings = Strings.of(context);
    final theme = Theme.of(context).textTheme;
    final warning = theme.bodySmall?.copyWith(color: PremierColors.of(context).warning);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'roles.$key', args);
    final here = mapOf(role['here']);
    final lacks = [
      for (final one in rowsOf(here['needs']))
        if (one['there'] == false) one,
    ];
    final skills = mapOf(here['skills']);
    final (ready, all) = (skills['ready'] as num? ?? 0, skills['of'] as num? ?? 0);

    return InkWell(
      onTap: busy ? null : () => act(() => widget.onChosen(role)),
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: 12,
          children: [
            WhoFace(Somebody.from({...mapOf(role['usual']), 'being': 'ai'})!, size: 44),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 3,
                children: [
                  Text(ownWords(strings, role, 'title') ?? '', style: theme.titleMedium),
                  ProseText(ownWords(strings, role, 'about') ?? ''),
                  if (role['for_one_person'] != true && listOf(role['employees']).isNotEmpty)
                    ProseText(
                      word('has', {'who': listed(context, role['employees'])}),
                      style: theme.bodySmall,
                    ),
                  if (here['fits'] == false) ProseText(word('madeForOther'), style: warning),
                  if (lacks.isNotEmpty)
                    ProseText(word('lacks', {'what': listed(context, lacks)}), style: warning),
                  if (ready < all)
                    ProseText(
                      strings.plural('workforce.studio.roles.skills', all.toInt(), {
                        'ready': ready,
                      }),
                      style: warning,
                    ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
