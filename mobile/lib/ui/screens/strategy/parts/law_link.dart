/// What a record of the center asks the compliance center, and where it was taken up there. The question is
/// answered there: here stands the way to it and the address somebody noted, and no word about the law.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import 'asking.dart';

/// An address of the compliance center as its path. Another one goes as it was typed, and the server refuses it.
String lawPath(String typed) {
  final said = typed.trim();
  final address = Uri.tryParse(said);
  if (address == null || !address.path.startsWith('/legal/')) return said;

  return address.hasQuery ? '${address.path}?${address.query}' : address.path;
}

class LawQuestion extends StatelessWidget {
  const LawQuestion({super.key, required this.link, required this.reader, this.keep});

  /// Where it was taken up, or null.
  final String? link;
  final CenterReader reader;

  /// Keeps the address, or with null takes it away. Null where the reader may not.
  final Future<void> Function(String? link)? keep;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    String t(String key) => strings('strategy.parts.lawLink.$key');
    final link = this.link;
    final open = reader.tap(context, link ?? '/legal');

    return SectionCard(
      title: t('title'),
      subtitle: t('asks'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 8,
        children: [
          if (open != null)
            LinkLine(t(link == null ? 'open' : 'taken'), open)
          else if (link != null)
            ProseText(t('taken')),
          if (keep case final keep?)
            ActBar(
              firm: false,
              first: actAsking(
                t(link == null ? 'note' : 'change'),
                title: t('noteTitle'),
                done: t('noted'),
                held: {'link': ?link},
                asks: (_) => [
                  FormAsk.words('link', t('link'), hint: t('linkHint'), required: true),
                ],
                send: (said) async {
                  await keep(lawPath('${said['link']}'));

                  return null;
                },
              ),
              others: [
                if (link != null)
                  actAsking(
                    t('away'),
                    body: t('asks'),
                    done: t('isAway'),
                    send: (_) async {
                      await keep(null);

                      return null;
                    },
                  ),
              ],
            ),
        ],
      ),
    );
  }
}
