/// How figures are calculated — طريقة احتساب الأرقام.
///
/// An executive dashboard that cannot explain its own numbers is a dashboard nobody should
/// act on, and that holds on a phone as much as at a desk. Every figure the app can show has
/// an entry here: where it is read from, how it is worked out, which date it is counted
/// against, what happens to the currency, when it cannot be produced at all, and what to
/// read with care.
///
/// The server filters the catalogue to what the caller may see, so the explanations never
/// describe a figure this reader's role hides. The phone does no filtering of its own — it
/// would be a second opinion on the same permission, and the wrong one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/definitions.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';

/// The fields of one entry, in the order they answer the reader's questions: what is it
/// made of, how is it worked out, which date, which currency, and when is there no answer.
const List<(String, String)> _fields = [
  ('source', 'definitions.source'),
  ('formula', 'definitions.formula'),
  ('date_basis', 'definitions.dateBasis'),
  ('currency', 'definitions.currency'),
  ('unavailable_when', 'definitions.unavailableWhen'),
];

class DefinitionsScreen extends StatefulWidget {
  const DefinitionsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<DefinitionsScreen> createState() => _DefinitionsScreenState();
}

class _DefinitionsScreenState extends State<DefinitionsScreen> {
  final _view = GlobalKey<AsyncViewState<DefinitionsAnswer>>();
  final _search = TextEditingController();

  String _query = '';

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final locale = strings.locale.languageCode;
    final colors = PremierColors.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(strings('definitions.title'))),
      body: AsyncView<DefinitionsAnswer>(
        key: _view,
        load: widget.auth.analytics.definitionCatalogue,
        builder: (context, answer, state) {
          final matching = answer.definitions
              .where((definition) => definition.matches(_query))
              .toList();

          return RefreshIndicator(
            onRefresh: () async => _view.currentState?.refresh(),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
              children: [
                Text(
                  strings('definitions.intro'),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
                const SizedBox(height: 12),
                TextField(
                  controller: _search,
                  textInputAction: TextInputAction.search,
                  decoration: InputDecoration(
                    hintText: strings('app.search'),
                    prefixIcon: const Icon(Icons.search_rounded, size: 20),
                    isDense: true,
                  ),
                  // Filtered as the reader types. The catalogue arrives whole in one answer,
                  // so there is nothing to fetch and no reason to make them press enter.
                  onChanged: (value) => setState(() => _query = value),
                ),
                const SizedBox(height: 6),
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text(
                    strings.plural('definitions.count', matching.length, {
                      'n': '${matching.length}',
                    }),
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: 11.5, color: colors.subtle),
                  ),
                ),
                if (matching.isEmpty)
                  StateBlock(
                    state: LoadState.empty,
                    title: strings('definitions.noMatch'),
                    body: _query.isEmpty ? null : strings('definitions.noMatchBody'),
                  )
                else
                  for (final definition in matching)
                    _DefinitionCard(definition: definition, locale: locale),
                if (answer.noteIn(locale) case final note?)
                  Padding(
                    padding: const EdgeInsets.only(top: 8),
                    child: Text(
                      note,
                      textDirection: directionOf(note),
                      style: Theme.of(context).textTheme.bodySmall
                          ?.copyWith(fontSize: 11.5, color: colors.subtle),
                    ),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

/// One figure, explained.
///
/// Collapsed to its name and identifier until it is opened. Twenty-odd entries each with six
/// paragraphs is a wall nobody reads; the reader came looking for one figure, and the search
/// above plus a closed card is how they find it.
class _DefinitionCard extends StatelessWidget {
  const _DefinitionCard({required this.definition, required this.locale});

  final KpiDefinition definition;
  final String locale;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final title = definition.titleIn(locale);
    final caution = definition.say('caution', locale);

    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: ExpansionTile(
        shape: const Border(),
        collapsedShape: const Border(),
        // Stretched, not centred. An ExpansionTile centres its children by default, which
        // left the long fields looking aligned — they fill the width anyway — and set the
        // two short ones, "Date basis" and its one-line answer, adrift in the middle.
        expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
        tilePadding: const EdgeInsets.symmetric(horizontal: 14),
        childrenPadding: const EdgeInsets.fromLTRB(14, 0, 14, 12),
        title: Text(
          title,
          textDirection: directionOf(title),
          style: Theme.of(context).textTheme.titleSmall,
        ),
        subtitle: Text(
          // The identifier, which is what an export column or an API answer calls this
          // figure. Always left to right: it is code, not prose.
          definition.key,
          textDirection: TextDirection.ltr,
          style: Theme.of(context).textTheme.bodySmall
              ?.copyWith(fontSize: 11, color: colors.subtle),
        ),
        children: [
          for (final (field, labelKey) in _fields)
            if (definition.say(field, locale) case final text?)
              Padding(
                padding: const EdgeInsets.only(bottom: 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      strings(labelKey),
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        fontSize: 11.5,
                        fontWeight: FontWeight.w600,
                        color: colors.muted,
                      ),
                    ),
                    const SizedBox(height: 2),
                    // An English sentence inside the Arabic page keeps its own punctuation at
                    // its own end: the catalogue falls back to English where a translation is
                    // missing, so mixed direction is the normal case here, not an edge one.
                    Text(
                      text,
                      textDirection: directionOf(text),
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(fontSize: 13.5),
                    ),
                  ],
                ),
              ),
          if (caution != null)
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(10),
              decoration: BoxDecoration(
                color: PremierColors.of(context).warning.withValues(alpha: 0.10),
                borderRadius: BorderRadius.circular(8),
              ),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings('definitions.caution'),
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(fontSize: 11.5, fontWeight: FontWeight.w700),
                  ),
                  const SizedBox(height: 2),
                  Text(
                    caution,
                    textDirection: directionOf(caution),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 13),
                  ),
                ],
              ),
            ),
        ],
      ),
    );
  }
}
