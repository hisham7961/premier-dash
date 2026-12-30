/// What the page of a meeting and the page of a question both show: the options beside one another, what
/// each may bring or cost, the work that was given out, and what a model made of it in words.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../../legal/paper_pieces.dart' show QuoteText;
import '../look/look_words.dart' show doesAtOnce;
import 'board_forms.dart';
import 'board_words.dart';

Json? _factOf(Object? facts, String key) =>
    mapOrNull(rowsOf(facts).where((one) => one['key'] == key).firstOrNull?['more']);

/// What the engine of projects and the simulation said of each option, where they said anything.
List<({Json option, Json? more, Json? change})> workedOptions(Json session) => [
  for (final option in rowsOf(mapOf(session['version'])['options']))
    (
      option: option,
      more: _factOf(session['facts'], 'money.${option['key']}'),
      change: _factOf(session['facts'], 'whatif.${option['key']}'),
    ),
].where((one) => one.more != null || one.change != null).toList();

/// What the engine worked out, in the words of a model: asked for by a person, with its numbers checked,
/// and never more than wording. [voice] is one of the voices, or null for the whole.
class InWords extends StatelessWidget {
  const InWords({super.key, required this.desk, required this.session, this.voice});

  final BoardDesk desk;
  final Json session;
  final String? voice;

  @override
  Widget build(BuildContext context) {
    final words = BoardWords(context);
    final language = words.strings.locale.languageCode;
    final kept = rowsOf(session['words']).where((one) => one['voice'] == voice);
    final written =
        kept.where((one) => one['language'] == language).firstOrNull ?? kept.firstOrNull;
    final mayAsk = desk.can('strategy.use_ai') && written?['language'] != language;

    return BoardParts([
      if (written != null) ...[
        QuoteText('${written['text']}'),
        BoardNote(
          words('words.by', {
            'model': isolated('${written['model']}'),
            'when': words.moment(written['written_at']) ?? '',
          }),
        ),
      ] else if (!mayAsk)
        BoardNote(words('words.none')),
      if (mayAsk)
        ActBar(
          firm: false,
          first: doesAtOnce(
            words(written == null ? 'words.ask' : 'words.askHere'),
            words('words.done'),
            () =>
                desk.repository.putIntoWords(idOf(session['id']), voice: voice, language: language),
          ),
        ),
    ], spacing: 8);
  }
}
