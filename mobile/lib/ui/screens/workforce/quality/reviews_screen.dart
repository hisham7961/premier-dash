/// Every review of an office, those that wait first, narrowed as a link says.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/quality_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk;
import '../../strategy/parts/listing.dart' show CenterList;
import '../parts/further_pages.dart';
import '../workforce_page.dart';
import 'quality_words.dart';
import 'review_parts.dart';

class ReviewsScreen extends StatefulWidget {
  const ReviewsScreen({
    super.key,
    required this.auth,
    required this.filters,
    this.start = const {},
  });

  final AuthController auth;
  final FiltersController filters;

  /// `state`, `kind`, `verdict`, `reviewer`, `made_by` and `order`, as a link named them.
  final Map<String, String> start;

  @override
  State<ReviewsScreen> createState() => _ReviewsScreenState();
}

class _ReviewsScreenState extends State<ReviewsScreen> {
  /// What it can be narrowed to comes with the first answer, and whose work it is with the rows.
  Json _choices = const {};
  Json? _first;

  /// Whose work or which work alone, as a link named it, until somebody asks for all.
  late Map<String, String> _only = {
    for (final name in const ['made_by', 'order']) name: ?widget.start[name],
  };

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.quality.reviews',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, office) {
      final (start, only) = (office.stillFor(widget.start), office.stillFor(_only));
      final strings = Strings.of(context);
      final quality = QualityRepository(office.desk);
      String t(String key, [Map<String, Object?>? args]) => qualitySay(strings, 'list.$key', args);
      final reviewer = start['reviewer'];
      // What a link named is a choice before the server has said its words.
      List<(String, String, String?)> words(String of, String name) => [
        for (final one in rowsOf(_choices[of]))
          ('${one['code']}', saidIn(strings, one) ?? '', null),
        if (start[name] case final named? when !_choices.containsKey(of)) (named, '…', null),
      ];

      return [
        if (only.isNotEmpty)
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              if (only.containsKey('made_by'))
                ProseText(
                  t('onlyOf', {
                    'name': isolated(
                      inLanguage(
                            strings,
                            mapOf(_first?['made_by'])['name'],
                            mapOf(_first?['made_by'])['name_ar'],
                          ) ??
                          t('oneEmployee'),
                    ),
                  }),
                ),
              if (only.containsKey('order'))
                ProseText(
                  t('onlyWork', {
                    'title': isolated('${mapOf(_first?['order'])['title'] ?? t('oneWork')}'),
                  }),
                ),
              TextButton(onPressed: () => setState(() => _only = const {}), child: Text(t('all'))),
            ],
          ),
        CenterList(
          key: ValueKey('$only'),
          title: qualitySay(strings, 'pages.reviews'),
          start: start,
          isNarrowed: only.isNotEmpty,
          filters: [
            FormAsk.choice('state', t('by.state'), words('states', 'state')),
            FormAsk.choice('kind', t('by.kind'), words('kinds', 'kind')),
            FormAsk.choice('verdict', t('by.verdict'), words('verdicts', 'verdict')),
            FormAsk.choice('reviewer', t('by.reviewer'), [
              ('me', t('me'), null),
              if (reviewer != null && reviewer != 'me') (reviewer, t('onePerson'), null),
            ]),
          ],
          ask: (narrowed, page) async {
            final answer = await quality.reviews({...narrowed, ...only}, page);
            if (mounted) {
              setState(() {
                _choices = mapOf(mapOf(answer['meta'])['choices']);
                _first = rowsOf(answer['data']).firstOrNull ?? _first;
              });
            }

            return answer;
          },
          none: (_, {required isNarrowed}) => t(isNarrowed ? 'nothingFits' : 'none'),
          row: (row) => ReviewRow(row, auth: widget.auth, filters: widget.filters),
        ),
        FurtherPages(
          const ['workforce.quality', 'workforce.quality.rules'],
          office: office,
          auth: widget.auth,
          filters: widget.filters,
        ),
      ];
    },
  );
}
