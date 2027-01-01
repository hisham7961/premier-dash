/// Each time one period was approved, as it was signed then, and everything that was done to it since
/// it was opened.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/closing.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../kit/kit.dart';
import '../../widgets/figure_text.dart' show inOwnOrder;
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'closing_acts.dart';
import 'compliance_pieces.dart' show FirstFew;
import 'law_pieces.dart' show IfAny;
import 'market_pieces.dart' show Rights;
import 'paper_pieces.dart';

/// Acts shown before somebody asks for the rest.
const _recent = 15;

class ClosingPast extends StatelessWidget {
  const ClosingPast({super.key, required this.desk, required this.one, this.beside = const []});

  final Desk desk;
  final Json one;

  /// What the page knows of the period besides.
  final List<Widget> beside;

  @override
  Widget build(BuildContext context) {
    final versions = rowsOf(one['versions']);

    return Sides([
      // What was approved is short, and everything that was done is long.
      if (versions.isNotEmpty) Aside(_Versions(versions, desk: desk, one: one)),
      AsyncSection<Json>(
        // Whatever was done to the period since is one more line of it.
        key: ValueKey('${one['status']}/${chainOf(mapOf(one['readiness'])).length}'),
        rows: 6,
        load: () => desk.closing.history(idOf(one['id'])),
        builder: (context, answer) => _Trail(answer),
      ),
      for (final piece in beside) Aside(piece),
    ]);
  }
}

String _versionName(BuildContext context, Object? number) => Strings.of(context)(
  'legal.closing.versions.one',
  {'n': isolated(formatsOf(context).count(number as num?))},
);

class _Versions extends StatelessWidget {
  const _Versions(this.versions, {required this.desk, required this.one});

  final List<Json> versions;
  final Desk desk;
  final Json one;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final acts = ClosingActs(context, desk, one);
    // The file has the taxes of the period in it.
    final mayPack = desk.auth.may('reports.export') && desk.auth.may('tax.export');
    String said(String key, [Json? args]) => strings('legal.closing.versions.$key', args);
    String day(Object? on) => isolated(formatsOf(context).date('${on ?? ''}'));

    Widget version(int at, Json row) {
      final number = idOf(row['number']);
      final ended = mapOrNull(row['ended']);
      final prepared = listOf(row['prepared_by']);
      // That its figures have moved is known before its end is written down: the lead of the page says so at once.
      final stands =
          row['in_force'] == true && mapOf(one['readiness'])['state'] != 'approval_invalidated';

      return FoldRow(
        name: _versionName(context, number),
        // The latest stands open: the others are asked for.
        isOpen: at == 0,
        state: NewsMark(said(stands ? 'stands' : 'ended'), news: stands ? News.good : News.calm),
        about: [
          said('signed', {
            'names': someOf(strings, [for (final who in rowsOf(row['approved_by'])) who['name']]),
            'date': day(row['approved_at']),
          }),
          if (ended != null)
            said('endedOn', {
              'date': day(ended['at']),
              'how': inLanguage(strings, ended['en'], ended['ar']) ?? '',
            }),
        ].join('\n'),
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (ended?['note'] case final note? when '$note'.trim().isNotEmpty) QuoteText('$note'),
            if (row['reviewed_by'] != null || prepared.isNotEmpty)
              ProseText(
                [
                  if (row['reviewed_by'] case final who?) said('reviewed', {'name': named(who)}),
                  if (prepared.isNotEmpty) said('prepared', {'names': someOf(strings, prepared)}),
                ].join('\n'),
                style: context.type.bodySmall,
              ),
            Text(said('signedOn'), style: context.type.titleSmall),
            AsyncSection<Json>(
              rows: 2,
              load: () => desk.closing.version(idOf(one['id']), number),
              builder: (context, kept) => _SignedOn(kept),
            ),
            if (mayPack) ActRow([acts.packVersion(number, _versionName(context, number))]),
          ],
        ),
      );
    }

    return RowPanel(
      title: said('title'),
      about: said('note'),
      children: [for (final (at, row) in versions.indexed) version(at, row)],
    );
  }
}

/// What one version was signed on: when the books had been read, what was not done, what was accepted
/// as missing and what was explained.
class _SignedOn extends StatelessWidget {
  const _SignedOn(this.kept);

  final Json kept;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final on = mapOrNull(kept['signed_on']);
    String said(String key, [Json? args]) => strings('legal.closing.versions.$key', args);
    String what(String key, Json row, String field) =>
        said(key, {'what': written(inLanguage(strings, row[field], row['${field}_ar']) ?? '')});

    final steps = rowsOf(on?['checklist']);
    final done = steps.where((step) => step['complete'] == true).length;
    final lines = [
      if (on == null)
        said('notKept')
      else ...[
        if (on['books_read_at'] case final read?)
          said('readAt', {'date': isolated(formats.dateTime('$read'))}),
        said('steps', {
          'done': isolated(formats.count(done)),
          'all': isolated(formats.count(steps.length)),
        }),
        for (final step in steps)
          if (step['complete'] != true) what('left', step, 'label'),
        for (final row in rowsOf(on['missing_data']))
          if (row['status'] == 'open') what('missing', row, 'subject'),
        for (final row in rowsOf(on['accepted_as_missing'])) what('accepted', row, 'missing'),
        for (final row in rowsOf(on['explained'])) what('explained', row, 'label'),
      ],
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 6,
      children: [
        for (final line in lines) ProseText(line, style: Theme.of(context).textTheme.bodySmall),
      ],
    );
  }
}

/// Everything done with the period, day by day, under the version it belongs to once there has been more than one.
///
/// What one person did several times on one day, such as the steps they marked as done, is one row that names each.
class _Trail extends StatelessWidget {
  const _Trail(this.answer);

  final Json answer;

  /// Whether the second goes on with what the first did. Words somebody typed stay with the act they were typed for, and what
  /// says nothing but that it was done stays a row of its own: twice is twice.
  static bool _goesOn(Json first, Json second) =>
      first['action'] == second['action'] &&
      first['by'] == second['by'] &&
      listOf(first['about']).isNotEmpty &&
      listOf(second['about']).isNotEmpty &&
      '${first['why'] ?? ''}${second['why'] ?? ''}'.trim().isEmpty;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final acts = rowsOf(answer['data']);
    final several = {for (final row in acts) row['version']}.length > 1;
    String said(String key, [Json? args]) => strings('legal.closing.history.$key', args);
    String hour(Json row) => isolated(formats.time('${row['at'] ?? ''}'));
    List<String> about(Json row) => [
      for (final about in rowsOf(row['about'])) ?inLanguage(strings, about['en'], about['ar']),
      if (row['until'] case final until?) said('until', {'date': isolated(formats.date('$until'))}),
    ];

    Widget act(List<Json> alike) {
      final row = alike.first;
      // Each has its hour where they were not done at once.
      final isAtOnce = {for (final one in alike) hour(one)}.length == 1;

      return EntryRow(
        name: strings.or('admin.audit.actions.${row['action']}', '${row['action']}'),
        figureText: isAtOnce ? hour(row) : null,
        about: [
          for (final one in alike)
            if (isAtOnce) ...about(one) else together(strings, [...about(one), hour(one)]),
        ].join('\n').ifAny,
        under: row['by'] == null ? strings('legal.frame.byItself') : named(row['by']),
        beneath: switch (row['why']) {
          final why? when '$why'.trim().isNotEmpty => QuoteText('$why'),
          _ => null,
        },
      );
    }

    return FirstFew(
      count: acts.length,
      most: _recent,
      builder: (context, shown, more) {
        final rows = <Widget>[];
        Json? before;
        var alike = <Json>[];
        void close() {
          if (alike.isNotEmpty) rows.add(act(alike));
          alike = [];
        }

        for (final row in acts.take(shown)) {
          final day = formats.dayOn(row['at']);
          final isOfAnother = before == null || before['version'] != row['version'];
          final isNewDay = isOfAnother || formats.dayOn(before['at']) != day;
          if (isNewDay || !_goesOn(before, row)) close();
          if (several && isOfAnother) rows.add(_Over(_versionName(context, row['version'])));
          if (isNewDay) rows.add(_Over(formats.date(day), isDay: true));
          alike.add(row);
          before = row;
        }
        close();

        final isCut = mapOf(answer['meta'])['more'] == true;

        return RowPanel(
          title: said('title'),
          about: said(acts.isEmpty ? 'none' : 'note'),
          foot: more.isEmpty && !isCut
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.two,
                  children: [
                    ...more,
                    if (isCut) ProseText(said('more'), style: context.type.bodySmall),
                  ],
                ),
          children: rows,
        );
      },
    );
  }
}

/// The day, or the version, that the rows under it belong to.
class _Over extends StatelessWidget {
  const _Over(this.words, {this.isDay = false});

  final String words;
  final bool isDay;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsetsDirectional.only(top: Space.three),
    child: Semantics(
      header: true,
      child: Text(
        isDay ? inOwnOrder(words) : words,
        style: isDay
            ? context.type.bodySmall?.copyWith(color: context.shades.text2)
            : context.type.titleSmall,
      ),
    ),
  );
}
