import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:codyng/core/api/api_client.dart';
import 'package:codyng/core/storage/cache_store.dart';
import 'package:codyng/core/storage/secure_store.dart';
import 'package:dio/dio.dart';
import 'package:hive_ce/hive_ce.dart';

/// Charge un fichier de test/fixtures (réponses réelles de l'API de démo).
Map<String, dynamic> fixture(String name) =>
    jsonDecode(File('test/fixtures/$name.json').readAsStringSync()) as Map<String, dynamic>;

/// Faux transport HTTP : chaque requête est confiée à [handler].
class FakeAdapter implements HttpClientAdapter {
  FakeAdapter(this.handler);

  Future<ResponseBody> Function(RequestOptions options) handler;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) {
    requests.add(options);
    return handler(options);
  }

  @override
  void close({bool force = false}) {}
}

ResponseBody jsonBody(Object? data, [int status = 200]) => ResponseBody.fromString(
      jsonEncode(data),
      status,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );

Never networkDown(RequestOptions o) =>
    throw DioException.connectionError(requestOptions: o, reason: 'Hors ligne (test)');

var _boxCounter = 0;

/// Client API branché sur un faux transport et un cache Hive temporaire.
Future<(ApiClient, FakeAdapter)> makeApi(Future<ResponseBody> Function(RequestOptions) handler) async {
  Hive.init(Directory.systemTemp.createTempSync('codyng_test').path);
  final box = await Hive.openBox<String>('cache_${_boxCounter++}');
  final dio = Dio();
  final adapter = FakeAdapter(handler);
  dio.httpClientAdapter = adapter;
  final api = ApiClient(store: SecureStore(), cache: CacheStore(box), dio: dio);
  return (api, adapter);
}
