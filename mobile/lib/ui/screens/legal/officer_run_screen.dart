/// One run of the legal officer: how it ended over the course of its steps and what each left behind, what it could not do
/// gripping into that, then each step with its records, and on whose authority and in whose books it worked.
///
/// What could not be done stands above what was. A run that did half its work is not to be read as one that found nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/money.dart' show Decimal;
import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart' hide Choice;
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show SmallWords, gripped;
import 'compliance_pieces.dart' show Folded, RecordName, newsOfSignal;
import 'law_pieces.dart' show IfAny;
import 'legal_links.dart';
import 'officer_pieces.dart';
import 'officer_run_course.dart';
import 'paper_pieces.dart';
import 'review_pieces.dart' show ConclusionWord, StepNumber;

class OfficerRunScreen extends StatelessWidget {
  const OfficerRunScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RecordPage<Json>(
      title: strings('legal.officer.title'),
      hasSides: true,
      load: () => officerRun(auth.api, id),
      words: () async => const {},
      open: (other) => OfficerRunScreen(auth: auth, filters: filters, id: other),
      notFound: (
        title: strings('legal.officer.run.notHere'),
        body: strings('legal.officer.run.notHereBody'),
      ),
      regions: (context, answer, _) {
        final run = mapOf(answer['data']);
        final undone = undoneOf(strings, run);
        final steps = [for (final step in rowsOf(run['steps'])) RunStep(step)];

        return [
          Sides([
            ...gripped(
              context,
              above: (grip) => _Ending(run, steps: steps, grip: grip),
              below: undone.isEmpty ? null : (grip) => _Undone(undone, grip: grip),
            ),
            if (steps.isNotEmpty)
              Aside(
                RowPanel(
                  title: strings('legal.officer.run.steps'),
                  children: [
                    for (final (index, step) in steps.indexed)
                      _Step(step, at: index + 1, auth: auth, filters: filters),
                  ],
                ),
              ),
            Aside(_Facts(run, note: saidOf(strings, mapOf(answer['meta'])['note']))),
          ]),
        ];
      },
    );
  }
}

/// How it ended, what it came to, and the course of its steps.
class _Ending extends StatelessWidget {
  const _Ending(this.run, {required this.steps, this.grip});

  final Json run;
  final List<RunStep> steps;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String many(String key, int n) => strings.plural('legal.officer.run.$key', n);
    int count(String name) => idOf(run[name] ?? 0);

    final (made, moved, times) = (count('made'), count('moved'), count('times_taken_up'));
    final isRunning = mapOf(run['state'])['code'] == 'running';
    final isDrawn = steps.any((step) => step.left.isNotEmpty);

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              strings('legal.officer.run.title', {
                'date': isolated(formats.dateTime(run['started_at'] as String?)),
              }),
              about: [saidOf(strings, run['cause'])],
              beneath: switch (run['late_since']) {
                final String due => strings('legal.officer.runs.late', {
                  'date': isolated(formats.date(due)),
                }),
                _ => null,
              },
            ),
            ConclusionWord(saidOf(strings, run['state']) ?? '', about: saidOf(strings, run['why'])),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                if (made > 0) _Told(many('made', made), hue: isDrawn ? madeHue : null),
                if (moved > 0) _Told(many('moved', moved), hue: isDrawn ? movedHue : null),
                if (made == 0 && moved == 0 && !isRunning)
                  _Told(strings('legal.officer.run.nothing')),
                if (times > 1) _Told(many('again', times - 1)),
              ],
            ),
            if (isDrawn)
              RunCourse(steps, grip: grip)
            else
              AboveGrip(grip, child: const SizedBox.shrink()),
          ],
        ),
      ),
    );
  }
}

/// A sentence about the whole run, with the bead that stands for it in the drawing.
class _Told extends StatelessWidget {
  const _Told(this.words, {this.hue});

  final String words;
  final HueStep Function(Spectrum hues)? hue;

  @override
  Widget build(BuildContext context) => Row(
    spacing: Space.three,
    children: [
      if (hue case final hue?)
        SizedBox.square(
          dimension: 12,
          child: DecoratedBox(decoration: bead(context, hue(context.hues).hue)),
        ),
      Expanded(child: ProseText(words, style: context.type.bodyMedium)),
    ],
  );
}

/// What it could not do, under the step it was in or the company it was not let into, with how many there are of each.
class _Undone extends StatelessWidget {
  const _Undone(this.undone, {this.grip});

  final List<Undone> undone;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    block: (hues) => hues.amber,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          BesideGrip(
            grip,
            child: Headline(
              Strings.of(context)('legal.officer.run.undoneTitle'),
              beside: Digits(
                Decimal.tryParse(undone.length)!,
                style: FigureSize.head.style(context),
              ),
            ),
          ),
          ShortList(first: 4, [
            for (final one in undone)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.two),
                child: MergeSemantics(
                  child: Row(
                    spacing: Space.four,
                    children: [
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            ProseText(one.what, style: context.type.titleSmall),
                            ProseText(named(one.step), style: context.type.bodySmall),
                          ],
                        ),
                      ),
                      if (one.count > 1)
                        Digits(Decimal.tryParse(one.count)!, style: FigureSize.row.style(context)),
                    ],
                  ),
                ),
              ),
          ]),
        ],
      ),
    ),
  );
}

/// One step with how much it left, and under it what it counted, the records it made or moved on, and those it read.
class _Step extends StatelessWidget {
  const _Step(this.own, {required this.at, required this.auth, required this.filters});

  final RunStep own;

  /// Which it is, counted from one, as under the drawing.
  final int at;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final state = mapOf(own.step['state']);
    final said = saidOf(strings, state);
    final isDone = state['code'] == 'done';
    final formats = formatsOf(context);

    return FoldRow(
      lead: StepNumber(at),
      name: own.name(strings),
      state: isDone || said == null
          ? null
          : NewsMark(said, news: newsOfSignal(stepSignal(state['code']))),
      figureText: own.left.isEmpty ? null : formats.count(own.left.length),
      under: own.left.isEmpty ? null : formats.list(own.kinds(strings)),
      within: (context) => _within(context, isDone ? said : null),
    );
  }

  /// The records it read, where more than three of one name are one line that opens on each of them.
  List<Widget> _alike(Strings strings, List<Json> items, Set<String?> agreed) {
    final groups = <String, List<Json>>{};
    for (final item in items) {
      groups
          .putIfAbsent('${_nameOf(strings, item)}|${saidOf(strings, item['kind'])}', () => [])
          .add(item);
    }
    Widget line(Json item) => _Item(item, agreed: agreed, auth: auth, filters: filters);

    return [
      for (final alike in groups.values)
        if (alike.length <= 3)
          for (final item in alike) line(item)
        else
          Builder(
            builder: (context) => FoldRow(
              name: _nameOf(strings, alike.first),
              about: agreed.isEmpty ? saidOf(strings, alike.first['kind']) : null,
              figureText: formatsOf(context).count(alike.length),
              within: (context) => ShortList(first: 5, [for (final item in alike) line(item)]),
            ),
          ),
    ];
  }

  Widget _within(BuildContext context, String? usual) {
    final strings = Strings.of(context);
    final seen = rowsOf(own.step['seen']);
    final hidden = idOf(own.step['items_not_named'] ?? 0);
    final kinds = {for (final item in own.left) saidOf(strings, item['kind'])};
    final readKinds = {for (final item in own.read) saidOf(strings, item['kind'])};
    final states = {for (final item in own.left) saidOf(strings, item['stands_as'])};
    // What all of them agree on: the row has it already, or it is said once over them.
    final agreed = {if (kinds.length == 1) ...kinds, if (states.length == 1) ...states};

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        SmallWords([
          together(strings, [
            strings('legal.officer.run.under', {
              'operation': saidOf(strings, own.step['operation']) ?? '',
            }),
            usual,
          ]),
        ]),
        if (seen.isNotEmpty)
          Pairs([
            for (final one in seen)
              (saidOf(strings, one) ?? '', formatsOf(context).count(idOf(one['count'] ?? 0))),
          ]),
        if (own.left.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (kinds.length == 1 && !own.kinds(strings).contains(kinds.first))
                SmallWords([kinds.first]),
              ShortList(first: 5, [
                for (final item in own.left)
                  _Item(item, agreed: agreed, auth: auth, filters: filters),
              ]),
            ],
          ),
        if (own.read.isNotEmpty)
          Folded(
            title: strings.plural('legal.officer.run.readTitle', own.read.length),
            bare: true,
            children: [
              if (readKinds.length == 1) SmallWords([readKinds.first]),
              ShortList(
                first: 8,
                _alike(strings, own.read, readKinds.length == 1 ? readKinds : const {}),
              ),
            ],
          ),
        if (hidden > 0) SmallWords([strings.plural('legal.officer.run.notNamed', hidden)]),
      ],
    );
  }
}

/// What a record is called, or what it is where the reader may not read its name.
String _nameOf(Strings strings, Json item) =>
    inLanguage(strings, item['title'], item['title_ar']) ??
    strings('legal.officer.run.unnamed', {'kind': saidOf(strings, item['kind']) ?? ''});

/// A record under its own name, or under what it is where the reader may not read its name.
class _Item extends StatelessWidget {
  const _Item(this.item, {this.agreed = const {}, required this.auth, required this.filters});

  final Json item;

  /// What is said over all of them already.
  final Set<String?> agreed;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final kind = saidOf(strings, item['kind']) ?? '';
    final rests = mapOrNull(item['rests_on']);
    final cause = rests == null
        ? null
        : inLanguage(strings, rests['title'], rests['title_ar']) ?? saidOf(strings, rests);
    final state = saidOf(strings, item['stands_as']);
    final open = legalLink(context, item['to'] as String?, auth: auth, filters: filters);

    return EntryRow(
      name: _nameOf(strings, item),
      about: together(strings, [
        // A suggestion that is called one twice says nothing more by it.
        for (final said in {kind, state})
          if (!agreed.contains(said)) said,
        if (cause != null) strings('legal.officer.run.because', {'what': named(cause)}),
      ]).ifAny,
      goesOn: open != null,
      onTap: open,
    );
  }
}

/// When it worked, on whose word, in whose books, and whether a model had a hand in it.
class _Facts extends StatelessWidget {
  const _Facts(this.run, {this.note});

  final Json run;
  final String? note;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.officer.run.$key');
    final hidden = idOf(run['companies_not_named'] ?? 0);
    final books = [
      for (final one in rowsOf(run['companies'])) named(one['name']),
      if (hidden > 0) strings.plural('legal.officer.run.hiddenBooks', hidden),
    ];

    return Tile(
      child: FootNote.under(
        note,
        Pairs([
          (said('began'), isolated(formats.dateTime(run['started_at'] as String?))),
          if (run['finished_at'] case final String at)
            (said('ended'), isolated(formats.dateTime(at))),
          if (mapOf(run['on_authority_of'])['name'] case final whose?)
            (said('authority'), named(whose)),
          if (mapOf(run['asked_by'])['name'] case final who?) (said('askedBy'), named(who)),
          (said('books'), books.isEmpty ? said('noBooks') : together(strings, books)),
          (said('model'), said(run['asked_a_model'] == true ? 'modelUsed' : 'modelNone')),
        ]),
      ),
    );
  }
}
