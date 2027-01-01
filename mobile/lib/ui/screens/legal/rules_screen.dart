/// The rules of every place: what somebody is preparing and what it waits for, and what is on
/// record, in force or not.
///
/// A version is brought in here from a file. It is written on the page of its subject, and a rule a step
/// at a time on a page of its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart';
import '../../../models/json.dart';
import '../../../models/law.dart';
import '../../../models/legal_view.dart';
import '../../../models/papers.dart';
import '../../../models/sources.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Caution;
import '../../widgets/figures.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'bring_pack.dart';
import 'jurisdiction_screen.dart' show RuleInForce;
import 'law_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'paper_pieces.dart';
import 'report_line.dart';
import 'searched_list.dart' show bothOf;
import 'source_pieces.dart' show SourceRights;

class RulesScreen extends StatelessWidget {
  const RulesScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final desk = Desk(auth: auth, filters: filters, entity: const {});

    return LegalPage(
      module: LegalModule.rules,
      title: Strings.of(context)('legal.law.title'),
      auth: auth,
      filters: filters,
      follows: const {ViewPart.place},
      // An adviser from outside reads the law of the place of whoever engaged them.
      entity: auth.fromOutside,
      regions: (context, subject) => auth.fromOutside
          ? _forAnAdviser(context, desk, subject)
          : [
              AsyncSection<Json>(
                rows: 6,
                panel: true,
                load: () => desk.rules.subjects(subject.view),
                builder: (context, answer) => _Rules(
                  desk: desk,
                  inHand: () => desk.rules.inHand(subject.view),
                  subjects: rowsOf(answer['data']),
                  viewed: subject.viewed,
                ),
              ),
            ],
    );
  }

  /// The same sheet, open on the place of whoever engaged them, whose subjects open on their rules. What
  /// is still being prepared is with those who prepare it.
  List<Widget> _forAnAdviser(BuildContext context, Desk desk, LegalSubject subject) {
    final place = mapOrNull(subject.entity['jurisdiction']);

    return [
      AsyncSection<(Json, Json?)>(
        rows: 6,
        panel: true,
        load: () => bothOf(
          desk.rules.subjects(subject.view),
          // What governs is asked for again in its own place where it did not come.
          place == null
              ? Future<Json?>.value(const {})
              : desk.rules
                    .inForce(idOf(place['id']))
                    .then<Json?>((answer) => mapOf(answer['data']), onError: (Object _) => null),
        ),
        builder: (context, answers) => _Rules(
          desk: desk,
          subjects: rowsOf(answers.$1['data']),
          viewed: subject.viewed,
          theirs: place,
          inForce: answers.$2,
        ),
      ),
    ];
  }
}

class _Rules extends StatefulWidget {
  const _Rules({
    required this.desk,
    required this.subjects,
    required this.viewed,
    this.inHand,
    this.theirs,
    this.inForce = const {},
  });

  final Desk desk;

  /// Asks for what is being prepared. The sheet of the law stands without its answer. Null for an adviser from outside.
  final Future<Json> Function()? inHand;
  final List<Json> subjects;

  /// Only one place's rules are asked for.
  final bool viewed;

  /// The place of whoever engaged an adviser from outside, and the rules that govern it.
  final Json? theirs;

  /// Null where they did not come.
  final Json? inForce;

  @override
  State<_Rules> createState() => _RulesState();
}

class _RulesState extends State<_Rules> {
  /// The place whose law alone is read under the sheet.
  late Object? _place =
      widget.subjects.any((pack) => mapOf(pack['jurisdiction'])['id'] == widget.theirs?['id'])
      ? widget.theirs!['id']
      : null;

  Desk get desk => widget.desk;

  /// What governs, once it came in its own place.
  Json? _heard;
  Json? get _law => widget.inForce ?? _heard;

  Future<Json> _askAgain() async {
    final law = mapOf((await desk.rules.inForce(idOf(widget.theirs!['id'])))['data']);
    if (mounted) setState(() => _heard = law);

    return law;
  }

  Future<void> _open(Object? subject, {Object? version}) async {
    await openSubject(context, desk, subject, version: version);
    if (mounted) await SectionedPage.refresh(context);
  }

  Future<void> _brought(Object made) async {
    if (made is! Json) return;
    await _open(mapOf(made['pack'])['id'], version: mapOf(made['version'])['id']);
  }

  static bool _isInForce(Json pack) => mapOf(pack['standing'])['code'] == 'in_force';

  /// The words of nearly every row, said once under them.
  static String? _usual(Iterable<String> all) {
    final times = <String, int>{};
    for (final one in all) {
      times[one] = (times[one] ?? 0) + 1;
    }
    final most = times.entries.fold<MapEntry<String, int>?>(
      null,
      (best, one) => best == null || one.value > best.value ? one : best,
    );

    return most != null && most.value > 2 && most.value * 2 > all.length ? most.key : null;
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final bring = desk.keepsSources
        ? ActRow([
            RecordAct.asking(strings('legal.law.bringIn'), () => BringPack(desk: desk)),
          ], done: _brought)
        : null;
    final hasSheet = widget.subjects.isNotEmpty;

    Widget waiting(Json answer, Cuts? grip) {
      final hand = rowsOf(answer['data']);
      if (hand.isEmpty && !hasSheet) return const SizedBox.shrink();

      return _InHand(
        rows: hand,
        total: (mapOf(answer['meta'])['total'] as num?)?.toInt() ?? 0,
        nothing: strings(widget.viewed ? 'legal.view.nothing' : 'legal.law.nothingInHand'),
        act: hasSheet ? bring : null,
        onOpen: _open,
        grip: grip,
      );
    }

    final fromOutside = desk.auth.fromOutside;
    final below = switch (widget.inHand) {
      final ask? => ([Cuts? grip]) => AsyncSection<Json>(
        called: strings('legal.law.inHand'),
        grip: grip,
        load: ask,
        builder: (context, answer) => waiting(answer, grip),
      ),
      null when widget.theirs == null => null,
      null when _law == null => ([Cuts? grip]) => AsyncSection<Json>(
        called: strings('legal.place.rulesInForce'),
        grip: grip,
        load: _askAgain,
        builder: (context, _) => _governing(grip),
      ),
      null => _governing,
    };
    final holds = hasSheet && below != null && Gripping.isFor(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (holds)
          Gripping(above: (grip) => _sheet(context, strings, grip), below: below)
        else ...[
          if (hasSheet)
            _sheet(context, strings)
          else
            Tile(
              title: strings('legal.law.onRecord'),
              rank: Rank.lead,
              child: Blank(
                sign: Signs.map,
                title: strings(widget.viewed ? 'legal.view.nothing' : 'legal.law.nothingOnRecord'),
                act: bring == null ? null : IntrinsicWidth(child: bring),
              ),
            ),
          ?below?.call(),
        ],
        if (hasSheet || _others.isNotEmpty) _rows(context, strings),
        if (!fromOutside) ...[
          RowPanel(
            children: [
              EntryRow(
                name: strings('legal.law.toPlaces'),
                goesOn: true,
                onTap: () => openPage<void>(
                  context,
                  LegalModule.jurisdictions.screen(desk.auth, desk.filters),
                ),
              ),
            ],
          ),
          ?reportLine(context, 'legal_rules', auth: desk.auth, filters: desk.filters),
        ],
        ExplainNotes([
          strings('legal.law.howShips'),
          strings('legal.law.howApproved'),
          if (!fromOutside) strings('legal.law.howModel'),
        ], title: strings('legal.law.howTitle')),
      ],
    );
  }

  List<Json> get _governs => rowsOf(_law?['governing']);

  /// Two versions that claim one day: neither is called the law.
  List<Json> get _contested => [
    for (final group in rowsOf(_law?['ambiguous'])) ...rowsOf(group['versions']),
  ];

  List<Json> _rulesOf(Json pack) => [
    for (final rule in _governs)
      if (mapOf(rule['rule'])['country_pack_id'] == pack['id']) rule,
  ];

  /// The rules that hold there and belong to no subject of the sheet.
  List<Json> get _others {
    final known = {for (final pack in widget.subjects) pack['id']};
    return [
      for (final rule in _governs)
        if (!known.contains(mapOf(rule['rule'])['country_pack_id'])) rule,
    ];
  }

  /// How many rules govern the business that engaged this adviser, and the ones nobody can call the law.
  Widget _governing([Cuts? grip]) {
    final place = widget.theirs!;
    final contested = _contested;

    return Tile(
      block: (hues) => hues.sky,
      grip: grip,
      child: Builder(
        builder: (context) {
          final strings = Strings.of(context);

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              BesideGrip(grip, child: Headline(strings('legal.place.rulesInForce'))),
              if (_governs.isEmpty && contested.isEmpty)
                ProseText(strings('legal.place.noRuleNow'), style: context.type.bodyMedium)
              else
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Digits(
                    Decimal.tryParse('${_governs.length}'),
                    style: FigureSize.high.style(context),
                  ),
                ),
              for (final rule in contested)
                RuleInForce(rule, desk: desk, state: News.critical, saysDays: true),
              EntryRow(
                name: isolated(nameOf(strings, place) ?? ''),
                goesOn: true,
                onTap: () => openPlace(context, desk, place['id']),
              ),
            ],
          );
        },
      ),
    );
  }

  /// Every place with its subjects as fields. A place that is pressed is read alone underneath.
  Widget _sheet(BuildContext context, Strings strings, [Cuts? grip]) {
    final topics = <Object?, String>{
      for (final pack in widget.subjects)
        pack['topic']: saidOf(strings, pack['topic_name']) ?? titleIn(strings, pack) ?? '',
    };
    final places = <Object?, List<Json>>{};
    for (final pack in widget.subjects) {
      (places[mapOf(pack['jurisdiction'])['id']] ??= []).add(pack);
    }
    int inForce(List<Json> packs) => packs.where(_isInForce).length;
    final order = places.entries.toList()
      ..sort((a, b) => inForce(b.value).compareTo(inForce(a.value)));
    // The subjects most places have stand first, so that what is missing is at the end of a line.
    int held(Object? topic) =>
        places.values.where((packs) => packs.any((pack) => pack['topic'] == topic)).length;
    final across = topics.keys.toList()..sort((a, b) => held(b).compareTo(held(a)));
    final hatched = widget.subjects.any((pack) => !_isInForce(pack));

    return Tile(
      title: strings('legal.law.onRecord'),
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Wrap(
                crossAxisAlignment: WrapCrossAlignment.end,
                spacing: Space.three,
                children: [
                  Digits(
                    Decimal.tryParse('${inForce(widget.subjects)}'),
                    style: FigureSize.lead.style(context),
                  ),
                  Padding(
                    padding: const EdgeInsets.only(bottom: Space.two),
                    child: Text(
                      strings('legal.law.inForceToday'),
                      style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: Space.two),
              for (final MapEntry(key: id, value: packs) in order)
                _PlaceLine(
                  name: isolated(nameOf(strings, packs.first['jurisdiction']) ?? ''),
                  count: strings.plural('legal.place.inForce', inForce(packs)),
                  figure: formatsOf(context).count(inForce(packs)),
                  fields: [
                    for (final topic in across)
                      switch (packs.where((pack) => pack['topic'] == topic)) {
                        final some when some.isEmpty => Held.nothing,
                        final some => some.any(_isInForce) ? Held.inForce : Held.notYet,
                      },
                  ],
                  isChosen: _place == id,
                  isBack: _place != null && _place != id,
                  onTap: () => setState(() => _place = _place == id ? null : id),
                ),
              const SizedBox(height: Space.three),
              // The foot of the piece keeps half of its width where the next one grips into it.
              AboveGrip(
                grip,
                child: Text(
                  [
                    if (hatched) strings('legal.law.sheetOpen'),
                    strings('legal.law.sheetEmpty'),
                  ].join(' '),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  /// The subjects by name, each opening on the places it holds in; of a chosen place, its subjects alone.
  Widget _rows(BuildContext context, Strings strings) {
    final chosen = [
      for (final pack in widget.subjects)
        if (_place == null || mapOf(pack['jurisdiction'])['id'] == _place) pack,
    ];
    String? line(Json pack) => switch (mapOrNull(pack['version'])) {
      final version? => versionLine(strings, version),
      _ => null,
    };
    final usual = _usual([for (final pack in chosen) ?line(pack)]);

    Widget row(Json pack, {required bool byPlace}) {
      final topic = saidOf(strings, pack['topic_name']) ?? '';
      final place = nameOf(strings, pack['jurisdiction']) ?? '';
      final title = titleIn(strings, pack) ?? '';
      // A title made of the subject and the place says nothing the two did not.
      final own = title.contains(topic) && title.contains(place) ? null : isolated(title);
      final held = line(pack);
      final name = isolated(byPlace ? place : topic);
      final state = _isInForce(pack)
          ? null
          : NewsMark(
              saidOf(strings, pack['standing']) ?? '',
              news: News.from(context, standingTone(context, mapOf(pack['standing'])['code'])),
            );
      final about = together(strings, [
        own,
        if (pack['test_only'] == true) strings('legal.law.invented'),
        if (held != usual) held,
      ]);
      final rules = _rulesOf(pack);
      final version = mapOf(pack['version']);
      if (rules.isNotEmpty) {
        return FoldRow(
          name: name,
          state: state,
          about: about.ifAny,
          figureText: formatsOf(context).count(rules.length),
          within: (context) => Column(
            children: [
              for (final rule in rules)
                RuleInForce(
                  rule,
                  desk: desk,
                  saysDays:
                      rule['effective_from'] != version['effective_from'] ||
                      rule['effective_to'] != version['effective_to'],
                ),
            ],
          ),
        );
      }
      final opens = !desk.auth.fromOutside;

      return EntryRow(
        name: name,
        state: state,
        about: about.ifAny,
        goesOn: opens,
        onTap: opens ? () => _open(pack['id']) : null,
      );
    }

    final byTopic = <Object?, List<Json>>{};
    for (final pack in chosen) {
      (byTopic[pack['topic']] ??= []).add(pack);
    }

    return RowPanel(
      title: _place == null
          ? strings('legal.law.bySubject')
          : isolated(nameOf(strings, chosen.first['jurisdiction']) ?? ''),
      foot: _others.isEmpty || (_place != null && _place != widget.theirs?['id'])
          ? null
          : Column(
              children: [for (final rule in _others) RuleInForce(rule, desk: desk, saysDays: true)],
            ),
      about: usual == null
          ? null
          : strings('legal.law.sameForMost', {
              'name': strings('legal.law.version'),
              'value': usual,
            }),
      beside: _place == null
          ? null
          : WordLink(
              strings('legal.view.everyPlace'),
              onPressed: () => setState(() => _place = null),
            ),
      children: [
        if (_place != null)
          for (final pack in chosen) row(pack, byPlace: false)
        else
          for (final packs in byTopic.values)
            if (packs.length == 1)
              row(packs.single, byPlace: false)
            else
              FoldRow(
                name: isolated(saidOf(strings, packs.first['topic_name']) ?? ''),
                figureText: formatsOf(context).count(packs.length),
                about: together(strings, [
                  for (final pack in packs.take(3)) nameOf(strings, pack['jurisdiction']),
                  if (packs.length > 3) '…',
                ]),
                within: (context) =>
                    Column(children: [for (final pack in packs) row(pack, byPlace: true)]),
              ),
      ],
    );
  }
}

/// One place of the sheet: its name, its fields and how many are in force, pressed as a whole.
class _PlaceLine extends StatelessWidget {
  const _PlaceLine({
    required this.name,
    required this.count,
    required this.figure,
    required this.fields,
    required this.isChosen,
    required this.isBack,
    required this.onTap,
  });

  final String name;
  final String count;
  final String figure;
  final List<Held> fields;
  final bool isChosen;
  final bool isBack;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final large = MediaQuery.textScalerOf(context).scale(10) > 13;
    final words = Text(
      name,
      maxLines: 2,
      overflow: TextOverflow.ellipsis,
      style: (isChosen ? context.type.labelMedium : context.type.bodySmall)?.copyWith(
        color: isBack ? context.shades.text3 : context.shades.text,
        height: 1.25,
      ),
    );
    final drawn = Opacity(opacity: isBack ? 0.4 : 1, child: HeldFields(fields));
    final last = SizedBox(
      width: large ? 40 : 26,
      child: Text(
        figure,
        textAlign: TextAlign.end,
        style: context.type.labelLarge?.copyWith(
          color: isBack ? context.shades.text3 : context.shades.text,
        ),
      ),
    );

    return Semantics(
      button: true,
      selected: isChosen,
      label: strings(context),
      excludeSemantics: true,
      onTap: onTap,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.mark),
        child: ConstrainedBox(
          constraints: const BoxConstraints(minHeight: 44),
          child: large
              ? Padding(
                  padding: const EdgeInsets.symmetric(vertical: Space.two),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.one,
                    children: [
                      Row(
                        children: [
                          Expanded(child: words),
                          last,
                        ],
                      ),
                      drawn,
                    ],
                  ),
                )
              : Row(
                  children: [
                    SizedBox(width: 92, child: words),
                    const SizedBox(width: Space.two),
                    Expanded(child: drawn),
                    last,
                  ],
                ),
        ),
      ),
    );
  }

  String strings(BuildContext context) => together(Strings.of(context), [name, count]);
}

/// The versions being prepared: how many rules of each are ready and what the rest wait for. On the signal where one of
/// those steps is this reader's.
class _InHand extends StatelessWidget {
  const _InHand({
    required this.rows,
    required this.total,
    required this.nothing,
    required this.act,
    required this.onOpen,
    this.grip,
  });

  final List<Json> rows;
  final int total;

  /// What is said where nobody prepares anything.
  final String nothing;
  final Widget? act;
  final Cuts? grip;
  final Future<void> Function(Object? subject, {Object? version}) onOpen;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final can = context.findAncestorWidgetOfExactType<LegalPage>()?.auth.user;
    final isMine = rows.any(
      (row) => rowsOf(row['waiting']).any((one) => can?.can('${one['permission']}') ?? false),
    );

    return Tile(
      rank: isMine ? Rank.signal : Rank.usual,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            BesideGrip(
              grip,
              child: Headline(
                strings('legal.law.inHand'),
                beside: rows.isEmpty
                    ? null
                    : Text(formatsOf(context).count(total), style: FigureSize.head.style(context)),
              ),
            ),
            const SizedBox(height: Space.two),
            ProseText(
              rows.isEmpty ? nothing : strings('legal.law.inHandMeans'),
              style: context.type.bodySmall,
            ),
            ShortList([for (final row in rows) _version(context, strings, row)], first: 3),
            if (total > rows.length)
              ProseText(
                strings.plural('legal.law.moreInHand', total - rows.length),
                style: context.type.bodySmall,
              ),
            if (act != null) ...[const SizedBox(height: Space.two), act!],
          ],
        ),
      ),
    );
  }

  Widget _version(BuildContext context, Strings strings, Json row) {
    final (pack, version) = (mapOf(row['pack']), mapOf(row['version']));
    final waiting = rowsOf(row['waiting']);
    final byModel = (row['proposed_by_a_model'] as num?)?.toInt() ?? 0;
    final rules = (row['rules'] as num?)?.toInt() ?? 0;
    final done = (row['rules_done'] as num?)?.toInt() ?? 0;
    String count(int number) => formatsOf(context).count(number);
    final small = context.type.bodySmall;
    final ready =
        '${strings('legal.law.ready')}: ${rules == 0 ? strings('legal.place.noRules') : strings('legal.source.comparedOf', {'n': count(done), 'total': count(rules)})}';

    return EntryRow(
      name: isolated(titleIn(strings, pack) ?? ''),
      beneath: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.one,
        children: [
          Text(
            together(strings, [
              nameOf(strings, row['place']),
              named(version['version_label']),
              saidOf(strings, version['worded']),
              if (pack['test_only'] == true) strings('legal.law.invented'),
            ]),
            style: small,
          ),
          Row(
            spacing: Space.two,
            children: [
              Flexible(
                child: Text(
                  together(strings, [
                    ready,
                    if (byModel > 0) strings.plural('legal.place.byModel', byModel),
                  ]),
                  style: small,
                ),
              ),
              if (rules > 0)
                Expanded(
                  child: InHue(
                    (hues) => hues.lime,
                    child: Dots(done: done, of: rules),
                  ),
                ),
            ],
          ),
          for (final one in waiting)
            ProseText(
              strings('legal.law.waitsTimes', {
                'what': saidOf(strings, one),
                'rules': strings.plural('legal.law.rules', (one['count'] as num?)?.toInt() ?? 0),
              }),
              style: small,
            ),
          if (waiting.isEmpty && saidOf(strings, row['next']) != null)
            ProseText(saidOf(strings, row['next'])!, style: small),
        ],
      ),
      goesOn: true,
      onTap: () => onOpen(pack['id'], version: version['id']),
    );
  }
}
