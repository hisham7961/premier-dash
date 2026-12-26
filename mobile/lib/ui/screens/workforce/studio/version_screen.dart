/// One version of an employee: what comes next for it and what is in the way, its ten steps, and beneath them
/// what it would do, see and cost. Whoever may write in it opens one step at a time.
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
import '../../strategy/parts/record.dart';
import '../../strategy/parts/words.dart' show beside;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../parts/who.dart';
import '../workforce_page.dart';
import 'compare_screen.dart';
import 'preview_screen.dart';
import 'step_asks.dart';
import 'steps.dart';
import 'studio_parts.dart';
import 'studio_screen.dart' show hasTerms, rightsOf;
import '../memory/memory_words.dart' show anywhere;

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
  final _foot = FootActs();
  String? _name;

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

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
    foot: FootBar(_foot),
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
            foot: _foot,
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
    required this.foot,
    required this.auth,
    required this.filters,
    this.opens,
  });

  final Json told;
  final StudioRepository studio;
  final int office;
  final FootActs foot;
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
    final name = {'name': isolated(ownWords(strings, _employee) ?? '')};
    String word(String key) => studioSay(strings, 'acts.$to.$key', name);

    return askAct(
      word('act'),
      title: word('title'),
      body: word('body'),
      danger: to == 'refused',
      asks: () async =>
          (_) => [
            if (to == 'refused')
              noteAsk(
                'reason',
                studioSay(strings, 'acts.reason'),
                hint: studioSay(strings, 'acts.reasonHint'),
              ),
          ],
      send: (answers) => widget.studio.move(told, to: to, of: of, reason: reasonIn(answers)),
      done: word('done'),
    );
  }

  PageAct _discard(Strings strings) {
    final (id, seen) = (_id, idOf(_employee['lock_version']));

    return askAct(
      studioSay(strings, 'acts.discard.act'),
      title: studioSay(strings, 'acts.discard.title', {'n': _version['number']}),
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

    return SaysItsActs(
      widget.foot,
      acts: [
        if (isReady) _move(strings, to, next!['of']),
        if (may.contains('refused')) _move(strings, 'refused', 'version'),
        if (may.contains('next_version')) _goOn(strings),
        if (_writes && isLater) _discard(strings),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          SectionCard(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: 8,
              children: [
                WhoLine(
                  {..._employee, 'being': 'ai'},
                  size: 56,
                  beneath: Wrap(
                    spacing: 10,
                    runSpacing: 4,
                    children: [
                      Text(word('build.version', {'n': _version['number']})),
                      StateMark(StateOf.version, _version['state']),
                    ],
                  ),
                ),
                if (from['of'] != null)
                  QuietLine(
                    word('new.from', {
                      'what': ownWords(strings, from['what']),
                      'name': isolated(ownWords(strings, from['of']) ?? ''),
                    }),
                  ),
                LinksBeside([
                  if (toEmployee != null) LinkLine(word('build.employee'), toEmployee),
                  if (isLater)
                    LinkLine(
                      word('build.compare'),
                      () => _show(
                        CompareScreen(auth: widget.auth, filters: widget.filters, version: _id),
                      ),
                    ),
                ]),
              ],
            ),
          ),
          _Next(
            widget.told,
            onMend: _writes ? _step : null,
            onTests: _way('/workforce/academy/employees/${_employee['id']}'),
          ),
          if (!_writes)
            QuietLine(word('build.closed.${_version['state'] == 'draft' ? 'draft' : 'other'}'))
          else if (goesOn)
            QuietLine(word('build.laterVersion')),
          AsyncSection<InSteps>(
            load: () => readVersion(widget.studio, _id),
            title: word('build.steps'),
            rows: 8,
            panel: true,
            builder: (context, record) => StepsCard(record, onOpen: record.writes ? _step : null),
          ),
          AsyncSection<Json>(
            load: () => widget.studio.preview(_id),
            title: word('new.does'),
            rows: 4,
            panel: true,
            builder: (context, preview) => linesCard(word('new.does'), [
              SaysPart(preview['says']),
              LinkLine(
                word('build.wholePreview'),
                () =>
                    _show(PreviewScreen(auth: widget.auth, filters: widget.filters, version: _id)),
              ),
            ]),
          ),
          if (listOf(role['needs']).isNotEmpty || (mapOf(role['skills'])['of'] as num? ?? 0) > 0)
            linesCard(word('new.needs'), [
              RoleStands(
                role,
                tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
              ),
            ]),
        ],
      ),
    );
  }
}

/// How far a version has come, from what is on record and from nothing else, what still stands in the way of the
/// next stage, where that is mended and who can settle it.
class _Next extends StatelessWidget {
  const _Next(this.told, {required this.onMend, this.onTests});

  final Json told;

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

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    String word(String key, [Map<String, Object?>? args]) => studioSay(strings, 'next.$key', args);
    final next = mapOrNull(told['next']);
    final way = rowsOf(next?['in_the_way']);
    final by = next?['to'] == 'approved' ? mapOrNull(told['approved_by']) : null;
    final named = rowsOf(by?['named']);
    final state = mapOf(told['version'])['state'];

    return linesCard(
      next == null
          ? word(
              'over.${const {'approved', 'replaced', 'refused'}.contains(state) ? state : 'other'}',
            )
          : word(way.isEmpty ? 'ready' : 'before', {'what': word('to.${next['to']}')}),
      [
        for (final one in way)
          () {
            final key = _stepOf(one['code'] ?? one['key']);
            final says = saysOf(strings, one) ?? '';

            return MarkedLineWith(
              MarkedLine(Icons.priority_high_rounded, says, color: colors.warning),
              below: const {'not_tested', 'tests_not_passed'}.contains(one['code'])
                  ? (onTests == null ? null : LinkLine(word('tests'), onTests!))
                  : key == null || onMend == null
                  ? null
                  : Semantics(
                      label: '${word('mend')}: $says',
                      excludeSemantics: true,
                      button: true,
                      onTap: () => onMend!(key),
                      child: LinkLine(word('mend'), () => onMend!(key)),
                    ),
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
        for (final one in rowsOf(told['way']))
          MarkedLine(
            one['done'] == true ? Icons.check_rounded : Icons.radio_button_off_rounded,
            beside(strings, [
              ownWords(strings, one),
              if (one['done'] == true && one['at'] != null) dayOf(context, one['at']),
            ]),
            color: one['done'] == true ? colors.positive : null,
            means: word(one['done'] == true ? 'done' : 'notDone'),
          ),
      ],
    );
  }
}

/// A marked line with a way out under its words.
class MarkedLineWith extends StatelessWidget {
  const MarkedLineWith(this.line, {super.key, this.below});

  final Widget line;
  final Widget? below;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      line,
      if (below case final way?)
        Padding(padding: const EdgeInsetsDirectional.only(start: 24), child: way),
    ],
  );
}
