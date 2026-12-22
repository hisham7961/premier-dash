/// One run of the legal officer: how it ended, on whose authority, whose books it read, what it could
/// not do, and then each step with what it left behind.
///
/// What could not be done stands above what was. A run that did half its work is not to be read as one
/// that found nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../data/officer_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/duties.dart' show saidOf;
import '../../../models/json.dart';
import '../../../models/officer.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_pieces.dart' show StateChip;
import 'legal_links.dart';
import 'market_pieces.dart' show StandingLead;
import 'officer_pieces.dart';
import 'paper_pieces.dart';

class OfficerRunScreen extends StatelessWidget {
  const OfficerRunScreen({super.key, required this.auth, required this.filters, required this.id});

  final AuthController auth;
  final FiltersController filters;
  final int id;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String said(String key, [Json? values]) => strings('legal.officer.run.$key', values);

    return RecordPage<Json>(
      title: strings('legal.officer.title'),
      load: () => officerRun(auth.api, id),
      words: () async => const {},
      open: (other) => OfficerRunScreen(auth: auth, filters: filters, id: other),
      notFound: (title: said('notHere'), body: said('notHereBody')),
      regions: (context, answer, _) {
        final run = mapOf(answer['data']);
        final undone = undoneOf(strings, run);
        final steps = rowsOf(run['steps']);
        final formats = formatsOf(context);

        return [
          RecordHead(
            title: said('title', {
              'date': isolated(formats.dateTime(run['started_at'] as String?)),
            }),
          ),
          _Ending(run: run, undone: undone.length),
          if (undone.isNotEmpty)
            Panel(
              title: said('undoneTitle'),
              rows: [
                for (final one in undone)
                  PanelRow(
                    children: [
                      ProseText(
                        _undone(strings, one, formats.count(one.count)),
                        style: Theme.of(context).textTheme.bodyLarge,
                      ),
                    ],
                  ),
              ],
            ),
          if (steps.isNotEmpty)
            Panel(
              title: said('steps'),
              rows: [for (final step in steps) _Step(step, auth: auth, filters: filters)],
            ),
          FootNote(saidOf(strings, mapOf(answer['meta'])['note'])),
        ];
      },
    );
  }

  static String _undone(Strings strings, Undone one, String count) {
    final line = strings('legal.officer.run.undoneIn', {'step': named(one.step), 'what': one.what});

    return one.count > 1
        ? strings('legal.officer.run.counted', {'what': line, 'n': isolated(count)})
        : line;
  }
}

/// How it ended and what it came to, over the facts about it.
class _Ending extends StatelessWidget {
  const _Ending({required this.run, required this.undone});

  final Json run;

  /// How many things it could not do.
  final int undone;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    String said(String key) => strings('legal.officer.run.$key');
    String many(String key, int n) => strings.plural('legal.officer.run.$key', n);
    int count(String name) => idOf(run[name] ?? 0);

    final state = mapOf(run['state'])['code'];
    final (made, moved, times) = (count('made'), count('moved'), count('times_taken_up'));
    final hidden = count('companies_not_named');
    final books = [for (final one in rowsOf(run['companies'])) named(one['name'])];
    final more = hidden > 0 ? many('hiddenBooks', hidden) : null;

    return StandingLead(
      label: said('label'),
      standing: saidOf(strings, run['state']) ?? '',
      signal: runSignal(state),
      why: saidOf(strings, run['why']),
      notes: [
        if (made > 0) many('made', made),
        if (moved > 0) many('moved', moved),
        if (made == 0 && moved == 0 && state != 'running') said('nothing'),
        if (undone > 0) many('undone', undone),
        if (times > 1) many('again', times - 1),
      ],
      facts: [
        Fact(said('began'), isolated(formats.dateTime(run['started_at'] as String?))),
        if (run['finished_at'] case final String at)
          Fact(said('ended'), isolated(formats.dateTime(at))),
        if (saidOf(strings, run['cause']) case final cause?) Fact(said('cause'), cause),
        if (mapOf(run['on_authority_of'])['name'] case final whose?)
          Fact(said('authority'), named(whose)),
        if (mapOf(run['asked_by'])['name'] case final who?) Fact(said('askedBy'), named(who)),
        Fact(
          said('books'),
          books.isEmpty ? more ?? said('noBooks') : formats.list(books),
          note: books.isEmpty ? null : more,
          quiet: books.isEmpty,
        ),
        Fact(said('model'), said(run['asked_a_model'] == true ? 'modelUsed' : 'modelNone')),
      ],
    );
  }
}

/// One step: how it ended, what it counted, what it made or moved on with the record each rests on,
/// and, folded, everything it read.
class _Step extends StatelessWidget {
  const _Step(this.step, {required this.auth, required this.filters});

  final Json step;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final items = rowsOf(step['items']);
    bool wasRead(Json item) => mapOf(item['part'])['code'] == 'read';
    final read = items.where(wasRead).toList();
    final hidden = idOf(step['items_not_named'] ?? 0);
    Widget line(Json item) => _Item(item, auth: auth, filters: filters);

    return PanelRow(
      children: [
        FigureRow(
          start: Text(saidOf(strings, step['name']) ?? '', style: text.titleMedium),
          end: StateChip(
            saidOf(strings, step['state']) ?? '',
            stepSignal(mapOf(step['state'])['code']),
          ),
        ),
        ProseText(
          strings('legal.officer.run.under', {
            'operation': saidOf(strings, step['operation']) ?? '',
          }),
          style: text.bodySmall,
        ),
        for (final one in rowsOf(step['seen']))
          Counted(
            '${saidOf(strings, one) ?? ''}:',
            formatsOf(context).count(idOf(one['count'] ?? 0)),
          ),
        for (final item in items)
          if (!wasRead(item)) line(item),
        if (read.isNotEmpty)
          FoldedPart(
            inset: 0,
            title: strings.plural('legal.officer.run.readTitle', read.length),
            children: [for (final item in read) line(item)],
          ),
        if (hidden > 0)
          ProseText(strings.plural('legal.officer.run.notNamed', hidden), style: text.bodySmall),
      ],
    );
  }
}

/// A record under its own name, or under what it is where the reader may not read its name.
class _Item extends StatelessWidget {
  const _Item(this.item, {required this.auth, required this.filters});

  final Json item;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final kind = saidOf(strings, item['kind']) ?? '';
    final name =
        inLanguage(strings, item['title'], item['title_ar']) ??
        strings('legal.officer.run.unnamed', {'kind': kind});
    final rests = mapOrNull(item['rests_on']);
    final cause = rests == null
        ? null
        : inLanguage(strings, rests['title'], rests['title_ar']) ?? saidOf(strings, rests);
    final state = saidOf(strings, item['stands_as']);
    final open = legalLink(context, item['to'] as String?, auth: auth, filters: filters);

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 2,
        children: [
          if (open == null) ProseText(name, style: text.bodyLarge) else LinkText(name, onTap: open),
          // A suggestion that is called one twice says nothing more by it.
          if (kind != state) ProseText(kind, style: text.bodySmall),
          if (cause != null)
            ProseText(
              strings('legal.officer.run.because', {'what': named(cause)}),
              style: text.bodySmall,
            ),
          if (state != null) StatusChip(state),
        ],
      ),
    );
  }
}
