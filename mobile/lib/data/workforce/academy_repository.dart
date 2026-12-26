/// What the employees of an office are tested on, taught and told: tests in an invented company, papers, exercises,
/// what people say of results, and lessons.
///
/// Whether somebody passed, what they may use because of it and what may be done with a record come with each
/// answer. A test is asked for here and carried out by the server, so it goes on when nobody looks.
library;

import '../../core/api_client.dart';
import '../../models/json.dart';
import '../../models/papers.dart';
import '../file_source.dart' show ChosenFile;
import 'workforce_desk.dart';

class AcademyRepository {
  const AcademyRepository(this._desk);

  final WorkforceDesk _desk;

  int? get office => _desk.office;

  static Future<Json> _data(Future<Json> answer) async => mapOf((await answer)['data']);

  /// `{data: [an employee with what holds for it], meta: {counts, may, today}}`.
  Future<Json> overview() => _desk.read('academy');

  /// The words of every choice the forms offer.
  Future<Json> choices() => _data(_desk.read('academy/choices'));

  /// What an employee has to know, how each exercise went the last time, and what counts of it.
  Future<Json> learner(int id) => _data(_desk.read('academy/employees/$id'));

  /// Has it tested in this version. While a test is under way, that one is answered.
  Future<Json> test(int id, Object? version) =>
      _data(_desk.post('academy/employees/$id/trials', {'version_id': version}));

  Future<Json> trials(int employee, int page) =>
      _desk.read('academy/trials', {'deployment_id': employee, 'per_page': 10, 'page': page});
  Future<Json> trial(int id) => _data(_desk.read('academy/trials/$id'));

  // ─── Papers ───

  Future<Json> papers(Map<String, String> narrowed, int page) =>
      _desk.read('academy/materials', {...narrowed, 'page': page});
  Future<Json> paper(int id) => _data(_desk.read('academy/materials/$id'));

  /// A paper as its words, or as [file]. It is a draft until somebody has read and approved it.
  Future<Json> addPaper(Json said, {ChosenFile? file}) async {
    if (file == null) return _data(_desk.post('academy/materials', said));
    final needs = listOf(said['needs']);
    final answer = await _desk.api.upload(
      _desk.at('academy/materials'),
      field: 'file',
      filePath: file.path,
      filename: file.name,
      fields: {
        for (final MapEntry(:key, :value) in said.entries)
          if (key != 'needs' && value != null) key: '$value',
        for (final (at, one) in needs.indexed) 'needs[$at]': '$one',
      },
    );
    await file.forget();

    return mapOf(answer['data']);
  }

  /// [seen] is the number of the paper as it was read.
  Future<void> onPaper(int id, String act, Object? seen, [Json said = const {}]) =>
      _desk.post('academy/materials/$id/act', {...said, 'act': act, 'lock_version': seen});

  // ─── Exercises, and what has to be known ───

  Future<Json> exercises(int page) => _desk.read('academy/exercises', {'page': page});
  Future<Json> curricula(int page) => _desk.read('academy/curricula', {'page': page});
  Future<Json> exercise(int id) => _data(_desk.read('academy/exercises/$id'));
  Future<Json> curriculum(int id) => _data(_desk.read('academy/curricula/$id'));

  /// The skills an exercise can be set for, with the books its answer is worked out from.
  Future<List<Json>> skills() async => rowsOf((await _desk.read('skills'))['data']);
  Future<Json> practice([String? skill]) =>
      _data(_desk.read('academy/practice', {'skill': ?skill}));

  /// Writes one of [where] (`exercises`, `curricula`), or changes the draft [id] as it was read.
  Future<void> write(String where, Json said, {Object? id, Object? seen}) => id == null
      ? _desk.post('academy/$where', said)
      : _desk.put('academy/$where/$id', {...said, 'lock_version': seen});

  /// Approves or ends it.
  Future<void> settle(String where, Json one, String act, [Json said = const {}]) => _desk.post(
    'academy/$where/${one['id']}/act',
    {...said, 'act': act, 'confirm': true, 'lock_version': one['lock_version']},
  );

  /// What a form offers besides [choices]: whom something can be for, by name. Whoever may not read the
  /// departments is offered none, and the others stay. Where they could not be read just now, nothing is offered.
  Future<({List<Json> departments, List<Json> employees})> whom() async {
    final (staff, departments) = await (
      overview(),
      _desk
          .read('departments')
          .then((answer) => rowsOf(mapOf(answer['data'])['departments']))
          .catchError(
            (Object _) => const <Json>[],
            test: (Object cause) =>
                cause is ApiException && const {403, 404}.contains(cause.status),
          ),
    ).wait;

    return (
      departments: [
        for (final one in departments)
          if (one['closed_at'] == null) one,
      ],
      employees: [for (final row in rowsOf(staff['data'])) mapOf(row['employee'])],
    );
  }

  /// All that something can be put together from.
  Future<({List<Json> papers, List<Json> exercises, List<Json> curricula})> parts() async {
    Future<List<Json>> all(String where) async =>
        rowsOf((await _desk.read('academy/$where', {'per_page': 100}))['data']);
    final (papers, exercises, curricula) = await (
      all('materials'),
      all('exercises'),
      all('curricula'),
    ).wait;

    return (papers: papers, exercises: exercises, curricula: curricula);
  }

  // ─── What people say of results ───

  Future<Json> remarks(Map<String, String> narrowed, int page) =>
      _desk.read('academy/feedback', {...narrowed, 'page': page});

  /// What was said of one piece of work, by whoever this reader may hear of.
  Future<List<Json>> saidOf(int order) async =>
      rowsOf((await _desk.read('academy/feedback', {'order': order, 'per_page': 50}))['data']);
  Future<void> say(int order, Json said) => _desk.post('orders/$order/feedback', said);
  Future<void> review(Json remark, Json said) => _desk.post(
    'academy/feedback/${remark['id']}/review',
    {...said, 'lock_version': remark['lock_version']},
  );

  // ─── Lessons ───

  Future<Json> lessons(Map<String, String> narrowed, int page) =>
      _desk.read('academy/lessons', {...narrowed, 'page': page});
  Future<Json> lesson(int id) => _data(_desk.read('academy/lessons/$id'));
  Future<Json> writeLesson(Json said, {Json? one}) => _data(
    one == null
        ? _desk.post('academy/lessons', said)
        : _desk.put('academy/lessons/${one['id']}', {...said, 'lock_version': one['lock_version']}),
  );
  Future<void> onLesson(Json one, String act, Json said) => _desk.post(
    'academy/lessons/${one['id']}/act',
    {...said, 'act': act, 'lock_version': one['lock_version']},
  );

  /// Results a lesson can be about, found by a word of the work.
  Future<List<Json>> resultsBy(String words) async => [
    for (final one in rowsOf(
      (await _desk.read('results', {'words': words, 'per_page': 10}))['data'],
    ))
      if (one['is_closed_to_you'] != true) one,
  ];
}
