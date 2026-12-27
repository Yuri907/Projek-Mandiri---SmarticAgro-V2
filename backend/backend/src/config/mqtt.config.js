require('dotenv').config();

module.exports = {
    broker: process.env.MQTT_BROKER || '43.173.30.155',
    port: parseInt(process.env.MQTT_PORT, 10) || 1883,
    topic: process.env.MQTT_TOPIC || 'smarticagro/v2/sensor',
    commandTopic: process.env.MQTT_COMMAND_TOPIC || 'smarticagro/v2/command',
    // Data real-time dari ESP32 (tidak disimpan ke DB), diteruskan ke app lewat WebSocket
    liveTopic: process.env.MQTT_LIVE_TOPIC || 'smarticagro/live/sensor',
    recommendationTopic: process.env.MQTT_RECOMMENDATION_TOPIC || 'smarticagro/v2/rekomendasi/smartic_agro_01',
    clientId: process.env.MQTT_CLIENT_ID || `smartic-app-${require('os').hostname()}`,
    options: {
        clean: true,
        reconnectPeriod: 5000,
        connectTimeout: 30000,
        ...(process.env.MQTT_USERNAME ? { username: process.env.MQTT_USERNAME } : {}),
        ...(process.env.MQTT_PASSWORD ? { password: process.env.MQTT_PASSWORD } : {})
    }
};
