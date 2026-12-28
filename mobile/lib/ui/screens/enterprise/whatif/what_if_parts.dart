/// What the pages of a question about the business are drawn with.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../data/enterprise/what_if_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, inLanguage, rowsOf;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show WordsField;
import '../views/view_block.dart';
import '../views/view_scope.dart';

String whatIfSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.whatif.$key', args);

/// A sentence of the server, in the language of the reader.
String saidIn(Strings strings, Object? said) {
  final one = mapOf(said);

  return inLanguage(strings, one['text'] ?? one['en'], one['text_ar'] ?? one['ar']) ?? '';
}

/// When a kept one is for, and whose it is.
String aboutKept(Strings strings, Json one) {
  final formats = Formats(strings.locale.languageCode);
  final days = formats.range('${one['starts_on']}', '${one['ends_on']}');
  final whose = one['is_mine'] == true
      ? whatIfSay(strings, 'mine')
      : whatIfSay(strings, 'of', {'name': isolated('${one['author'] ?? ''}')});

  return '${saidIn(strings, one['question'])} ${days ?? ''}. $whose.';
}

/// The parts of an answer, each drawn as on every page of the center.
class ToldBlocks extends StatelessWidget {
  const ToldBlocks(this.blocks, {super.key, required this.auth, required this.filters});

  final List<Json> blocks;
  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => ViewScope(
    auth: auth,
    filters: filters,
    companies: const [],
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [for (final one in blocks) ViewBlockCard(ViewBlock.from(one))],
    ),
  );
}

/// The levers of one part: what each is now and where that comes from, and a field for what is tried.
class LeverFields extends StatelessWidget {
  const LeverFields({
    super.key,
    this.title,
    required this.levers,
    required this.now,
    required this.values,
    required this.currency,
    required this.onChanged,
    this.onDrop,
  });

  /// Null for the levers of the whole.
  final String? title;
  final List<Json> levers;
  final Json now;
  final Map<String, String> values;
  final String currency;
  final VoidCallback onChanged;

  /// Null for a part that the facts know.
  final VoidCallback? onDrop;

  String _unit(Strings strings, Json lever) => switch ('${lever['unit']}') {
    'money' => currency,
    'number' => '',
    final unit => whatIfSay(strings, 'units.$unit'),
  };

  String _figure(Strings strings, Json lever, Object? value) {
    final number = Decimal.tryParse('$value');
    final formats = Formats(strings.locale.languageCode);
    final places = number == null ? 0 : (number.scale > 3 ? 3 : number.scale);

    return isolated('${formats.decimal(number, places: places)} ${_unit(strings, lever)}'.trim());
  }

  (String, String?) _stands(Strings strings, Json lever) {
    final its = mapOf(now['${lever['key']}']);
    if (its['state'] == 'withheld') return (whatIfSay(strings, 'withheld'), null);
    if (its['value'] != null) {
      final formats = Formats(strings.locale.languageCode);
      final about = [
        if (its['state'] == 'estimated') whatIfSay(strings, 'estimated'),
        if (its['to'] != null)
          whatIfSay(strings, 'asOf', {'day': isolated(formats.date('${its['to']}'))}),
        if (saidIn(strings, its['why']) case final why when why.isNotEmpty) why,
      ];

      return (_figure(strings, lever, its['value']), about.isEmpty ? null : about.join('. '));
    }
    if (lever['usual'] != null) {
      return (_figure(strings, lever, lever['usual']), whatIfSay(strings, 'assumed'));
    }
    final why = saidIn(strings, its['why']);

    return (whatIfSay(strings, 'notKnown'), why.isEmpty ? null : why);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall?.copyWith(color: PremierColors.of(context).muted);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: [
        if (title case final name?)
          Row(
            children: [
              Expanded(child: ProseText(name, style: theme.textTheme.titleSmall)),
              if (onDrop != null)
                TextButton(onPressed: onDrop, child: Text(whatIfSay(strings, 'removePart'))),
            ],
          ),
        for (final lever in levers)
          Builder(
            builder: (context) {
              final (value, about) = _stands(strings, lever);
              final name = saidIn(strings, lever['title']);
              final unit = _unit(strings, lever);

              return Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 4,
                children: [
                  WordsField(
                    key: ValueKey('$title ${lever['key']}'),
                    label: unit.isEmpty ? name : '$name (${isolated(unit)})',
                    value: values['${lever['key']}'] ?? '',
                    number: true,
                    onChanged: (typed) {
                      values['${lever['key']}'] = typed;
                      onChanged();
                    },
                  ),
                  ProseText('${whatIfSay(strings, 'now')}: $value', style: small),
                  if (about != null) ProseText(about, style: small),
                ],
              );
            },
          ),
      ],
    );
  }
}

/// The key and the name of the parts a question is asked with.
List<Json> leversOf(Json question, {bool ofAPart = false}) =>
    rowsOf(question[ofAPart ? 'levers_of_a_part' : 'levers']);

/// The facts of the whole by the key of their lever.
Json nowOf(Json question) => {for (final one in leversOf(question)) '${one['key']}': one['now']};

/// Whether something was typed that has not been worked out yet.
bool isAnother(Json? worked, TriedForm form) =>
    worked != null && '${worked['sent']}' != '${form.body()}';
