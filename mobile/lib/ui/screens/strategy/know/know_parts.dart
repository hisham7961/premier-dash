/// What the pages about the company have in common: the names of every code, what may be done with a record,
/// and saying of several things at once whether they are so.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/know_repository.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../parts/said.dart';
import '../strategy_links.dart';
import '../strategy_page.dart';
import 'know_words.dart';

/// Whose profile a page reads, in which words, and the way to other pages.
class KnowDesk {
  const KnowDesk({
    required this.auth,
    required this.filters,
    required this.subject,
    required this.repository,
    required this.words,
  });

  final AuthController auth;
  final FiltersController filters;
  final StrategySubject subject;
  final KnowRepository repository;
  final KnowWords words;

  Strings get strings => words.strings;

  /// Null where the page is not theirs. The page asks again once its reader is back.
  VoidCallback? tap(BuildContext context, String? address) =>
      centerTap(context, address, auth: auth, filters: filters);

  Future<void> open(BuildContext context, Widget page) async {
    await openPage<void>(context, page);
    if (context.mounted) await SectionedPage.refresh(context);
  }
}

/// A page about the company: its regions come once the names of the codes are there.
class KnowPage extends StatelessWidget {
  const KnowPage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.parts,
    this.title,
  });

  final String page;
  final AuthController auth;
  final FiltersController filters;
  final String? title;
  final List<Widget> Function(BuildContext context, KnowDesk desk) parts;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: page,
    auth: auth,
    filters: filters,
    title: title,
    regions: (context, subject) {
      final repository = KnowRepository(subject.desk);

      return [
        AsyncSection<Json>(
          load: repository.choices,
          rows: 6,
          panel: true,
          // Every page of what we know opens on its black piece.
          shape: const LeadShape(),
          builder: (context, lists) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: parts(
              context,
              KnowDesk(
                auth: auth,
                filters: filters,
                subject: subject,
                repository: repository,
                words: KnowWords(Strings.of(context), lists),
              ),
            ),
          ),
        ),
      ];
    },
  );
}

/// How the state of a row wants attention: only what waits for somebody does.
Signal signalOfRow(Object? state) => switch (state) {
  'proposed' => Signal.warning,
  'confirmed' => Signal.positive,
  _ => Signal.none,
};

/// What a record is, how it stands, why it was found, and what can be done with it.
class RecordHead extends StatelessWidget {
  const RecordHead({
    super.key,
    required this.name,
    this.about,
    required this.chips,
    this.why,
    this.children = const [],
  });

  final String name;
  final String? about;
  final List<Widget> chips;
  final Object? why;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) => SectionCard(
    title: isolated(name),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 12,
      children: [
        if (about case final words? when words.isNotEmpty)
          ProseText(words, style: Theme.of(context).textTheme.bodyMedium),
        Wrap(spacing: 8, runSpacing: 6, children: chips),
        SaidLines(why, title: Strings.of(context)('strategy.know.record.why')),
        ...children,
      ],
    ),
  );
}

/// Labels with what they say. One that says nothing is left out.
class FactsCard extends StatelessWidget {
  const FactsCard({super.key, required this.title, required this.facts, this.note});

  final String title;
  final String? note;
  final List<(String, String?)> facts;

  @override
  Widget build(BuildContext context) => SectionCard(
    title: title,
    subtitle: note,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (label, value) in facts)
          if (value != null && value.isNotEmpty) FactRow(label, value: value),
      ],
    ),
  );
}

/// What became of a row of a register: each change with who made it, when and why.
class ChangeHistory extends StatelessWidget {
  const ChangeHistory(this.changes, {super.key, required this.words});

  /// `[{what, changes: {column: {from, to}}, because, by, at}]`.
  final Object? changes;
  final KnowWords words;

  static const _lists = {
    'audience': ['audiences'],
    'looked_every': ['how_often'],
    'role': ['roles', 'asset_roles'],
    'kind': ['offer_kinds', 'asset_kinds'],
    'period_unit': ['periods'],
    'activity': ['activities'],
  };

  static bool _isNothing(Object? value) =>
      value == null || value == '' || value is List && value.isEmpty;

  String _written(String column, Object? value) {
    final strings = words.strings;
    if (_isNothing(value)) return strings('strategy.know.history.nothing');

    return switch (value) {
      final bool on => strings(on ? 'app.yes' : 'app.no'),
      _ when column == 'country' => countryName(strings, value)!,
      _ when column == 'language' => languageName(strings, value)!,
      final List<dynamic> several => words.together(
        several.map((one) => one is Map ? sentenceOf(strings, one) : isolated('$one')),
      ),
      final Map<dynamic, dynamic> said =>
        sentenceOf(strings, said) ?? strings('strategy.know.history.other'),
      _ => [
        for (final list in _lists[column] ?? const <String>[]) ?words.nameOf(list, value),
        isolated('$value'),
      ].first,
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = words.strings;
    String t(String key, [Map<String, Object?>? args]) =>
        strings('strategy.know.history.$key', args);

    return RowsCard(
      title: t('title'),
      empty: t('none'),
      most: 5,
      rows: [
        for (final one in rowsOf(changes))
          RowTile(
            title: words.nameOf('changes', one['what']) ?? '',
            lines: [
              for (final MapEntry(key: column, :value) in mapOf(one['changes']).entries)
                // A number of another record says nothing to a reader.
                if (!RegExp(r'_id$|^needs$|^proof').hasMatch(column))
                  if (mapOf(value) case final moved)
                    t(_isNothing(moved['from']) ? 'set' : 'changed', {
                      'column': t('columns.$column'),
                      'from': _written(column, moved['from']),
                      'to': _written(column, moved['to']),
                    }),
              words.byAndAt(one['by'], one['at']),
            ],
            children: [if (one['because'] case final String why) QuoteText(why)],
          ),
      ],
    );
  }
}

/// Why it is done, asked for in a sheet before it is.
Future<void> askWhy(
  BuildContext context, {
  required String title,
  required Future<void> Function(String because) send,
  String? body,
  String? done,
  bool danger = true,
}) async {
  final strings = Strings.of(context);
  final answer = await showSheet<Object>(
    context,
    FormSheet(
      title: title,
      body: body,
      action: title,
      danger: danger,
      asks: (_) => [
        FormAsk.words(
          'because',
          strings('strategy.parts.decision.reason'),
          hint: strings('strategy.parts.decision.reasonHint'),
          required: true,
          lines: 3,
        ),
      ],
      send: (answers) async {
        await send('${answers['because']}'.trim());

        return true;
      },
    ),
  );
  if (answer != null && context.mounted) {
    settledOn(context, done ?? strings('strategy.parts.decision.done')).ignore();
  }
}

/// What can be done with a row of a register, by the state it is in.
Widget registerActs(KnowDesk desk, String register, Json one, {List<PageAct> more = const []}) {
  final strings = desk.strings;
  final id = idOf(one['id']);
  final done = strings('strategy.parts.decision.done');
  PageAct at(String label, Future<void> Function() act) => PageAct(label, (_) async {
    await act();

    return done;
  });
  final (first, others) = switch (one['state']) {
    'proposed' => (
      at(
        strings('strategy.know.decide.confirm'),
        () => desk.repository.decide(register, [id], isSo: true),
      ),
      [
        PageAct.asking(
          strings('strategy.know.decide.refuse'),
          (context) => askWhy(
            context,
            title: strings('strategy.know.decide.refuse'),
            send: (because) =>
                desk.repository.decide(register, [id], isSo: false, because: because),
          ),
        ),
      ],
    ),
    'confirmed' => (
      null,
      [
        PageAct.asking(
          strings('strategy.know.record.archive'),
          (context) => askWhy(
            context,
            title: strings('strategy.know.record.archive'),
            body: strings('strategy.know.record.archiveBody'),
            send: (because) => desk.repository.keep(register, id, 'archive', because: because),
          ),
        ),
      ],
    ),
    'archived' => (
      at(
        strings('strategy.know.record.restore'),
        () => desk.repository.keep(register, id, 'restore'),
      ),
      const <PageAct>[],
    ),
    'refused' => (
      at(
        strings('strategy.know.record.confirmAfterAll'),
        () => desk.repository.decide(register, [id], isSo: true),
      ),
      const <PageAct>[],
    ),
    _ => (null, const <PageAct>[]),
  };
  final every = [...others, ...more];

  return !desk.words.mayDecide(register) || first == null && every.isEmpty
      ? const SizedBox.shrink()
      : ActBar(first: first, others: every);
}

/// One press for "it is so" and one for "it is not", under a thing that was found.
class IsItSo extends StatelessWidget {
  const IsItSo({
    super.key,
    required this.desk,
    required this.register,
    required this.id,
    this.isEven = false,
  });

  final KnowDesk desk;
  final String register;
  final int id;

  /// It is what the page asks, and both answers are as large as each other.
  final bool isEven;

  PageAct _act(String key, {required bool isSo}) =>
      PageAct(desk.strings('strategy.know.decide.$key'), (_) async {
        final (:done, refused: _) = await desk.repository.decide(register, [id], isSo: isSo);

        return desk.strings.plural(
          'strategy.know.decide.${isSo ? 'confirm' : 'refuse'}Done',
          done.length,
        );
      });

  @override
  Widget build(BuildContext context) => ActBar(
    firm: false,
    isEven: isEven,
    first: _act('isSo', isSo: true),
    others: [_act('isNotSo', isSo: false)],
  );
}

/// The rows of a list that are ticked, and what is said of all of them in one press. The rows of a list tell
/// it which of them wait; a page that was loaded after is added to what can be ticked and is not ticked.
class Chosen extends StatefulWidget {
  const Chosen({super.key, required this.desk, required this.register, required this.builder});

  final KnowDesk desk;
  final String register;

  /// Builds the list, given what stands over its rows and what stands before each.
  final Widget Function(
    BuildContext context,
    Widget Function(List<Json> rows) head,
    Widget Function(Json row, Widget tile) ticked,
  )
  builder;

  @override
  State<Chosen> createState() => _ChosenState();
}

class _ChosenState extends State<Chosen> with Acts {
  Set<int> _ticked = {};
  bool _isPublic = false;

  bool get _may => widget.desk.words.mayDecide(widget.register);

  static List<int> _waiting(List<Json> rows) => [
    for (final row in rows)
      if (row['state'] == 'proposed') idOf(row['id']),
  ];

  Future<void> _decide(List<int> ids, {required bool isSo, required bool mayBePublic}) async {
    final strings = Strings.of(context);
    var refused = const <Json>[];
    final done = await act(() async {
      final answer = await widget.desk.repository.decide(
        widget.register,
        ids,
        isSo: isSo,
        isPublic: mayBePublic ? _isPublic : null,
      );
      refused = answer.refused;
      if (!mounted) return;
      _ticked = {};
      await settledOn(
        context,
        strings.plural(
          'strategy.know.decide.${isSo ? 'confirm' : 'refuse'}Done',
          answer.done.length,
        ),
      );
    });
    // What it did not take is said, also where it took the others.
    if (done && mounted && refused.isNotEmpty) {
      setState(
        () =>
            refusals = {for (final one in refused) ?inLanguage(strings, one['en'], one['ar'])}
                .toList(),
      );
    }
  }

  Widget _head(List<Json> rows) {
    final open = _waiting(rows);
    if (!_may || open.isEmpty && refusals.isEmpty) return const SizedBox.shrink();
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.know.decide.$key');
    final ids = open.where(_ticked.contains).toList();
    final mayBePublic = rows
        .where((row) => ids.contains(row['id']))
        .every((row) => !neverOutside.contains(row['section']));

    return Padding(
      padding: const EdgeInsets.fromLTRB(8, 0, 16, 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (open.isNotEmpty)
            CheckboxListTile(
              controlAffinity: ListTileControlAffinity.leading,
              contentPadding: EdgeInsets.zero,
              title: Text(t('all')),
              value: ids.length == open.length,
              onChanged: busy ? null : (on) => setState(() => _ticked = on! ? {...open} : {}),
            ),
          if (ids.isNotEmpty) ...[
            if (mayBePublic)
              CheckboxListTile(
                controlAffinity: ListTileControlAffinity.leading,
                contentPadding: EdgeInsets.zero,
                title: Text(t('public')),
                value: _isPublic,
                onChanged: busy ? null : (on) => setState(() => _isPublic = on!),
              ),
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 8, bottom: 6),
              child: Text(strings.plural('strategy.know.decide.chosen', ids.length)),
            ),
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 8),
              child: Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  FilledButton(
                    style: FilledButton.styleFrom(minimumSize: const Size(0, 44)),
                    onPressed: busy
                        ? null
                        : () => _decide(ids, isSo: true, mayBePublic: mayBePublic),
                    child: Text(t('confirm')),
                  ),
                  OutlinedButton(
                    style: OutlinedButton.styleFrom(minimumSize: const Size(0, 44)),
                    onPressed: busy ? null : () => _decide(ids, isSo: false, mayBePublic: false),
                    child: Text(t('refuse')),
                  ),
                ],
              ),
            ),
          ],
          if (refusals.isNotEmpty)
            Padding(
              padding: const EdgeInsetsDirectional.only(start: 8, top: 8),
              child: RefusalNote(refusals),
            ),
        ],
      ),
    );
  }

  Widget _tickedRow(Json row, Widget tile) {
    if (!_may || row['state'] != 'proposed') return tile;
    final id = idOf(row['id']);

    return Row(
      children: [
        Padding(
          padding: const EdgeInsetsDirectional.only(start: 8),
          child: Checkbox(
            semanticLabel: Strings.of(context)('strategy.know.waiting.choose'),
            value: _ticked.contains(id),
            onChanged: busy
                ? null
                : (on) =>
                      setState(() => _ticked = on! ? {..._ticked, id} : ({..._ticked}..remove(id))),
          ),
        ),
        Expanded(child: tile),
      ],
    );
  }

  @override
  Widget build(BuildContext context) => widget.builder(context, _head, _tickedRow);
}

/// What is entered and changed on the web, said where somebody would look for it here.
class EnteredOnTheWeb extends StatelessWidget {
  const EnteredOnTheWeb({super.key});

  @override
  Widget build(BuildContext context) => ProseText(
    Strings.of(context)('strategy.know.phone.onTheWeb'),
    style: Theme.of(context).textTheme.bodySmall,
  );
}
