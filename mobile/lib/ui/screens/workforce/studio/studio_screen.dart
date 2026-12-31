/// The studio: who is on the way to work and what each waits for, who could be taken in and why, and who
/// approves the fields that weigh most. A name here is no employee at work: tests and an approval stand between.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/api_client.dart' show refusalIn;
import '../../../../data/workforce/studio_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated, ProseText;
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show FormAsk, refusalsOf, sayDone;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/words.dart' show beside;
import '../academy/academy_words.dart' show Quiet, WayOn;
import '../academy/led_list.dart' show InFoot, LedPair;
import '../closed_office.dart' show listOfActs;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../parts/moments.dart' show dayOf;
import '../parts/states.dart';
import '../parts/who.dart';
import '../quality/advised.dart';
import '../workforce_page.dart';
import 'proposals_part.dart';
import 'step_asks.dart';
import 'studio_drawings.dart';
import 'studio_parts.dart';

/// The rights an act takes, by their names.
String rightsOf(BuildContext context, Json next) => listed(context, next['takes']);

/// States in which somebody works, or did, by terms that were approved. What they do from there on is changed
/// by a new version.
bool hasTerms(Json employee) =>
    const {'approved', 'active', 'limited', 'suspended'}.contains(employee['state']);

class StudioScreen extends StatefulWidget {
  const StudioScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.change,
    this.advice,
  });

  final AuthController auth;
  final FiltersController filters;

  /// The employee a new version is to be written for: another page leads here with it.
  final int? change;

  /// The advice that led here and fills the new version in.
  final String? advice;

  @override
  State<StudioScreen> createState() => _StudioScreenState();
}

class _StudioScreenState extends State<StudioScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.studio',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, subject) {
      final studio = StudioRepository(subject.desk);

      return [
        AsyncSection<Json>(
          load: studio.studio,
          rows: 5,
          panel: true,
          builder: (context, now) => _Studio(
            now,
            studio: studio,
            office: subject.desk.office!,
            foot: _foot,
            auth: widget.auth,
            filters: widget.filters,
            // Whom a link names works in the office it led to.
            change: subject.isAnother ? null : widget.change,
            advice: widget.advice,
          ),
        ),
      ];
    },
  );
}

class _Studio extends StatefulWidget {
  const _Studio(
    this.now, {
    required this.studio,
    required this.office,
    required this.foot,
    required this.auth,
    required this.filters,
    this.change,
    this.advice,
  });

  final Json now;
  final StudioRepository studio;
  final int office;
  final FootActs foot;
  final AuthController auth;
  final FiltersController filters;
  final int? change;

  /// The advice that led here and fills the new version in.
  final String? advice;

  @override
  State<_Studio> createState() => _StudioState();
}

class _StudioState extends State<_Studio> {
  String? _chosen;

  bool get _begins => listOfActs(widget.now).contains('begin');

  @override
  void initState() {
    super.initState();
    if (widget.change == null || !_begins) return;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      Future<void> open(Advised? advice) =>
          _begin(_change(Strings.of(context), of: widget.change, advice: advice));
      widget.advice == null
          ? open(null)
          : Advised.open(context, widget.studio.desk, widget.advice!, open);
    });
  }

  /// Opens an act that no button was pressed for: why it was not done is said here.
  Future<void> _begin(PageAct act) async {
    try {
      await act.form!(context);
    } catch (thrown) {
      final cause = refusalIn(thrown);
      if (cause == null) rethrow;
      if (mounted) sayDone(context, refusalsOf(Strings.of(context), cause).join(' '));
    }
  }

  VoidCallback? _to(String link) => wayTo(
    context,
    '$link${link.contains('?') ? '&' : '?'}office=${widget.office}',
    auth: widget.auth,
    filters: widget.filters,
  );

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final stages = rowsOf(widget.now['stages']);
    // Where this reader can take a step now, or else the first stop where somebody stands, until one is chosen.
    final at =
        _chosen ??
        '${(stages.where((one) => rowsOf(one['employees']).any(_isYours)).firstOrNull ?? stages.where((one) => idOf(one['count'] ?? 0) > 0).firstOrNull)?['key'] ?? 'draft'}';
    final here = rowsOf(stages.where((one) => one['key'] == at).firstOrNull?['employees']);
    final mine = here.where(_isYours).firstOrNull;
    final rest = [
      for (final one in here)
        if (!identical(one, mine)) one,
    ];
    final toNew = _to('/workforce/studio/new');

    return SaysItsActs(
      widget.foot,
      acts: [
        if (_begins && toNew != null)
          PageAct.taking(studioSay(strings, 'begin'), (_) async => toNew()),
        if (_begins) _change(strings),
      ],
      child: Sides([
        LedPair(
          above: (grip) => _road(context, stages, at, grip),
          below: (grip) => mine == null
              ? _others(context, at, rest, grip: grip)
              : _MineTile(mine, grip: grip, studio: widget.studio, onOpen: _open(mine)),
        ),
        if (mine != null && rest.isNotEmpty) _others(context, at, rest),
        if (_to('/workforce/studio/templates') case final open?)
          Tile(
            padding: const EdgeInsets.symmetric(horizontal: Space.five),
            child: EntryRow(
              name: switch (idOf(widget.now['templates'] ?? 0)) {
                0 => studioSay(strings, 'templatesNone'),
                final n => strings.plural('workforce.studio.templatesHere', n),
              },
              goesOn: true,
              onTap: open,
            ),
          ),
        if (_begins)
          Aside(
            ProposalsPart(
              widget.studio,
              office: widget.office,
              auth: widget.auth,
              filters: widget.filters,
            ),
          ),
        Aside(ApproversPart(widget.studio)),
      ]),
    );
  }

  VoidCallback? _open(Json one) => _to('/workforce/studio/versions/${mapOf(one['version'])['id']}');

  /// The road with everybody on it, and at its foot who works with limits or is held back.
  Widget _road(BuildContext context, List<Json> stages, String at, Cuts? grip) {
    final strings = Strings.of(context);
    final held = [
      for (final one in rowsOf(widget.now['held']))
        if ((one['count'] as num? ?? 0) > 0)
          strings.plural('workforce.studio.held.${one['state']}', idOf(one['count'])),
    ];
    final employees = _to('/workforce/employees');

    return Tile(
      title: studioSay(strings, 'waits'),
      rank: Rank.lead,
      grip: grip,
      child: InHue(
        (hues) => hues.sky,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            StageRoad(
              [
                for (final one in stages)
                  (
                    key: '${one['key']}',
                    name: stateWord(strings, StateOf.deployment, one['key']),
                    count: idOf(one['count'] ?? 0),
                    who: [
                      for (final who in rowsOf(one['employees']))
                        ?Somebody.from({...mapOf(who['employee']), 'being': 'ai'}),
                    ],
                  ),
              ],
              chosen: at,
              onChoose: (stage) => setState(() => _chosen = stage),
            ),
            InFoot(
              grip,
              child: held.isEmpty
                  ? const SizedBox.shrink()
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Quiet(held.join(' ')),
                        if (employees != null) WayOn(studioSay(strings, 'held.open'), employees),
                      ],
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// Whoever else stands at the stop: what is in their way, or whom they wait for.
  Widget _others(BuildContext context, String at, List<Json> rows, {Cuts? grip}) {
    final strings = Strings.of(context);
    final name = Headline(stateWord(strings, StateOf.deployment, at));

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (grip == null) name else BesideGrip(grip, child: name),
          if (rows.isEmpty)
            Quiet(studioSay(strings, 'none.$at'))
          else
            ShortList([for (final one in rows) _StageRow(one, onTap: _open(one))], first: 8),
        ],
      ),
    );
  }

  /// What somebody at work does is changed by a new version, which is tested and approved like the first.
  /// With an [advice] it is that of whoever the advice was worked out for, [of], and nobody else is offered.
  PageAct _change(Strings strings, {int? of, Advised? advice}) {
    var here = const <Json>[];
    int? made;

    return askAct(
      studioSay(strings, 'change.open'),
      title: studioSay(strings, 'change.title'),
      body: studioSay(strings, 'change.body'),
      action: studioSay(strings, 'change.act'),
      head: [?advice?.reasons(strings)],
      held: {'who': of?.toString()},
      asks: () async {
        here = advice != null
            ? [await widget.studio.employee(of!)]
            : [
                for (final one in await widget.studio.employees())
                  if (hasTerms(one)) one,
              ];

        return (_) => [
          if (advice != null)
            FormAsk.own(
              'advised',
              studioSay(strings, 'change.who'),
              (_, _, _) => WhoLine({...here.single, 'being': 'ai'}),
            )
          else
            FormAsk.choice(
              'who',
              studioSay(strings, 'change.who'),
              whoChoices(strings, [
                for (final one in here) {...one, 'being': 'ai'},
              ], valueOf: (one) => '${one['id']}'),
              required: true,
            ),
        ];
      },
      send: (answers) async {
        final one = advice != null
            ? here.single
            : here.firstWhere((one) => '${one['id']}' == answers['who']);
        made = await widget.studio.newVersion(
          idOf(one['id']),
          idOf(one['lock_version']),
          terms: mapOrNull(advice?.filled['terms']),
        );
        await advice?.done();
      },
      done: studioSay(strings, 'change.title'),
      after: () {
        if (mounted) _to('/workforce/studio/versions/$made')?.call();
      },
    );
  }
}

/// Nothing holds it up and this reader may take the next step.
bool _isYours(Json one) {
  final next = mapOrNull(one['next']);

  return next?['you_may'] == true && listOf(next?['in_the_way']).isEmpty;
}

Somebody _whoOf(Json one) => Somebody.from({...mapOf(one['employee']), 'being': 'ai'})!;

/// The work somebody is there for, and which version of them this is where it is not the first.
String _aboutOf(Strings strings, Json one) => beside(strings, [
  _whoOf(one).title(strings),
  if (one['is_new'] != true)
    studioSay(strings, 'stage.later', {'n': mapOf(one['version'])['number']}),
]);

/// The one this reader can move on now, with the step itself under the thumb. An approval is given on the page of the
/// version, where what is approved stands to be read.
class _MineTile extends StatelessWidget {
  const _MineTile(this.one, {required this.studio, this.onOpen, this.grip});

  final Json one;
  final StudioRepository studio;
  final VoidCallback? onOpen;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (who, next) = (_whoOf(one), mapOf(one['next']));
    final to = '${next['to']}';
    final open = onOpen == null
        ? null
        : PageAct.taking(studioSay(strings, 'stage.open'), (_) async => onOpen!());
    Json? told;
    final move = to == 'approved'
        ? null
        : moveAct(
            strings,
            name: ownWords(strings, one['employee']) ?? '',
            to: to,
            reads: () async => told = await studio.builder(idOf(mapOf(one['version'])['id'])),
            send: (reason) => studio.move(told!, to: to, of: next['of'], reason: reason),
          );

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) {
          final name = Text(
            isolated(who.name(strings)),
            style: context.type.headlineSmall,
            maxLines: 2,
          );

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip == null) name else BesideGrip(grip, child: name),
              Row(
                spacing: Space.three,
                children: [
                  WhoFace(who, size: 64, isMarked: false),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      spacing: 2,
                      children: [
                        ProseText(
                          studioSay(strings, 'stage.yours.$to'),
                          style: context.type.titleMedium,
                        ),
                        ProseText(_aboutOf(strings, one), style: context.type.bodyMedium),
                        if (one['since'] != null)
                          ProseText(
                            studioSay(strings, 'stage.since', {
                              'when': dayOf(context, one['since']),
                            }),
                            style: context.type.bodySmall,
                          ),
                      ],
                    ),
                  ),
                ],
              ),
              ActBar(first: move ?? open, others: [if (move != null) ?open]),
            ],
          );
        },
      ),
    );
  }
}

/// One on the way: who, since when, what is in the way of the next stage, and whether it is the reader's.
class _StageRow extends StatelessWidget {
  const _StageRow(this.one, {required this.onTap});

  final Json one;
  final VoidCallback? onTap;

  /// Nothing is said of what comes next where the server did not look at it.
  static String? _says(BuildContext context, Json? next) {
    if (next == null) return null;
    final strings = Strings.of(context);
    final way = rowsOf(next['in_the_way']);
    if (way.isNotEmpty) {
      final first = saysOf(strings, way.first) ?? '';

      return way.length == 1
          ? first
          : strings.plural('workforce.studio.stage.lacks', way.length, {'first': first});
    }

    return next['you_may'] == true
        ? studioSay(strings, 'stage.yours.${next['to']}')
        : studioSay(strings, 'stage.others', {'rights': rightsOf(context, next)});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final says = _says(context, mapOrNull(one['next']));

    return EntryRow(
      lead: WhoFace(_whoOf(one), size: 44, isMarked: false),
      name: _whoOf(one).name(strings),
      about: _aboutOf(strings, one),
      beneath: Padding(
        // Under the name and not under the face.
        padding: const EdgeInsetsDirectional.only(start: 44 + Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: 2,
          children: [
            if (says != null) ProseText(says),
            if (one['since'] != null)
              Quiet(studioSay(strings, 'stage.since', {'when': dayOf(context, one['since'])})),
          ],
        ),
      ),
      goesOn: onTap != null,
      onTap: onTap,
    );
  }
}
