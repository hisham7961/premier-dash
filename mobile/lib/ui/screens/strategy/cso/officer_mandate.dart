/// On whose authority the adviser works: the mandate that holds, word for word, one that waits for an answer,
/// those of before, and what it does alone, prepares and never does.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart' show NoteBox;
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show FoldedPart;
import '../parts/asked_acts.dart';
import '../parts/asking.dart' show saidIn;
import '../parts/said.dart';
import '../parts/told.dart';
import '../parts/words.dart' show PartsBelow;
import '../../../kit/kit.dart';
import 'officer_day.dart' show OfficerDays;
import 'officer_words.dart';

/// A mandate line by line, as it was written.
List<String> wordsOfMandate(BuildContext context, Json mandate) {
  final said = mapOf(mandate['in_words']);
  final own = listOf(said[Strings.of(context).isArabic ? 'text_ar' : 'text']);

  return [for (final line in own.isEmpty ? listOf(said['text']) : own) '$line'];
}

String versionOf(BuildContext context, Json mandate) =>
    told(context, 'mandate.version', {'n': countOf(context, mandate['version'])});

/// What a mandate says beside its duties: who answers for it, until when, its limits, its quiet hours and who is
/// reminded. The usual one, which nobody set, has only the last of these.
class MandateFacts extends StatelessWidget {
  const MandateFacts(this.terms, {super.key, this.mandate, this.withLimits = true});

  final Json terms;

  /// Null for the usual one.
  final Json? mandate;

  /// Not where the mandate stands word for word above them: its limits are among the words.
  final bool withLimits;

  @override
  Widget build(BuildContext context) {
    final one = mandate;
    String t(String key, [Map<String, Object?>? args]) => told(context, 'mandate.$key', args);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (one != null) ...[
          _responsible(context, one),
          FactRow(t('until'), value: dayOf(context, one['until']) ?? t('untilOpen')),
        ],
        if (withLimits) ...[
          for (final MapEntry(:key, :value) in mapOf(terms['limits']).entries)
            FactRow(t('limits.$key'), value: countOf(context, value)),
          FactRow(
            t('quiet'),
            value: switch (mapOrNull(terms['quiet'])) {
              final hours? => t('quietHours', {
                for (final end in const ['from', 'to']) end: isolated('${hours[end]}'),
              }),
              null => t('neverQuiet'),
            },
          ),
          FactRow(t('hears'), value: _hears(context)),
        ],
        if (one != null) ...[
          if (doneBy(context, one['proposed_by'], one['proposed_at']) case final said?)
            FactRow(t('proposedBy'), value: said),
          if (doneBy(context, one['decided_by'], one['decided_at']) case final said?)
            FactRow(t(keyOf(one['state']) == 'refused' ? 'refusedBy' : 'approved'), value: said),
          if (mapOf(one['approval'])['until'] case final String until)
            FactRow(t('expires'), value: moment(context, until)),
          for (final why in const ['because', 'refusedBecause'])
            if (one[why == 'because' ? why : 'refused_because'] case final String said
                when said.isNotEmpty) ...[
              const SizedBox(height: 7),
              Text(t(why), style: Theme.of(context).textTheme.bodySmall),
              ProseText(named(said)),
            ],
        ],
      ],
    );
  }

  Widget _responsible(BuildContext context, Json one) {
    final responsible = mapOf(one['responsible']);
    final name = responsible['name'];
    final isGone =
        responsible['may_answer_for_it'] == false &&
        const {'proposed', 'in_force'}.contains(keyOf(one['state']));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        FactRow(
          told(context, 'mandate.responsible'),
          value: name is String ? isolated(name) : Strings.of(context)('strategy.cso.phone.noName'),
          quiet: name is! String,
        ),
        if (isGone)
          SaidLines([told(context, 'mandate.responsibleGone')], isInTheWay: true, isQuiet: true),
      ],
    );
  }

  /// Everybody it reminds, and how many of them this reader is not told the names of.
  String _hears(BuildContext context) {
    final strings = Strings.of(context);
    final hears = rowsOf(mandate?['hears']);
    final names = [
      for (final one in hears)
        if (one['name'] case final String name) isolated(name),
    ];
    final others = hears.length - names.length;

    return hears.isEmpty
        ? told(context, 'mandate.administrators')
        : [
            ...names,
            if (others > 0) strings('strategy.cso.phone.others', {'n': countOf(context, others)}),
          ].join(strings.isArabic ? '، ' : ', ');
  }
}

/// A mandate that waits: what would hold, word for word, and who asks for it. It is answered by the fingerprint
/// of what stands here, so that nobody approves something else than what they read.
class MandateWaiting extends StatelessWidget {
  const MandateWaiting(
    this.mandate, {
    super.key,
    required this.desk,
    this.officer,
    this.isFirst = false,
    this.grip,
  });

  final Json mandate;
  final OfficerDesk desk;

  /// The adviser it is asked for: where a mandate holds already, only what would change against it stands open.
  final Json? officer;

  /// It is what waits on the page.
  final bool isFirst;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final acts = _acts(context);

    final all = wordsOfMandate(context, mandate);
    final now = switch (mapOrNull(officer?['mandate'])) {
      final held? when officer?['is_usual'] != true => wordsOfMandate(context, held).toSet(),
      _ => const <String>{},
    };
    final changes = all.where((line) => !now.contains(line)).toList();
    final isShort = now.isNotEmpty && changes.isNotEmpty && changes.length < all.length;
    // A line of the mandate names every piece of work of its kind: which of them would change is told by itself.
    final (was, would) = (
      mapOf(mapOf(mapOf(officer?['mandate'])['terms'])['duties']),
      mapOf(mapOf(mandate['terms'])['duties']),
    );
    final other = [
      for (final duty in rowsOf(mapOf(officer?['choices'])['duties']))
        if (was[duty['key']] != would[duty['key']]) ?sentence(context, duty['name']),
    ];
    final whole = PartsBelow(spacing: 10, [
      if (isShort) Dotted(all),
      MandateFacts(mapOf(mandate['terms']), mandate: mandate, withLimits: false),
    ]);

    return Tile(
      rank: isFirst ? Rank.signal : Rank.usual,
      grip: grip,
      padding: Tile.room.copyWith(top: grip == null ? null : 0),
      child: Builder(
        builder: (context) => PartsBelow(spacing: 10, [
          BesideGrip(
            grip,
            child: Text(told(context, 'mandate.proposed'), style: context.type.titleMedium),
          ),
          ProseText(told(context, 'mandate.proposedBody'), style: context.type.bodySmall),
          if (isShort) ...[
            Text(
              Strings.of(context)('strategy.phone.officer.changes'),
              style: context.type.labelLarge,
            ),
            if (other.isNotEmpty)
              ProseText(
                other.join(Strings.of(context).isArabic ? '، ' : ', '),
                style: context.type.titleLarge,
              ),
            Dotted(changes),
            if (mandate['because'] case final String why when why.isNotEmpty)
              ProseText(isolated(why), style: context.type.bodySmall),
            Folded(title: told(context, 'mandate.inWords'), bare: true, children: [whole]),
          ] else ...[
            Dotted(all),
            whole,
          ],
          if (mapOf(mandate['approval'])['may_answer'] != true)
            ProseText(told(context, 'mandate.notYou'), style: context.type.bodySmall),
          if (acts.isNotEmpty) ActBar(first: acts.first, others: acts.sublist(1)),
        ]),
      ),
    );
  }

  List<PageAct> _acts(BuildContext context) {
    final approval = mapOf(mandate['approval']);
    String t(String key) => told(context, 'mandate.$key');

    PageAct act(
      String how, {
      required String done,
      String? note,
      bool mustSay = false,
      required Future<void> Function(Json said) send,
    }) => askAct(
      t(how),
      body: t('${how}Body'),
      danger: how == 'refuse',
      head: [Dotted(wordsOfMandate(context, mandate))],
      asks: () async =>
          (_) => [if (note != null) noteAsk('note', t(note), required: mustSay)],
      send: (answers) => send(saidIn(answers)),
      done: t(done),
    );
    Future<void> Function(Json) answers(String how) =>
        (said) => desk.repository.answerMandate(mandate, how, note: said['note'] as String?);

    return [
      if (approval['may_answer'] == true) ...[
        act('approve', done: 'isInForce', note: 'note', send: answers('approve')),
        act('refuse', done: 'refused', note: 'why', mustSay: true, send: answers('refuse')),
      ],
      if (approval['may_take_back'] == true)
        act('withdraw', done: 'withdrawn', send: (_) => desk.repository.takeBack(mandate)),
    ];
  }
}

/// The mandate that holds with its limits, and those of before. A new one is written on the web.
class OfficerMandate extends StatelessWidget {
  const OfficerMandate(this.officer, {super.key, required this.desk, required this.hasDays});

  final Json officer;
  final OfficerDesk desk;

  /// It has worked, so there are days to look back on.
  final bool hasDays;

  @override
  Widget build(BuildContext context) {
    final small = Theme.of(context).textTheme.bodySmall;
    final (isUsual, state) = (officer['is_usual'] == true, officer['state']);
    final mandate = isUsual ? null : mapOf(officer['mandate']);
    final mayPropose = mapOf(officer['may'])['propose'] == true;
    // Stopping ends the mandate, and the usual one does not take its place.
    final hasNone = isUsual && state == 'stopped';
    String t(String key) => told(context, 'mandate.$key');

    final isNews =
        mandate != null &&
        (mandate['day_passed'] == true ||
            state == 'mandate_ended' ||
            mapOf(mandate['responsible'])['may_answer_for_it'] == false);

    return PartsBelow([
      RowPanel(
        children: [
          FoldRow(
            name: t('title'),
            about: mandate == null ? t(hasNone ? 'none' : 'usual') : versionOf(context, mandate),
            isOpen: hasNone || isNews,
            within: (context) => PartsBelow(spacing: 8, [
              if (mandate != null)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: mandateChip(context, mandate, standing: state),
                ),
              if (!hasNone) MandateFacts(mapOf(officer['terms']), mandate: mandate),
              if (mandate != null)
                Folded(
                  title: t('inWords'),
                  bare: true,
                  children: [Dotted(wordsOfMandate(context, mandate))],
                ),
              if (!mayPropose)
                ProseText(t('onlyAdministrators'), style: small)
              else if (officer['proposed'] == null)
                ProseText(Strings.of(context)('strategy.cso.phone.mandateOnTheWeb'), style: small),
            ]),
          ),
          if (hasDays)
            FoldRow(
              name: told(context, 'days.title'),
              within: (context) => OfficerDays(desk: desk),
            ),
        ],
      ),
      AsyncSection<List<Json>>(
        load: desk.repository.mandates,
        rows: 2,
        builder: (context, all) {
          // The one that waits has a place of its own above, and the one in force stands here already.
          final earlier = all
              .where((one) => !const {'proposed', 'in_force'}.contains(keyOf(one['state'])))
              .toList();

          return earlier.isEmpty
              ? const SizedBox.shrink()
              : RowsCard(
                  title: t('earlier'),
                  most: 4,
                  rows: [
                    for (final one in earlier)
                      RowTile(
                        title: versionOf(context, one),
                        chips: [mandateChip(context, one)],
                        lines: [doneBy(context, one['proposed_by'], one['proposed_at'])],
                        onTap: desk.opens(context, 'mandate=${one['id']}'),
                      ),
                  ],
                );
        },
      ),
    ]);
  }
}

/// One mandate by itself, as a notice, the search or the list of earlier ones leads to it.
class OneMandate extends StatelessWidget {
  const OneMandate(this.mandate, {super.key, required this.desk, this.officer});

  final Json mandate;
  final OfficerDesk desk;

  /// The adviser that goes by it, where it is the one in force.
  final Json? officer;

  /// How the adviser stands while nothing is done on this mandate.
  Object? get _rests => const {'paused', 'stopped', 'mandate_ended'}.lookup(officer?['state']);

  @override
  Widget build(BuildContext context) => PartsBelow([
    if (_rests case final state?)
      NoteBox(
        tone: Urgency.warning,
        title: told(context, 'stands.$state'),
        lines: [told(context, 'means.$state')],
      ),
    if (mapOrNull(mandate['approval']) != null)
      MandateWaiting(mandate, desk: desk)
    else
      SectionCard(
        title: versionOf(context, mandate),
        child: PartsBelow(spacing: 10, [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: mandateChip(context, mandate, standing: officer?['state']),
          ),
          Dotted(wordsOfMandate(context, mandate)),
          MandateFacts(mapOf(mandate['terms']), mandate: mandate, withLimits: false),
        ]),
      ),
    if (desk.opens(context, '') case final open?)
      LinkLine(Strings.of(context)('strategy.cso.pages.officer'), open),
  ]);
}

/// What it does by itself, what it prepares for a person, and what it never does.
class OfficerLists extends StatelessWidget {
  const OfficerLists(this.lists, {super.key, required this.duties});

  final Json lists;

  /// The keys of everything a mandate can allow, so that what is only not in this one is not said to be
  /// forbidden.
  final Set<Object?> duties;

  @override
  Widget build(BuildContext context) {
    final small = Theme.of(context).textTheme.bodySmall;
    String t(String key) => told(context, 'lists.$key');
    final (alone, prepares, never) = (
      rowsOf(lists['alone']),
      rowsOf(lists['prepares']),
      rowsOf(lists['never']),
    );
    final off = never.where((one) => duties.contains(one['key'])).toList();

    Widget one(Json row, {List<Widget> chips = const []}) => RowTile(
      title: sentence(context, row['name']) ?? '',
      chips: chips,
      lines: [sentence(context, row['says'])],
    );
    // Things with one reason stand under it once.
    Widget together(String? says, List<Json> items) => Padding(
      padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
      child: PartsBelow(spacing: 6, [
        if (says != null) ProseText(says, style: small),
        Dotted(namesOf(context, items)),
      ]),
    );
    FoldedPart part(String key, String? said, List<Json> all, List<Widget> rows) => FoldedPart(
      title: '${t(key)} (${countOf(context, all.length)})',
      said: said,
      rows: true,
      children: [
        for (final row in rows) ...[const Divider(), row],
      ],
    );

    return RowsCard(
      title: t('title'),
      rows: [
        if (alone.isEmpty)
          RowTile(title: t('alone'), lines: [t('aloneNone')])
        else
          part('alone', t('aloneBody'), alone, [for (final row in alone) one(row)]),
        part('prepares', t('preparesBody'), prepares, [
          for (final row in prepares)
            if (row['asks_first'] == true)
              one(row, chips: [StateChip(t('asksFirst'), Signal.info)]),
          for (final group in bySentence(prepares.where((row) => row['asks_first'] != true)))
            together(sentence(context, group.says), group.items),
        ]),
        part('never', null, never, [
          for (final group in bySentence(never.where((row) => !duties.contains(row['key']))))
            together(sentence(context, group.says) ?? t('noMandate'), group.items),
          if (off.isNotEmpty) together(t('notInMandate'), off),
        ]),
      ],
    );
  }
}
