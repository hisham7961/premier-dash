/// A message in a list, in whole, and those about one thing on the page of that thing.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/moments.dart';
import '../parts/states.dart';
import '../parts/who.dart' show calledWho;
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

Widget _kind(Strings strings, Json message) => StateChip(
  talkSay(strings, 'kinds.${message['kind']}'),
  const {'request', 'escalation', 'review'}.contains(message['kind'])
      ? Signal.warning
      : Signal.none,
);

/// One message in a list: what it is about, which opens with one step, then the beginning of its words.
class MessageRow extends StatelessWidget {
  const MessageRow(this.message, {super.key, required this.tap, this.isOwn = false});

  final Json message;
  final Tap tap;

  /// On the page of what it is about, where that is said already.
  final bool isOwn;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => talkSay(strings, 'message.$key');
    final mine = mapOrNull(message['in_your_inbox']);
    final isNew = mine != null && mine['read_at'] == null;
    final about = mapOf(message['about']);
    final withheld = (message['withheld'] as num? ?? 0).toInt();
    final stage = mapOrNull(message['asked'])?['stage'];
    final words = message['words'] as String?;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (!isOwn)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 4, 16, 0),
            child: LinkText(
              '${t('about')} ${aboutOf(strings, about)}',
              onTap: tap(about['to'] as String?),
            ),
          ),
        RowTile(
          title: words == null ? t('wordsGone') : isolated(beginningOf(words)),
          quiet: words == null,
          onTap: tap('/workforce/messages/${message['id']}'),
          chips: [
            _kind(strings, message),
            if (isNew) StateChip(t('new'), Signal.info),
            if (stage != null) StateMark(StateOf.order, stage),
          ],
          lines: [
            fromTo(strings, message),
            momentOf(context, message['at']),
            if (mine != null && mine['why'] != 'to_you') t('why.${mine['why']}'),
            if (withheld > 0) strings.plural('workforce.talk.refs.withheld', withheld),
          ],
        ),
      ],
    );
  }
}

/// One message in whole: its words, the records it points to, what a request became, and for whoever wrote it, who
/// was told and who opened it.
class MessageWhole extends StatelessWidget {
  const MessageWhole(this.message, {super.key, required this.tap});

  final Json message;
  final Tap tap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'message.$key', args);
    final small = Theme.of(context).textTheme.bodySmall;
    final asked = mapOrNull(message['asked']);
    final told = rowsOf(message['told']);
    final words = message['words'] as String?;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          Wrap(
            spacing: 10,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              _kind(strings, message),
              Text(momentOf(context, message['at']), style: small),
            ],
          ),
          ProseText(fromTo(strings, message), style: small),
          if (words == null) QuietLine(t('wordsGone')) else ProseText(isolated(words)),
          RefLines(message['refs'], tap: tap),
          if (asked != null) _became(context, strings, asked),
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
        ],
      ),
    );
  }

  /// The work a request became, and what came of that so far.
  Widget _became(BuildContext context, Strings strings, Json asked) {
    String t(String key) => talkSay(strings, 'message.$key');
    final came = mapOrNull(asked['came_out']);
    final title = asked['title'] as String?;

    return Container(
      padding: const EdgeInsets.fromLTRB(14, 10, 14, 12),
      decoration: BoxDecoration(
        color: Theme.of(context).colorScheme.surfaceContainerHighest,
        borderRadius: BorderRadius.circular(Corner.inner),
        border: Border.all(color: PremierColors.of(context).subtle.withValues(alpha: 0.3)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 6,
        children: [
          QuietLine(t('becameWork')),
          if (title == null)
            ProseText(t('closedWork'))
          else
            LinkText(isolated(title), onTap: tap(asked['to'] as String?)),
          if (asked['stage'] != null)
            StateMark(StateOf.order, asked['stage'], why: sentence(asked['why'])),
          if (asked['due_on'] != null)
            QuietLine(
              strings('workforce.parts.order.due', {'day': dayOf(context, asked['due_on'])}),
            ),
          if (came != null) ...[
            ProseText(t('itsAnswer'), style: Theme.of(context).textTheme.titleSmall),
            CameOut(came, tap: tap),
          ],
        ],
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

        return RowsCard(
          title: talkSay(strings, 'aboutThis.title'),
          empty: talkSay(strings, 'aboutThis.none'),
          rows: [for (final one in rows) MessageRow(one, tap: tap, isOwn: true)],
          foot: [
            if (more > 0 && all != null)
              LinkLine(strings.plural('workforce.talk.aboutThis.more', more), all),
            if (may.contains('write'))
              ActBar(
                firm: false,
                first: writeAct(strings, talk, Writing(may: may, about: about)),
              ),
          ],
        );
      },
    );
  }
}
