#include "secrets.h"
/*
* ==============================================================================
* NAMA PROYEK    : Smartic Agro V2
* TANGGAL        : 15 Desember 2026
* INSTANSI       : Politeknik Negeri Lampung
* AUTHOR         : Yuri Elva dan Meila Ayu Diah Sari
* DESKRIPSI      : Kode pembacaan sensor NPK-7in1 - sensor CWT - Modul GPS
* BOARD          : ESP32-S3 ModuBus
* PEMBARUAN      : [REMOTE BOOT] ESP32 menerima perintah "capture" dari
*                  app/web lewat MQTT, hasilnya sama seperti tombol BOOT
*                  [LIVE] setiap pembacaan sensor juga dikirim ke topik live
*                  untuk tampilan real-time di app (tidak disimpan ke DB)
* ==============================================================================
 */

#include <WiFi.h>
#include <PubSubClient.h>
#include <ModbusMaster.h>
#include <TinyGPSPlus.h>
#include <cstring>

// [BARU] Library untuk waktu (NTP) dan penyimpanan sample_id di flash
#include <Preferences.h>
#include <time.h>
#include <sys/time.h>
#include "esp_sntp.h"

// ==================================================
// WIFI
// ==================================================
// ==================================================
// MQTT VPS
// ==================================================
const char* MQTT_HOST = "43.173.30.155";   // VPS baru (akun sendiri)
const uint16_t MQTT_PORT = 1883;

const char* MQTT_USER = "esp32_node";
const char* MQTT_TOPIC = "smarticagro/v2/sensor";
const char* DEVICE_ID = "smartic_agro_01";

// [BARU - REMOTE BOOT] Topik perintah dari app/web.
// Isi pesan: {"command":"capture","request_id":"...","requested_at":"..."}
const char* MQTT_COMMAND_TOPIC = "smarticagro/v2/command";

// [BARU - LIVE] Topik data real-time untuk app.
// Sengaja di LUAR smarticagro/v2/# supaya mqtt-bridge TIDAK menyimpannya
// ke database. Yang tersimpan tetap hanya data dari tombol BOOT / capture.
// Perintah dari app untuk mempercepat pembacaan: {"command":"live"}
const char* MQTT_LIVE_TOPIC = "smarticagro/live/sensor";

WiFiClient wifiClient;
PubSubClient mqtt(wifiClient);

// ==================================================
// [BARU] WAKTU: NTP (utama) + GPS (cadangan), zona WIB
// ==================================================
// "WIB-7" adalah format POSIX untuk UTC+7 (tanda minus memang benar)
const char* TZ_INFO = "WIB-7";
const char* NTP_SERVER_1 = "id.pool.ntp.org";
const char* NTP_SERVER_2 = "pool.ntp.org";
const char* NTP_SERVER_3 = "time.google.com";

// Waktu sebelum 2024-01-01 dianggap jam belum tersinkron
const time_t MIN_VALID_EPOCH = 1704067200;

// Jika NTP belum pernah berhasil, jam disinkronkan ulang dari GPS tiap 10 menit
const unsigned long GPS_TIME_RESYNC_MS = 600000;

#define TS_NONE 0
#define TS_GPS  1
#define TS_NTP  2

volatile uint8_t timeSource = TS_NONE;
unsigned long lastGPSTimeSync = 0;
bool gpsTimeEverSynced = false;

// ==================================================
// INTERVAL
// ==================================================
const unsigned long READ_INTERVAL = 10000;
const unsigned long WIFI_RETRY_INTERVAL = 10000;
const unsigned long MQTT_RETRY_INTERVAL = 5000;
const unsigned long BUTTON_DEBOUNCE_MS = 250;
const unsigned long GPS_PRINT_INTERVAL = 5000;

// [BARU] Anti data dobel: setelah 1 tekan diterima, tombol harus
// dilepas (stabil) dan tekan berikutnya baru dihitung setelah jeda ini
const unsigned long BUTTON_LOCKOUT_MS = 1500;

// [BARU] Jeda kirim ulang jika publish MQTT gagal
const unsigned long PUBLISH_RETRY_INTERVAL = 3000;

// [BARU] Jumlah percobaan baca sensor saat tombol ditekan
const uint8_t SENSOR_READ_RETRY = 3;

// [BARU - REMOTE BOOT] Jeda minimum antar perintah capture dari app/web,
// sama seperti jeda tombol BOOT, agar tombol app yang ditekan berkali-kali
// tidak membuat data dobel
const unsigned long REMOTE_CAPTURE_LOCKOUT_MS = 1500;

// [BARU - REMOTE BOOT] Interval keep-alive MQTT (detik).
// Mengurangi putus koneksi "exceeded timeout" di broker.
const uint16_t MQTT_KEEPALIVE_SEC = 60;

// [BARU - LIVE] Saat app sedang dibuka, sensor dibaca tiap 2 detik.
// App mengirim ulang perintah "live" secara berkala; jika tidak ada
// perintah baru selama LIVE_MODE_DURATION_MS, kembali ke READ_INTERVAL.
const unsigned long LIVE_READ_INTERVAL = 2000;
const unsigned long LIVE_MODE_DURATION_MS = 60000;

unsigned long lastRead = 0;
unsigned long lastWiFiAttempt = 0;
unsigned long lastMQTTAttempt = 0;
unsigned long lastPublishAttempt = 0;   // [BARU]

// ==================================================
// DATA SENSOR NPK
// ==================================================
float soilMoistureData = 0;
float soilTemperatureData = 0;
uint16_t conductivityData = 0;
float soilPHData = 0;

uint16_t nitrogenData = 0;
uint16_t phosphorusData = 0;
uint16_t potassiumData = 0;

// ==================================================
// DATA SENSOR CWT-TH02S
// ==================================================
float airHumidityData = 0;
float airTemperatureData = 0;

// ==================================================
// STATUS SENSOR
// ==================================================
bool npkDataReady = false;
bool cwtDataReady = false;
bool sampleReady = false;

bool wifiWasConnected = false;

// ==================================================
// TOMBOL BOOT
// ==================================================
#define BOOT_BUTTON_PIN 0

volatile bool buttonInterrupt = false;

bool publishPending = false;
bool hasPressedButton = false;

unsigned long lastButtonPress = 0;

uint32_t sampleId = 0;

// [BARU] Status tombol: false = menunggu tombol dilepas dulu
bool buttonArmed = true;
unsigned long buttonHighSince = 0;

// ==================================================
// [BARU - REMOTE BOOT] STATUS PERINTAH DARI APP/WEB
// Diisi oleh onMqttMessage(), diproses di loop()
// ==================================================
bool remoteCaptureRequested = false;
unsigned long lastRemoteCapture = 0;
char remoteRequestId[64] = "";

// ==================================================
// [BARU - LIVE] STATUS MODE LIVE
// ==================================================
bool liveRequested = false;        // diisi onMqttMessage()
bool liveMode = false;             // true = baca sensor tiap LIVE_READ_INTERVAL
unsigned long liveModeSince = 0;   // waktu perintah "live" terakhir

// ==================================================
// [BARU] SNAPSHOT PAYLOAD
// Payload dibuat SEKALI saat tombol ditekan, lalu dikirim apa adanya.
// Kalau MQTT gagal, payload yang SAMA dikirim ulang (tidak tertimpa
// pembacaan sensor berikutnya).
// ==================================================
char pendingPayload[1024];
uint8_t publishAttempts = 0;
bool pendingGpsReady = false;

// ==================================================
// [BARU] SAMPLE ID PERSISTEN (NVS / flash)
// sample_id tidak lagi kembali ke 1 setiap ESP32 restart.
// SAMPLE_ID_START hanya dipakai saat NVS masih kosong (pertama kali
// flash), supaya tidak bentrok dengan sample_id lama di database.
// ==================================================
const uint32_t SAMPLE_ID_START = 1000;

Preferences prefs;
uint32_t bootCount = 0;

// ==================================================
// RS485 MODBUS
// ==================================================
#define RS485_RX_PIN 16
#define RS485_TX_PIN 15
#define RS485_RTS_PIN 14

#define MODBUS_BAUD 9600

#define NPK_SLAVE_ID 1
#define CWT_SLAVE_ID 2

HardwareSerial RS485Serial(1);

ModbusMaster npkNode;
ModbusMaster cwtNode;

// ==================================================
// GPS GY-NEO6MV2
// ==================================================
#define GPS_RX_PIN 7
#define GPS_TX_PIN 6

const uint32_t GPS_BAUD_LIST[] = {
  115200, 9600, 38400, 57600, 4800
};

const uint8_t GPS_BAUD_COUNT =
  sizeof(GPS_BAUD_LIST) / sizeof(GPS_BAUD_LIST[0]);

const size_t GPS_RX_BUFFER = 4096;

HardwareSerial GPSSerial(2);
TinyGPSPlus gps;

bool gpsSerialStarted = false;
uint32_t gpsBaudActive = 0;

double gpsLatitude = 0.0;
double gpsLongitude = 0.0;
double gpsAltitude = 0.0;

bool gpsDataReady = false;

// ==================================================
// INTERRUPT TOMBOL BOOT
// ==================================================
void IRAM_ATTR onBootPressed() {
  buttonInterrupt = true;
}

// ==================================================
// [BARU] CALLBACK SAAT NTP BERHASIL SINKRON
// ==================================================
void onNtpSynced(struct timeval* tv) {
  (void)tv;
  timeSource = TS_NTP;
}

// ==================================================
// MODBUS CONTROL
// ==================================================
void preTransmission() {
  digitalWrite(RS485_RTS_PIN, HIGH);
  delayMicroseconds(200);
}

void postTransmission() {
  RS485Serial.flush();
  delayMicroseconds(200);
  digitalWrite(RS485_RTS_PIN, LOW);
}

int16_t toInt16(uint16_t value) {
  return (int16_t)value;
}

// ==================================================
// GPS SERIAL
// ==================================================
void feedGPS() {
  while (GPSSerial.available() > 0) {
    gps.encode((char)GPSSerial.read());
  }
}

void smartDelay(unsigned long ms) {
  unsigned long start = millis();

  do {
    feedGPS();
    delay(2);
  } while (millis() - start < ms);
}

void startGPSSerial(uint32_t baud) {

  if (gpsSerialStarted) {
    GPSSerial.end();
  }

  GPSSerial.setRxBufferSize(GPS_RX_BUFFER);

  GPSSerial.begin(
    baud,
    SERIAL_8N1,
    GPS_RX_PIN,
    GPS_TX_PIN
  );

  gpsSerialStarted = true;
}

// ==================================================
// GPS BAUD DETECTION
// ==================================================
bool detectGPSBaud() {

  for (uint8_t i = 0; i < GPS_BAUD_COUNT; i++) {

    uint32_t baud = GPS_BAUD_LIST[i];

    Serial.printf(
      "[GPS] Mencoba baud %lu ...\n",
      (unsigned long)baud
    );

    startGPSSerial(baud);

    uint32_t okBefore = gps.passedChecksum();

    unsigned long start = millis();

    while (millis() - start < 2500) {
      feedGPS();
      delay(5);
    }

    if (gps.passedChecksum() - okBefore >= 2) {

      gpsBaudActive = baud;

      Serial.printf(
        "[GPS] Data NMEA valid pada baud %lu\n",
        (unsigned long)baud
      );

      return true;
    }
  }

  gpsBaudActive = GPS_BAUD_LIST[0];

  startGPSSerial(gpsBaudActive);

  Serial.println("[GPS] Belum ada data NMEA valid");
  Serial.println("[GPS] GPS tidak tersedia, sistem tetap berjalan");

  return false;
}

// ==================================================
// UPDATE GPS
// ==================================================
void updateGPS() {

  if (!gpsSerialStarted) {
    gpsDataReady = false;
    return;
  }

  feedGPS();

  if (
    gps.location.isValid() &&
    gps.altitude.isValid() &&
    gps.location.age() < 5000
  ) {

    gpsLatitude = gps.location.lat();
    gpsLongitude = gps.location.lng();
    gpsAltitude = gps.altitude.meters();

    gpsDataReady = true;

  } else {

    gpsDataReady = false;
  }

  static unsigned long lastGPSPrint = 0;

  unsigned long now = millis();

  if (now - lastGPSPrint < GPS_PRINT_INTERVAL) {
    return;
  }

  lastGPSPrint = now;

  uint32_t satelit =
    gps.satellites.isValid()
    ? gps.satellites.value()
    : 0;

  if (gps.charsProcessed() < 10) {

    Serial.println(
      "[GPS] TIDAK ADA DATA | MQTT tetap berjalan"
    );

  } else if (gpsDataReady) {

    Serial.printf(
      "[GPS] FIX OK | Sat: %lu | Lat: %.6f | Lon: %.6f | Alt: %.1f m\n",
      (unsigned long)satelit,
      gpsLatitude,
      gpsLongitude,
      gpsAltitude
    );

  } else {

    Serial.printf(
      "[GPS] MENCARI SATELIT | Sat: %lu\n",
      (unsigned long)satelit
    );
  }
}

// ==================================================
// FORMAT GPS
// ==================================================
void formatGPSText(
  char* altitudeText,
  char* latitudeText,
  char* longitudeText,
  size_t size
) {

  if (gpsDataReady) {

    snprintf(
      altitudeText,
      size,
      "%.2f",
      gpsAltitude
    );

    snprintf(
      latitudeText,
      size,
      "%.8f",
      gpsLatitude
    );

    snprintf(
      longitudeText,
      size,
      "%.8f",
      gpsLongitude
    );

  } else {

    snprintf(altitudeText, size, "null");
    snprintf(latitudeText, size, "null");
    snprintf(longitudeText, size, "null");
  }
}

// ==================================================
// [BARU] WAKTU: KONVERSI TANGGAL GPS (UTC) -> EPOCH
// ==================================================
int64_t daysFromCivil(int32_t y, uint32_t m, uint32_t d) {
  y -= (m <= 2);
  const int32_t era = (y >= 0 ? y : y - 399) / 400;
  const uint32_t yoe = (uint32_t)(y - era * 400);
  const uint32_t doy = (153 * (m + (m > 2 ? -3 : 9)) + 2) / 5 + d - 1;
  const uint32_t doe = yoe * 365 + yoe / 4 - yoe / 100 + doy;
  return (int64_t)era * 146097 + (int64_t)doe - 719468;
}

bool gpsTimeToEpoch(time_t& out) {

  // Jam GPS hanya dipercaya jika sudah FIX posisi.
  // Sebelum fix, NEO-6M bisa mengeluarkan tanggal yang salah.
  if (!gps.location.isValid()) return false;
  if (!gps.date.isValid() || !gps.time.isValid()) return false;
  if (gps.date.age() > 2000 || gps.time.age() > 2000) return false;

  uint16_t y = gps.date.year();

  if (y < 2024 || y > 2099) return false;

  int64_t days = daysFromCivil(
    y,
    gps.date.month(),
    gps.date.day()
  );

  int64_t epoch =
    days * 86400LL +
    gps.time.hour() * 3600LL +
    gps.time.minute() * 60LL +
    gps.time.second() +
    gps.time.age() / 1000;

  out = (time_t)epoch;

  return true;
}

// [BARU] Dipakai hanya jika NTP belum berhasil (misal di lapangan tanpa internet)
void maintainGPSTime() {

  if (timeSource == TS_NTP) {
    return;
  }

  unsigned long now = millis();

  if (
    gpsTimeEverSynced &&
    now - lastGPSTimeSync < GPS_TIME_RESYNC_MS
  ) {
    return;
  }

  time_t epoch;

  if (!gpsTimeToEpoch(epoch)) {
    return;
  }

  struct timeval tv;
  tv.tv_sec = epoch;
  tv.tv_usec = 0;

  settimeofday(&tv, nullptr);

  if (timeSource != TS_NTP) {
    timeSource = TS_GPS;
  }

  gpsTimeEverSynced = true;
  lastGPSTimeSync = now;

  Serial.println("[TIME] Jam disinkronkan dari GPS (cadangan)");
}

const char* timeSourceText(uint8_t src) {

  if (src == TS_NTP) return "ntp";
  if (src == TS_GPS) return "gps";

  return "none";
}

// [BARU] Ambil jam sekarang. Return false jika jam belum valid.
bool getCurrentTime(time_t& epochOut, uint8_t& srcOut) {

  srcOut = timeSource;
  epochOut = time(nullptr);

  if (srcOut == TS_NONE || epochOut < MIN_VALID_EPOCH) {
    srcOut = TS_NONE;
    return false;
  }

  return true;
}

void formatISO8601(time_t epoch, char* buf, size_t size) {

  struct tm t;

  localtime_r(&epoch, &t);

  strftime(buf, size, "%Y-%m-%dT%H:%M:%S+07:00", &t);
}

// [BARU] Tampilkan status jam di Serial setiap 30 detik
void printTimeStatus() {

  static unsigned long lastPrint = 0;

  if (millis() - lastPrint < 30000) {
    return;
  }

  lastPrint = millis();

  time_t e;
  uint8_t src;

  if (getCurrentTime(e, src)) {

    char buf[32];

    formatISO8601(e, buf, sizeof(buf));

    Serial.printf(
      "[TIME] %s (sumber: %s)\n",
      buf,
      timeSourceText(src)
    );

  } else {

    Serial.println(
      "[TIME] Jam BELUM tersinkron (NTP/GPS belum tersedia)"
    );
  }
}

// ==================================================
// WIFI CONNECTION
// ==================================================
void maintainWiFi() {

  if (WiFi.status() == WL_CONNECTED) {

    if (!wifiWasConnected) {

      wifiWasConnected = true;

      Serial.println();
      Serial.println("[WIFI] Terhubung");

      Serial.print("[WIFI] IP ESP32: ");
      Serial.println(WiFi.localIP());
    }

    return;
  }

  if (wifiWasConnected) {

    wifiWasConnected = false;

    Serial.println("[WIFI] Koneksi terputus");
  }

  unsigned long now = millis();

  if (now - lastWiFiAttempt >= WIFI_RETRY_INTERVAL) {

    lastWiFiAttempt = now;

    Serial.println(
      "[WIFI] Mencoba menghubungkan kembali..."
    );

    WiFi.reconnect();
  }
}

// ==================================================
// MQTT CONNECTION
// ==================================================
void maintainMQTT() {

  if (WiFi.status() != WL_CONNECTED) {
    return;
  }

  if (mqtt.connected()) {
    mqtt.loop();
    return;
  }

  unsigned long now = millis();

  if (now - lastMQTTAttempt < MQTT_RETRY_INTERVAL) {
    return;
  }

  lastMQTTAttempt = now;

  Serial.println("[MQTT] Menghubungkan ke VPS...");

  String clientId =
    String(DEVICE_ID) + "_" +
    String((uint32_t)ESP.getEfuseMac(), HEX);

  bool connected;

  if (strlen(MQTT_USER) > 0) {

    connected = mqtt.connect(
      clientId.c_str(),
      MQTT_USER,
      MQTT_PASSWORD
    );

  } else {

    connected = mqtt.connect(clientId.c_str());
  }

  if (connected) {

    Serial.println("[MQTT] Terhubung ke VPS");

    Serial.print("[MQTT] Broker: ");
    Serial.println(MQTT_HOST);

    Serial.print("[MQTT] Topic: ");
    Serial.println(MQTT_TOPIC);

    // [BARU - REMOTE BOOT] Dengarkan perintah dari app/web.
    // Dipanggil setiap kali (re)connect karena sesi MQTT bersih.
    if (mqtt.subscribe(MQTT_COMMAND_TOPIC, 1)) {

      Serial.print("[MQTT] Mendengarkan perintah di: ");
      Serial.println(MQTT_COMMAND_TOPIC);

    } else {

      Serial.println("[MQTT] Gagal subscribe topik perintah");
    }

  } else {

    Serial.print("[MQTT] Koneksi gagal, state = ");
    Serial.println(mqtt.state());
  }
}

// ==================================================
// READ NPK 7-IN-1  (TIDAK DIUBAH)
// ==================================================
bool readNPK() {

  uint8_t result =
    npkNode.readHoldingRegisters(0x0000, 7);

  if (result != npkNode.ku8MBSuccess) {

    Serial.printf(
      "[NPK] Gagal dibaca. Modbus error: 0x%02X\n",
      result
    );

    npkDataReady = false;

    return false;
  }

  soilMoistureData =
    npkNode.getResponseBuffer(0) / 10.0;

  soilTemperatureData =
    toInt16(npkNode.getResponseBuffer(1)) / 10.0;

  conductivityData =
    npkNode.getResponseBuffer(2);

  soilPHData =
    npkNode.getResponseBuffer(3) / 10.0;

  nitrogenData =
    npkNode.getResponseBuffer(4);

  phosphorusData =
    npkNode.getResponseBuffer(5);

  potassiumData =
    npkNode.getResponseBuffer(6);

  npkDataReady = true;

  Serial.println();
  Serial.println("========== NPK 7-in-1 ==========");

  Serial.printf(
    "Suhu tanah       : %.1f C\n",
    soilTemperatureData
  );

  Serial.printf(
    "Kelembapan tanah : %.1f %%RH\n",
    soilMoistureData
  );

  Serial.printf(
    "Konduktivitas EC : %u\n",
    conductivityData
  );

  Serial.printf("pH tanah         : %.1f\n", soilPHData);
  Serial.printf("Nitrogen (N)     : %u\n", nitrogenData);
  Serial.printf("Fosfor (P)       : %u\n", phosphorusData);
  Serial.printf("Kalium (K)       : %u\n", potassiumData);

  return true;
}

// ==================================================
// READ CWT-TH02S  (TIDAK DIUBAH)
// ==================================================
bool readCWT() {

  uint8_t result =
    cwtNode.readHoldingRegisters(0x0000, 2);

  if (result != cwtNode.ku8MBSuccess) {

    Serial.printf(
      "[CWT] Gagal dibaca. Modbus error: 0x%02X\n",
      result
    );

    cwtDataReady = false;

    return false;
  }

  airHumidityData =
    cwtNode.getResponseBuffer(0) / 10.0;

  airTemperatureData =
    toInt16(cwtNode.getResponseBuffer(1)) / 10.0;

  cwtDataReady = true;

  Serial.println();
  Serial.println("========== CWT-TH02S ==========");

  Serial.printf(
    "Suhu udara       : %.1f C\n",
    airTemperatureData
  );

  Serial.printf(
    "Kelembapan udara : %.1f %%RH\n",
    airHumidityData
  );

  return true;
}

// ==================================================
// SENSOR UPDATE  (TIDAK DIUBAH)
// ==================================================
void updateSensorData() {

  npkDataReady = false;
  cwtDataReady = false;
  sampleReady = false;

  Serial.println();
  Serial.println("========== SENSOR READ ==========");

  bool npkOK = readNPK();

  smartDelay(300);

  bool cwtOK = readCWT();

  if (npkOK && cwtOK) {

    sampleReady = true;

    Serial.println(
      "[SENSOR] Kedua sensor berhasil dibaca"
    );

    Serial.println(
      "[SENSOR] Data siap digunakan"
    );

  } else {

    Serial.println(
      "[SENSOR] Pembacaan belum lengkap"
    );

    Serial.println(
      "[SENSOR] Publish menunggu data valid"
    );
  }

  Serial.println("=================================");
}

// ==================================================
// [BARU] VALIDASI DATA
// Data TIDAK dibuang dan nilainya TIDAK diubah, hanya diberi label.
// Backend / analisis yang memutuskan data dipakai atau tidak.
// ==================================================
const char* validateSensorData() {

  bool outOfRange =
    soilMoistureData < 0 || soilMoistureData > 100 ||
    soilTemperatureData < -20 || soilTemperatureData > 80 ||
    soilPHData < 3 || soilPHData > 9 ||
    conductivityData > 20000 ||
    nitrogenData > 1999 ||
    phosphorusData > 1999 ||
    potassiumData > 1999 ||
    airHumidityData < 0 || airHumidityData > 100 ||
    airTemperatureData < -20 || airTemperatureData > 80;

  if (outOfRange) {
    return "invalid_range";
  }

  // EC = 0 dan N, P, K = 0 bersamaan -> probe kemungkinan
  // tidak menancap / tidak kontak dengan tanah
  if (
    conductivityData == 0 &&
    nitrogenData == 0 &&
    phosphorusData == 0 &&
    potassiumData == 0
  ) {
    return "invalid_no_contact";
  }

  return "valid";
}

// ==================================================
// [BARU] CEK NILAI 0
// Mengisi 'out' dengan daftar parameter yang bernilai 0.
// Return true jika ada minimal satu parameter bernilai 0.
// ==================================================
bool findZeroParams(char* out, size_t size) {

  struct Param {
    const char* name;
    float value;
  };

  Param params[] = {
    {"soil_temperature", soilTemperatureData},
    {"soil_moisture",    soilMoistureData},
    {"soil_ec",          (float)conductivityData},
    {"soil_ph",          soilPHData},
    {"nitrogen",         (float)nitrogenData},
    {"phosphorus",       (float)phosphorusData},
    {"potassium",        (float)potassiumData},
    {"air_temperature",  airTemperatureData},
    {"air_humidity",     airHumidityData}
  };

  out[0] = '\0';
  bool found = false;

  for (uint8_t i = 0; i < sizeof(params) / sizeof(params[0]); i++) {

    if (params[i].value == 0) {

      if (found) strlcat(out, ", ", size);
      strlcat(out, params[i].name, size);
      found = true;
    }
  }

  return found;
}

// ==================================================
// [BARU] AMBIL SAMPEL BARU + BUAT SNAPSHOT PAYLOAD
// Dipanggil sekali saat tombol BOOT ditekan.
// ==================================================
bool captureSample() {

  // 1. Baca sensor ULANG (bukan pakai hasil baca lama)
  bool ok = false;

  for (uint8_t attempt = 1; attempt <= SENSOR_READ_RETRY; attempt++) {

    updateSensorData();

    if (sampleReady && npkDataReady && cwtDataReady) {
      ok = true;
      break;
    }

    Serial.printf(
      "[SAMPEL] Percobaan baca %u/%u gagal\n",
      attempt,
      SENSOR_READ_RETRY
    );

    smartDelay(500);
  }

  if (!ok) {

    Serial.println(
      "[SAMPEL] GAGAL: sensor tidak terbaca, TIDAK ada data dikirim"
    );

    Serial.println(
      "[SAMPEL] Cek kabel RS485 lalu tekan tombol BOOT lagi"
    );

    return false;
  }

  // ==================================================
  // [BARU] TOLAK DATA JIKA ADA PARAMETER BERNILAI 0
  // Sensor dibaca ulang sampai SENSOR_READ_RETRY kali.
  // Jika masih ada nilai 0, data TIDAK dikirim dan
  // sample_id TIDAK terpakai.
  // ==================================================
  char zeroList[160];
  uint8_t zeroTry = 1;

  while (findZeroParams(zeroList, sizeof(zeroList))) {

    Serial.printf(
      "[SAMPEL] Percobaan %u/%u: ada nilai 0 -> %s\n",
      zeroTry,
      SENSOR_READ_RETRY,
      zeroList
    );

    if (zeroTry >= SENSOR_READ_RETRY) {

      Serial.printf(
        "[SAMPEL] DITOLAK: nilai 0 pada %s\n",
        zeroList
      );

      Serial.println(
        "[SAMPEL] Data TIDAK dikirim. Tancapkan probe lebih dalam, "
        "tunggu 10-20 detik, lalu tekan BOOT lagi"
      );

      return false;
    }

    zeroTry++;

    smartDelay(1000);

    updateSensorData();

    if (!(sampleReady && npkDataReady && cwtDataReady)) {

      Serial.println(
        "[SAMPEL] GAGAL: sensor tidak terbaca saat baca ulang, TIDAK ada data dikirim"
      );

      return false;
    }
  }

  // 2. Ambil jam TEPAT setelah sensor dibaca
  time_t epoch = 0;
  uint8_t src = TS_NONE;

  bool timeOK = getCurrentTime(epoch, src);

  char timestampText[40];
  char epochText[24];

  if (timeOK) {

    char iso[32];

    formatISO8601(epoch, iso, sizeof(iso));

    snprintf(timestampText, sizeof(timestampText), "\"%s\"", iso);
    snprintf(epochText, sizeof(epochText), "%lld", (long long)epoch);

  } else {

    // Jam belum sinkron: kirim null, JANGAN mengarang waktu
    snprintf(timestampText, sizeof(timestampText), "null");
    snprintf(epochText, sizeof(epochText), "null");
  }

  // 3. GPS (tetap opsional, sama seperti kode awal)
  updateGPS();

  char altitudeText[24];
  char latitudeText[24];
  char longitudeText[24];

  formatGPSText(
    altitudeText,
    latitudeText,
    longitudeText,
    sizeof(altitudeText)
  );

  pendingGpsReady = gpsDataReady;

  uint32_t satelit =
    gps.satellites.isValid()
    ? gps.satellites.value()
    : 0;

  // 4. Status validasi
  const char* dataStatus = validateSensorData();

  // 5. sample_id baru, langsung disimpan ke flash
  uint32_t newSampleId = sampleId + 1;

  // PAYLOAD FLAT JSON: SEMUA PARAMETER SEJAJAR
  // (field lama tetap sama, field baru ditambahkan di belakang)
  int length = snprintf(
    pendingPayload,
    sizeof(pendingPayload),

    "{"
      "\"device_id\":\"%s\","
      "\"sample_id\":%lu,"
      "\"soil_temperature\":%.1f,"
      "\"soil_moisture\":%.1f,"
      "\"soil_ec\":%u,"
      "\"soil_ph\":%.1f,"
      "\"nitrogen\":%u,"
      "\"phosphorus\":%u,"
      "\"potassium\":%u,"
      "\"air_temperature\":%.1f,"
      "\"air_humidity\":%.1f,"
      "\"altitude\":%s,"
      "\"latitude\":%s,"
      "\"longitude\":%s,"
      "\"timestamp\":%s,"
      "\"epoch\":%s,"
      "\"time_source\":\"%s\","
      "\"data_status\":\"%s\","
      "\"gps_satellites\":%lu,"
      "\"boot_count\":%lu"
    "}",

    DEVICE_ID,
    (unsigned long)newSampleId,

    soilTemperatureData,
    soilMoistureData,
    (unsigned int)conductivityData,
    soilPHData,
    (unsigned int)nitrogenData,
    (unsigned int)phosphorusData,
    (unsigned int)potassiumData,

    airTemperatureData,
    airHumidityData,

    altitudeText,
    latitudeText,
    longitudeText,

    timestampText,
    epochText,
    timeSourceText(src),
    dataStatus,
    (unsigned long)satelit,
    (unsigned long)bootCount
  );

  // VALIDASI PANJANG PAYLOAD
  if (length < 0 || length >= (int)sizeof(pendingPayload)) {

    Serial.println(
      "[MQTT] GAGAL: ukuran payload melebihi buffer"
    );

    return false;
  }

  // Payload valid -> sample_id resmi dipakai & disimpan
  sampleId = newSampleId;
  prefs.putUInt("sample_id", sampleId);

  Serial.println();
  Serial.printf(
    "[SAMPEL] sample_id %lu siap dikirim\n",
    (unsigned long)sampleId
  );

  Serial.printf(
    "[SAMPEL] Waktu ukur : %s (sumber: %s)\n",
    timeOK ? timestampText : "BELUM TERSINKRON",
    timeSourceText(src)
  );

  Serial.printf(
    "[SAMPEL] Status data: %s\n",
    dataStatus
  );

  if (strcmp(dataStatus, "invalid_no_contact") == 0) {

    Serial.println(
      "[PERINGATAN] EC & NPK = 0 -> probe kemungkinan tidak menancap"
    );

    Serial.println(
      "[PERINGATAN] Data tetap dikirim tapi DITANDAI tidak valid"
    );
  }

  if (!timeOK) {

    Serial.println(
      "[PERINGATAN] Jam belum sinkron, timestamp dikirim null"
    );
  }

  return true;
}

// ==================================================
// MQTT PUBLISH - FLAT JSON
// [DIPERBAIKI] Mengirim snapshot payload (pendingPayload),
// bukan membaca ulang variabel global yang bisa sudah tertimpa.
// ==================================================
bool publishSensorData() {

  if (!mqtt.connected()) {

    Serial.println("[MQTT] VPS belum terhubung");

    return false;
  }

  Serial.println();
  Serial.println("======================================");
  Serial.println("[MQTT] PUBLISH DATA SENSOR LENGKAP");
  Serial.println("======================================");

  Serial.print("[MQTT] Topic: ");
  Serial.println(MQTT_TOPIC);

  Serial.println("[MQTT] Flat JSON Payload:");

  Serial.println(pendingPayload);

  // SATU KALI PUBLISH KE SATU TOPIC
  bool success = mqtt.publish(
    MQTT_TOPIC,
    pendingPayload
  );

  if (success) {

    Serial.println();
    Serial.println(
      "[MQTT] BERHASIL: seluruh data dikirim"
    );

    Serial.printf(
      "[MQTT] Sample ID: %lu\n",
      (unsigned long)sampleId
    );

    if (pendingGpsReady) {

      Serial.println(
        "[GPS] Koordinat GPS valid ikut dikirim"
      );

    } else {

      Serial.println(
        "[GPS] Tidak ada fix, GPS dikirim sebagai null"
      );
    }

  } else {

    Serial.println(
      "[MQTT] GAGAL mengirim payload, akan dikirim ulang (payload SAMA)"
    );
  }

  Serial.println("======================================");

  return success;
}

// ==================================================
// DETEKSI TOMBOL BOOT
// [DIPERBAIKI] 1 tekan = 1 sampel.
// Setelah tekan diterima, tombol wajib dilepas (HIGH stabil)
// dan menunggu BUTTON_LOCKOUT_MS sebelum tekan berikutnya dihitung.
// Ini mencegah 1 tekan terbaca 2x (data dobel 0,3-0,7 detik).
// ==================================================
void handleBootButton() {

  unsigned long now = millis();

  // Menunggu tombol dilepas setelah tekan sebelumnya
  if (!buttonArmed) {

    bool pinHigh =
      digitalRead(BOOT_BUTTON_PIN) == HIGH;

    if (pinHigh) {

      if (buttonHighSince == 0) {
        buttonHighSince = now;
      }

      if (
        now - buttonHighSince >= BUTTON_DEBOUNCE_MS &&
        now - lastButtonPress >= BUTTON_LOCKOUT_MS
      ) {
        buttonArmed = true;
      }

    } else {

      buttonHighSince = 0;
    }

    // Buang interrupt pantulan tombol selama belum siap
    noInterrupts();
    buttonInterrupt = false;
    interrupts();

    return;
  }

  noInterrupts();

  bool pressed = buttonInterrupt;

  buttonInterrupt = false;

  interrupts();

  if (!pressed) {
    return;
  }

  lastButtonPress = now;
  hasPressedButton = true;

  buttonArmed = false;
  buttonHighSince = 0;

  Serial.println();
  Serial.println("[BUTTON] Tombol BOOT ditekan");

  // Jika data sebelumnya belum terkirim, jangan buat data baru
  if (publishPending) {

    Serial.printf(
      "[BUTTON] Diabaikan: sample_id %lu belum terkirim\n",
      (unsigned long)sampleId
    );

    return;
  }

  // Baca sensor baru + catat waktu + buat snapshot
  if (captureSample()) {

    publishPending = true;
    publishAttempts = 0;

    Serial.printf(
      "[BUTTON] Permintaan publish diterima (sample_id %lu)\n",
      (unsigned long)sampleId
    );
  }
}

// ==================================================
// PENDING PUBLISH
// [DIPERBAIKI] Mengirim snapshot, dengan jeda kirim ulang jika gagal
// ==================================================
void handlePendingPublish() {

  if (!publishPending) {
    return;
  }

  static unsigned long lastWait = 0;

  bool showWait =
    (millis() - lastWait >= 3000);

  if (!mqtt.connected()) {

    if (showWait) {

      lastWait = millis();

      Serial.printf(
        "[PUBLISH] Menunggu koneksi MQTT (sample_id %lu disimpan)\n",
        (unsigned long)sampleId
      );
    }

    return;
  }

  unsigned long now = millis();

  if (
    publishAttempts > 0 &&
    now - lastPublishAttempt < PUBLISH_RETRY_INTERVAL
  ) {
    return;
  }

  lastPublishAttempt = now;
  publishAttempts++;

  if (publishSensorData()) {

    publishPending = false;

    Serial.println(
      "[SYSTEM] Permintaan publish selesai"
    );
  }
}

// ==================================================
// [BARU - REMOTE BOOT] PENERIMA PESAN MQTT
// Dipanggil otomatis oleh mqtt.loop() saat ada pesan masuk.
// Di sini HANYA memasang tanda; pembacaan sensor dilakukan di
// handleRemoteCapture() agar koneksi MQTT tidak tertahan.
// ==================================================
void onMqttMessage(
  char* topic,
  byte* payload,
  unsigned int length
) {

  if (strcmp(topic, MQTT_COMMAND_TOPIC) != 0) {
    return;
  }

  String msg;
  msg.reserve(length);

  for (unsigned int i = 0; i < length; i++) {
    msg += (char)payload[i];
  }

  // [BARU - LIVE] App sedang dibuka: percepat pembacaan sensor
  if (msg.indexOf("\"live\"") >= 0) {
    liveRequested = true;
    return;
  }

  if (msg.indexOf("\"capture\"") < 0) {

    Serial.print("[MQTT] Perintah tidak dikenal: ");
    Serial.println(msg);

    return;
  }

  // Ambil request_id (jika ada) untuk ditampilkan di Serial
  remoteRequestId[0] = '\0';

  int keyPos = msg.indexOf("\"request_id\"");

  if (keyPos >= 0) {

    int start = msg.indexOf('"', msg.indexOf(':', keyPos) + 1);
    int end = (start >= 0) ? msg.indexOf('"', start + 1) : -1;

    if (start >= 0 && end > start) {
      msg.substring(start + 1, end).toCharArray(
        remoteRequestId,
        sizeof(remoteRequestId)
      );
    }
  }

  remoteCaptureRequested = true;
}

// ==================================================
// [BARU - REMOTE BOOT] PROSES PERINTAH CAPTURE
// Alurnya SAMA PERSIS dengan tombol BOOT fisik:
// captureSample() -> publishPending -> handlePendingPublish()
// ==================================================
void handleRemoteCapture() {

  if (!remoteCaptureRequested) {
    return;
  }

  remoteCaptureRequested = false;

  unsigned long now = millis();

  Serial.println();
  Serial.printf(
    "[REMOTE] Perintah capture dari app/web diterima (request_id: %s)\n",
    remoteRequestId[0] ? remoteRequestId : "-"
  );

  // Anti data dobel jika tombol app ditekan berkali-kali
  if (
    lastRemoteCapture != 0 &&
    now - lastRemoteCapture < REMOTE_CAPTURE_LOCKOUT_MS
  ) {

    Serial.println(
      "[REMOTE] Diabaikan: terlalu cepat dari perintah sebelumnya"
    );

    return;
  }

  lastRemoteCapture = now;

  // Jika data sebelumnya belum terkirim, jangan buat data baru
  if (publishPending) {

    Serial.printf(
      "[REMOTE] Diabaikan: sample_id %lu belum terkirim\n",
      (unsigned long)sampleId
    );

    return;
  }

  // Baca sensor baru + catat waktu + buat snapshot
  if (captureSample()) {

    publishPending = true;
    publishAttempts = 0;

    Serial.printf(
      "[REMOTE] Permintaan publish diterima (sample_id %lu)\n",
      (unsigned long)sampleId
    );
  }
}

// ==================================================
// [BARU - LIVE] ATUR MODE LIVE
// Aktif saat ada perintah "live" dari app, mati sendiri setelah
// LIVE_MODE_DURATION_MS tanpa perintah baru (app sudah ditutup).
// ==================================================
void handleLiveMode() {

  unsigned long now = millis();

  if (liveRequested) {

    liveRequested = false;
    liveModeSince = now;

    if (!liveMode) {

      liveMode = true;

      Serial.println(
        "[LIVE] App terbuka: sensor dibaca tiap 2 detik"
      );
    }
  }

  if (liveMode && now - liveModeSince >= LIVE_MODE_DURATION_MS) {

    liveMode = false;

    Serial.println(
      "[LIVE] Tidak ada app terbuka: kembali baca tiap 10 detik"
    );
  }
}

// ==================================================
// [BARU - LIVE] KIRIM DATA REAL-TIME
// Dipanggil setelah setiap pembacaan sensor berkala.
// Tanpa sample_id: data ini hanya untuk tampilan, bukan untuk disimpan.
// npk_ok / cwt_ok = false berarti sensor gagal dibaca (nilai lama).
// ==================================================
void publishLiveData() {

  if (!mqtt.connected()) {
    return;
  }

  char gpsPart[128];

  if (gpsDataReady) {

    snprintf(
      gpsPart,
      sizeof(gpsPart),
      "\"latitude\":%.8f,\"longitude\":%.8f,\"altitude\":%.2f",
      gpsLatitude,
      gpsLongitude,
      gpsAltitude
    );

  } else {

    strlcpy(
      gpsPart,
      "\"latitude\":null,\"longitude\":null,\"altitude\":null",
      sizeof(gpsPart)
    );
  }

  char livePayload[512];

  snprintf(
    livePayload,
    sizeof(livePayload),
    "{\"device_id\":\"%s\","
    "\"soil_temperature\":%.1f,\"soil_moisture\":%.1f,"
    "\"soil_ec\":%u,\"soil_ph\":%.1f,"
    "\"nitrogen\":%u,\"phosphorus\":%u,\"potassium\":%u,"
    "\"air_temperature\":%.1f,\"air_humidity\":%.1f,"
    "%s,"
    "\"npk_ok\":%s,\"cwt_ok\":%s,"
    "\"data_status\":\"%s\","
    "\"live_mode\":%s,\"uptime_ms\":%lu}",
    DEVICE_ID,
    soilTemperatureData, soilMoistureData,
    (unsigned int)conductivityData, soilPHData,
    (unsigned int)nitrogenData, (unsigned int)phosphorusData, (unsigned int)potassiumData,
    airTemperatureData, airHumidityData,
    gpsPart,
    npkDataReady ? "true" : "false",
    cwtDataReady ? "true" : "false",
    validateSensorData(),
    liveMode ? "true" : "false",
    (unsigned long)millis()
  );

  if (!mqtt.publish(MQTT_LIVE_TOPIC, livePayload)) {
    Serial.println("[LIVE] Gagal mengirim data live");
  }
}

// ==================================================
// SETUP
// ==================================================
void setup() {

  Serial.begin(115200);

  delay(1000);

  Serial.println();
  Serial.println("=================================");
  Serial.println("       SMARTIC AGRO V2");
  Serial.println("          ESP32-S3");
  Serial.println("=================================");

  // [BARU] NVS: lanjutkan sample_id & hitung boot
  prefs.begin("smartic", false);

  sampleId = prefs.getUInt("sample_id", SAMPLE_ID_START - 1);

  bootCount = prefs.getUInt("boot_count", 0) + 1;
  prefs.putUInt("boot_count", bootCount);

  Serial.printf(
    "[NVS] boot_count: %lu | sample_id berikutnya: %lu\n",
    (unsigned long)bootCount,
    (unsigned long)(sampleId + 1)
  );

  // GPS
  Serial.println("[GPS] Menginisialisasi UART GPS...");

  detectGPSBaud();

  // TOMBOL BOOT
  pinMode(BOOT_BUTTON_PIN, INPUT_PULLUP);

  attachInterrupt(
    digitalPinToInterrupt(BOOT_BUTTON_PIN),
    onBootPressed,
    FALLING
  );

  // RS485
  pinMode(RS485_RTS_PIN, OUTPUT);

  digitalWrite(RS485_RTS_PIN, LOW);

  RS485Serial.begin(
    MODBUS_BAUD,
    SERIAL_8N1,
    RS485_RX_PIN,
    RS485_TX_PIN
  );

  // SENSOR NPK
  npkNode.begin(
    NPK_SLAVE_ID,
    RS485Serial
  );

  npkNode.preTransmission(preTransmission);
  npkNode.postTransmission(postTransmission);

  // SENSOR CWT
  cwtNode.begin(
    CWT_SLAVE_ID,
    RS485Serial
  );

  cwtNode.preTransmission(preTransmission);
  cwtNode.postTransmission(postTransmission);

  // MQTT VPS
  mqtt.setServer(
    MQTT_HOST,
    MQTT_PORT
  );

  mqtt.setBufferSize(1024);
  mqtt.setSocketTimeout(2);

  // [BARU - REMOTE BOOT] Penerima perintah dari app/web + keep-alive
  mqtt.setCallback(onMqttMessage);
  mqtt.setKeepAlive(MQTT_KEEPALIVE_SEC);

  // WIFI
  WiFi.mode(WIFI_STA);

  WiFi.setAutoReconnect(true);

  WiFi.begin(
    WIFI_SSID,
    WIFI_PASSWORD
  );

  // [BARU] WAKTU: NTP otomatis berjalan begitu WiFi tersambung
  sntp_set_time_sync_notification_cb(onNtpSynced);

  configTzTime(
    TZ_INFO,
    NTP_SERVER_1,
    NTP_SERVER_2,
    NTP_SERVER_3
  );

  lastWiFiAttempt = millis();
  lastMQTTAttempt = millis();

  Serial.println(
    "[WIFI] Menghubungkan ke Wi-Fi..."
  );

  // [DIPERBAIKI] Sebelumnya tertulis IP salah (43.173.12.7)
  Serial.printf(
    "[MQTT] Server: %s:%u\n",
    MQTT_HOST,
    MQTT_PORT
  );

  Serial.printf(
    "[MQTT] Topic: %s\n",
    MQTT_TOPIC
  );

  Serial.println(
    "[SYSTEM] Pembacaan sensor setiap 10 detik"
  );

  Serial.println(
    "[SYSTEM] Publish saat tombol BOOT ditekan"
  );

  // [BARU - REMOTE BOOT]
  Serial.printf(
    "[SYSTEM] Publish juga bisa dari app/web (topik %s)\n",
    MQTT_COMMAND_TOPIC
  );

  // [BARU - LIVE]
  Serial.printf(
    "[SYSTEM] Data live untuk app dikirim ke %s (tidak disimpan)\n",
    MQTT_LIVE_TOPIC
  );

  Serial.println(
    "[SYSTEM] GPS bersifat opsional"
  );

  Serial.println(
    "[SYSTEM] Format payload: FLAT JSON"
  );

  Serial.println(
    "[SYSTEM] Semua parameter berada pada satu tingkat"
  );

  Serial.println(
    "[TIME] Sumber waktu: NTP (utama), GPS (cadangan), zona WIB"
  );
}

// ==================================================
// MAIN LOOP
// ==================================================
void loop() {

  maintainWiFi();

  maintainMQTT();

  // GPS tetap diperbarui jika tersedia
  updateGPS();

  // [BARU] Jam: cadangan GPS + status di Serial
  maintainGPSTime();
  printTimeStatus();

  // [BARU - LIVE] Mode live aktif/mati sesuai perintah dari app
  handleLiveMode();

  unsigned long now = millis();

  // PEMBACAAN SENSOR SETIAP 10 DETIK (untuk monitor Serial)
  // [BARU - LIVE] Tiap 2 detik saat app sedang dibuka
  unsigned long readInterval =
    liveMode ? LIVE_READ_INTERVAL : READ_INTERVAL;

  if (now - lastRead >= readInterval) {

    lastRead = now;

    updateSensorData();

    // [BARU - LIVE] Kirim hasil baca ke app (tidak disimpan ke DB)
    publishLiveData();
  }

  // DETEKSI TOMBOL BOOT
  handleBootButton();

  // [BARU - REMOTE BOOT] PERINTAH DARI APP/WEB
  handleRemoteCapture();

  // PROSES PUBLISH MQTT
  handlePendingPublish();

  delay(5);
}
