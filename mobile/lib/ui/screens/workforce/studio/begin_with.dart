/// The first question of taking somebody in: out of a role of the catalogue, a template of the office, like
/// somebody here, a shared employee, or nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../kit/kit.dart' hide Choice, FormStep;
import '../academy/academy_words.dart' show Quiet;
import '../parts/few_rows.dart';
import '../parts/questions.dart' show AskHead;

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../parts/who.dart';
import '../skills/skill_words.dart' show saysAll;
import 'step_asks.dart';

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
      builder: (context, all) => all.isEmpty
          ? Tile(
              child: Blank(title: word(none), sign: Signs.people),
            )
          : PanelOfFew(rows: [for (final one in all) row(one)], few: 8),
    );
    Widget who(Json one, String key) => EntryRow(
      name: ownWords(strings, one) ?? '',
      about: ownWords(strings, one, 'title'),
      lead: WhoFace(Somebody.from({...one, 'being': 'ai'})!, size: 44, isMarked: false),
      goesOn: true,
      onTap: () => widget.onChosen({key: idOf(one['id'])}),
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        AskHead(
          word('whomToBegin'),
          at: 0,
          of: 3,
          where: word('of', {'n': 1}),
          made: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              for (final way in _ways)
                _Way(
                  word('ways.$way'),
                  word('why.$way'),
                  isChosen: way == _way,
                  onTap: () => setState(() => _way = way),
                ),
            ],
          ),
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
            (one) => EntryRow(
              name: ownWords(strings, one, 'title') ?? '',
              about: ownWords(strings, one, 'about') ?? ownWords(strings, one['role']),
              goesOn: true,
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
          _ => Act(
            word('beginBlank'),
            kind: ActKind.bone,
            isWide: true,
            onPressed: () => widget.onChosen(const {}),
          ),
        },
        Quiet(word('subtitle')),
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

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        FindField(says: word('find'), onChanged: (words) => setState(() => _words = words)),
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: ScopePick(
            label: word('department'),
            value: _department == null
                ? word('everyDepartment')
                : ownWords(strings, departments[_department]) ?? _department!,
            onTap: () => _choose(departments),
            onClear: _department == null ? null : () => setState(() => _department = null),
          ),
        ),
        if (refusals.isNotEmpty) RefusalNote(refusals),
        if (sorted.isEmpty)
          Tile(child: Quiet(word('noneFound')))
        else
          PanelOfFew(
            // Another search begins at its first rows again.
            key: ValueKey((_department, _words)),
            rows: [for (final one in sorted) _role(context, one)],
            few: 12,
          ),
      ],
    );
  }

  Future<void> _choose(Map<String, Object?> departments) async {
    final strings = Strings.of(context);
    // Nothing written is every one of them: a sheet that is put away answers nothing.
    final chosen = await openSheet<String>(
      context,
      title: studioSay(strings, 'roles.department'),
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (key, name) in [
            ('', studioSay(strings, 'roles.everyDepartment')),
            for (final MapEntry(:key, :value) in departments.entries)
              (key, ownWords(strings, value) ?? key),
          ])
            ChoiceRow(
              name,
              isChosen: key == (_department ?? ''),
              onTap: () => Navigator.pop(context, key),
            ),
        ],
      ),
    );
    if (chosen != null && mounted) setState(() => _department = chosen == '' ? null : chosen);
  }

  Widget _role(BuildContext context, Json role) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'roles.$key', args);
    final here = mapOf(role['here']);
    final lacks = [
      for (final one in rowsOf(here['needs']))
        if (one['there'] == false) one,
    ];
    final skills = mapOf(here['skills']);
    final (ready, all) = (skills['ready'] as num? ?? 0, skills['of'] as num? ?? 0);
    final inWay = [
      if (here['fits'] == false) word('madeForOther'),
      if (lacks.isNotEmpty) word('lacks', {'what': listed(context, lacks)}),
      if (ready < all)
        strings.plural('workforce.studio.roles.skills', all.toInt(), {'ready': ready}),
    ];
    final has = role['for_one_person'] != true && listOf(role['employees']).isNotEmpty;

    return EntryRow(
      lead: WhoFace(
        Somebody.from({...mapOf(role['usual']), 'being': 'ai'})!,
        size: 44,
        isMarked: false,
      ),
      name: ownWords(strings, role, 'title') ?? '',
      about: ownWords(strings, role, 'about'),
      beneath: inWay.isEmpty && !has
          ? null
          : Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (has) Quiet(word('has', {'who': listed(context, role['employees'])})),
                for (final line in inWay)
                  Text(
                    line,
                    style: context.type.bodySmall?.copyWith(color: context.hues.amber.ink),
                  ),
              ],
            ),
      goesOn: true,
      onTap: busy ? null : () => act(() => widget.onChosen(role)),
    );
  }
}

/// One way to begin: its name, and under the chosen one what it brings along.
class _Way extends StatelessWidget {
  const _Way(this.name, this.why, {required this.isChosen, required this.onTap});

  final String name;
  final String why;
  final bool isChosen;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final lime = context.hues.lime;

    return Semantics(
      inMutuallyExclusiveGroup: true,
      checked: isChosen,
      child: Material(
        color: isChosen ? lime.hue : Colors.transparent,
        borderRadius: BorderRadius.circular(Corner.inner),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(Corner.inner),
          child: Container(
            constraints: const BoxConstraints(minHeight: 48),
            alignment: AlignmentDirectional.centerStart,
            padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.three),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  name,
                  style: context.type.titleMedium?.copyWith(color: isChosen ? lime.on : null),
                ),
                if (isChosen)
                  ProseText(why, style: context.type.bodyMedium?.copyWith(color: lime.on)),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
