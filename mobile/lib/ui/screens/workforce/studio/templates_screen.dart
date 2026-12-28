/// The patterns an office wrote for itself to begin employees with. They keep what is done and how, and no
/// person, money or memory.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, openPage;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/listing.dart' show CenterTabs;
import '../../strategy/parts/record.dart';
import '../../strategy/parts/words.dart' show beside;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf;
import '../workforce_page.dart';
import 'step_asks.dart';
import 'steps.dart';
import 'studio_parts.dart';
import '../memory/memory_words.dart' show anywhere;

String _say(Strings strings, String key, [Map<String, Object?>? args]) =>
    studioSay(strings, 'templates.$key', args);

/// A title in one of the two languages, and what it is for.
List<FormAsk> _calledAsks(Strings strings, Json answers) {
  bool isBlank(String key) => '${answers[key] ?? ''}'.trim().isEmpty;

  return [
    ...bothAsks(
      strings,
      'title',
      _say(strings, 'title'),
      required: isBlank('title') && isBlank('title_ar'),
    ),
    ...bothAsks(strings, 'about', _say(strings, 'about'), lines: 2),
  ];
}

Json _called(Json answers) => {
  for (final part in const ['title', 'about']) ...{
    '${part}_en': answers[part],
    '${part}_ar': answers['${part}_ar'],
  },
};

class TemplatesScreen extends StatefulWidget {
  const TemplatesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<TemplatesScreen> createState() => _TemplatesScreenState();
}

class _TemplatesScreenState extends State<TemplatesScreen> {
  final _foot = FootActs();
  var _isClosed = false;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.templates',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);
      VoidCallback? to(String link) =>
          wayTo(context, link, auth: widget.auth, filters: widget.filters);

      return [
        QuietLine(_say(strings, 'subtitle')),
        CenterTabs(
          tabs: [
            for (final way in const ['open', 'closed']) (way, _say(strings, way)),
          ],
          value: _isClosed ? 'closed' : 'open',
          onChanged: (way) => setState(() => _isClosed = way == 'closed'),
        ),
        AsyncSection<(List<Json>, bool)>(
          key: ValueKey(_isClosed),
          load: () async {
            final (templates, now) = await (
              studio.templates(isClosed: _isClosed),
              studio.studio(),
            ).wait;

            return (templates, listOfActs(now).contains('begin'));
          },
          rows: 4,
          panel: true,
          builder: (context, read) => SaysItsActs(
            _foot,
            acts: [
              if (read.$2)
                _make(
                  strings,
                  studio,
                  onMade: (id) =>
                      to('/workforce/studio/templates/$id?office=${subject.desk.office}')?.call(),
                ),
            ],
            child: RowsCard(
              title: _say(strings, _isClosed ? 'closed' : 'open'),
              empty: _say(strings, _isClosed ? 'noneClosed' : 'none'),
              rows: [
                for (final one in read.$1)
                  RowTile(
                    title: ownWords(strings, one, 'title') ?? '',
                    lines: [
                      ownWords(strings, one, 'about'),
                      beside(strings, [
                        ownWords(strings, one['department']),
                        _say(strings, 'version', {'n': one['version']}),
                        _say(strings, 'changed', {'when': dayOf(context, one['changed_at'])}),
                      ]),
                    ],
                    onTap: to(
                      '/workforce/studio/templates/${one['id']}?office=${subject.desk.office}',
                    ),
                  ),
              ],
            ),
          ),
        ),
      ];
    },
  );

  /// It takes over the terms of what it is begun from: a role, somebody of this office, or nothing.
  PageAct _make(Strings strings, StudioRepository studio, {required ValueChanged<int> onMade}) {
    int? made;

    return askAct(
      _say(strings, 'make'),
      body: _say(strings, 'makeBody'),
      action: _say(strings, 'makeAct'),
      held: const {'from': 'role'},
      asks: () async {
        final (roles, all) = await (studio.roles(), studio.employees()).wait;
        final employees = [
          for (final one in all)
            if (one['kind'] != 'personal') one,
        ];

        return (answers) => [
          FormAsk.choice('from', _say(strings, 'from'), [
            for (final way in ['role', if (employees.isNotEmpty) 'employee', 'nothing'])
              (way, _say(strings, 'of.$way'), null),
          ], required: true),
          if (answers['from'] == 'role')
            FormAsk.choice('role', _say(strings, 'of.role'), [
              for (final one in roles)
                ('${one['key']}', ownWords(strings, one, 'title') ?? '', null),
            ], required: true),
          if (answers['from'] == 'employee')
            FormAsk.choice('employee', _say(strings, 'of.employee'), [
              for (final one in employees)
                (
                  '${one['id']}',
                  isolated(ownWords(strings, one) ?? ''),
                  ownWords(strings, one, 'title'),
                ),
            ], required: true),
          ..._calledAsks(strings, answers),
        ];
      },
      send: (answers) async {
        made = await studio.makeTemplate({
          if (answers['from'] == 'role') 'role': answers['role'],
          if (answers['from'] == 'employee') 'deployment_id': idOf(answers['employee']),
          ..._called(answers),
        });
      },
      done: _say(strings, 'isMade'),
      after: () {
        if (mounted && made != null) onMade(made!);
      },
    );
  }
}

/// A template in the steps an employee has, without a name, a place, people and money.
Future<InSteps> readTemplate(StudioRepository studio, int id, Strings strings) async {
  final told = await studio.template(id);
  final writes = listOfActs(told).contains('change');
  final words = await studio.words(writes: writes);
  final terms = mapOf(told['terms']);

  return (
    told: told,
    steps: [
      for (final step in rowsOf(words.choices['steps']))
        if (termsOfStep['${step['key']}'] case final held?)
          {
            ...step,
            if (step['key'] == 'where') ...{
              'name': _say(strings, 'madeFor'),
              'name_ar': _say(strings, 'madeFor'),
            },
            'terms': {for (final key in held) key: terms[key]},
          },
    ],
    office: StepOffice(
      // A pattern names no person: whoever begins with it says who.
      StudioWords(words.choices, skills: words.skills),
      termsOnly: true,
      withoutMoney: true,
      keepsInstructions: told['has_instructions'] == true && terms['instructions'] == null,
      named: mapOf(told['names']),
    ),
    writes: writes,
  );
}

class TemplateScreen extends StatefulWidget {
  const TemplateScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.template,
  });

  final AuthController auth;
  final FiltersController filters;
  final int template;

  @override
  State<TemplateScreen> createState() => _TemplateScreenState();
}

class _TemplateScreenState extends State<TemplateScreen> {
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.template',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        RecordSection(
          missing: _say(strings, 'notThere'),
          load: () async {
            final told = await studio.template(widget.template);
            final name = ownWords(strings, told, 'title');
            if (mounted && name != _name) setState(() => _name = name);

            return told;
          },
          builder: (context, told) => _template(context, studio, subject.desk.office!, told),
        ),
      ];
    },
  );

  Widget _template(BuildContext context, StudioRepository studio, int office, Json told) {
    final strings = Strings.of(context);
    final (may, id) = (listOfActs(told), widget.template);
    final begin = wayTo(
      context,
      '/workforce/studio/new?from=template:$id&office=$office',
      auth: widget.auth,
      filters: widget.filters,
    );
    final employees = rowsOf(told['employees']);

    return SaysItsActs(
      _foot,
      acts: [
        if (may.contains('begin') && begin != null)
          PageAct.taking(_say(strings, 'begin'), (_) async => begin()),
        if (may.contains('change')) _rename(strings, studio, told),
        for (final way in const ['close', 'reopen'])
          if (may.contains(way)) _turn(strings, studio, told, way),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (ownWords(strings, told, 'about') case final about?) ProseText(about),
          if (told['closed_at'] != null)
            QuietLine(_say(strings, 'isClosed', {'when': dayOf(context, told['closed_at'])}))
          else if (may.contains('change'))
            QuietLine(_say(strings, 'changeNote')),
          AsyncSection<InSteps>(
            load: () => readTemplate(studio, id, strings),
            title: studioSay(strings, 'build.steps'),
            rows: 8,
            panel: true,
            builder: (context, record) => StepsCard(
              record,
              onOpen: record.writes ? (key) => _step(context, strings, key) : null,
            ),
          ),
          linesCard(studioSay(strings, 'new.needs'), [
            RoleStands(
              mapOf(told['here']),
              tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
            ),
          ]),
          RowsCard(
            title: _say(strings, 'employees'),
            empty: _say(strings, 'noEmployees'),
            rows: [
              for (final one in employees)
                WhoRow(
                  {...one, 'being': 'ai'},
                  onTap: wayTo(
                    context,
                    '/workforce/employees/${one['id']}?office=$office',
                    auth: widget.auth,
                    filters: widget.filters,
                  ),
                ),
            ],
          ),
          linesCard(_say(strings, 'versions'), [
            for (final one in rowsOf(told['versions']))
              ProseText(
                _say(strings, 'versionBy', {
                  'n': one['number'],
                  'name': isolated(ownWords(strings, one['made_by']) ?? ''),
                  'when': dayOf(context, one['at']),
                }),
              ),
          ]),
        ],
      ),
    );
  }

  Future<void> _step(BuildContext context, Strings strings, String key) => thenAgain(
    context,
    () => openPage<void>(
      context,
      StepScreen(
        auth: widget.auth,
        filters: widget.filters,
        page: 'workforce.studio.template',
        title: _name ?? '',
        first: key,
        load: (studio) => readTemplate(studio, widget.template, strings),
        save: (studio, record, said) => studio.changeTemplate(
          widget.template,
          idOf(record.told['lock_version']),
          {'terms': said.terms},
        ),
      ),
    ),
  );

  PageAct _rename(Strings strings, StudioRepository studio, Json told) => askAct(
    _say(strings, 'rename'),
    action: strings('app.save'),
    held: {
      for (final key in const ['title', 'title_ar', 'about', 'about_ar']) key: told[key],
    },
    asks: () async =>
        (answers) => _calledAsks(strings, answers),
    send: (answers) =>
        studio.changeTemplate(widget.template, idOf(told['lock_version']), _called(answers)),
    done: _say(strings, 'isSaved'),
  );

  PageAct _turn(Strings strings, StudioRepository studio, Json told, String way) => askAct(
    _say(strings, '$way.act'),
    title: _say(strings, '$way.title', {'name': isolated(ownWords(strings, told, 'title') ?? '')}),
    body: _say(strings, '$way.body'),
    danger: way == 'close',
    asks: () async =>
        (_) => const <FormAsk>[],
    send: (_) => studio.turnTemplate(widget.template, idOf(told['lock_version']), way),
    done: _say(strings, '$way.done'),
  );
}
