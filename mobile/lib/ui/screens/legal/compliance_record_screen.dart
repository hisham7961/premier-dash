/// One entry of a register: what is wrong with it first, then what it says, what it rests on, and
/// what may be done with it.
///
/// The server says what may be done. A decision is made by somebody else on the approvals page, and
/// the document an entry rests on is kept by version.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/compliance.dart';
import '../../../models/compliance_forms.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart' show placeOf;
import '../../../models/work.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import 'act_sheet.dart';
import 'compliance_dates.dart' show farOff;
import 'compliance_evidence.dart';
import 'compliance_lists.dart';
import 'compliance_notices.dart';
import 'compliance_paper.dart';
import 'compliance_pieces.dart';
import 'compliance_register.dart';
import 'compliance_workflows.dart' show RunsAbout, beginSteps;
import 'contract_pieces.dart' show ItsDraft;
import 'listed_mark.dart';
import 'paper_pieces.dart' show NamedAbove, QuoteText;
import 'place_parts.dart';
import 'work_pieces.dart';

class ComplianceEntryScreen extends StatelessWidget {
  const ComplianceEntryScreen({super.key, required this.desk, required this.id, this.area});

  final ComplianceDesk desk;
  final int id;

  /// The name of the area it is in, where whoever opened the page knew it.
  final String? area;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return ComplianceRecordPage(
      title: area ?? strings('legal.modules.${desk.workspace.name}'),
      titled: (answer) => said(strings, answer['data'], 'module_label'),
      load: () => desk.repository.record(id),
      notHere: strings('legal.compliance.entry.notHere'),
      regions: (context, answer) {
        final record = mapOf(answer['data']);
        final meta = mapOf(answer['meta']);
        final kind = mapOf(record['definition']);
        final deadlines = rowsOf(record['deadlines']);
        final requirements = rowsOf(record['requirements']);

        final evidence = rowsOf(record['evidence']);
        final own = mapOrNull(record['document']);
        final decided = mapOrNull(record['decided']);
        final waits = decided?['state'] == 'pending';
        final read = record['from_its_paper'] == null ? null : mapOf(record['from_its_paper']);
        final unread = rowsOf(read?['readings']).where((one) => one['state'] == 'waits').length;
        final clock = _Stands.clockOf(context, record, kind);
        final papers = evidence.length + (own == null ? 0 : 1);

        return [
          _Stands(desk, record, kind),
          if (waits) _Decision(desk, decided!),
          if (rowsOf(record['work']) case final work when work.isNotEmpty)
            WorkOn(work, auth: desk.auth),
          if (rowsOf(record['runs']) case final runs when runs.isNotEmpty) RunsAbout(desk, runs),
          if ([
                for (final one in deadlines)
                  if ('$one' != '$clock') one,
              ]
              case final others when others.isNotEmpty)
            _Clocks(others, settled: record['standing'] == 'ended'),
          if (mapOrNull(meta['notices']) case final words?) NoticesCard(desk, record, words),
          _Says(desk, record, kind),
          // No engagement opens the drafts of a business to an adviser.
          if (record['kind'] == 'contract' && !desk.auth.fromOutside) ItsDraft(desk.center, record),
          for (final child in rowsOf(record['registers_under'])) _Under(desk, record, child),
          if (requirements.isNotEmpty)
            RequirementsCard(desk, requirements, words: mapOf(meta['words']), open: true),
          Tile(
            padding: const EdgeInsets.symmetric(vertical: Space.two),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                if (decided != null && !waits)
                  PartOfPlace(
                    name: strings('legal.compliance.decision.title'),
                    stands: said(strings, decided),
                    child: _Decision(desk, decided),
                  ),
                if (read != null)
                  PartOfPlace(
                    name: strings('legal.compliance.paperRead.title'),
                    stands: switch (rowsOf(read['readings']).length) {
                      _ when read['read'] != true => strings('legal.compliance.paperRead.notRead'),
                      _ when unread > 0 =>
                        '${strings('legal.compliance.paperRead.state.waits')}: ${formatsOf(context).count(unread)}',
                      0 => strings('legal.compliance.paperRead.nothing'),
                      final settled => strings('legal.compliance.paperRead.settled', {
                        'n': formatsOf(context).count(settled),
                      }),
                    },
                    isOpen: unread > 0,
                    child: ReadInItsPaper(
                      desk,
                      record,
                      replace: (context, taken) => _newVersion(context, desk, record, taken),
                    ),
                  ),
                PartOfPlace(
                  name: strings('legal.compliance.evidence.title'),
                  stands: papers == 0
                      ? strings('legal.compliance.evidence.none')
                      : strings.plural('legal.compliance.evidence.papers', papers),
                  child: EvidenceCard(
                    desk,
                    evidence,
                    subject: 'compliance-records/$id',
                    own: own,
                    adding: strings('legal.compliance.evidence.onFile'),
                  ),
                ),
              ],
            ),
          ),
        ];
      },
    );
  }
}

/// Records the next version, begun with what this one says and with [taken] over it, and opens it.
Future<void> _newVersion(
  BuildContext context,
  ComplianceDesk desk,
  Json record, [
  Json taken = const {},
]) async {
  final strings = Strings.of(context);
  final made = await desk.ask(
    context,
    title: strings('legal.compliance.entry.newVersion'),
    about: entryName(strings, mapOf(record['definition']), record),
    note: strings('legal.compliance.entry.newVersionNote'),
    questions: entryQuestions(strings, mapOf(record['definition'])),
    held: [...entryHeld(record), ...starting(taken)],
    save: (sent) => desk.repository.addVersion(idOf(record['id']), entryPayload(sent)),
  );
  if (made == null || !context.mounted) return;

  await openEntry(
    context,
    desk,
    mapOf(made['data'])['id'],
    area: said(strings, record, 'module_label'),
  );
}

/// The words of the document an entry was read from and where they stand, or that they are kept from
/// this reader. Null where nobody recorded any.
Widget? _passage(Strings strings, Json record) => switch (record) {
  {'citation': final String words} => QuoteText(words, place: placeOf(strings, record)),
  _ => switch (placeOf(strings, record)) {
    final place? => ProseText(place),
    null => null,
  },
};

/// The day an entry begins and the day it ends, where both are known and a line can be drawn between them.
({String key, DateTime from, DateTime to})? _termOf(Json record) {
  final key = record['starts_on'] != null ? 'starts_on' : 'effective_on';
  final (from, to) = (
    DateTime.tryParse('${record[key]}'),
    DateTime.tryParse('${record['ends_on']}'),
  );

  return from != null && to != null && to.isAfter(from) ? (key: key, from: from, to: to) : null;
}

/// Where the entry stands, what is wrong with it, and what may be done.
class _Stands extends StatelessWidget {
  const _Stands(this.desk, this.record, this.kind);

  final ComplianceDesk desk;
  final Json record;
  final Json kind;

  int get _id => idOf(record['id']);

  /// The clock of a country that runs out before any day of the entry itself: it is what the page waits for.
  static Json? clockOf(BuildContext context, Json record, Json kind) {
    if (record['standing'] == 'ended') return null;
    final clocks = [
      for (final one in rowsOf(record['deadlines']))
        if (one['due_on'] is String) one,
    ]..sort((a, b) => '${a['due_on']}'.compareTo('${b['due_on']}'));
    final own = datesOf(Strings.of(context), record, kind).firstOrNull;
    if (clocks.isEmpty || own != null && own.left < daysUntil('${clocks.first['due_on']}')) {
      return null;
    }

    return clocks.first;
  }

  static int _late(Json record, EntryDay day) =>
      record['standing'] == 'expired' && day.key == 'ends_on' ? 0 : 1;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final clock = clockOf(context, record, kind);
    final dates = [
      if (clock != null)
        (
          key: 'clock',
          name: strings('legal.compliance.deadline.title'),
          on: '${clock['due_on']}',
          left: daysUntil('${clock['due_on']}'),
        ),
      // What has run out is told by the day it did, and what should have come before that follows.
      ...datesOf(strings, record, kind)..sort((one, other) {
        final first = _late(record, one) - _late(record, other);

        return first != 0 ? first : one.on.compareTo(other.on);
      }),
    ];
    final isOver = record['standing'] == 'ended';
    final bar = desk.mayWrite ? _acts(strings) : null;

    // What is over waits for no day, and an entry without one keeps what may be done under its standing.
    if (dates.isEmpty || isOver) return _lead(context, null, bar);
    if (Gripping.isFor(context)) {
      return Gripping(
        above: (grip) => _lead(context, grip, null),
        below: (grip) => _next(context, dates, bar, grip),
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [_lead(context, null, null), _next(context, dates, bar, null)],
    );
  }

  /// Its standing over the time it holds for, and what is wrong with it.
  Widget _lead(BuildContext context, Cuts? grip, Widget? bar) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final term = _termOf(record);
    final wrong = wrongWith(strings, kind, record);
    final statuses = rowsOf(kind['statuses']);
    final known = [
      // The first of its register is the usual one.
      if (statuses.isEmpty || statuses.first['value'] != record['status'])
        said(strings, record, 'status_label'),
      if (kind['versioned'] == true)
        strings('legal.compliance.evidence.version', {
          'n': formats.count(countOf(record['version'])),
        }),
      ?referenceOf(strings, kind, record),
      if (record['known_at'] case final String at)
        '${strings('legal.compliance.date.known_at')} ${isolated(formats.dateTime(at))}',
    ];

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            RecordName(
              entryName(strings, kind, record),
              about: [said(strings, record, 'kind_label'), desk.entityName(strings)],
            ),
            LeadWord(said(strings, record, 'standing_label')),
            if (term != null)
              InHue(
                (hues) => switch (record['standing']) {
                  'ended' => hues.mute,
                  'expired' => hues.coral,
                  _ => hues.teal,
                },
                child: LifeLine(
                  from: term.from,
                  to: term.to,
                  starts: formats.date('${record[term.key]}'),
                  ends: formats.date('${record['ends_on']}'),
                  awaited: [
                    for (final key in const ['due_on', 'review_on'])
                      if (DateTime.tryParse('${record[key]}') case final day?
                          when day.isAfter(term.from) && day.isBefore(term.to))
                        day,
                  ],
                  // Today stands on no line that came to its end before it.
                  on: record['standing'] == 'ended' || daysUntil('${record['ends_on']}') < 0
                      ? null
                      : DateTime.now(),
                ),
              ),
            if (wrong.isNotEmpty)
              StateLine([for (final sentence in wrong) Caution(title: sentence)]),
            for (final mark in rowsOf(record['listed']))
              ListedMark(
                mark,
                name: '${mark['name']}',
                entity: desk.entityId,
                auth: desk.auth,
                filters: desk.filters,
              ),
            for (final (key, other) in const [
              ('newerVersion', 'superseded_by_id'),
              ('olderVersion', 'supersedes_id'),
            ])
              if (record[other] case final version?)
                EntryRow(
                  name: strings('legal.compliance.entry.$key'),
                  goesOn: true,
                  onTap: () => openEntry(
                    context,
                    desk,
                    version,
                    area: said(strings, record, 'module_label'),
                  ),
                ),
            if (known.isNotEmpty || grip != null)
              FractionallySizedBox(
                widthFactor: grip == null ? 1 : 0.46,
                alignment: AlignmentDirectional.centerStart,
                // As high as what grips in beside it, so that the drawing keeps clear.
                child: ConstrainedBox(
                  constraints: const BoxConstraints(minHeight: 40),
                  child: ProseText(known.join('\n'), style: context.type.bodySmall),
                ),
              ),
            ?bar,
          ],
        ),
      ),
    );
  }

  /// The day that comes first, how far it is, and what is done about it.
  Widget _next(BuildContext context, List<EntryDay> dates, Widget? bar, Cuts? grip) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final first = dates.first;
    final clock = first.key == 'clock' ? clockOf(context, record, kind) : null;
    final waits =
        desk.mayWrite &&
        (mapOf(record['may'])['confirm'] == true ||
            mapOf(record['may'])['ask_for_decision'] == true);
    final isNear = first.left <= 30 || signalOf(record['standing']) == Signal.warning;

    return Tile(
      rank: waits ? Rank.signal : Rank.usual,
      block: waits
          ? null
          : first.left < 0
          ? (hues) => hues.coral
          : isNear
          ? (hues) => hues.amber
          : null,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            BesideGrip(grip, child: Headline(first.name)),
            LeadWord(farOff(strings, first.left)),
            ProseText(
              [
                isolated(formats.date(first.on)),
                if (clock != null) ...[
                  together(strings, [
                    if (clock['jurisdiction'] != null) said(strings, clock['jurisdiction'], 'name'),
                    if (said(strings, clock['rule'], 'title') case final rule when rule.isNotEmpty)
                      isolated(rule),
                  ]),
                  if (clock['counted_from'] != null)
                    strings('legal.compliance.deadline.from', {
                      'moment': isolated(formats.dateTime('${clock['counted_from']}')),
                    }),
                ],
                for (final one in dates.skip(1))
                  '${one.name} ${isolated(formats.date(one.on))}'
                      '${strings.isArabic ? '،' : ','} ${farOff(strings, one.left)}',
              ].join('\n'),
              style: context.type.bodyMedium,
            ),
            ?bar,
          ],
        ),
      ),
    );
  }

  Widget _acts(Strings strings) {
    final may = mapOf(record['may']);
    final waits = switch (may) {
      {'confirm': true} => PageAct(strings('legal.compliance.entry.confirm'), (_) async {
        await desk.repository.confirmRecord(_id);

        return null;
      }),
      {'ask_for_decision': true} => PageAct.asking(
        strings('legal.compliance.decision.ask'),
        (context) => desk.ask(
          context,
          title: strings('legal.compliance.decision.ask'),
          about: entryName(strings, kind, record),
          note: strings('legal.compliance.decision.bySomebodyElse'),
          action: strings('legal.compliance.decision.ask'),
          questions: decisionQuestions(strings),
          save: (sent) => desk.repository.askForDecision(_id, sent),
        ),
      ),
      _ => null,
    };

    final edits = may['revise'] == true
        ? PageAct.asking(
            strings('legal.compliance.revise'),
            (context) => desk.ask(
              context,
              title: said(strings, kind),
              about: entryName(strings, kind, record),
              questions: entryQuestions(strings, kind),
              held: entryHeld(record),
              save: (sent) => desk.repository.reviseRecord(_id, entryPayload(sent)),
            ),
          )
        : null;

    // Where nobody is waited for, what is done most stands beside the rest and is no louder.
    return ActBar(
      first: waits ?? edits,
      firm: waits != null,
      others: [
        if (waits != null) ?edits,
        if (may['supersede'] == true)
          PageAct.asking(
            strings('legal.compliance.entry.newVersion'),
            (context) => _newVersion(context, desk, record),
          ),
        // One review at a time. The one that is open is given to somebody else beneath.
        if (!rowsOf(record['work']).any(isOpenReview))
          reviewAct(desk, strings, 'compliance-records/$_id', area: record['module']),
        if (record['standing'] != 'ended') beginSteps(desk, strings, {'compliance_record_id': _id}),
        for (final status in listOf(may['move_to']))
          PageAct(
            strings('legal.compliance.entry.markAs', {
              'status': wordFor(strings, kind['statuses'], status),
            }),
            (_) async {
              await desk.repository.moveRecord(_id, '$status');

              return null;
            },
          ),
      ],
    );
  }
}

/// The clocks an entry started, one for each country it reaches.
///
/// A date is only ever the one an approved rule gives. A country without such a rule is listed with
/// that as its answer, because no date is not the same as nothing to do.
class _Clocks extends StatelessWidget {
  const _Clocks(this.deadlines, {required this.settled});

  final List<Json> deadlines;
  final bool settled;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: strings('legal.compliance.deadline.title'),
      rows: [
        for (final one in deadlines)
          RowTile(
            title: one['jurisdiction'] == null
                ? strings('legal.compliance.notRecorded')
                : said(strings, one['jurisdiction'], 'name'),
            children: [
              if (one['due_on'] case final String on) DateDue(on, settled: settled),
              for (final words in [
                if (one['due_on'] == null)
                  switch (said(strings, one, 'because')) {
                    '' => strings('legal.compliance.deadline.none'),
                    final why => why,
                  }
                else ...[
                  strings('legal.compliance.deadline.from', {
                    'moment': isolated(formatsOf(context).dateTime('${one['counted_from']}')),
                  }),
                  if (said(strings, one['rule'], 'title') case final rule when rule.isNotEmpty)
                    isolated(rule),
                ],
              ])
                ProseText(words, style: Theme.of(context).textTheme.bodySmall),
            ],
          ),
      ],
    );
  }
}

/// Who was asked to decide about the entry, and what they decided.
class _Decision extends StatelessWidget {
  const _Decision(this.desk, this.decided);

  final ComplianceDesk desk;
  final Json decided;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    String step(String key, Object? name, Object? moment) =>
        strings('legal.compliance.decision.$key', {
          'name': name == null ? strings('legal.compliance.nobody') : isolated('$name'),
          'moment': isolated(formatsOf(context).dateTime('$moment')),
        });

    final waits = decided['state'] == 'pending';
    final title = strings('legal.compliance.decision.title');

    return Tile(
      block: waits ? (hues) => hues.orchid : null,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (!NamedAbove.says(context, title)) Headline(title),
            Text(said(strings, decided), style: context.type.titleLarge),
            for (final (key, name, moment) in const [
              ('requested', 'requested_by', 'requested_at'),
              ('decided', 'decided_by', 'decided_at'),
            ])
              if (decided[moment] != null)
                ProseText(step(key, decided[name], decided[moment]), style: context.type.bodySmall),
            if (decided['reason'] case final String why) QuoteText(isolated(why)),
            if (decided['changed_since'] == true)
              StateLine([Caution(title: strings('legal.compliance.decision.changedSince'))]),
            if (waits) WhereDecided(desk),
          ],
        ),
      ),
    );
  }
}

/// Everything the entry says, field by field as its register declares them, and what is known
/// about it besides.
class _Says extends StatelessWidget {
  const _Says(this.desk, this.record, this.kind);

  final ComplianceDesk desk;
  final Json record;
  final Json kind;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final lines = {for (final line in rowsOf(record['fields'])) line['key']: line};
    String byOn(Object? name, Object? moment) => strings('legal.compliance.entry.byOn', {
      'name': name == null ? strings('legal.compliance.nobody') : isolated('$name'),
      'moment': isolated(formats.dateTime('$moment')),
    });

    // What is drawn over it stands there: the line from its first day to its last, and the days it waits for, which are
    // none once it is over. Every other day is told here, and its number is over it too.
    final term = _termOf(record);
    final shown = {
      if (term != null) ...[term.key, 'ends_on'],
      if (record['standing'] != 'ended')
        for (final day in datesOf(strings, record, kind)) day.key,
    };
    final fields = [
      for (final field in rowsOf(kind['fields']))
        if (!shown.contains(field['key']) &&
            !('${record['reference'] ?? ''}'.isNotEmpty &&
                lines[field['key']]?['value'] == record['reference']))
          field,
    ];
    final unwritten = [
      for (final field in fields)
        if (_isUnwritten(lines[field['key']])) said(strings, field),
    ];

    return Tile(
      title: strings('legal.compliance.entry.says'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          Pairs([
            for (final field in fields)
              if (!_isUnwritten(lines[field['key']]))
                (said(strings, field), _answer(context, field, lines[field['key']]!)),
            for (final (label, words) in [
              ('form.country', said(strings, record['jurisdiction'], 'name')),
              ('registration.authority', said(strings, record['authority'], 'name')),
              (
                'form.owner',
                mapOf(record['owner'])['name'] == null
                    ? strings('legal.compliance.nobody')
                    : isolated('${mapOf(record['owner'])['name']}'),
              ),
              (
                'form.citation',
                record['citation_withheld'] == true ? strings('legal.compliance.withheld') : '',
              ),
              (
                'entry.confirmedBy',
                record['confirmed_at'] == null
                    ? ''
                    : byOn(record['confirmed_by'], record['confirmed_at']),
              ),
              (
                'form.retainUntil',
                record['retain_until'] == null ? '' : formats.date('${record['retain_until']}'),
              ),
              (
                'entry.erasedOn',
                record['personal_data_erased_at'] == null
                    ? ''
                    : formats.date('${record['personal_data_erased_at']}'),
              ),
            ])
              if (words.isNotEmpty) (strings('legal.compliance.$label'), words),
          ]),
          if (_passage(strings, record) case final passage?)
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                if (record['citation_withheld'] != true)
                  Text(
                    strings('legal.compliance.form.citation'),
                    style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                  ),
                passage,
              ],
            ),
          ProseText(
            [
              if (unwritten.isNotEmpty)
                strings('legal.compliance.entry.unwritten', {'fields': formats.list(unwritten)}),
              '${strings('legal.compliance.entry.recordedBy')} '
                  '${byOn(record['recorded_by'], record['recorded_at'])}',
            ].join('\n'),
            style: context.type.bodySmall,
          ),
        ],
      ),
    );
  }

  /// Nobody recorded anything in it. One kept from this reader, and one that was erased, say so in their place.
  static bool _isUnwritten(Json? line) {
    final value = line?['value'];

    return line?['withheld'] != true &&
        line?['erased'] != true &&
        (value == null || value == '' || (value is List && value.isEmpty));
  }

  /// What was recorded in one field.
  Object _answer(BuildContext context, Json field, Json line) {
    final strings = Strings.of(context);
    final value = line['value'];
    if (line['withheld'] == true) return strings('legal.compliance.withheld');
    if (value == null || value == '' || (value is List && value.isEmpty)) {
      return strings('legal.compliance.erased');
    }

    return switch (field['type']) {
      'amount' => MoneyText(
        mapOf(value)['amount'],
        currency: mapOf(value)['currency'] as String?,
        style: context.type.titleMedium,
      ),
      'url' => SelectableText(
        '$value',
        textDirection: TextDirection.ltr,
        style: context.type.bodyMedium,
      ),
      'records' => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final one in rowsOf(value))
            EntryRow(
              name: isolated(said(strings, one)),
              state: one['standing'] == 'current'
                  ? null
                  : NewsMark(said(strings, one, 'standing_label'), news: newsOf(one['standing'])),
              goesOn: true,
              onTap: () => openEntry(context, desk, one['id']),
            ),
        ],
      ),
      _ => formatsOf(
        context,
      ).list([for (final word in valueWords(strings, field, value)) isolated(word)]),
    };
  }
}

/// The entries kept under this one, a duty of a contract or an app of an account, and a way to add
/// another.
class _Under extends StatelessWidget {
  const _Under(this.desk, this.record, this.child);

  final ComplianceDesk desk;
  final Json record;

  /// The register they are kept in.
  final Json child;

  /// What the document says of a duty, once: where the entry repeats its passage word for word, the
  /// passage says it.
  static String? _wording(Json one) =>
      rowsOf(one['fields'])
          .where((line) => line['key'] == 'wording' && line['withheld'] != true)
          .map((line) => '${line['value'] ?? ''}')
          .where((words) => words.isNotEmpty && words != one['citation'])
          .map(isolated)
          .firstOrNull;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return RowsCard(
      title: said(strings, child, 'plural'),
      action: desk.mayWrite
          ? (
              strings('legal.compliance.addTo'),
              () => addEntry(context, desk, child, parent: idOf(record['id'])),
            )
          : null,
      empty: strings('legal.compliance.noEntries'),
      rows: [
        for (final one in rowsOf(record['under_it']))
          if (one['kind'] == child['key'])
            RowTile(
              title: entryName(strings, child, one),
              quiet: one['standing'] == 'ended',
              chips: [StateChip(said(strings, one, 'standing_label'), signalOf(one['standing']))],
              lines: [_wording(one), ...wrongWith(strings, child, one)],
              children: [?_passage(strings, one), if (EntryDates.any(one)) EntryDates(one, child)],
              onTap: () =>
                  openEntry(context, desk, one['id'], area: said(strings, record, 'module_label')),
            ),
      ],
    );
  }
}
