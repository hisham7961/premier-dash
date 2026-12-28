/// A new procedure. It rules nothing until somebody who did not write it said yes.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/enterprise/keep_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../state/app_state.dart';
import '../../../widgets/primitives.dart';
import '../../legal/compliance_pieces.dart';
import '../enterprise_page.dart';
import 'keep_parts.dart';
import 'procedure_form.dart';
import 'procedure_screen.dart';

class WriteProcedureScreen extends StatelessWidget {
  const WriteProcedureScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => EnterprisePage(
    page: 'enterprise.procedure.new',
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final strings = Strings.of(context);
      final navigator = Navigator.of(context);

      return [
        RowsCard(
          title: null,
          head: [ProseText(keepSay(strings, 'writeSays')), ProseText(keepSay(strings, 'textHint'))],
          foot: [
            ActBar(
              first: ProcedureForm(strings, KeepRepository(subject.desk)).begin(
                then: (id) => navigator.pushReplacement(
                  MaterialPageRoute<void>(
                    builder: (_) => ProcedureScreen(id, auth: auth, filters: filters),
                  ),
                ),
              ),
            ),
          ],
        ),
      ];
    },
  );
}
