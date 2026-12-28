/// How somebody looks in the office: an employee, chosen by whoever arranges it, and the reader, who chooses it for
/// themselves. What is chosen is worn at once and holds when it is saved.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/office_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart' show Json, Urgency, inLanguage, rowsOf;
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../office/figure_view.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../strategy/parts/record.dart' show RecordSection;
import '../studio/look_field.dart';
import '../workforce_page.dart';
import 'house_parts.dart' show arrangeSay;
import 'office_pieces.dart' show QuietWords;

String _t(Strings strings, String key, [Map<String, Object?>? args]) =>
    arrangeSay(strings, 'look.$key', args);

class EmployeeLookScreen extends StatefulWidget {
  const EmployeeLookScreen({
    super.key,
    required this.auth,
    required this.filters,
    required this.deployment,
  });

  final AuthController auth;
  final FiltersController filters;
  final int deployment;

  @override
  State<EmployeeLookScreen> createState() => _EmployeeLookScreenState();
}

class _EmployeeLookScreenState extends State<EmployeeLookScreen> {
  /// As the last change of the look left it.
  Json? _now;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.employee.look',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, subject) {
      final office = OfficeRepository(subject.desk);

      return [
        RecordSection(
          load: () async {
            final one = await office.employee(widget.deployment);
            _now = one;
            return one;
          },
          missing: _t(Strings.of(context), 'gone'),
          builder: (context, asked) {
            final strings = Strings.of(context);
            final one = _now ?? asked;
            final name = inLanguage(strings, one['name'], one['name_ar']) ?? '';

            return SectionCard(
              title: _t(strings, 'of', {'name': isolated(name)}),
              subtitle: inLanguage(strings, one['title'], one['title_ar']),
              child: LookForm(
                look: mapOrNull(one['look']),
                name: name,
                note: _t(strings, one['kind'] == 'shared' ? 'shared' : 'employee'),
                save: (look) async {
                  final now = await office.employeeLook(
                    widget.deployment,
                    idOf(one['lock_version']),
                    look,
                  );
                  if (mounted) setState(() => _now = {...one, ...now});
                },
              ),
            );
          },
        ),
      ];
    },
  );
}

class MyLookScreen extends StatefulWidget {
  const MyLookScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  State<MyLookScreen> createState() => _MyLookScreenState();
}

class _MyLookScreenState extends State<MyLookScreen> {
  Json? _now;

  @override
  Widget build(BuildContext context) => WorkforcePage(
    page: 'workforce.look',
    auth: widget.auth,
    filters: widget.filters,
    regions: (context, mine) {
      final repository = OfficeRepository(mine.desk);

      return [
        AsyncSection<Json>(
          rows: 6,
          panel: true,
          load: () async {
            final told = await repository.myLook();
            _now = told;
            return told;
          },
          builder: (context, asked) {
            final strings = Strings.of(context);
            final told = _now ?? asked;
            final offices = rowsOf(told['offices']);
            if (offices.isEmpty) return SectionCard(child: ProseText(_t(strings, 'nowhere')));
            final looks = {for (final one in offices) _plain(mapOrNull(one['look']))};
            final who = mapOf(told['who']);
            final names = [
              for (final one in offices)
                if (mapOf(one['office']) case final office)
                  isolated(inLanguage(strings, office['name'], office['name_ar']) ?? ''),
            ];

            return SectionCard(
              child: LookForm(
                look: mapOrNull(offices.first['look']),
                name: inLanguage(strings, who['name'], who['name_ar']) ?? '',
                note: [
                  _t(strings, 'mine', {'offices': names.join(strings.isArabic ? '، ' : ', ')}),
                  if (offices.every((one) => one['chosen'] != true)) _t(strings, 'notChosen'),
                  if (looks.length > 1) _t(strings, 'differs'),
                ].join(' '),
                save: (look) async {
                  final now = await repository.wear(look);
                  if (mounted) setState(() => _now = now);
                },
              ),
            );
          },
        ),
      ];
    },
  );
}

String _plain(Json? look) => '${look?['cast']} ${look?['cloth']} ${look?['accent']}';

class LookForm extends StatefulWidget {
  const LookForm({
    super.key,
    required this.look,
    required this.name,
    required this.note,
    required this.save,
  });

  /// What holds now, or null where nobody has chosen.
  final Json? look;
  final String name;

  /// Where and for whom it holds, in a sentence.
  final String note;
  final Future<void> Function(Json look) save;

  @override
  State<LookForm> createState() => _LookFormState();
}

class _LookFormState extends State<LookForm> with Acts {
  static const _first = {'cast': 'w01', 'cloth': 'navy', 'accent': 'white'};
  late Json _chosen = _heldBy(widget.look);

  /// Nothing is supposed: a look nobody chose, or not in full, is shown as the first figure and is not said to
  /// be theirs.
  static Json _heldBy(Json? look) => {
    for (final MapEntry(:key, :value) in _first.entries) key: look?[key] ?? value,
  };

  @override
  void didUpdateWidget(LookForm old) {
    super.didUpdateWidget(old);
    if (_plain(old.look) != _plain(widget.look)) _chosen = _heldBy(widget.look);
  }

  Future<void> _save() async {
    final said = _t(Strings.of(context), 'saved');
    if (await act(() => widget.save(_chosen)) && mounted) sayDone(context, said);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isChanged = _plain(_chosen) != _plain(widget.look);

    return LayoutBuilder(
      builder: (context, box) {
        final isWide = box.maxWidth >= 620;
        final figure = FigureView(_chosen, label: widget.name, height: isWide ? 460 : 300);
        final choice = Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.two,
          children: [
            LookField(
              label: _t(strings, 'legend'),
              look: _chosen,
              onChanged: (look) => setState(() => _chosen = look),
            ),
            QuietWords(widget.note),
            if (refusals.isNotEmpty) NoteBox(tone: Urgency.danger, lines: refusals),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                FilledButton(onPressed: busy ? null : _save, child: Text(_t(strings, 'save'))),
                if (isChanged && widget.look != null)
                  TextButton(
                    onPressed: () => setState(() => _chosen = _heldBy(widget.look)),
                    child: Text(_t(strings, 'back')),
                  ),
              ],
            ),
          ],
        );

        return isWide
            ? Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 20,
                children: [
                  Expanded(flex: 2, child: figure),
                  Expanded(flex: 3, child: choice),
                ],
              )
            : Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: 16,
                children: [figure, choice],
              );
      },
    );
  }
}
