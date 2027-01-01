/// What stands on the pages of an adviser from outside: what is wanted of them first, the house they are a guest in, what
/// lies open to them there, and what went between the two.
library;

import 'package:material_ui/material_ui.dart';

import '../../../l10n/strings.dart';
import '../../../models/json.dart';
import '../../../models/legal_products.dart' show timeLeft;
import '../../../models/papers.dart';
import '../../kit/kit.dart' hide daysOf;
import '../../widgets/primitives.dart';
import 'act_sheet.dart' show formatsOf;
import 'adviser_pieces.dart';
import 'area_pieces.dart' show SmallWords;
import 'between_us.dart';
import 'compliance_pieces.dart' show LeadWord;
import 'form_asks.dart' show today;
import 'holds_along.dart' show Hold;

/// How far a day is, in words, and whether it is behind. Null where none was named.
({String text, bool isLate})? leftUntil(Strings strings, Object? on) {
  final day = Hold.day(on);
  if (day == null) return null;
  final left = day.difference(DateTime.parse(today())).inDays;

  return (
    text: left < 0
        ? timeLeft(strings, left).text
        : left == 0
        ? strings('legal.when.today')
        : strings.plural('legal.when.ahead', left),
    isLate: left < 0,
  );
}

/// The day at the end of a row, by how far it is. One that passed stands out.
class LeftUntil extends StatelessWidget {
  const LeftUntil(this.on, {super.key});

  final Object? on;

  @override
  Widget build(BuildContext context) => switch (leftUntil(Strings.of(context), on)) {
    null => const SizedBox.shrink(),
    (:final text, isLate: true) => NewsMark(text, news: News.critical),
    (:final text, isLate: false) => Text(text, style: context.type.titleSmall),
  };
}

/// The question an adviser is waited for with, on the signal: how far its day is, what it is about, its words, and the way
/// to the answer. That the answer is a signature is said before it is opened. [draws] its days, where no drawing beside it
/// holds them.
class WantsAnswer extends StatelessWidget {
  const WantsAnswer(
    this.review, {
    super.key,
    required this.onOpen,
    this.title = 'legal.portal.wants.title',
    this.note,
    this.draws = false,
    this.isSecond = false,
    this.grip,
  });

  final Json review;
  final VoidCallback onOpen;
  final String title;
  final String? note;
  final bool draws;

  /// It comes after another that is on the signal, so it stands on black.
  final bool isSecond;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final wanted = review['wanted_by'];
    final left = leftUntil(strings, wanted);
    String day(Object? on) => isolated(formats.date('${on ?? ''}'));

    return Tile(
      title: isSecond ? null : strings(title),
      rank: isSecond ? Rank.lead : Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (isSecond) BesideGrip(grip, child: Headline(strings(title))),
              if (left != null) LeadWord(left.text, late: isSecond && left.isLate),
              // The words of the question open it as well, not its button alone.
              InkWell(
                onTap: onOpen,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    NameText(
                      isolated(subjectName(strings, review['subject'])),
                      style: context.type.titleLarge,
                    ),
                    SmallWords([subjectLine(context, review['subject'])]),
                    if (review['question'] case final String question) ...[
                      const SizedBox(height: Space.three),
                      NameText(question, style: context.type.bodyLarge),
                    ],
                  ],
                ),
              ),
              if (mapOf(review['versions'])['moved_since_asked'] == true)
                ProseText(strings('legal.adviser.movedSinceAsked'), style: context.type.titleSmall),
              if (draws) ?_days(context),
              SmallWords([
                strings('legal.adviser.askedBy', {
                  'who': named(review['asked_by']),
                  'date': day(review['asked_at']),
                }),
                if (wanted != null) strings('legal.adviser.wantedBy', {'date': day(wanted)}),
                ?note,
              ]),
              AboveGrip(
                isSecond ? null : grip,
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Act(
                    strings(
                      'legal.portal.wants.${review['needs_a_signature'] == true ? 'sign' : 'act'}',
                    ),
                    kind: isSecond ? ActKind.usual : ActKind.main,
                    onPressed: onOpen,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget? _days(BuildContext context) {
    final formats = formatsOf(context);
    final from = Hold.day(review['asked_at']);
    final until = Hold.day(review['wanted_by']);
    final now = DateTime.parse(today());
    if (from == null || until == null || !from.isBefore(until)) return null;

    return LifeLine(
      from: from,
      to: until.isAfter(now) ? until : now,
      starts: formats.dayInList('${review['asked_at']}'),
      ends: until.isAfter(now)
          ? formats.dayInList('${review['wanted_by']}')
          : Strings.of(context)('legal.when.today'),
      happened: [from],
      awaited: [if (until.isAfter(now)) until],
      on: now.isBefore(until) && from.isBefore(now) ? now : null,
      late: until.isBefore(now) ? until : null,
    );
  }
}

/// The house an adviser is a guest in: its name, what they are here for and how long it still stands open to them, with
/// everything that went between the two along the days of the engagement.
class HouseLead extends StatelessWidget {
  const HouseLead(this.held, {super.key, this.grip, this.isFirst = true});

  /// What the start answered.
  final Json held;
  final Cuts? grip;

  /// Nothing waits for them, so nothing stands over it and it says so.
  final bool isFirst;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final from = Hold.day(held['from']);
    final until = Hold.day(held['until']);
    final name = strings('legal.portal.house.title');

    return Tile(
      title: isFirst ? name : null,
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (!isFirst) BesideGrip(grip, child: Headline(name)),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.two,
              children: [
                NameText(
                  isolated(nameOf(strings, held['entity']) ?? ''),
                  style: context.type.headlineSmall,
                ),
                SmallWords([
                  together(strings, [
                    nameOf(strings, held['discipline_label']),
                    if (leftUntil(strings, held['until']) case final left?)
                      '${amidLine(strings('legal.portal.lead.ends'))} ${amidLine(left.text)}',
                  ]),
                ]),
                if (held['purpose'] case final String purpose)
                  NameText(purpose, style: context.type.bodyMedium),
              ],
            ),
            if (isFirst)
              Text(strings('legal.portal.lead.nothing'), style: FigureSize.high.words(context)),
            if (from != null && until != null)
              BetweenUs(held, from: from, until: until, now: DateTime.parse(today()), isOwn: true),
            if (isFirst && grip != null) AboveGrip(grip),
          ],
        ),
      ),
    );
  }
}

/// An engagement that opens nothing today, said to the adviser: what became of it, its days, and what is kept.
class ClosedHouse extends StatelessWidget {
  const ClosedHouse(this.terms, {super.key});

  final Json terms;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final formats = formatsOf(context);
    final state = '${terms['state']}';
    // It began, or was opened again, while this page was open: what lies in it is not read yet.
    final stands = state == 'standing';
    final from = Hold.day(terms['from']);
    final until = Hold.day(terms['until']);
    final ended = Hold.day(terms['ended_at']);
    final now = DateTime.parse(today());
    String t(String key, Object? on, {bool hasHour = false}) => strings(
      'legal.portal.closed.$key',
      {'date': isolated(hasHour ? formats.dateTime('${on ?? ''}') : formats.date('${on ?? ''}'))},
    );

    return Tile(
      title: strings(stands ? 'legal.portal.house.title' : 'legal.portal.closed.title'),
      // The marks over the first letters of an Arabic word reach up to the name of the piece.
      gap: Space.four,
      rank: Rank.lead,
      child: Builder(
        builder: (context) => InHue(
          (hues) => hues.sky,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.four,
            children: [
              LeadWord(nameOf(strings, terms['state_label']) ?? ''),
              if (!stands)
                ProseText(switch (state) {
                  'not_begun' => t('notBegun', terms['from']),
                  'revoked' => t('revoked', terms['ended_at'], hasHour: true),
                  _ => t('ended', terms['until']),
                }, style: context.type.titleMedium),
              if (from != null && until != null && from.isBefore(until))
                LifeLine(
                  from: from,
                  to: until,
                  starts: formats.date('${terms['from']}'),
                  ends: formats.date('${terms['until']}'),
                  happened: [if (!from.isAfter(now)) from, ?ended],
                  awaited: [if (from.isAfter(now)) from],
                  on: state == 'revoked' ? ended : null,
                ),
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  NameText(
                    isolated(nameOf(strings, terms['entity']) ?? ''),
                    style: context.type.titleLarge,
                  ),
                  SmallWords([
                    nameOf(strings, terms['discipline_label']),
                    if (terms['purpose'] case final String purpose) isolated(purpose),
                    // One day alone has no line to be drawn along.
                    if (from == null || until == null || !from.isBefore(until))
                      daysOf(context, terms),
                    if (state != 'not_begun' && !stands) strings('legal.portal.closed.kept'),
                  ]),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// A question they were asked, as a row: what it is about, what was asked, and how far its day is or what they said.
class AskedRow extends StatelessWidget {
  const AskedRow(this.review, {super.key, required this.onTap});

  final Json review;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final verdict = nameOf(strings, review['verdict_label']);
    final isOpen = review['state'] == 'open';

    return EntryRow(
      name: isolated(subjectName(strings, review['subject'])),
      about: together(strings, [
        subjectLine(context, review['subject']),
        if (isOpen && review['wanted_by'] != null)
          amidLine(
            strings('legal.adviser.wantedBy', {
              'date': isolated(formatsOf(context).dayInList('${review['wanted_by']}')),
            }),
          ),
      ]),
      lead: verdict == null
          ? null
          : HueMark((hues) => review['verdict'] == 'queried' ? hues.amber : hues.teal),
      state: isOpen
          ? (review['may_answer'] == true
                ? null
                : NewsMark(nameOf(strings, review['state_label']) ?? ''))
          : NewsMark(verdict ?? nameOf(strings, review['state_label']) ?? ''),
      beneath: _UnderName(
        when: verdict != null,
        Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (review['question'] case final String question)
              NameText(question, style: context.type.bodyMedium),
            if (isOpen && review['wanted_by'] != null) LeftUntil(review['wanted_by']),
            if (answeredBy(context, null, review['answered_at'], own: true) case final said?)
              ProseText(said, style: context.type.bodySmall),
          ],
        ),
      ),
      goesOn: true,
      onTap: onTap,
    );
  }
}

/// What stands under a row with a mark in front begins where its name begins.
class _UnderName extends StatelessWidget {
  const _UnderName(this.child, {this.when = true});

  final Widget child;

  /// Whether a mark stands in front of this row.
  final bool when;

  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsetsDirectional.only(start: when ? HueMark.usual + Space.three : 0),
    child: child,
  );
}

/// Something they asked the business for, as a row: how far the day it is needed by is, while nothing came.
class WishRow extends StatelessWidget {
  const WishRow(this.request, {super.key, required this.onTap, this.says = true});

  final Json request;
  final VoidCallback onTap;

  /// Its state is news here. Under a head that says it for every row it is not.
  final bool says;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOpen = request['state'] == 'open';
    final needed = request['needed_on'];

    return EntryRow(
      name: written('${request['title'] ?? ''}'),
      about: together(strings, [
        nameOf(strings, request['kind_label']),
        if (isOpen && needed != null)
          amidLine(
            strings('legal.adviser.neededOn', {
              'date': isolated(formatsOf(context).dayInList('$needed')),
            }),
          ),
      ]),
      lead: HueMark(
        (hues) => switch (request['state']) {
          'open' => hues.amber,
          'answered' => hues.teal,
          _ => hues.mute,
        },
      ),
      state: says && !(isOpen && needed != null)
          ? NewsMark(nameOf(strings, request['state_label']) ?? '')
          : null,
      // Under the title in every row: beside a short one and under a long one it would jump down the list.
      beneath: isOpen && needed != null ? _UnderName(LeftUntil(needed)) : null,
      goesOn: true,
      onTap: onTap,
    );
  }
}
