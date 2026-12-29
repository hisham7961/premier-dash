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
import '../kit/kit.dart';
import '../widgets/metric_hint.dart';
import '../widgets/primitives.dart' show ProseText, ScreenTitle;
import '../widgets/states.dart';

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
  Widget build(BuildContext context) => CenterLight(
    HouseCenter.overview,
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('definitions.title'))),
      body: AsyncView<DefinitionsAnswer>(
        key: _view,
        skeleton: const LeadShape(),
        load: widget.auth.analytics.definitionCatalogue,
        builder: (context, answer, state) => _page(context, answer),
      ),
    ),
  );

  Widget _page(BuildContext context, DefinitionsAnswer answer) {
    final strings = Strings.of(context);
    final locale = strings.locale.languageCode;
    final matching = [
      for (final one in answer.definitions)
        if (one.matches(_query)) one,
    ];

    return PageBody(
      hasSides: true,
      pieces: [
        Sides([
          // The reader came for one figure: the way to find it leads.
          Aside(
            Tile(
              rank: Rank.lead,
              title: strings.plural('definitions.count', matching.length, {
                'n': '${matching.length}',
              }),
              child: Builder(
                builder: (context) => Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  spacing: Space.three,
                  children: [
                    FindField(
                      says: strings('app.search'),
                      controller: _search,
                      ground: Ground.raised(context),
                      // The catalogue arrives whole in one answer, so it is narrowed as the reader types.
                      onChanged: (value) => setState(() => _query = value),
                    ),
                    ProseText(
                      strings('definitions.intro'),
                      style: context.type.bodySmall?.copyWith(color: context.shades.text2),
                    ),
                    if (answer.noteIn(locale) case final note?)
                      ProseText(
                        note,
                        style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                      ),
                  ],
                ),
              ),
            ),
          ),
          Tile(
            child: matching.isEmpty
                ? Blank(
                    title: strings('definitions.noMatch'),
                    body: _query.isEmpty ? null : strings('definitions.noMatchBody'),
                    sign: Signs.search,
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      for (final one in matching)
                        FoldRow(
                          key: ValueKey(one.key),
                          name: one.titleIn(locale),
                          within: (context) => Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              // The same body the hint sheet shows beside the figure itself, so the index and the sheet
                              // cannot explain one figure in two ways.
                              MetricDefinitionBody(definition: one, locale: locale),
                              // What an export's column or an answer of the interface calls it.
                              Text(
                                one.key,
                                textDirection: TextDirection.ltr,
                                style: context.type.bodySmall?.copyWith(
                                  color: context.shades.text3,
                                ),
                              ),
                            ],
                          ),
                        ),
                    ],
                  ),
          ),
        ]),
      ],
    );
  }
}
