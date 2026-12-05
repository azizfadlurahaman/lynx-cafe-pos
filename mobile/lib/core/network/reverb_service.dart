import 'dart:async';
import 'dart:convert';
import 'dart:math';
import 'package:web_socket_channel/web_socket_channel.dart';

typedef ReverbEventCallback = void Function(String eventName, Map<String, dynamic> data);

/// Connects to Laravel Reverb using the Pusher WebSocket protocol,
/// with automatic exponential-backoff reconnection and polling fallback.
class ReverbService {
  WebSocketChannel? _channel;
  StreamSubscription? _subscription;
  Timer? _reconnectTimer;
  Timer? _pingTimer;
  Timer? _pollingFallbackTimer;

  String _wsUrl;
  final List<String> _channels = ['pos-channel', 'kitchen-channel'];
  final ReverbEventCallback onEvent;
  final void Function()? onPollingFallbackTick;
  final void Function(bool connected)? onConnectionChanged;

  bool _disposed = false;
  bool _isConnected = false;
  int _reconnectAttempt = 0;

  ReverbService({
    required String wsUrl,
    required this.onEvent,
    this.onPollingFallbackTick,
    this.onConnectionChanged,
  }) : _wsUrl = wsUrl;

  bool get isConnected => _isConnected;

  void updateUrl(String wsUrl) {
    if (_wsUrl == wsUrl) return;
    _wsUrl = wsUrl;
    reconnectNow();
  }

  void connect() {
    if (_disposed) return;
    _cleanupSocket();
    _startPollingFallback();

    try {
      final uri = Uri.parse('$_wsUrl?protocol=7&client=flutter&version=1.0.0');
      _channel = WebSocketChannel.connect(uri);
      _subscription = _channel!.stream.listen(
        _handleMessage,
        onError: (_) => _handleDisconnect(),
        onDone: _handleDisconnect,
      );
    } catch (_) {
      _handleDisconnect();
    }
  }

  void reconnectNow() {
    _reconnectAttempt = 0;
    connect();
  }

  void _handleMessage(dynamic raw) {
    try {
      final decoded = jsonDecode(raw.toString()) as Map<String, dynamic>;
      final event = decoded['event']?.toString() ?? '';

      if (event == 'pusher:connection_established') {
        _isConnected = true;
        _reconnectAttempt = 0;
        onConnectionChanged?.call(true);
        _stopPollingFallback();
        _subscribeAll();
        _startPing();
        return;
      }

      if (event == 'pusher:pong') {
        return;
      }

      if (event.startsWith('pusher:')) {
        return;
      }

      final payloadRaw = decoded['data'];
      Map<String, dynamic> payload = {};
      if (payloadRaw is String && payloadRaw.isNotEmpty) {
        payload = jsonDecode(payloadRaw) as Map<String, dynamic>;
      } else if (payloadRaw is Map) {
        payload = Map<String, dynamic>.from(payloadRaw);
      }

      onEvent(event, payload);
    } catch (_) {}
  }

  void _subscribeAll() {
    for (final channel in _channels) {
      _send({
        'event': 'pusher:subscribe',
        'data': {'channel': channel},
      });
    }
  }

  void _startPing() {
    _pingTimer?.cancel();
    _pingTimer = Timer.periodic(const Duration(seconds: 25), (_) {
      _send({'event': 'pusher:ping', 'data': {}});
    });
  }

  void _startPollingFallback() {
    _pollingFallbackTimer?.cancel();
    if (onPollingFallbackTick == null) return;
    _pollingFallbackTimer = Timer.periodic(const Duration(seconds: 8), (_) {
      if (!_isConnected) {
        onPollingFallbackTick?.call();
      }
    });
  }

  void _stopPollingFallback() {
    _pollingFallbackTimer?.cancel();
    _pollingFallbackTimer = null;
  }

  void _send(Map<String, dynamic> data) {
    try {
      _channel?.sink.add(jsonEncode(data));
    } catch (_) {}
  }

  void _handleDisconnect() {
    if (_disposed) return;
    _isConnected = false;
    onConnectionChanged?.call(false);
    _cleanupSocket();
    _startPollingFallback();

    _reconnectAttempt++;
    final delaySec = min(30, pow(2, min(_reconnectAttempt, 5)).toInt());
    _reconnectTimer?.cancel();
    _reconnectTimer = Timer(Duration(seconds: delaySec), connect);
  }

  void _cleanupSocket() {
    _pingTimer?.cancel();
    _subscription?.cancel();
    _channel?.sink.close();
    _channel = null;
  }

  void dispose() {
    _disposed = true;
    _reconnectTimer?.cancel();
    _pollingFallbackTimer?.cancel();
    _cleanupSocket();
  }
}
