/// A message in a list, in whole, and those about one thing on the page of that thing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart' hide openPage;
import '../../../widgets/primitives.dart' show directionOf, isolated, readersEdge;
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/faced_row.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show Somebody, WhoFace, calledWho;
import '../work/result_days.dart' show DayHead, byTheirDay;
import '../work/work_words.dart' show Tap;
import '../workforce_page.dart';
import 'talk_words.dart';
import 'write_message.dart';

/// Who wrote to whom, and for whom. An AI employee writes for a person, and both are named.
String fromTo(Strings strings, Json message) {
  final (from, behalf, to) = (message['from'], message['on_behalf_of'], message['to']);
  final by = behalf == null
      ? calledWho(strings, from)
      : talkSay(strings, 'message.onBehalf', {
          'name': calledWho(strings, from),
          'person': calledWho(strings, behalf),
        });

  return to == null
      ? talkSay(strings, 'message.toTeam', {'from': by})
      : talkSay(strings, 'message.fromTo', {'from': by, 'to': calledWho(strings, to)});
}

/// What it is about, by name, or that it is not open to the reader.
String aboutOf(Strings strings, Json about) =>
    switch (inLanguage(strings, about['title'], about['title_ar'])) {
      final String title => isolated(title),
      null => talkSay(strings, 'message.closedAbout.${about['kind']}'),
    };

/// It asks something of whoever it is written to.
bool asksSomething(Json message) =>
    const {'request', 'escalation', 'review'}.contains(message['kind']);

/// It lies in the inbox of the reader and was not opened yet.
bool isNewToMe(Json message) => switch (mapOrNull(message['in_your_inbox'])) {
  final mine? => mine['read_at'] == null,
  null => false,
};

Widget _kind(Strings strings, Json message) => NewsMark(
  talkSay(strings, 'kinds.${message['kind']}'),
  news: asksSomething(message) ? News.watch : News.calm,
);

/// One message in a list: the face of whoever wrote it, the beginning of the words, to whom and when; what it is about
/// opens for itself.
class MessageRow extends StatelessWidget {
  const MessageRow(
    this.message, {
    super.key,
    required this.tap,
    this.isOwn = false,
    this.isOfItsDay = false,
    this.isSent = false,
  });

  final Json message;
  final Tap tap;

  /// Among what the reader wrote: the face is whom it went to.
  final bool isSent;

  /// On the page of what it is about, where that is said already.
  final bool isOwn;

  /// Under the head of its day, so that the hour is enough.
  final bool isOfItsDay;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'message.$key');
    final mine = mapOrNull(message['in_your_inbox']);
    final about = mapOf(message['about']);
    final withheld = (message['withheld'] as num? ?? 0).toInt();
    final stage = mapOrNull(message['asked'])?['stage'];
    final words = message['words'] as String?;
    final at = message['at'];

    return FacedRow(
      who: Somebody.from(message[isSent ? 'to' : 'from']),
      sign: Signs.people,
      name: words == null ? t('wordsGone') : beginningOf(words),
      isQuiet: words == null,
      states: [
        if (isNewToMe(message)) _New(t('new')),
        _kind(strings, message),
        if (stage != null) StateMark(StateOf.order, stage),
      ],
      lines: [
        fromTo(strings, message),
        if (isOfItsDay) hourOf(context, at) else momentInRow(context, at),
        if (mine != null && mine['why'] != 'to_you') t('why.${mine['why']}'),
        if (withheld > 0) strings.plural('workforce.talk.refs.withheld', withheld),
      ],
      onTap: tap('/workforce/messages/${message['id']}'),
      children: [
        if (!isOwn)
          LinkText('${t('about')} ${aboutOf(strings, about)}', onTap: tap(about['to'] as String?)),
      ],
    );
  }
}

/// Not opened yet: a bead in the hue of people, and its word.
class _New extends StatelessWidget {
  const _New(this.word);

  final String word;

  @override
  Widget build(BuildContext context) => Row(
    mainAxisSize: MainAxisSize.min,
    spacing: 6,
    children: [
      Container(
        width: 10,
        height: 10,
        decoration: bead(
          context,
          context.hues.block == null ? context.hues.orchid.hue : context.shades.text,
        ),
      ),
      Text(word, style: context.type.labelMedium),
    ],
  );
}

/// Messages under the head of the day they were written on, the newest first.
class MessageDays extends StatelessWidget {
  const MessageDays(this.messages, {super.key, required this.tap, this.isSent = false});

  final bool isSent;

  final List<Json> messages;
  final Tap tap;

  @override
  Widget build(BuildContext context) => Tile(
    padding: const EdgeInsets.only(bottom: Space.two),
    child: RowSides(
      18,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final (day, some) in byTheirDay(context, messages)) ...[
            if (day != null) DayHead(day),
            for (final one in some)
              MessageRow(one, tap: tap, isOfItsDay: day != null, isSent: isSent),
          ],
        ],
      ),
    ),
  );
}

/// One message in whole: its words as they were written, the records it points to, and for whoever wrote it, who was told
/// and who opened it. The one the reader opened [leads] on black; the others of the same talk stand under it.
class MessageWhole extends StatelessWidget {
  const MessageWhole(
    this.message, {
    super.key,
    required this.tap,
    this.leads = false,
    this.about,
    this.grip,
  });

  final Json message;
  final Tap tap;
  final bool leads;

  /// What it is about, over the words of the one that leads.
  final Widget? about;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) => Tile(
    rank: leads ? Rank.lead : Rank.usual,
    grip: grip,
    child: Builder(builder: _whole),
  );

  Widget _whole(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'message.$key', args);
    final small = context.type.bodySmall?.copyWith(color: context.shades.text2);
    final told = rowsOf(message['told']);
    final words = message['words'] as String?;
    final from = Somebody.from(message['from']);
    final hasRefs = rowsOf(message['refs']).isNotEmpty;
    final when = Wrap(
      spacing: Space.three,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        _kind(strings, message),
        Text(momentOf(context, message['at']), style: small),
      ],
    );

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: leads ? Space.four : Space.three,
      children: [
        ?about,
        Row(
          spacing: Space.three,
          children: [
            if (from != null)
              WhoFace(
                from,
                size: leads ? 52 : 38,
                isMarked: false,
                hue: from.isAi ? null : context.hues.orchid,
              ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: [
                  Text(fromTo(strings, message), style: context.type.titleSmall),
                  if (grip == null) when,
                ],
              ),
            ),
          ],
        ),
        if (words == null)
          Text(t('wordsGone'), style: small)
        else
          Text(
            words,
            textDirection: directionOf(words),
            textAlign: readersEdge(context),
            style: !leads
                ? context.type.bodyLarge
                : words.length > 160
                ? context.type.titleMedium
                : context.type.headlineSmall,
          ),
        if (hasRefs) RefLines(message['refs'], tap: tap),
        if (told.isNotEmpty)
          Folded(
            bare: true,
            title: strings.plural('workforce.talk.message.inboxes', told.length),
            children: [
              for (final one in told)
                QuietLine(
                  t(
                    one['read_at'] != null
                        ? 'read'
                        : one['told_at'] != null
                        ? 'told'
                        : 'inTheInbox',
                    {
                      'name': isolated('${one['person'] ?? strings('workforce.parts.nobody')}'),
                      'when': momentOf(context, one['read_at'] ?? one['told_at']),
                    },
                  ),
                ),
            ],
          ),
        if (grip != null) AboveGrip(grip, child: when),
      ],
    );
  }
}

/// The work a request became, on the hue of what runs, and what came of it so far.
class BecameWork extends StatelessWidget {
  const BecameWork(this.asked, {super.key, required this.tap, this.grip});

  final Json asked;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'message.$key');
    final came = mapOrNull(asked['came_out']);
    final title = asked['title'] as String?;
    final head = Headline(t('becameWork'));

    return Tile(
      block: (hues) => hues.teal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            if (title == null)
              Text(t('closedWork'), style: context.type.bodyMedium)
            else
              LinkText(isolated(title), onTap: tap(asked['to'] as String?)),
            if (asked['stage'] != null)
              StateMark(StateOf.order, asked['stage'], why: sentence(asked['why'])),
            if (asked['due_on'] != null)
              Text(
                strings('workforce.parts.order.due', {'day': dayOf(context, asked['due_on'])}),
                style: context.type.bodySmall,
              ),
            if (came != null) ...[Headline(t('itsAnswer')), CameOut(came, tap: tap)],
          ],
        ),
      ),
    );
  }
}

/// What was written about one thing, on the page of that thing, with writing from here. It asks by itself, holds
/// what its reader may open and says nothing of the rest.
///
/// ```dart
/// MessagesAbout({'kind': 'project', 'id': 5, 'name': 'Project 5'}, office: office, auth: auth, filters: filters)
/// ```
class MessagesAbout extends StatelessWidget {
  const MessagesAbout(
    this.about, {
    super.key,
    required this.office,
    required this.auth,
    required this.filters,
  });

  /// `{kind: 'order'|'project'|'meeting', id, name}`.
  final Json about;
  final OfficeSubject office;
  final AuthController auth;
  final FiltersController filters;

  static const _most = 5;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    if (!auth.opensPage('workforce.messages')) return const SizedBox.shrink();
    final talk = TalkRepository(office.desk);
    final (kind, id) = ('${about['kind']}', '${about['id']}');
    VoidCallback? tap(String? link) => anywhere(context, link, auth: auth, filters: filters);

    return AsyncSection<Json>(
      title: talkSay(strings, 'aboutThis.title'),
      load: () => talk.messages({'box': 'all', kind: id}, 1, most: _most),
      builder: (context, answer) {
        final meta = mapOf(answer['meta']);
        final rows = rowsOf(answer['data']);
        final more = (meta['total'] as num? ?? 0).toInt() - rows.length;
        final all = tap('/workforce/messages?box=all&$kind=$id&office=${office.desk.office}');
        final may = listOf(meta['may']);

        return Tile(
          title: talkSay(strings, 'aboutThis.title'),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              if (rows.isEmpty)
                Text(
                  talkSay(strings, 'aboutThis.none'),
                  style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                ),
              for (final one in rows) MessageRow(one, tap: tap, isOwn: true),
              if (more > 0 && all != null)
                LinkLine(strings.plural('workforce.talk.aboutThis.more', more), all),
              if (may.contains('write'))
                ActBar(
                  firm: false,
                  first: writeAct(strings, talk, Writing(may: may, about: about)),
                ),
            ],
          ),
        );
      },
    );
  }
}
