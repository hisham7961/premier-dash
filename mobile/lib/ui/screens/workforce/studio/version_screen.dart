/// One version of an employee: how far it has come, and gripping into that what comes next and what is in the way. Under
/// it the ten steps, and what it would do, see and cost. Whoever may write in it opens one step at a time.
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
import '../../strategy/parts/record.dart';
import '../academy/academy_words.dart' show Quiet, WayOn;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'compare_screen.dart';
import 'preview_screen.dart';
import 'step_asks.dart';
import 'steps.dart';
import 'studio_drawings.dart';
import 'studio_parts.dart';
import 'studio_screen.dart' show hasTerms, rightsOf;

/// A version with what can be chosen in it. The name and the place of somebody at work are changed on their own
/// page, so its later versions ask for neither.
Future<InSteps> readVersion(StudioRepository studio, int version) async {
  final told = await studio.builder(version);
  final writes = listOfActs(mapOf(told['version'])).contains('write');
  final goesOn = hasTerms(mapOf(told['employee']));

  return (
    told: told,
    steps: [
      for (final step in rowsOf(told['steps']))
        if (!(goesOn && writes && step['key'] == 'who')) step,
    ],
    office: StepOffice(
      await studio.words(writes: writes),
      termsOnly: goesOn && writes,
      keepsInstructions: told['kept_from_you'] == true,
      named: mapOf(told['names']),
    ),
    writes: writes,
  );
}

class VersionScreen extends StatefulWidget {
  const VersionScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.version,
    this.step,
  });

  final AuthController auth;
  final FiltersController filters;
  final int version;

  /// A step that is opened at once: an address can lead to the very question.
  final String? step;

  @override
  State<VersionScreen> createState() => _VersionScreenState();
}

class _VersionScreenState extends State<VersionScreen> {
  String? _name;

  Future<Json> _read(StudioRepository studio) async {
    final told = await studio.builder(widget.version);
    if (mounted) {
      final name = ownWords(Strings.of(context), told['employee']);
      if (name != _name) setState(() => _name = name);
    }

    return told;
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio.version',
    auth: widget.auth,
    filters: widget.filters,
    title: _name,
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);
      final strings = Strings.of(context);

      return [
        RecordSection(
          load: () => _read(studio),
          missing: studioSay(strings, 'build.notThere'),
          builder: (context, told) => _Version(
            told,
            studio: studio,
            office: subject.desk.office!,
            auth: widget.auth,
            filters: widget.filters,
            opens: widget.step,
          ),
        ),
      ];
    },
  );
}

class _Version extends StatefulWidget {
  const _Version(
    this.told, {
    required this.studio,
    required this.office,
    required this.auth,
    required this.filters,
    this.opens,
  });

  final Json told;
  final StudioRepository studio;
  final int office;
  final AuthController auth;
  final FiltersController filters;
  final String? opens;

  @override
  State<_Version> createState() => _VersionState();
}

class _VersionState extends State<_Version> {
  Json get _version => mapOf(widget.told['version']);
  Json get _employee => mapOf(widget.told['employee']);
  int get _id => idOf(_version['id']);
  bool get _writes => listOfActs(_version).contains('write');

  @override
  void initState() {
    super.initState();
    if (widget.opens == null || !_writes) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _step(widget.opens!);
    });
  }

  Future<void> _step(String key) => thenAgain(
    context,
    () => openPage<void>(
      context,
      StepScreen(
        auth: widget.auth,
        filters: widget.filters,
        page: 'workforce.studio.version',
        title: ownWords(Strings.of(context), _employee) ?? '',
        first: key,
        load: (studio) => readVersion(studio, _id),
        save: (studio, record, said) =>
            studio.save(record.told, words: said.words, place: said.place, terms: said.terms),
      ),
    ),
  );

  Future<void> _show(Widget page) => thenAgain(context, () => openPage<void>(context, page));

  /// Takes it on, or refuses it. What is sent is what was read here: if anything changed since, nothing is done.
  PageAct _move(Strings strings, String to, Object? of) {
    final told = widget.told;

    return moveAct(
      strings,
      name: ownWords(strings, _employee) ?? '',
      to: to,
      send: (reason) => widget.studio.move(told, to: to, of: of, reason: reason),
    );
  }

  PageAct _discard(Strings strings) {
    final (id, seen) = (_id, idOf(_employee['lock_version']));

    return askAct(
      studioSay(strings, 'acts.discard.act'),
      title: studioSay(strings, 'acts.discard.title', {'n': _version['number']}),
      record: isolated(ownWords(strings, _employee) ?? ''),
      body: studioSay(strings, 'acts.discard.body'),
      danger: true,
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) => widget.studio.discard(id, seen),
      done: studioSay(strings, 'acts.discard.done'),
      after: () {
        if (mounted) Navigator.of(context).maybePop();
      },
    );
  }

  /// What was refused is mended in the version after it, which begins with the same words.
  PageAct _goOn(Strings strings) {
    final (id, seen) = (idOf(_employee['id']), idOf(_employee['lock_version']));
    var made = 0;

    return askAct(
      studioSay(strings, 'acts.next_version.act'),
      title: studioSay(strings, 'acts.next_version.title', {
        'name': isolated(ownWords(strings, _employee) ?? ''),
      }),
      body: studioSay(strings, 'acts.next_version.body', {'n': _version['number']}),
      asks: () async =>
          (_) => const <FormAsk>[],
      send: (_) async => made = await widget.studio.newVersion(id, seen),
      done: studioSay(strings, 'acts.next_version.done'),
      after: () {
        if (mounted) _way('/workforce/studio/versions/$made')?.call();
      },
    );
  }

  VoidCallback? _way(String path) =>
      wayTo(context, '$path?office=${widget.office}', auth: widget.auth, filters: widget.filters);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, key, args);
    final (next, may) = (mapOrNull(widget.told['next']), listOfActs(_version));
    final to = '${next?['to']}';
    final isReady =
        next?['you_may'] == true &&
        listOf(next?['in_the_way']).isEmpty &&
        (to != 'approved' || may.contains('approved'));
    final isLater = (_version['number'] as num? ?? 1) > 1;
    final role = mapOf(widget.told['role']);
    final from = mapOf(widget.told['begun_from']);
    final toEmployee = wayTo(
      context,
      '/workforce/employees/${_employee['id']}?office=${widget.office}',
      auth: widget.auth,
      filters: widget.filters,
    );
    final goesOn = hasTerms(_employee);

    final move = isReady ? _move(strings, to, next!['of']) : null;
    final others = [
      if (may.contains('refused')) _move(strings, 'refused', 'version'),
      if (may.contains('next_version')) _goOn(strings),
      if (_writes && isLater) _discard(strings),
    ];

    return Sides([
      LedPair(
        above: (grip) => _Come(
          widget.told,
          grip: grip,
          from: from['of'] == null
              ? null
              : word('new.from', {
                  'what': ownWords(strings, from['what']),
                  'name': isolated(ownWords(strings, from['of']) ?? ''),
                }),
          onEmployee: toEmployee,
          onCompare: isLater
              ? () => _show(CompareScreen(auth: widget.auth, filters: widget.filters, version: _id))
              : null,
        ),
        below: (grip) => _Next(
          widget.told,
          grip: grip,
          act: move,
          others: others,
          onMend: _writes ? _step : null,
          onTests: _way('/workforce/academy/employees/${_employee['id']}'),
        ),
      ),
      AsyncSection<InSteps>(
        load: () => readVersion(widget.studio, _id),
        title: word('build.steps'),
        rows: 8,
        panel: true,
        builder: (context, record) => StepsCard(
          record,
          onOpen: record.writes ? _step : null,
          isSaid: {for (final one in rowsOf(next?['in_the_way'])) '${one['code'] ?? one['key']}'},
          // An approval is of what was read: nothing of it waits behind a press.
          isOpen: move != null && to == 'approved',
          about: !_writes
              ? word('build.closed.${_version['state'] == 'draft' ? 'draft' : 'other'}')
              : goesOn
              ? word('build.laterVersion')
              : null,
        ),
      ),
      Aside(
        AsyncSection<Json>(
          load: () => widget.studio.preview(_id),
          title: word('new.does'),
          rows: 4,
          panel: true,
          builder: (context, preview) => _does(context, preview),
        ),
      ),
      if (listOf(role['needs']).isNotEmpty || (mapOf(role['skills'])['of'] as num? ?? 0) > 0)
        Aside(
          Tile(
            title: word('new.needs'),
            child: RoleStands(
              role,
              tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
            ),
          ),
        ),
    ]);
  }

  /// How far its acts reach on the three occasions, and the same in the sentences of the server.
  Widget _does(BuildContext context, Json preview) {
    final strings = Strings.of(context);
    String word(String key) => studioSay(strings, key);
    final rows = reachRows(strings, rowsOf(preview['does']));

    return RowPanel(
      title: word('new.does'),
      onOpen: (_) => _show(PreviewScreen(auth: widget.auth, filters: widget.filters, version: _id)),
      children: [
        if (rows.isEmpty)
          Quiet(word('preview.nothing'))
        else ...[
          // A drawing stands clear of the line under the head; a row would bring its own room.
          const SizedBox(height: Space.three),
          InHue(
            (hues) => hues.sky,
            child: ReachField(
              occasions: [for (final when in occasions) word('preview.when.$when')],
              rows: rows,
              says: (reached) => word(
                'preview.answers.${switch (reached) {
                  Reached.yes => 'yes',
                  Reached.afterApproval => 'approval',
                  Reached.no => 'no',
                }}',
              ),
            ),
          ),
        ],
        FoldRow(
          name: strings('workforce.phone.studio.said'),
          within: (context) => SaysPart(preview['says']),
        ),
      ],
    );
  }
}

/// Whose version it is and how far it has come, from what is on record and from nothing else.
class _Come extends StatelessWidget {
  const _Come(this.told, {this.grip, this.from, this.onEmployee, this.onCompare});

  final Json told;
  final Cuts? grip;

  /// What it was begun with.
  final String? from;
  final VoidCallback? onEmployee;
  final VoidCallback? onCompare;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, key, args);
    final version = mapOf(told['version']);
    final employee = {...mapOf(told['employee']), 'being': 'ai'};
    final way = rowsOf(told['way']);
    final last = way.where((one) => one['done'] == true && one['at'] != null).lastOrNull;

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
                  WhoFace(Somebody.from(employee)!, size: 84, isMarked: false),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: Space.one,
                      children: [
                        Text(
                          ownWords(strings, employee, 'title') ?? word('new.noTitle'),
                          style: context.type.titleLarge,
                        ),
                        Wrap(
                          spacing: Space.three,
                          children: [
                            Text(word('build.version', {'n': version['number']})),
                            StateMark(StateOf.version, version['state']),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
              if (way.isNotEmpty)
                WayOfOne(
                  [
                    for (final one in way)
                      (
                        name: ownWords(strings, one) ?? '',
                        isDone: one['done'] == true,
                        on: one['done'] == true && one['at'] != null
                            ? dayOf(context, one['at'])
                            : null,
                      ),
                  ],
                  done: word('next.done'),
                  notDone: word('next.notDone'),
                ),
              if (onEmployee != null || onCompare != null)
                Wrap(
                  spacing: Space.six,
                  children: [
                    if (onEmployee case final open?) WayOn(word('build.employee'), open),
                    if (onCompare case final open?) WayOn(word('build.compare'), open),
                  ],
                ),
              InFoot(
                grip,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (last != null)
                      Quiet(
                        '${ownWords(strings, last)}${strings.isArabic ? '، ' : ', '}${dayOf(context, last['at'])}',
                      ),
                    if (from case final words?) Quiet(words),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// What comes next, what still stands in the way of it, where that is mended, and who can settle it. On lime where this
/// reader can do something about it now.
class _Next extends StatelessWidget {
  const _Next(
    this.told, {
    this.grip,
    this.act,
    this.others = const [],
    required this.onMend,
    this.onTests,
  });

  final Json told;
  final Cuts? grip;

  /// Takes it on, where nothing is in the way and it is the reader's to do.
  final PageAct? act;
  final List<PageAct> others;

  /// Opens the step where something is missing. Null where nobody writes here.
  final ValueChanged<String>? onMend;

  /// Opens the place where an employee is tried, for what only a test settles.
  final VoidCallback? onTests;

  /// The step a thing that is missing is said in.
  String? _stepOf(Object? code) =>
      switch (rowsOf(told['steps'])
          .where((step) => rowsOf(step['missing']).any((one) => one['key'] == code))
          .firstOrNull?['key']) {
        final String key => key,
        _ => null,
      };

  /// The way to where one thing is settled, and what it is called.
  (String, VoidCallback)? _wayOf(Strings strings, Json one) {
    if (const {'not_tested', 'tests_not_passed'}.contains(one['code'])) {
      return onTests == null ? null : (studioSay(strings, 'next.tests'), onTests!);
    }
    final key = _stepOf(one['code'] ?? one['key']);

    return key == null || onMend == null
        ? null
        : (studioSay(strings, 'next.mend'), () => onMend!(key));
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'next.$key', args);
    final next = mapOrNull(told['next']);
    final way = rowsOf(next?['in_the_way']);
    final by = next?['to'] == 'approved' ? mapOrNull(told['approved_by']) : null;
    final named = rowsOf(by?['named']);
    final state = mapOf(told['version'])['state'];
    final isTheirs = act != null || way.any((one) => _wayOf(strings, one) != null);
    final title = next == null
        ? word(
            'over.${const {'approved', 'replaced', 'refused'}.contains(state) ? state : 'other'}',
          )
        : word(way.isEmpty ? 'ready' : 'before', {'what': word('to.${next['to']}')});

    return Tile(
      rank: isTheirs ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Text(title, style: context.type.headlineSmall)),
            // Why, in the words of whoever refused it: the next version begins from them.
            if (state == 'refused')
              if (mapOf(told['version'])['state_reason'] case final String why
                  when why.trim().isNotEmpty)
                ProseText(why, style: context.type.bodyLarge),
            for (final one in way)
              () {
                final (says, goes) = (saysOf(strings, one) ?? '', _wayOf(strings, one));

                return Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    ProseText(says, style: context.type.bodyLarge),
                    if (goes case (final words, final open))
                      Semantics(
                        label: '$words: $says',
                        excludeSemantics: true,
                        button: true,
                        onTap: open,
                        child: WayOn(words, open),
                      ),
                  ],
                );
              }(),
            if (next != null && next['you_may'] != true)
              ProseText(word('whoMay', {'rights': rightsOf(context, next)})),
            if (by != null)
              ProseText(
                word(named.isEmpty ? 'fieldOpen' : 'fieldNamed', {
                  'field': ownWords(strings, by['field']),
                }),
              ),
            for (final one in named) WhoLine({...one, 'being': 'human'}, size: 32),
            if (act != null || others.isNotEmpty)
              ActBar(first: act, others: others, firm: act != null),
          ],
        ),
      ),
    );
  }
}
