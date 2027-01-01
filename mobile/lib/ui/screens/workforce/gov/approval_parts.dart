/// The parts of the page of one request: what is asked with the one thing a yes hangs on, whose word it waits for or
/// how it ended, everything that was asked line by line, who may decide, and what happened with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/money.dart' show Decimal;
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show directionOf, isolated, readersEdge;
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/compliance_pieces.dart' show LinkLine;
import '../../strategy/parts/words.dart' show countOf;
import '../academy/lesson_told.dart' show lessonSays;
import '../academy/what_came.dart';
import '../parts/amounts.dart' show levelTold;
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart';
import '../people/employee_parts.dart' show LinkTap;
import 'gov_words.dart';

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    govSay(strings, 'approval.$key', args);

/// What is asked, sorted by where it is read: the one line that leads, those that stand with it, and the rest.
class AskedLines {
  factory AskedLines(Json request) {
    final about = mapOrNull(request['about']);
    final lines = [
      for (final line in rowsOf(request['asked']))
        // The request is called by it already.
        if (!(_isNamed(line, 'About') &&
            (_says(line, 'en') == request['title'] || _says(line, 'ar') == request['title_ar'])))
          line,
    ];
    Json? first(bool Function(Json line) isIt) => lines.where(isIt).firstOrNull;
    final money = first((line) => line['kind'] == 'money' && line['amount'] != null);
    final level = about?['kind'] == 'version'
        ? first((line) => _isNamed(line, 'Level of autonomy') && line['count'] is int)
        : null;
    final isLesson = about?['kind'] == 'lesson';
    final few = money != null || level != null || isLesson
        ? null
        : first(
            (line) =>
                line['kind'] == 'list' &&
                rowsOf(line['items']).isNotEmpty &&
                rowsOf(line['items']).length <= 3 &&
                (line['more'] ?? 0) == 0,
          );
    final day = few == null ? null : first((line) => line['kind'] == 'day' && line['on'] != null);
    final purpose = about?['kind'] == 'work'
        ? first((line) => _isNamed(line, 'Purpose') && line['kind'] == 'typed')
        : null;
    final whose = first((line) => _isNamed(line, 'For'));
    final leads = {money, level, few, day, purpose, whose};

    return AskedLines._(
      money: money,
      level: level,
      few: few,
      day: day,
      purpose: purpose,
      whose: whose,
      rest: [
        for (final line in lines)
          if (!leads.contains(line)) line,
      ],
    );
  }

  const AskedLines._({
    required this.money,
    required this.level,
    required this.few,
    required this.day,
    required this.purpose,
    required this.whose,
    required this.rest,
  });

  final Json? money;
  final Json? level;

  /// What somebody may do from now on, where it is little enough to be read at a glance.
  final Json? few;
  final Json? day;

  /// What a piece of work is for, in the words of whoever gave it.
  final Json? purpose;
  final Json? whose;
  final List<Json> rest;

  bool get isAllAbove => rest.every((line) => _isNamed(line, 'Version'));

  static bool _isNamed(Json line, String name) => mapOf(line['label'])['en'] == name;
  static Object? _says(Json line, String language) => mapOf(line['text'])[language];
}

TextStyle? _quiet(BuildContext context) =>
    context.type.bodySmall?.copyWith(color: context.shades.text2);

/// What is asked and for whom, with the one thing a yes hangs on drawn: the amount, how far somebody may go by itself,
/// what it may do from now on, or what came of a lesson.
class AskedLead extends StatelessWidget {
  const AskedLead(this.request, {super.key, required this.lines, required this.tap, this.grip});

  final Json request;
  final AskedLines lines;
  final LinkTap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: Rank.lead,
    title: request['title'] == null
        ? govSay(Strings.of(context), 'approvals.of.${request['of']}')
        : nameIn(Strings.of(context), request['operation']),
    grip: grip,
    child: Builder(
      builder: (context) {
        final strings = Strings.of(context);
        final about = mapOrNull(request['about']);
        final note = request['note'];
        final isElsewhere = request['answered_here'] != true;

        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            _Whom(request, tap: tap),
            // What is decided elsewhere has no piece of its own for what is asked, where the version stands otherwise.
            if (isElsewhere && !AskedInFull.isVersionTold(request))
              Text(
                '${_t(strings, 'version')} ${isolated('${request['version']}')}',
                style: context.type.bodyMedium,
              ),
            if (isElsewhere && request['status'] == 'pending')
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.one,
                children: [
                  Text(_t(strings, 'elsewhere'), style: _quiet(context)),
                  Text(
                    _t(strings, 'elsewhereBody.${request['of']}'),
                    style: context.type.bodyMedium,
                  ),
                ],
              ),
            if (lines.money case final line?)
              _Named(
                line,
                child: Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: Digits(
                    Decimal.tryParse(line['amount'])!,
                    currency: '${line['currency']}',
                    decimals: line['decimals'] as int? ?? 2,
                    style: FigureSize.hero.style(context),
                    mayFold: true,
                  ),
                ),
              ),
            if (lines.level case final line?)
              _Named(line, child: LevelStairs(line['count'] as int)),
            if (lines.purpose case final line?)
              _Named(line, child: _Words(askedValue(context, line))),
            if (lines.few case final line?) _Named(line, child: AskedBeads(line)),
            if (lines.day case final line?)
              _Named(
                line,
                child: Text(askedValue(context, line), style: FigureSize.head.style(context)),
              ),
            if (about?['kind'] == 'lesson' && about?['measure'] != null) ...[
              WhatCame(about!),
              for (final one in lessonSays(context, about)) Text(one, style: _quiet(context)),
            ],
            if (note is String && note.isNotEmpty && !_isSaidBelow(note)) _Words(note),
            AboveGrip(
              grip,
              child: lines.whose == null
                  ? null
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(askedLabel(strings, lines.whose!), style: _quiet(context)),
                        Text(askedValue(context, lines.whose!), style: context.type.bodySmall),
                      ],
                    ),
            ),
          ],
        );
      },
    ),
  );

  /// The reason stands among what is asked where the request has a line for it.
  bool _isSaidBelow(String note) => lines.rest.any((line) => mapOf(line['text'])['en'] == note);
}

/// What it is called, beside the face of the employee it is about, whose page a press opens.
class _Whom extends StatelessWidget {
  const _Whom(this.request, {required this.tap});

  final Json request;
  final LinkTap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final employee = mapOrNull(mapOrNull(request['about'])?['employee']);
    final who = Somebody.from(employee);
    final called = requestCalled(strings, request);
    // A name of one or two words is as large as a figure; a sentence is read.
    final name = NameText(
      byItsNumber(isolated(called)),
      style: (called.length > 20 ? FigureSize.head : FigureSize.high).words(context),
    );
    if (who == null) return name;

    final words = Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      spacing: Space.one,
      children: [
        name,
        Text(
          together(strings, [isolated(who.name(strings)), who.about(strings)]),
          style: _quiet(context),
        ),
      ],
    );
    final face = Semantics(label: who.being(strings), child: WhoFace(who, size: 72));

    return Semantics(
      button: tap('/workforce/employees/${employee!['id']}') != null,
      child: InkWell(
        onTap: tap('/workforce/employees/${employee['id']}'),
        borderRadius: BorderRadius.circular(Corner.inner),
        child: MediaQuery.textScalerOf(context).scale(1) > 1.3
            ? Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.three,
                children: [face, words],
              )
            : Row(
                spacing: Space.four,
                children: [
                  face,
                  Expanded(child: words),
                ],
              ),
      ),
    );
  }
}

class _Named extends StatelessWidget {
  const _Named(this.line, {required this.child});

  final Json line;
  final Widget child;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(askedLabel(Strings.of(context), line), style: _quiet(context)),
        child,
      ],
    ),
  );
}

/// Words somebody typed, in the direction they were written in.
class _Words extends StatelessWidget {
  const _Words(this.words);

  final String words;

  @override
  Widget build(BuildContext context) => Text(
    words,
    textDirection: directionOf(words),
    textAlign: readersEdge(context),
    style: context.type.bodyLarge,
  );
}

/// How far somebody may go by itself, as steps beside each other, those it would have filled; the name of the last of
/// them under it.
class LevelStairs extends StatelessWidget {
  const LevelStairs(this.level, {super.key, this.isSmall = false});

  final int level;
  final bool isSmall;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      ExcludeSemantics(
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.end,
          spacing: Space.one,
          children: [
            for (var step = 1; step <= 4; step++)
              Expanded(
                child: Container(
                  height: (isSmall ? 5.0 : 11.0) * step + (isSmall ? 4 : 8),
                  decoration: bead(
                    context,
                    step <= level ? context.hues.sky.hue : null,
                    corner: Corner.small,
                    edge: step <= level ? null : context.shades.text3,
                  ),
                ),
              ),
          ],
        ),
      ),
      Text(
        levelTold(Strings.of(context), level, isShort: true),
        style: isSmall ? context.type.titleSmall : context.type.titleMedium,
      ),
    ],
  );
}

/// The entries of a list beside each other, each whole: a yes is given to every one of them.
class AskedBeads extends StatelessWidget {
  const AskedBeads(this.line, {super.key});

  final Json line;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final more = line['more'] as int? ?? 0;

    return BeadsOf([
      for (final one in rowsOf(line['items'])) inLanguage(strings, one['en'], one['ar']) ?? '',
      if (more == 1)
        govSay(strings, 'decides.moreOne')
      else if (more > 1)
        govSay(strings, 'decides.more', {'n': countOf(context, more)}),
    ]);
  }
}

class BeadsOf extends StatelessWidget {
  const BeadsOf(this.words, {super.key, this.hue});

  final List<String> words;

  /// What comes with it is in order, what goes is not.
  final HueStep? hue;

  @override
  Widget build(BuildContext context) => Wrap(
    spacing: Space.one,
    runSpacing: Space.one,
    children: [
      for (final one in words)
        Container(
          padding: const EdgeInsets.symmetric(horizontal: Space.three, vertical: Space.one),
          decoration: bead(
            context,
            null,
            corner: Corner.inner,
            edge: hue?.hue ?? context.shades.edge,
          ),
          child: Text(isolated(one), style: context.type.bodyMedium),
        ),
    ],
  );
}

/// The same under what they are.
class NamedBeads extends StatelessWidget {
  const NamedBeads(this.name, this.words, {super.key, this.hue});

  final String name;
  final List<String> words;
  final HueStep? hue;

  @override
  Widget build(BuildContext context) => MergeSemantics(
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        Text(name, style: _quiet(context)),
        BeadsOf(words, hue: hue),
      ],
    ),
  );
}

/// Whose word it waits for, or how it ended. On lime only where this reader can give it now; where something stands in
/// the way that is what is read first.
class WhoseWord extends StatelessWidget {
  const WhoseWord(this.request, {super.key, this.open, this.grip});

  final Json request;

  /// The page of its own center, where it is decided there.
  final VoidCallback? open;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final waits = request['status'] == 'pending';
    final about = mapOrNull(request['about']);
    final against = [
      if (waits) ?whyNotIn(strings, request),
      for (final one in rowsOf(request['in_the_way'])) ?inLanguage(strings, one['en'], one['ar']),
      // It is another one by now than the one that was asked for, and a yes would change nothing.
      if (waits && about?['is_the_same'] == false)
        govSay(strings, 'evidence.${about?['kind'] == 'lesson' ? 'movedLesson' : 'moved'}'),
    ];
    final isMine = waits && request['waits_for_you'] == true;
    final isReady = isMine && against.isEmpty;

    return Tile(
      rank: isReady ? Rank.signal : Rank.usual,
      block: isReady
          ? null
          : isMine
          ? (hues) => hues.amber
          : request['status'] == 'approved'
          ? (hues) => hues.teal
          : null,
      grip: grip,
      child: Builder(
        builder: (context) {
          final head = Headline(
            isMine
                ? govSay(strings, 'approvals.mine')
                : stateWord(strings, StateOf.approval, request['status']),
          );
          final answer = request['answer'];

          return Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              if (grip case final cut?) BesideGrip(cut, child: head) else head,
              for (final one in against) Text(one, style: FigureSize.head.words(context)),
              _Signed(
                waits ? request['asked_by'] : request['decided_by'] ?? request['asked_by'],
                lines: waits || request['decided_by'] == null
                    ? [
                        _when(strings, 'asked', momentOf(context, request['asked_at'])),
                        if (waits && request['expires_at'] != null)
                          _when(strings, 'until', momentOf(context, request['expires_at'])),
                      ]
                    : ['${_t(strings, 'decidedAt')} ${momentOf(context, request['decided_at'])}'],
              ),
              if (answer is String && answer.isNotEmpty) _Words(answer),
              // What a yes brings about is read before it is given.
              if (listOf(request['may']).contains('approve'))
                Text(_t(strings, 'approveBody'), style: context.type.bodySmall),
              if (open != null)
                Act(
                  _t(strings, 'elsewhereWay.${request['of']}'),
                  kind: isReady ? ActKind.main : ActKind.usual,
                  isWide: true,
                  onPressed: open,
                ),
            ],
          );
        },
      ),
    );
  }

  static String _when(Strings strings, String key, String when) =>
      strings('workforce.parts.approval.$key', {'when': when});
}

/// Who did it, and when.
class _Signed extends StatelessWidget {
  const _Signed(this.who, {required this.lines});

  final Object? who;
  final List<String> lines;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final who = Somebody.from(this.who);

    return MergeSemantics(
      child: Row(
        spacing: Space.three,
        children: [
          if (who != null)
            Semantics(
              label: who.being(strings),
              child: WhoFace(who, size: 44, isMarked: who.isAi),
            ),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                NameText(
                  who == null ? strings('workforce.parts.nobody') : isolated(who.name(strings)),
                  style: context.type.titleMedium,
                ),
                for (final line in lines) Text(line, style: context.type.bodySmall),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

/// All that was asked and does not lead: a yes is given to every line of it.
class AskedInFull extends StatelessWidget {
  const AskedInFull(this.request, {super.key, required this.lines, required this.tap});

  final Json request;
  final AskedLines lines;
  final LinkTap tap;

  /// A long print of the words is no version, and what is asked for may have said its own.
  static bool isVersionTold(Json request) =>
      num.tryParse('${request['version']}') == null ||
      rowsOf(request['asked']).any((line) => AskedLines._isNamed(line, 'Version'));

  /// The number of its version and what a yes costs, for the piece they stand in where all the rest is told.
  static (List<(String, Object)>, String) smallOf(
    BuildContext context,
    Json request,
    AskedLines lines,
  ) {
    final strings = Strings.of(context);
    final all = rowsOf(request['asked']);

    return (
      [
        for (final line in lines.rest)
          if (line['kind'] != 'list' || rowsOf(line['items']).isEmpty)
            (askedLabel(strings, line), askedValue(context, line)),
        if (!isVersionTold(request)) (_t(strings, 'version'), isolated('${request['version']}')),
      ],
      _t(strings, all.any((line) => line['kind'] == 'money') ? 'costIsAsked' : 'costNone'),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final about = mapOf(request['about']);
    final (known, cost) = smallOf(context, request, lines);

    return Tile(
      title: _t(strings, 'what'),
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            for (final line in lines.rest)
              if (line['kind'] == 'list' && rowsOf(line['items']).isNotEmpty)
                _Named(line, child: AskedBeads(line)),
            if (known.isNotEmpty) Pairs(known),
            Text(cost, style: _quiet(context)),
            if (about['kind'] == 'grant')
              Text(
                govSay(
                  strings,
                  about['asked_by_itself'] == true ? 'evidence.grantItself' : 'evidence.grant',
                ),
                style: _quiet(context),
              ),
            if (about['kind'] == 'lesson')
              if (tap('/workforce/lessons/${about['id']}') case final open?)
                LinkLine(govSay(strings, 'evidence.toLesson'), open),
          ],
        ),
      ),
    );
  }
}

/// Which permission it takes, that it takes somebody else, and who could do it now. Whoever can decide it themselves
/// finds it folded; to everybody else it is the way on.
class WhoDecides extends StatelessWidget {
  const WhoDecides(this.decides, {super.key, required this.isFolded});

  final Json decides;
  final bool isFolded;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final people = decides['people'] is List ? rowsOf(decides['people']) : null;
    final more = decides['more'] as int? ?? 0;
    final title = govSay(strings, 'decides.title');

    return isFolded
        ? Tile(
            padding: const EdgeInsets.symmetric(vertical: Space.one),
            child: RowSides(
              18,
              child: FoldRow(
                name: title,
                figureText: people == null || people.isEmpty
                    ? null
                    : countOf(context, people.length + more),
                within: (context) => Padding(
                  padding: const EdgeInsets.fromLTRB(Space.four, 0, Space.four, Space.three),
                  child: _told(context, people, more),
                ),
              ),
            ),
          )
        : Tile(
            title: title,
            child: Builder(builder: (context) => _told(context, people, more)),
          );
  }

  Widget _told(BuildContext context, List<Json>? people, int more) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => govSay(strings, 'decides.$key', args);
    final permissions = [
      for (final one in rowsOf(decides['permissions']))
        t('named', {'name': isolated(nameIn(strings, one) ?? '')}),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.three,
      children: [
        if (people != null && people.isEmpty)
          Text(t('nobody'), style: context.type.titleMedium)
        else if (people != null) ...[
          Text(t('now'), style: context.type.titleSmall),
          LayoutBuilder(
            builder: (context, room) {
              final isLarge = MediaQuery.textScalerOf(context).scale(1) > 1.3;
              final wide = isLarge || people.length == 1
                  ? room.maxWidth
                  : (room.maxWidth - Space.three) / 2;

              return Wrap(
                spacing: Space.three,
                runSpacing: Space.three,
                children: [
                  for (final one in people) SizedBox(width: wide, child: _person(context, one)),
                ],
              );
            },
          ),
          if (more > 0)
            Text(
              more == 1 ? t('moreOne') : t('more', {'n': countOf(context, more)}),
              style: _quiet(context),
            ),
        ],
        if (permissions.isNotEmpty)
          Text(
            t(permissions.length == 1 ? 'takesOne' : 'takes', {
              'permissions': formatsOf(context).list(permissions),
            }),
            style: _quiet(context),
          ),
        if (decides['second_person'] == true) Text(t('second'), style: _quiet(context)),
      ],
    );
  }

  Widget _person(BuildContext context, Json one) {
    final strings = Strings.of(context);
    final who = Somebody.from(one);
    if (who == null) return const SizedBox.shrink();

    return MergeSemantics(
      child: Row(
        spacing: Space.two,
        children: [
          Semantics(
            label: who.being(strings),
            child: WhoFace(who, size: 32, isMarked: who.isAi, hue: context.hues.orchid),
          ),
          Expanded(child: NameText(isolated(who.name(strings)), style: context.type.bodyMedium)),
        ],
      ),
    );
  }
}

/// What happened with it, in the order it happened in, and the answer that is still to come.
class WhatHappened extends StatelessWidget {
  const WhatHappened(this.request, {super.key});

  final Json request;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => govSay(strings, 'steps.$key');
    final isTold = {request['note'], request['answer']};
    final until = request['expires_at'];

    return Tile(
      title: t('title'),
      child: Builder(
        builder: (context) => TimeLine([
          for (final one in rowsOf(request['steps']))
            Happening(
              momentOf(context, one['at']),
              strings.or('workforce.gov.steps.${one['action']}', t('other')),
              about: [
                one['by'] == null ? t('platform') : nameOrNobody(strings, one['by']),
                for (final why in rowsOf(one['because']))
                  ?inLanguage(strings, why['en'], why['ar']),
                // What was written stands with whoever wrote it, over this.
                if (one['note'] case final String note
                    when note.isNotEmpty && !isTold.contains(note))
                  isolated(note),
              ].join('\n'),
            ),
          if (request['status'] == 'pending')
            Happening(
              until == null
                  ? _t(strings, 'noEnd')
                  : '${_t(strings, 'until')} ${momentOf(context, until)}',
              stateWord(strings, StateOf.approval, 'pending'),
              isNotYet: true,
              saysSo: true,
            ),
        ]),
      ),
    );
  }
}

/// Said over a request that changed after it was read: what it said then, and what it says now.
class MovedSince extends StatelessWidget {
  const MovedSince(this.read, this.now, {super.key});

  final Json read;
  final Json now;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => strings('workforce.phone.gov.$key', args);
    final isAnswered = now['status'] != 'pending';
    final news = isAnswered ? null : whatIsNew(context, read, now);

    return Semantics(
      liveRegion: true,
      child: Tile(
        title: t('changed'),
        block: (hues) => hues.amber,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.three,
            children: [
              Text(t(isAnswered ? 'answered' : 'changedBody'), style: context.type.bodyMedium),
              if (news != null && news.isEmpty)
                Text(t('changedSame'), style: context.type.titleMedium),
              for (final one in news ?? const <({String label, String before, String now})>[])
                Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.one,
                  children: [
                    Text(one.label, style: context.type.bodySmall),
                    Text(
                      t('readBefore', {'what': isolated(one.before)}),
                      style: context.type.bodyMedium,
                    ),
                    Text(
                      t('readNow', {'what': isolated(one.now)}),
                      style: context.type.titleMedium,
                    ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}
