import 'package:intl/intl.dart';

class ApiConfig {
  static const String defaultBaseUrl = 'http://10.0.2.2:8000/api/v1';
  static const String defaultReverbWsUrl = 'ws://10.0.2.2:8080/app/lynx_reverb_key_dev';
  static const Duration requestTimeout = Duration(seconds: 15);
  static const int offlineRetentionDays = 30;
}

class Formatters {
  static final NumberFormat _idr = NumberFormat.currency(
    locale: 'id_ID',
    symbol: 'Rp',
    decimalDigits: 0,
  );

  static final DateFormat _date = DateFormat('dd/MM/yyyy', 'id_ID');
  static final DateFormat _dateTime = DateFormat('dd/MM/yyyy HH:mm', 'id_ID');
  static final DateFormat _time = DateFormat('HH:mm', 'id_ID');

  static String rupiah(num amount) => _idr.format(amount);
  static String date(DateTime dt) => _date.format(dt.toLocal());
  static String dateTime(DateTime dt) => _dateTime.format(dt.toLocal());
  static String time(DateTime dt) => _time.format(dt.toLocal());
}
