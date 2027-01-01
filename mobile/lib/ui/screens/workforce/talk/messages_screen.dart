/// What was written to the reader, by them and about the work of the office. Every message is about something, and
/// that opens from its line.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../center/told_of_one.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../work/work_words.dart' show whomIn, workIn;
import '../workforce_page.dart';
import '../../../kit/kit.dart' hide openPage;
import '../academy/led_list.dart' show LedPair;
import '../parts/who.dart' show Somebody, WhoFace;
import '../work/work_words.dart' show Tap;
import 'message_parts.dart';
import 'talk_words.dart';
import 'write_message.dart';

const _boxes = ['inbox', 'unread', 'mentions', 'sent', 'all'];

/// What the page of a piece of work, a project, a meeting or an employee narrows the list to in its link.
const _about = ['order', 'project', 'meeting', 'employee'];

class MessagesScreen extends StatefulWidget {
  const MessagesScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `box`, `kind`, `to` (`d12`: whom to write to, which opens the form), and one of `order`, `project`, `meeting`,
  /// `employee`, as a link named them.
  final Map<String, String> start;

  @override
  State<MessagesScreen> createState() => _MessagesScreenState();
}

class _MessagesScreenState extends State<MessagesScreen> with ToldOfOne {
  final _foot = FootActs();
  late String _box = _boxes.contains(widget.start['box']) ? widget.start['box']! : 'inbox';
  late (String, int)? _only = [
    for (final name in _about)
      if (workIn(widget.start[name]) case final id?) (name, id),
  ].firstOrNull;

  /// Whom a link asked to write to. The form opens once, over the list.
  late String? _to = whomIn(widget.start['to']);
  Json _meta = const {};

  @override
  void letGo() => _meta = const {};

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  void _take(TalkRepository talk, Json meta, Object desk) {
    if (!isStillOf(desk)) return;
    setState(() => _meta = meta);
    final to = _to;
    if (to == null || !listOf(meta['may']).contains('write')) return;
    _to = null;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final page = _list.currentContext;
      if (page != null && page.mounted) {
        writeMessage(page, talk, Writing(may: listOf(meta['may']), to: to)).ignore();
      }
    });
  }

  /// Around the list and beneath the page, so that a message that was sent is read in with the others.
  final _list = GlobalKey();

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.messages',
    hasSides: true,
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      nowOf(office.desk);
      final strings = Strings.of(context);
      final talk = TalkRepository(office.desk);
      String t(String key, [Map<String, Object?>? args]) => talkSay(strings, 'messages.$key', args);
      final unread = (_meta['unread'] as num? ?? 0).toInt();
      final may = listOf(_meta['may']);

      return [
        SaysItsActs(
          _foot,
          acts: [if (may.contains('write')) writeAct(strings, talk, Writing(may: may))],
          child: CenterTabs(
            tabs: [
              for (final box in _boxes)
                (
                  box,
                  box == 'unread' && unread > 0
                      ? t('unreadCount', {'n': countOf(context, unread)})
                      : t('box.$box'),
                ),
            ],
            value: _box,
            onChanged: (box) => setState(() => _box = box),
          ),
        ),
        if (_only case (final name, _)?)
          Row(
            children: [
              Expanded(child: QuietLine(t('only.$name'))),
              TextButton(onPressed: () => setState(() => _only = null), child: Text(t('showAll'))),
            ],
          ),
        KeyedSubtree(
          key: _list,
          child: CenterList(
            // Of this office alone: [_list] outlives the choice of another, and would take its rows along.
            key: ValueKey('${office.desk} $_box $_only'),
            title: '',
            start: {'kind': ?widget.start['kind']},
            isNarrowed: _only != null,
            filters: [
              FormAsk.choice('kind', t('kind'), [
                for (final kind in const ['answer', ...messageKinds])
                  (kind, talkSay(strings, 'kinds.$kind'), null),
              ]),
            ],
            ask: (narrowed, page) async {
              final only = _only;
              final answer = await talk.messages({
                'box': _box,
                ...narrowed,
                if (only != null) only.$1: '${only.$2}',
              }, page);
              _take(talk, mapOf(answer['meta']), office.desk);

              return answer;
            },
            none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none.$_box'),
            row: (_) => const SizedBox.shrink(),
            leads: (context, rows, about) {
              VoidCallback? tap(String? link) =>
                  anywhere(context, link, auth: widget.auth, filters: widget.filters);
              final isLed = _box == 'inbox' && _only == null && about.filters.isEmpty;
              final fresh = isLed ? rows.where(isNewToMe).toList() : const <Json>[];
              // The newest one that asks something of the reader stands on lime, and not again beneath.
              final asks = fresh.where(asksSomething).firstOrNull;
              final many = (about.meta['unread'] as num? ?? 0).toInt();
              Widget lead(Cuts? grip) => _Unread(many, fresh, tap: tap, grip: grip);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  if (fresh.isNotEmpty && asks == null) lead(null),
                  if (asks != null)
                    LedPair(
                      isBeside: true,
                      above: lead,
                      below: (grip) => _Asks(asks, tap: tap, grip: grip),
                    ),
                  about.line(above: asks == null ? 0 : 1),
                  if (rows.length > 1 || asks == null)
                    MessageDays(
                      [
                        for (final one in rows)
                          if (one != asks) one,
                      ],
                      tap: tap,
                      isSent: _box == 'sent',
                    ),
                ],
              );
            },
          ),
        ),
        QuietLine(t('inHouse')),
      ];
    },
  );
}

/// How many were not opened yet, and the faces of whoever wrote them; a press on somebody opens what they wrote last.
class _Unread extends StatelessWidget {
  const _Unread(this.many, this.fresh, {required this.tap, this.grip});

  final int many;
  final List<Json> fresh;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final from = <String, (Somebody, Json)>{};
    for (final one in fresh) {
      if (Somebody.from(one['from']) case final who?) {
        from.putIfAbsent('${mapOf(one['from'])['id']}', () => (who, one));
      }
    }

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            Row(
              spacing: Space.four,
              children: [
                Text(countOf(context, many), style: FigureSize.hero.style(context)),
                Expanded(
                  child: Wrap(
                    alignment: WrapAlignment.end,
                    spacing: Space.two,
                    runSpacing: Space.two,
                    children: [
                      for (final (who, one) in from.values.take(6))
                        Semantics(
                          button: true,
                          label: fromTo(strings, one),
                          excludeSemantics: true,
                          onTap: tap('/workforce/messages/${one['id']}'),
                          child: InkWell(
                            onTap: tap('/workforce/messages/${one['id']}'),
                            borderRadius: BorderRadius.circular(Corner.inner),
                            child: SizedBox(
                              width: 76,
                              child: Column(
                                spacing: Space.one,
                                children: [
                                  WhoFace(
                                    who,
                                    size: 56,
                                    hue: who.isAi ? null : context.hues.orchid,
                                  ),
                                  Text(
                                    who.name(strings),
                                    textAlign: TextAlign.center,
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                    style: context.type.bodySmall,
                                  ),
                                ],
                              ),
                            ),
                          ),
                        ),
                    ],
                  ),
                ),
              ],
            ),
            AboveGrip(
              grip,
              child: Text(talkSay(strings, 'messages.box.unread'), style: context.type.titleMedium),
            ),
          ],
        ),
      ),
    );
  }
}

/// The newest one that asks something of the reader.
class _Asks extends StatelessWidget {
  const _Asks(this.message, {required this.tap, this.grip});

  final Json message;
  final Tap tap;
  final Cuts? grip;

  @override
  Widget build(BuildContext context) {
    final head = Headline(talkPhone(Strings.of(context), 'asksYou'));

    return Tile(
      rank: Rank.signal,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.one,
          children: [
            if (grip case final cut?) BesideGrip(cut, child: head) else head,
            MessageRow(message, tap: tap),
          ],
        ),
      ),
    );
  }
}
