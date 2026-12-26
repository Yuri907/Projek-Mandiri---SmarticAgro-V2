/*
* ==============================================================================
* NAMA PROYEK    : Smartic Agro V2
* TANGGAL        : 15 Desember 2026
* INSTANSI       : Politeknik Negeri Lampung
* AUTHOR         : Yuri Elva
* DESKRIPSI      : Kode pembacaan sensor NPK-7in1 - sensor CWT - Modul GPS
* BOARD          : ESP32-S3 ModuBus
* PEMBARUAN      : [LAYAR DWIN] Semua nilai parameter ditampilkan ke layar
*                  DWIN DMG48270C043_03WTC lewat UART2 (protokol 5A A5).
* ==============================================================================
 */

#include <WiFi.h>
#include <PubSubClient.h>
#include <ModbusMaster.h>
#include <TinyGPSPlus.h>
#include <cstring>
#include "soc/gpio_sig_map.h"   // [LAYAR DWIN] untuk U0TXD_OUT_IDX

// [BARU] Library untuk waktu (NTP) dan penyimpanan sample_id di flash
#include <Preferences.h>
#include <time.h>
#include <sys/time.h>
#include "esp_sntp.h"

// ==================================================
// WIFI
// ==================================================
const char* WIFI_SSID = "SmarticAgro";
const char* WIFI_PASSWORD = "SmarticAgroV2";

// ==================================================
// MQTT VPS
// ==================================================
const char* MQTT_HOST = "43.173.30.155";   // VPS baru (akun sendiri)
const uint16_t MQTT_PORT = 1883;

const char* MQTT_USER = "esp32_node";
const char* MQTT_PASSWORD = "C8x8NDjYTkxaBIAbuZHdYHyO";

const char* MQTT_TOPIC = "smarticagro/v2/sensor";
const char* DEVICE_ID = "smartic_agro_01";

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
const unsigned long READ_INTERVAL = 10000;   // [LAYAR DWIN] 10 detik, supaya layar ikut ter-update
const unsigned long WIFI_RETRY_INTERVAL = 10000;
const unsigned long MQTT_RETRY_INTERVAL = 5000;
const unsigned long GPS_PRINT_INTERVAL = 5000;

// [MODE MONITORING] Interval kirim data otomatis ke server.
// Ubah angka ini sesuai kebutuhan (5000 = 5 detik, 60000 = 1 menit).
const unsigned long AUTO_PUBLISH_INTERVAL = 5000;

// [MODE MONITORING] Jeda awal setelah ESP32 menyala sebelum kirim pertama,
// memberi waktu WiFi, MQTT, jam NTP, dan GPS untuk siap.
const unsigned long FIRST_PUBLISH_DELAY = 30000;

// [BARU] Jeda kirim ulang jika publish MQTT gagal
const unsigned long PUBLISH_RETRY_INTERVAL = 3000;

// [BARU] Jumlah percobaan baca sensor setiap kali mengambil sampel
const uint8_t SENSOR_READ_RETRY = 3;

// [KONDISI 2] Batas jumlah parameter bernilai 0.
// Jika parameter bernilai 0 LEBIH DARI angka ini, payload TIDAK dikirim.
// 4 -> 0 s.d. 4 parameter nol masih dikirim, 5 atau lebih ditolak.
const uint8_t MAX_ZERO_PARAMS = 4;

// [KONDISI 1] Jeda tampilan pesan "menunggu GPS" di Serial
const unsigned long GPS_WAIT_PRINT_MS = 5000;

// Interval keep-alive MQTT (detik).
// Mengurangi putus koneksi "exceeded timeout" di broker.
const uint16_t MQTT_KEEPALIVE_SEC = 60;

unsigned long lastRead = 0;
unsigned long lastWiFiAttempt = 0;
unsigned long lastMQTTAttempt = 0;
unsigned long lastPublishAttempt = 0;   // [BARU]
unsigned long lastAutoCapture = 0;      // [MODE MONITORING]
bool firstCaptureDone = false;          // [MODE MONITORING]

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
// STATUS PENGIRIMAN
// ==================================================
bool publishPending = false;

uint32_t sampleId = 0;

// ==================================================
// [BARU] SNAPSHOT PAYLOAD
// Payload dibuat SEKALI saat sampel diambil, lalu dikirim apa adanya.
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
#define GPS_RX_PIN 6
#define GPS_TX_PIN 7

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
// [LAYAR DWIN] DMG48270C043_03WTC (UART2, level TTL 3.3V)
// Wiring : RX2 layar <- GPIO9 ESP32 | +5V & GND layar <- 5V & GND board
//          TX2 layar tidak perlu disambung (data hanya satu arah).
// Baud   : 115200 (sesuai pengaturan CFG layar)
//
// ESP32-S3 hanya punya 3 UART dan dua sudah terpakai (RS485 & GPS).
// Karena itu layar memakai UART0:
//  - Jika "USB CDC On Boot" = Enabled : Serial Monitor lewat USB,
//    UART0 (Serial0) bebas dan dipakai khusus untuk layar.
//  - Jika "USB CDC On Boot" = Disabled: jalur TX UART0 (Serial Monitor)
//    juga dikeluarkan ke GPIO9. Teks Serial Monitor diabaikan oleh layar
//    (layar hanya membaca paket berawalan 5A A5), sedangkan paket untuk
//    layar akan tampak sebagai beberapa karakter aneh di Serial Monitor.
// ==================================================
#define DWIN_TX_PIN 9
#define DWIN_BAUD   115200

#if ARDUINO_USB_CDC_ON_BOOT
  #define DWIN_OUT Serial0
#else
  #define DWIN_OUT Serial
#endif

// Seberapa sering layar diperbarui
const unsigned long DISPLAY_INTERVAL = 2000;
unsigned long lastDisplayUpdate = 0;

// Alamat VP (sama dengan pengaturan di DGUS)
#define VP_SUHU_TANAH   0x5000   // x10  (1 desimal)
#define VP_LEMBAP_TANAH 0x5001   // x10  (1 desimal)
#define VP_EC           0x5002   // uS/cm -> tampil mS/cm 3 desimal
#define VP_PH           0x5003   // x10  (1 desimal)
#define VP_NITROGEN     0x5004
#define VP_FOSFOR       0x5005
#define VP_KALIUM       0x5006
#define VP_SUHU_UDARA   0x5007   // x10  (1 desimal)
#define VP_LEMBAP_UDARA 0x5008   // x10  (1 desimal)
#define VP_ALTITUDE     0x5009   // meter
#define VP_LATITUDE     0x500C   // Long, x1.000.000 (6 desimal)
#define VP_LONGITUDE    0x500E   // Long, x1.000.000 (6 desimal)
#define VP_REK_NAMA_1   0x5100   // Text Display, 16 karakter
#define VP_REK_NAMA_2   0x5110
#define VP_REK_NAMA_3   0x5120
#define VP_REK_PERSEN_1 0x5010
#define VP_REK_PERSEN_2 0x5011
#define VP_REK_PERSEN_3 0x5012

void dwinBegin() {
#if ARDUINO_USB_CDC_ON_BOOT
  Serial0.begin(DWIN_BAUD, SERIAL_8N1, -1, DWIN_TX_PIN);
  Serial.println("[DWIN] Layar memakai UART0 (Serial0), TX = GPIO9");
#else
  pinMode(DWIN_TX_PIN, OUTPUT);
  pinMatrixOutAttach(DWIN_TX_PIN, U0TXD_OUT_IDX, false, false);
  Serial.println("[DWIN] Layar memakai jalur TX Serial (UART0) di GPIO9");
#endif
}

void dwinWriteInt(uint16_t vp, int16_t value) {
  uint16_t u = (uint16_t)value;
  uint8_t frame[8] = {
    0x5A, 0xA5, 0x05, 0x82,
    (uint8_t)(vp >> 8), (uint8_t)vp,
    (uint8_t)(u >> 8), (uint8_t)u
  };
  DWIN_OUT.write(frame, sizeof(frame));
}

void dwinWriteLong(uint16_t vp, int32_t value) {
  uint32_t u = (uint32_t)value;
  uint8_t frame[10] = {
    0x5A, 0xA5, 0x07, 0x82,
    (uint8_t)(vp >> 8), (uint8_t)vp,
    (uint8_t)(u >> 24), (uint8_t)(u >> 16), (uint8_t)(u >> 8), (uint8_t)u
  };
  DWIN_OUT.write(frame, sizeof(frame));
}

// Teks ASCII untuk Text Display (panjang 16, sisa diisi spasi, ditutup FF FF)
void dwinWriteText(uint16_t vp, const char* text) {
  const uint8_t LEN = 16;
  uint8_t frame[6 + LEN + 2];
  frame[0] = 0x5A; frame[1] = 0xA5;
  frame[2] = 3 + LEN + 2;
  frame[3] = 0x82;
  frame[4] = vp >> 8; frame[5] = vp & 0xFF;
  size_t n = strlen(text);
  for (uint8_t i = 0; i < LEN; i++) {
    frame[6 + i] = (i < n) ? (uint8_t)text[i] : ' ';
  }
  frame[6 + LEN] = 0xFF;
  frame[7 + LEN] = 0xFF;
  DWIN_OUT.write(frame, sizeof(frame));
}

// Untuk dipakai nanti saat model rekomendasi tanaman sudah ada.
// Contoh: dwinShowRecommendation(1, "Jagung", 92);
void dwinShowRecommendation(uint8_t rank, const char* name, uint16_t percent) {
  if (rank == 1) { dwinWriteText(VP_REK_NAMA_1, name); dwinWriteInt(VP_REK_PERSEN_1, percent); }
  if (rank == 2) { dwinWriteText(VP_REK_NAMA_2, name); dwinWriteInt(VP_REK_PERSEN_2, percent); }
  if (rank == 3) { dwinWriteText(VP_REK_NAMA_3, name); dwinWriteInt(VP_REK_PERSEN_3, percent); }
}

// Kirim nilai terakhir semua parameter ke layar
void updateDisplay() {

  // NPK 7-in-1
  dwinWriteInt(VP_SUHU_TANAH,   (int16_t)lroundf(soilTemperatureData * 10.0f));
  dwinWriteInt(VP_LEMBAP_TANAH, (int16_t)lroundf(soilMoistureData * 10.0f));
  dwinWriteInt(VP_EC,           (int16_t)conductivityData);
  dwinWriteInt(VP_PH,           (int16_t)lroundf(soilPHData * 10.0f));
  dwinWriteInt(VP_NITROGEN,     (int16_t)nitrogenData);
  dwinWriteInt(VP_FOSFOR,       (int16_t)phosphorusData);
  dwinWriteInt(VP_KALIUM,       (int16_t)potassiumData);

  // CWT-TH02S
  dwinWriteInt(VP_SUHU_UDARA,   (int16_t)lroundf(airTemperatureData * 10.0f));
  dwinWriteInt(VP_LEMBAP_UDARA, (int16_t)lroundf(airHumidityData * 10.0f));

  // GPS (0 jika belum FIX)
  if (gpsDataReady) {
    dwinWriteInt(VP_ALTITUDE,   (int16_t)lround(gpsAltitude));
    dwinWriteLong(VP_LATITUDE,  (int32_t)llround(gpsLatitude * 1000000.0));
    dwinWriteLong(VP_LONGITUDE, (int32_t)llround(gpsLongitude * 1000000.0));
  } else {
    dwinWriteInt(VP_ALTITUDE, 0);
    dwinWriteLong(VP_LATITUDE, 0);
    dwinWriteLong(VP_LONGITUDE, 0);
  }

  DWIN_OUT.flush();
}

void handleDisplay() {
  unsigned long now = millis();
  if (now - lastDisplayUpdate < DISPLAY_INTERVAL) return;
  lastDisplayUpdate = now;
  updateDisplay();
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

  gpsBaudActive = 9600;   // [DIPERBAIKI] baud bawaan NEO-6M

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
// [KONDISI 2] HITUNG NILAI 0
// Mengisi 'out' dengan daftar parameter yang bernilai 0.
// Return JUMLAH parameter yang bernilai 0.
// ==================================================
uint8_t countZeroParams(char* out, size_t size) {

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
  uint8_t count = 0;

  for (uint8_t i = 0; i < sizeof(params) / sizeof(params[0]); i++) {

    if (params[i].value == 0) {

      if (count > 0) strlcat(out, ", ", size);
      strlcat(out, params[i].name, size);
      count++;
    }
  }

  return count;
}

// ==================================================
// [BARU] AMBIL SAMPEL BARU + BUAT SNAPSHOT PAYLOAD
// [MODE MONITORING] Dipanggil otomatis setiap AUTO_PUBLISH_INTERVAL.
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
      "[SAMPEL] Cek kabel RS485, dicoba lagi pada jadwal berikutnya"
    );

    return false;
  }

  // ==================================================
  // [KONDISI 2] TOLAK DATA JIKA NILAI 0 LEBIH DARI MAX_ZERO_PARAMS
  // Sensor dibaca ulang sampai SENSOR_READ_RETRY kali.
  // Jika jumlah nilai 0 masih > MAX_ZERO_PARAMS, payload TIDAK
  // dikirim dan sample_id TIDAK terpakai.
  // ==================================================
  char zeroList[160];
  uint8_t zeroTry = 1;
  uint8_t zeroCount = countZeroParams(zeroList, sizeof(zeroList));

  while (zeroCount > MAX_ZERO_PARAMS) {

    Serial.printf(
      "[SAMPEL] Percobaan %u/%u: %u parameter bernilai 0 (maks %u) -> %s\n",
      zeroTry,
      SENSOR_READ_RETRY,
      zeroCount,
      MAX_ZERO_PARAMS,
      zeroList
    );

    if (zeroTry >= SENSOR_READ_RETRY) {

      Serial.printf(
        "[SAMPEL] DITOLAK: %u parameter bernilai 0 -> %s\n",
        zeroCount,
        zeroList
      );

      Serial.println(
        "[SAMPEL] Payload TIDAK dikirim. Cek probe, "
        "dicoba lagi pada jadwal berikutnya"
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

    zeroCount = countZeroParams(zeroList, sizeof(zeroList));
  }

  if (zeroCount > 0) {

    Serial.printf(
      "[SAMPEL] %u parameter bernilai 0 (masih <= %u), payload tetap dikirim -> %s\n",
      zeroCount,
      MAX_ZERO_PARAMS,
      zeroList
    );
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
// [MODE MONITORING] AMBIL SAMPEL OTOMATIS
// Menggantikan tombol BOOT. Setiap AUTO_PUBLISH_INTERVAL,
// ESP32 membaca sensor + membuat snapshot payload, lalu
// handlePendingPublish() mengirimnya ke server.
// ==================================================
void handleAutoCapture() {

  unsigned long now = millis();

  // Kirim pertama setelah FIRST_PUBLISH_DELAY sejak menyala
  if (!firstCaptureDone) {

    if (now < FIRST_PUBLISH_DELAY) {
      return;
    }

  } else if (now - lastAutoCapture < AUTO_PUBLISH_INTERVAL) {

    return;
  }

  // ==================================================
  // [KONDISI 1] TUNGGU GPS FIX
  // Sampel baru diambil jika GPS sudah mendapat satelit dan
  // latitude, longitude, altitude bernilai valid.
  // ==================================================
  updateGPS();

  if (!gpsDataReady) {

    static unsigned long lastGpsWaitPrint = 0;

    if (now - lastGpsWaitPrint >= GPS_WAIT_PRINT_MS) {

      lastGpsWaitPrint = now;

      uint32_t sat =
        gps.satellites.isValid()
        ? gps.satellites.value()
        : 0;

      Serial.printf(
        "[KONDISI 1] Menunggu GPS FIX (lat/lon/alt) | Sat: %lu | sampel belum diambil\n",
        (unsigned long)sat
      );
    }

    return;
  }

  lastAutoCapture = now;
  firstCaptureDone = true;

  Serial.println();
  Serial.println("[KONDISI 1] GPS FIX OK -> lanjut ke pengambilan sampel");
  Serial.println("[AUTO] Waktunya mengambil sampel otomatis");

  // Jika data sebelumnya belum terkirim, jangan buat data baru
  if (publishPending) {

    Serial.printf(
      "[AUTO] Dilewati: sample_id %lu belum terkirim\n",
      (unsigned long)sampleId
    );

    return;
  }

  // Baca sensor baru + catat waktu + buat snapshot
  if (captureSample()) {

    publishPending = true;
    publishAttempts = 0;

    Serial.printf(
      "[AUTO] Sampel siap dikirim (sample_id %lu)\n",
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

  // [LAYAR DWIN] Siapkan jalur ke layar
  dwinBegin();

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

  // Keep-alive MQTT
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

  // [MODE MONITORING]
  Serial.printf(
    "[SYSTEM] MODE MONITORING: kirim otomatis setiap %lu detik\n",
    AUTO_PUBLISH_INTERVAL / 1000
  );

  Serial.println(
    "[SYSTEM] Kondisi 1: sampel diambil hanya jika GPS sudah FIX"
  );

  Serial.printf(
    "[SYSTEM] Kondisi 2: payload ditolak jika nilai 0 lebih dari %u parameter\n",
    MAX_ZERO_PARAMS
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

  unsigned long now = millis();

  // PEMBACAAN SENSOR SETIAP 60 DETIK (hanya untuk monitor Serial)
  if (now - lastRead >= READ_INTERVAL) {

    lastRead = now;

    updateSensorData();
  }

  // [MODE MONITORING] AMBIL SAMPEL OTOMATIS
  handleAutoCapture();

  // PROSES PUBLISH MQTT
  handlePendingPublish();

  // [LAYAR DWIN] Tampilkan nilai terbaru ke layar
  handleDisplay();

  delay(5);
}