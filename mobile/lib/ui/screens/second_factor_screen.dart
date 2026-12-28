/// Somebody's own second factor, and the devices their account is signed in on.
///
/// The password is asked for before anything changes, and beside it a code as soon as there is a second
/// factor to ask. A new authenticator counts once a code from it was right, so whoever leaves half way
/// has changed nothing.
library;

import 'package:material_ui/material_ui.dart';

import '../../data/repositories.dart' show AuthRepository;
import '../../l10n/strings.dart';
import '../../models/json.dart';
import '../../models/papers.dart' show Json, Urgency, named, rowsOf;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'access_pieces.dart';
import 'legal/act_sheet.dart';
import 'legal/paper_pieces.dart';

class SecondFactorScreen extends StatefulWidget {
  const SecondFactorScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<SecondFactorScreen> createState() => _SecondFactorScreenState();
}

class _SecondFactorScreenState extends State<SecondFactorScreen> with Acts {
  final _code = TextEditingController();

  /// The authenticator being added, and recovery codes nobody has put away yet. Held by this page and
  /// by nothing else.
  Json? _adding;
  List<String>? _codes;
  bool _copied = false;
  bool _warned = false;

  AuthRepository get _api => AuthRepository(widget.auth.api);

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  /// What came back from an act. The state of the account is the server's to say.
  Future<void> _take(Object answer) async {
    final given = answer is Json ? answer : const <String, dynamic>{};

    setState(() {
      _adding = given['secret'] == null ? null : given;
      _codes = given['recovery_codes'] == null
          ? null
          : [for (final one in listOf(given['recovery_codes'])) '$one'];
      _copied = _warned = false;
      _code.clear();
    });
    if (_adding == null) await widget.auth.refreshSession();
  }

  Future<void> _confirm() async {
    FocusScope.of(context).unfocus();
    Json? answer;
    if (await act(() async => answer = await _api.confirmSecondFactor(digitsOf(_code.text)))) {
      await _take(answer!);
    }
  }

  /// Said to whoever is about to lose the codes. The second time they are taken at their word.
  bool get _mayLeave => _codes == null || _copied || _warned;

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: _mayLeave,
    onPopInvokedWithResult: (popped, _) {
      if (!popped) setState(() => _warned = true);
    },
    child: Scaffold(
      appBar: HeadBar(title: ScreenTitle(Strings.of(context)('secondFactor.title'))),
      body: SectionedPage(
        child: ListenableBuilder(
          listenable: widget.auth,
          builder: (context, _) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: switch ((_codes, _adding)) {
              (final codes?, _) => _shown(context, codes),
              (_, final one?) => _add(context, one),
              _ => [_state(context), _Devices(auth: widget.auth)],
            },
          ),
        ),
      ),
    ),
  );

  Widget _state(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final text = Theme.of(context).textTheme;
    final on = widget.auth.user?.twoFactorEnabled ?? false;
    final left = widget.auth.user?.recoveryCodesLeft;

    return SectionCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 12,
        children: [
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusChip(
              strings(on ? 'settings.twoFactorOn' : 'settings.twoFactorOff'),
              tone: on ? colors.positive : colors.warning,
            ),
          ),
          ProseText(strings(on ? 'secondFactor.whenOn' : 'secondFactor.whenOff')),
          if (on && left == 0)
            NoteBox(tone: Urgency.warning, lines: [strings('secondFactor.noneLeft')])
          else if (on && left != null)
            ProseText(strings.plural('secondFactor.left', left), style: text.bodySmall),
          ActRow(done: _take, [
            if (on) ...[
              RecordAct.asking(strings('secondFactor.regenerate'), () => _sheet(strings, 'codes')),
              RecordAct.asking(
                strings('secondFactor.off'),
                () => _sheet(strings, 'off'),
                quiet: true,
              ),
            ] else
              RecordAct.asking(
                strings('secondFactor.enable'),
                () => _sheet(strings, 'on'),
                primary: true,
              ),
          ]),
        ],
      ),
    );
  }

  /// What is asked before one of the three acts, and the act itself.
  Widget _sheet(Strings strings, String what) {
    final (title, body, action, send) = switch (what) {
      'on' => (
        'enable',
        'onLead',
        'next',
        (Json proof) => _api.beginSecondFactor(proof['current_password'] as String),
      ),
      'codes' => ('regenerate', 'codesLead', 'makeCodes', _api.newRecoveryCodes),
      _ => ('offTitle', 'offLead', 'off', _api.switchSecondFactorOff),
    };

    return FormSheet(
      title: strings('secondFactor.$title'),
      body: strings('secondFactor.$body'),
      action: strings('secondFactor.$action'),
      danger: what == 'off',
      asks: (answers) => [
        FormAsk.own(
          'current_password',
          strings('auth.currentPassword'),
          (_, onChanged, error) => SecretField(
            label: strings('auth.currentPassword'),
            onChanged: onChanged,
            error: error,
          ),
          required: true,
        ),
        if (what != 'on') ...[
          if (answers['by_recovery_code'] == true)
            FormAsk.words(
              'recovery_code',
              strings('reauth.recoveryCode'),
              hint: strings('reauth.recoveryHint'),
              required: true,
            )
          else
            FormAsk.own(
              'code',
              strings('reauth.code'),
              (_, onChanged, error) => CodeField(
                label: strings('reauth.code'),
                hint: strings('reauth.codeHint'),
                onChanged: onChanged,
                error: error,
              ),
              required: true,
            ),
          FormAsk.yes('by_recovery_code', strings('reauth.useRecovery')),
        ],
      ],
      send: (answers) => send({
        'current_password': '${answers['current_password']}',
        if (what != 'on')
          if (answers['by_recovery_code'] == true)
            'recovery_code': '${answers['recovery_code']}'.trim()
          else
            'code': digitsOf(answers['code']),
      }),
    );
  }

  List<Widget> _add(BuildContext context, Json adding) {
    final strings = Strings.of(context);
    final filled = _code.text.trim().isNotEmpty;

    return [
      Semantics(liveRegion: true, child: ProseText(strings('secondFactor.add'))),
      AuthenticatorKey(adding),
      CodeField(
        controller: _code,
        label: strings('recover.code'),
        hint: strings('recover.codeHint'),
        onChanged: (_) => setState(() {}),
        onDone: () => filled ? _confirm() : null,
      ),
      if (refusals.isNotEmpty) RefusalNote(refusals),
      Row(
        spacing: 12,
        children: [
          Expanded(
            child: OutlinedButton(
              onPressed: busy ? null : () => _take(const <String, dynamic>{}),
              child: Text(strings('app.cancel')),
            ),
          ),
          Expanded(
            child: FilledButton(
              onPressed: busy || !filled ? null : _confirm,
              child: Text(strings('secondFactor.finish'), textAlign: TextAlign.center),
            ),
          ),
        ],
      ),
    ];
  }

  List<Widget> _shown(BuildContext context, List<String> codes) {
    final strings = Strings.of(context);

    return [
      RecoveryCodes(
        codes,
        note: strings('secondFactor.keepLead'),
        onCopied: () => setState(() => _copied = true),
      ),
      if (_warned && !_copied)
        Semantics(
          liveRegion: true,
          child: NoteBox(tone: Urgency.warning, lines: [strings('recover.uncopied')]),
        ),
      FilledButton(
        onPressed: () => _mayLeave ? setState(() => _codes = null) : setState(() => _warned = true),
        child: Text(strings('secondFactor.kept')),
      ),
    ];
  }
}

/// Where the account is signed in, so that a device nobody knows can be signed out.
class _Devices extends StatelessWidget {
  const _Devices({required this.auth});

  final AuthController auth;

  /// The one in use first, then the others from the latest used, and those never used at the end.
  static List<Json> _latestFirst(List<Json> sessions) => [...sessions]
    ..sort((a, b) {
      final here = (b['current'] == true ? 1 : 0) - (a['current'] == true ? 1 : 0);

      return here != 0
          ? here
          : '${b['last_used_at'] ?? ''}'.compareTo('${a['last_used_at'] ?? ''}');
    });

  Future<Object?> _end(Json session) async {
    if (session['current'] == true) {
      await auth.signOut();

      return null;
    }

    return AuthRepository(auth.api).endSession(idOf(session['id']));
  }

  @override
  Widget build(BuildContext context) => AsyncSection<Json>(
    load: AuthRepository(auth.api).sessions,
    builder: (context, answer) {
      final strings = Strings.of(context);
      final formats = formatsOf(context);
      final text = Theme.of(context).textTheme;
      String when(Object? at) => isolated(formats.dateTime('$at'));

      return Panel(
        title: strings('secondFactor.devices'),
        note: strings('secondFactor.devicesBody'),
        most: 5,
        rows: [
          for (final session in _latestFirst(rowsOf(answer['data'])))
            PanelRow(
              key: ValueKey(session['id']),
              children: [
                Text(
                  named(session['name']),
                  style: text.titleMedium?.copyWith(fontSize: TypeStep.two),
                ),
                ProseText(
                  session['last_used_at'] == null
                      ? strings('secondFactor.since', {'when': when(session['created_at'])})
                      : strings('secondFactor.lastUsed', {'when': when(session['last_used_at'])}),
                  style: text.bodySmall,
                ),
                if (session['current'] == true)
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: StatusChip(
                      strings('secondFactor.thisDevice'),
                      tone: PremierColors.of(context).brand,
                    ),
                  ),
                ActRow(done: (_) => SectionedPage.refresh(context), [
                  RecordAct(strings('app.signOut'), () => _end(session), quiet: true),
                ]),
              ],
            ),
        ],
      );
    },
  );
}
