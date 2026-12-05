import 'package:dio/dio.dart';
import '../constants/api_config.dart';

class ApiClient {
  late final Dio dio;
  String? _authToken;

  ApiClient({String? baseUrl}) {
    dio = Dio(
      BaseOptions(
        baseUrl: baseUrl ?? ApiConfig.defaultBaseUrl,
        connectTimeout: ApiConfig.requestTimeout,
        receiveTimeout: ApiConfig.requestTimeout,
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
        },
      ),
    );

    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          if (_authToken != null && _authToken!.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $_authToken';
          }
          handler.next(options);
        },
      ),
    );
  }

  void setBaseUrl(String url) {
    dio.options.baseUrl = url.endsWith('/') ? url.substring(0, url.length - 1) : url;
  }

  void setToken(String? token) {
    _authToken = token;
  }

  Future<bool> checkHealth() async {
    try {
      final res = await dio.get(
        '/health',
        options: Options(receiveTimeout: const Duration(seconds: 4)),
      );
      return res.statusCode == 200;
    } catch (_) {
      return false;
    }
  }
}
