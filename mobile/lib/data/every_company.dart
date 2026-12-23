/// Asking for a list of the Legal & Compliance Center over every company its reader may open.
library;

import '../core/api_client.dart';
import '../models/papers.dart' show Json;

/// Every one of them, as the parameters of a request.
const everyCompany = {'companies': 'all', 'entities': 'all'};

/// One list of the center: of one legal entity at its own address, or of every one the reader may
/// open where [entity] is null, at the address whose lines name each of them. [list] is the same word
/// at both.
///
/// Several together are a permission of their own, which the server asks for whatever this app
/// believes.
Future<Json> listOver(ApiClient api, int? entity, String list, [Json query = const {}]) =>
    entity == null
    ? api.get('/legal/$list', query: {...query, ...everyCompany})
    : api.get('/legal/entities/$entity/$list', query: query);
