/// The patterns an office wrote for itself to begin employees with. They keep what is done and how, and no
/// person, money or memory.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide Choice, FormStep, openPage;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, openPage;
import '../../legal/compliance_pieces.dart';
import '../../legal/form_asks.dart' show bothAsks;
import '../../strategy/parts/record.dart';
import '../../strategy/parts/words.dart' show beside, countOf;
import '../academy/academy_words.dart' show Quiet, WayOn;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/amounts.dart' show levelTold;
import '../parts/asking.dart';
import '../parts/few_rows.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/who.dart';
import '../workforce_page.dart';
import 'step_asks.dart';
import 'steps.dart';
import 'studio_drawings.dart';
import 'studio_parts.dart';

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

/// Closes a template, or offers it again.
PageAct _turn(Strings strings, StudioRepository studio, Json told, String way) => askAct(
  _say(strings, '$way.act'),
  title: _say(strings, '$way.title', {'name': isolated(ownWords(strings, told, 'title') ?? '')}),
  body: _say(strings, '$way.body'),
  danger: way == 'close',
  asks: () async =>
      (_) => const <FormAsk>[],
  send: (_) => studio.turnTemplate(idOf(told['id']), idOf(told['lock_version']), way),
  done: _say(strings, '$way.done'),
);

class TemplatesScreen extends StatefulWidget {
  const TemplatesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<TemplatesScreen> createState() => _TemplatesScreenState();
}

class _TemplatesScreenState extends State<TemplatesScreen> {
  var _isClosed = false;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.templates',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);

      return [
        AsyncSection<(List<Json>, bool)>(
          // What was there stays until the others have come.
          beside: _isClosed,
          load: () async {
            final (templates, now) = await (
              studio.templates(isClosed: _isClosed),
              studio.studio(),
            ).wait;

            return (templates, listOfActs(now).contains('begin'));
          },
          shape: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [const LeadShape(hasDrawing: false), Shape.rows(3)],
          ),
          builder: (context, read) => _templates(context, studio, subject.desk.office!, read),
        ),
      ];
    },
  );

  Widget _templates(
    BuildContext context,
    StudioRepository studio,
    int office,
    (List<Json>, bool) read,
  ) {
    final strings = Strings.of(context);
    final (templates, mayMake) = read;
    VoidCallback? to(String link) =>
        wayTo(context, link, auth: widget.auth, filters: widget.filters);
    VoidCallback? page(Json one) => to('/workforce/studio/templates/${one['id']}?office=$office');
    final make = mayMake
        ? _make(
            strings,
            studio,
            onMade: (id) => to('/workforce/studio/templates/$id?office=$office')?.call(),
          )
        : null;
    final which = Segments<bool>(
      choices: [(false, _say(strings, 'open')), (true, _say(strings, 'closed'))],
      chosen: _isClosed,
      onChoose: (closed) => setState(() => _isClosed = closed),
    );
    final first = templates.firstOrNull;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Align(alignment: AlignmentDirectional.centerStart, child: which),
        if (first == null)
          Tile(
            rank: Rank.lead,
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.four,
                children: [
                  InHue(
                    (hues) => hues.sky,
                    child: const Align(alignment: AlignmentDirectional.centerStart, child: Mould()),
                  ),
                  ProseText(
                    _say(strings, _isClosed ? 'noneClosed' : 'none'),
                    style: context.type.headlineSmall,
                  ),
                  Quiet(_say(strings, 'subtitle')),
                  if (make != null && !_isClosed) ActBar(first: make),
                ],
              ),
            ),
          )
        else ...[
          LedPair(
            above: (grip) => _lead(context, first, templates.length, grip, page(first)),
            below: (grip) => _isClosed
                ? _shut(context, studio, first, grip)
                : _withIt(
                    context,
                    first,
                    templates.length,
                    grip,
                    make: make,
                    to: to,
                    office: office,
                  ),
          ),
          if (templates.length > 1)
            RowPanel(
              title: strings('workforce.phone.studio.others'),
              children: [
                for (final one in templates.skip(1))
                  EntryRow(
                    name: ownWords(strings, one, 'title') ?? '',
                    about: ownWords(strings, one, 'about'),
                    under: _isClosed
                        ? [
                            _closedOn(context, one),
                            if (_of(context, one) case final said when said.isNotEmpty) said,
                          ].join('\n')
                        : _of(context, one),
                    goesOn: true,
                    onTap: page(one),
                  ),
              ],
            ),
        ],
      ],
    );
  }

  /// Where it belongs, and since when it stands as it does. A first version is not worth a word.
  String _of(BuildContext context, Json one) {
    final strings = Strings.of(context);

    return beside(strings, [
      ownWords(strings, one['department']),
      if ((one['version'] as num? ?? 1) > 1) _say(strings, 'version', {'n': one['version']}),
      if (one['closed_at'] == null)
        _say(strings, 'changed', {'when': dayOf(context, one['changed_at'])}),
    ]);
  }

  /// The places that can be filled from here, and what the first of them is made for.
  Widget _lead(BuildContext context, Json one, int count, Cuts? grip, VoidCallback? page) {
    final strings = Strings.of(context);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Mould(count: count),
              ),
              ProseText(ownWords(strings, one, 'title') ?? '', style: context.type.headlineMedium),
              if (ownWords(strings, one, 'about') case final about?) ProseText(about),
              InFoot(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Quiet(_of(context, one)),
                    if (page != null) WayOn(strings('workforce.phone.studio.whatIsIn'), page),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  static String _closedOn(BuildContext context, Json one) =>
      _say(Strings.of(context), 'isClosed', {'when': dayOf(context, one['closed_at'])});

  /// One that is offered no more: since when, who still works by it, and the way back.
  Widget _shut(BuildContext context, StudioRepository studio, Json one, Cuts? grip) {
    final strings = Strings.of(context);

    return Tile(
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(_say(strings, 'closed'), style: context.type.headlineSmall),
            ),
            ProseText(_closedOn(context, one)),
            if (listOfActs(one).contains('reopen'))
              ActBar(first: _turn(strings, studio, one, 'reopen'), firm: false),
          ],
        ),
      ),
    );
  }

  /// Begins somebody with it. Another template is written from here as well.
  Widget _withIt(
    BuildContext context,
    Json one,
    int count,
    Cuts? grip, {
    required PageAct? make,
    required VoidCallback? Function(String link) to,
    required int office,
  }) {
    final strings = Strings.of(context);
    final begin = listOfActs(one).contains('begin')
        ? to('/workforce/studio/new?from=template:${one['id']}&office=$office')
        : null;

    return Tile(
      rank: begin == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                strings.plural('workforce.studio.templatesHere', count),
                style: context.type.headlineSmall,
              ),
            ),
            ProseText(_say(strings, 'subtitle')),
            if (begin != null || make != null)
              ActBar(
                first: begin == null
                    ? make
                    : PageAct.taking(_say(strings, 'begin'), (_) async => begin()),
                others: [if (begin != null) ?make],
                firm: begin != null,
              ),
          ],
        ),
      ),
    );
  }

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
  String? _name;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.template',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        RecordSection(
          missing: _say(strings, 'notThere'),
          shape: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [const LeadShape(), Shape.rows(6)],
          ),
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
    final employees = rowsOf(told['employees']);

    return Sides([
      LedPair(
        above: (grip) => _brings(context, told, grip),
        below: (grip) => _fits(context, studio, office, told, grip),
      ),
      AsyncSection<InSteps>(
        load: () => readTemplate(studio, id, strings),
        title: studioSay(strings, 'build.steps'),
        rows: 8,
        panel: true,
        builder: (context, record) => StepsCard(
          record,
          about: told['closed_at'] == null && may.contains('change')
              ? _say(strings, 'changeNote')
              : null,
          onOpen: record.writes ? (key) => _step(context, strings, key) : null,
        ),
      ),
      Aside(
        employees.isEmpty
            ? Tile(title: _say(strings, 'employees'), child: Quiet(_say(strings, 'noEmployees')))
            : PanelOfFew(
                title: _say(strings, 'employees'),
                rows: [
                  for (final one in employees)
                    EntryRow(
                      name: isolated(ownWords(strings, one) ?? ''),
                      about: ownWords(strings, one, 'title'),
                      lead: WhoFace(
                        Somebody.from({...one, 'being': 'ai'})!,
                        size: 44,
                        isMarked: false,
                      ),
                      goesOn: true,
                      onTap: wayTo(
                        context,
                        '/workforce/employees/${one['id']}?office=$office',
                        auth: widget.auth,
                        filters: widget.filters,
                      ),
                    ),
                ],
              ),
      ),
      Aside(
        Tile(
          title: _say(strings, 'versions'),
          child: TimeLine([
            for (final one in rowsOf(told['versions']))
              Happening(
                dayOf(context, one['at']),
                _say(strings, 'version', {'n': one['number']}),
                about: isolated(ownWords(strings, one['made_by']) ?? ''),
              ),
          ]),
        ),
      ),
    ]);
  }

  /// The empty place and what whoever takes it brings along.
  Widget _brings(BuildContext context, Json told, Cuts? grip) {
    final strings = Strings.of(context);
    final terms = mapOf(told['terms']);
    int many(String key) => listOf(terms[key]).length;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              Row(
                spacing: Space.four,
                children: [
                  const Mould(size: 84),
                  Expanded(
                    child: ProseText(
                      ownWords(strings, told, 'about') ??
                          ownWords(strings, told['department']) ??
                          '',
                      style: context.type.titleMedium,
                    ),
                  ),
                ],
              ),
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [
                  for (final (name, n) in [
                    ('skills', many('skills')),
                    ('sees', many('permissions')),
                    ('times', many('schedules')),
                  ])
                    Expanded(
                      child: MergeSemantics(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: Space.one,
                          children: [
                            Text(countOf(context, n), style: FigureSize.head.style(context)),
                            Quiet(studioSay(strings, 'stand.$name')),
                            if (n > 0) Dots(done: n, of: n),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
              InFoot(
                grip,
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.end,
                  spacing: Space.three,
                  children: [
                    LevelSteps(idOf(terms['level'] ?? 0)),
                    Expanded(child: Quiet(levelTold(strings, terms['level'], isShort: true))),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// Whether it fits this office, and the way to begin somebody with it.
  Widget _fits(BuildContext context, StudioRepository studio, int office, Json told, Cuts? grip) {
    final strings = Strings.of(context);
    final (may, here) = (listOfActs(told), mapOf(told['here']));
    final isShut = told['closed_at'] != null;
    final begin = may.contains('begin')
        ? wayTo(
            context,
            '/workforce/studio/new?from=template:${widget.template}&office=$office',
            auth: widget.auth,
            filters: widget.filters,
          )
        : null;
    final others = [
      if (may.contains('change')) _rename(strings, studio, told),
      for (final way in const ['close', 'reopen'])
        if (may.contains(way)) _turn(strings, studio, told, way),
    ];

    return Tile(
      rank: begin == null ? Rank.usual : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(
              grip,
              child: Text(
                isShut
                    ? _say(strings, 'closed')
                    : RoleStands.isWhole(here)
                    ? strings('workforce.phone.studio.allHere')
                    : RoleStands.lacks(here)
                    ? strings('workforce.phone.studio.lacks')
                    : studioSay(strings, 'new.needs'),
                style: context.type.headlineSmall,
              ),
            ),
            if (isShut)
              ProseText(_say(strings, 'isClosed', {'when': dayOf(context, told['closed_at'])})),
            RoleStands(
              here,
              isTold: false,
              tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
            ),
            if (begin != null || others.isNotEmpty)
              ActBar(
                first: begin == null
                    ? null
                    : PageAct.taking(_say(strings, 'begin'), (_) async => begin()),
                others: others,
                firm: begin != null,
              ),
          ],
        ),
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
    body: _say(strings, 'renameBody'),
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
}
