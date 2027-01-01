/// The answer in view as a file, made now or again and again: the same question, the same figures, and what is
/// missing named in it. Whether it may be had is judged by the server when it is made and when it is taken.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/views_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/enterprise_view.dart';
import '../../../../models/compliance.dart';
import '../../../../models/papers.dart' show amidLine, amidLines;
import '../../../../state/app_state.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../legal/paper_pieces.dart' show shareDownload;
import 'figures.dart';
import 'view_question.dart';

const _formats = ['pdf', 'xlsx', 'csv'];
const _onADayOfTheMonth = {'monthly', 'quarterly', 'annual'};

List<(String, String, String?)> _formatsOf(Strings strings) => [
  for (final one in _formats) (one, groundSay(strings, 'format.$one'), null),
];

/// Without the page of its rows: a file has all of them.
Map<String, String> _questionOf(ViewQuestion question) => {...question.asked}..remove('page');

/// On a sheet that is left with the words to say when it is done.
PageAct _asking(String label, Widget Function(BuildContext context) sheet) =>
    PageAct.asking(label, (page) async {
      final done = await showSheet<String>(page, Builder(builder: sheet));
      if (done != null && page.mounted) sayDone(page, done);
    });

PageAct takeAFile(
  BuildContext page,
  ViewsRepository views,
  ViewQuestion question,
  ViewAnswer told,
  AuthController auth,
) {
  final strings = Strings.of(page);
  final title = groundSay(strings, 'file');

  return _asking(
    title,
    (_) => FormSheet(
      title: title,
      body: told.view.title.of(strings),
      action: title,
      held: {'format': _formats.first},
      asks: (_) => [
        // Three kinds are in sight and take one press; a list that opens would take two.
        FormAsk.own(
          'format',
          groundSay(strings, 'fileKind'),
          (value, onChanged, _) => Segments(
            isWide: true,
            choices: [for (final (one, name, _) in _formatsOf(strings)) (one, name)],
            chosen: '$value',
            onChoose: onChanged,
          ),
          required: true,
        ),
      ],
      send: (answers) async {
        final format = '${answers['format']}';
        final made = await views.file(told.view.key, {
          ..._questionOf(question),
          'format': format,
          'locale': strings.locale.languageCode,
        });
        final token = Uri.tryParse('${made['download_url'] ?? ''}')?.pathSegments.lastOrNull ?? '';
        // A long one is written by a worker and stands among the exported files when it is there.
        if (token.isEmpty) return strings('reports.exportQueued');
        if (page.mounted) {
          final days = told.days == null ? '' : '-${told.days!.start}-${told.days!.end}';
          await shareDownload(
            page,
            auth,
            '/exports/download/$token',
            '${told.view.key.replaceAll('.', '-')}$days.$format',
          );
        }

        return phoneSay(strings, 'fileMade');
      },
    ),
  );
}

/// What was chosen so far, as the list of planned files will say it: "Day 1 of the month at 07:00".
String _planSaid(Strings strings, Json answers) {
  final cadence = '${answers['cadence']}';
  final at = isolated('${'${answers['hour']}'.padLeft(2, '0')}:00');

  return strings('reports.cadence${cadence[0].toUpperCase()}${cadence.substring(1)}', {
    'day': cadence == 'weekly' ? strings('weekday.${answers['weekday']}') : '${answers['day']}',
    'at': at,
  });
}

/// The same question asked again and again. Planned files stand among those of the reports, where they are paused and
/// taken away.
PageAct planAFile(
  BuildContext page,
  ViewQuestion question,
  ViewAnswer told,
  AuthController auth,
  FiltersController filters,
) {
  final strings = Strings.of(page);
  final name = told.view.title.of(strings);
  String t(String key, [Map<String, Object?>? args]) => strings('reports.$key', args);

  return _asking(
    groundSay(strings, 'plan'),
    (_) => FormSheet(
      title: t('scheduleTitle'),
      body: t('scheduleNote', {'report': name}),
      action: strings('app.save'),
      held: {
        'name': name,
        'format': _formats.first,
        'cadence': 'monthly',
        'weekday': '0',
        'day': '1',
        'hour': '7',
      },
      // When it comes is what decides. What it is called and as what it comes have their usual answer.
      folds: [
        (
          name: formatsOf(page).list(amidLines([t('saveName'), t('format')])),
          asks: const {'name', 'format'},
        ),
      ],
      asks: (answers) => [
        FormAsk.choice('cadence', t('cadenceLabel'), [
          for (final one in const ['daily', 'weekly', ..._onADayOfTheMonth])
            (one, t('cadence.$one'), null),
        ], required: true),
        if (answers['cadence'] == 'weekly')
          FormAsk.choice('weekday', t('weekdayLabel'), [
            for (var day = 0; day < 7; day++) ('$day', strings('weekday.$day'), null),
          ], required: true),
        // The 28th at the latest, for a file planned for the 31st would skip February without a word.
        if (_onADayOfTheMonth.contains(answers['cadence']))
          FormAsk.choice('day', t('dayLabel'), [
            for (var day = 1; day <= 28; day++) ('$day', '$day', null),
          ], required: true),
        FormAsk.choice(
          'hour',
          t('hourLabel'),
          [for (var hour = 0; hour < 24; hour++) ('$hour', '${'$hour'.padLeft(2, '0')}:00', null)],
          required: true,
          hint:
              '${_planSaid(strings, answers)}${strings.isArabic ? '، ' : ', '}${amidLine(t('scheduleTimezone'))}',
        ),
        FormAsk.words('name', t('saveName'), required: true),
        FormAsk.choice('format', t('format'), _formatsOf(strings), required: true),
      ],
      send: (answers) async {
        final cadence = '${answers['cadence']}';
        await auth.reports.schedule(
          name: '${answers['name']}'.trim(),
          format: '${answers['format']}',
          cadence: cadence,
          hour: int.parse('${answers['hour']}'),
          weekday: cadence == 'weekly' ? int.parse('${answers['weekday']}') : null,
          dayOfMonth: _onADayOfTheMonth.contains(cadence) ? int.parse('${answers['day']}') : null,
          definition: {
            'report': 'enterprise_view',
            'view': told.view.key,
            'companies': [for (final one in told.companies) one['id']],
            'question': {
              for (final name in const ['range', 'start', 'end'])
                if (filters.analyticsQuery[name] case final value?) name: '$value',
              ..._questionOf(question),
            },
          },
        );

        return t('scheduleSaved');
      },
    ),
  );
}
