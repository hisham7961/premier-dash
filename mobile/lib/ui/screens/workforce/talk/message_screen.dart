/// One message with everything that was answered to it, under what it is about. Opening it is what reads it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../legal/paper_pieces.dart' show LinkText;
import '../../strategy/parts/record.dart' show RecordSection;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../workforce_page.dart';
import '../work/work_words.dart' show Tap;
import '../../../kit/kit.dart' hide openPage;
import '../academy/led_list.dart' show LedPair;
import 'message_parts.dart';
import 'talk_words.dart';
import 'write_message.dart';

class MessageScreen extends StatefulWidget {
  const MessageScreen(this.message, {super.key, required this.auth, required this.filters});

  final int message;
  final AuthController auth;
  final FiltersController filters;

  @override
  State<MessageScreen> createState() => _MessageScreenState();
}

class _MessageScreenState extends State<MessageScreen> {
  final _foot = FootActs();

  @override
  void dispose() {
    _foot.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.messages.one',
    auth: widget.auth,
    filters: widget.filters,
    foot: FootBar(_foot),
    regions: (context, office) {
      final talk = TalkRepository(office.desk);

      return [
        RecordSection(
          missing: talkSay(Strings.of(context), 'message.notThere'),
          load: () => talk.thread(widget.message),
          builder: (context, told) => _thread(context, talk, told),
        ),
      ];
    },
  );

  Widget _thread(BuildContext context, TalkRepository talk, Json told) {
    final strings = Strings.of(context);
    VoidCallback? tap(String? link) =>
        anywhere(context, link, auth: widget.auth, filters: widget.filters);
    final thread = rowsOf(told['thread']);
    final about = mapOf(thread.firstOrNull?['about']);
    final open = tap(about['to'] as String?);
    final last = thread.lastOrNull;
    final from = mapOrNull(last?['from']);

    return SaysItsActs(
      _foot,
      acts: [
        if (last != null && listOf(told['may']).contains('write'))
          writeAct(
            strings,
            talk,
            Writing(
              may: listOf(told['may']),
              about: {
                'kind': about['kind'],
                'id': about['id'],
                'name': inLanguage(strings, about['title'], about['title_ar']),
              },
              answers: last['id'] as int,
              // To whoever wrote last, if that was somebody else and a person. An AI employee reads no letters.
              to: last['told'] == null && from?['being'] == 'human' ? '${from!['id']}' : null,
            ),
          ),
      ],
      child: Builder(builder: (context) => _drawn(context, thread, about, open, tap)),
    );
  }

  /// The message that was opened leads, with what it became gripping into it; what else was written stands under both.
  Widget _drawn(BuildContext context, List<Json> thread, Json about, VoidCallback? open, Tap tap) {
    final strings = Strings.of(context);
    final one = thread.where((one) => one['id'] == widget.message).firstOrNull ?? thread.lastOrNull;
    if (one == null) return const SizedBox.shrink();
    final asked = mapOrNull(one['asked']);
    Widget lead(Cuts? grip) => MessageWhole(
      one,
      tap: tap,
      leads: true,
      grip: grip,
      about: about.isEmpty ? null : _About(about, onTap: open),
    );
    final others = [
      for (final other in thread)
        if (other != one) other,
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (asked == null)
          lead(null)
        else
          LedPair(
            above: lead,
            below: (grip) => BecameWork(asked, tap: tap, grip: grip),
          ),
        if (others.isNotEmpty) ...[
          Padding(
            padding: const EdgeInsets.fromLTRB(18, Space.three, 18, 0),
            child: Headline(talkSay(strings, 'message.thread')),
          ),
          for (final other in others) ...[
            MessageWhole(other, tap: tap),
            if (mapOrNull(other['asked']) case final became?) BecameWork(became, tap: tap),
          ],
        ],
      ],
    );
  }
}

/// What the message is about, which opens where the reader may go there.
class _About extends StatelessWidget {
  const _About(this.about, {this.onTap});

  final Json about;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final what = aboutOf(strings, about);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          talkSay(strings, 'message.subject.${about['kind']}'),
          style: context.type.bodySmall?.copyWith(color: context.shades.text2),
        ),
        onTap == null ? Text(what, style: context.type.titleSmall) : LinkText(what, onTap: onTap),
      ],
    );
  }
}
