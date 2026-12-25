/// What was written to the reader, by them and about the work of the office. Every message is about something, and
/// that opens from its line.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart' show CenterList, CenterTabs;
import '../../strategy/parts/words.dart' show countOf;
import '../memory/memory_words.dart' show anywhere;
import '../parts/asking.dart';
import '../parts/foot.dart';
import '../work/work_words.dart' show whomIn, workIn;
import '../workforce_page.dart';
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

class _MessagesScreenState extends State<MessagesScreen> {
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
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  void _take(TalkRepository talk, Json meta) {
    if (!mounted) return;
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
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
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
            key: ValueKey('$_box $_only'),
            title: t('box.$_box'),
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
              _take(talk, mapOf(answer['meta']));

              return answer;
            },
            none: (_, {required isNarrowed}) => t(isNarrowed ? 'noneFits' : 'none.$_box'),
            row: (row) => MessageRow(
              row,
              tap: (link) => anywhere(context, link, auth: widget.auth, filters: widget.filters),
            ),
          ),
        ),
        QuietLine(t('inHouse')),
      ];
    },
  );
}
