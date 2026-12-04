
import 'dart:convert';
import 'dart:async';
import 'package:mqtt_client/mqtt_client.dart';
import 'package:mqtt_client/mqtt_server_client.dart';

class MqttSensorService {
  static const String broker = 'broker.emqx.io';
  static const int port = 1883;
  static const String topic = 'smarticagro/v2/sensor';

  late MqttServerClient client;
  final StreamController<Map<String, dynamic>> _dataController =
      StreamController<Map<String, dynamic>>.broadcast();

  Stream<Map<String, dynamic>> get sensorStream =>
      _dataController.stream;

  bool get isConnected =>
      client.connectionStatus?.state == MqttConnectionState.connected;

  Future<void> connect() async {
    client = MqttServerClient.withPort(
      broker,
      'smarticagro_mobile_${DateTime.now().millisecondsSinceEpoch}',
      port,
    );

    client.logging(on: false);
    client.keepAlivePeriod = 30;
    client.autoReconnect = true;
    client.onConnected = _onConnected;
    client.onDisconnected = _onDisconnected;

    final connMessage = MqttConnectMessage()
        .withClientIdentifier(
            'smarticagro_mobile_${DateTime.now().millisecondsSinceEpoch}')
        .startClean();

    client.connectionMessage = connMessage;

    try {
      await client.connect();
    } catch (e) {
      print('MQTT connection error: $e');
      client.disconnect();
      return;
    }

    if (client.connectionStatus?.state ==
        MqttConnectionState.connected) {
      client.subscribe(topic, MqttQos.atMostOnce);
      print('MQTT subscribed: $topic');
    }

    client.updates?.listen((events) {
      if (events.isEmpty) return;

      final recMessage =
          events[0].payload as MqttPublishMessage;
      final payload = MqttPublishPayload.bytesToStringAsString(
          recMessage.payload.message);

      try {
        final decoded =
            jsonDecode(payload) as Map<String, dynamic>;
        _dataController.add(decoded);
        print('MQTT data received: $payload');
      } catch (e) {
        print('MQTT JSON parsing error: $e');
      }
    });
  }

  void _onConnected() {
    print('MQTT Connected');
    client.subscribe(topic, MqttQos.atMostOnce);
  }

  void _onDisconnected() {
    print('MQTT Disconnected');
  }

  void disconnect() {
    client.disconnect();
  }

  void dispose() {
    disconnect();
    _dataController.close();
  }
}
