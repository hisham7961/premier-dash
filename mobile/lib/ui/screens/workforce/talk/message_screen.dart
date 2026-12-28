/// One message with everything that was answered to it, under what it is about. Opening it is what reads it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/talk_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/record.dart' show RecordSection;
import '../memory/memory_words.dart' show anywhere;
import '../parts/foot.dart';
import '../workforce_page.dart';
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
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (about.isNotEmpty)
            SectionCard(
              title: talkSay(strings, 'message.subject.${about['kind']}'),
              child: open == null
                  ? ProseText(aboutOf(strings, about))
                  : LinkLine(aboutOf(strings, about), open),
            ),
          for (final one in thread) MessageWhole(one, tap: tap),
        ],
      ),
    );
  }
}
