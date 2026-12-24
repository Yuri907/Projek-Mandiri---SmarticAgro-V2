/*
  CARI BAUD LAYAR DWIN, VERSI LENGKAP
  Tidak membutuhkan sensor, WiFi, atau internet.

  Menyapu semua kecepatan dari sekitar 3.100 sampai 920.000 baud (beda 4% tiap langkah),
  dengan sinyal dibalik (karena layar RS232), tanpa CRC lalu dengan CRC.
  Satu putaran sekitar 2 menit.

  Yang dilihat di LAYAR:
    - Halaman berpindah sendiri  -> layar sudah menerima data
    - Nitrogen berubah dari 0    -> catat angkanya, itu nomor kecepatan yang cocok

  Sambungan: oranye (RX layar) ke pin 9. Kuning (TX layar) JANGAN disambung.
*/

#include <math.h>

#define DWIN_TX_PIN   9
#define LANGKAH_BAWAH 92      // langkah di bawah 115200
#define LANGKAH_ATAS  53      // langkah di atas 115200

HardwareSerial DWINSerial(1);

uint16_t hitungCrc(const uint8_t *data, int n) {   // CRC-16 Modbus
  uint16_t crc = 0xFFFF;
  for (int i = 0; i < n; i++) {
    crc ^= data[i];
    for (int b = 0; b < 8; b++) crc = (crc & 1) ? (crc >> 1) ^ 0xA001 : crc >> 1;
  }
  return crc;
}

void tulis(uint16_t vp, const uint16_t *isi, int jumlahWord, bool pakaiCrc) {
  uint8_t f[16];
  int n = 3;
  f[0] = 0x5A;
  f[1] = 0xA5;
  f[n++] = 0x82;
  f[n++] = vp >> 8;
  f[n++] = vp & 0xFF;
  for (int i = 0; i < jumlahWord; i++) {
    f[n++] = isi[i] >> 8;
    f[n++] = isi[i] & 0xFF;
  }
  if (pakaiCrc) {
    uint16_t crc = hitungCrc(&f[3], n - 3);
    f[n++] = crc & 0xFF;
    f[n++] = crc >> 8;
  }
  f[2] = n - 3;
  DWINSerial.write(f, n);
  DWINSerial.flush();
  delay(25);
}

void setup() {
  Serial.begin(115200);
  delay(4000);
}

void loop() {
  Serial.println("===== MULAI CARI BAUD =====");
  for (int crc = 0; crc < 2; crc++) {
    for (int i = -LANGKAH_BAWAH; i <= LANGKAH_ATAS; i++) {
      uint32_t baud = (uint32_t)(115200.0 * pow(1.04, i) + 0.5);
      uint16_t nomor = i + LANGKAH_BAWAH + 1 + (crc ? 200 : 0);   // 1-146, atau 201-346

      Serial.print("Nomor ");
      Serial.print(nomor);
      Serial.print(" | baud ");
      Serial.print(baud);
      Serial.println(crc ? " | dengan CRC" : " | tanpa CRC");

      DWINSerial.begin(baud, SERIAL_8N1, -1, DWIN_TX_PIN, true);   // true = dibalik
      delay(40);
      for (int ulang = 0; ulang < 2; ulang++) {
        uint16_t halaman[2] = {0x5A01, (uint16_t)ulang};           // halaman 0, lalu 1
        tulis(0x5004, &nomor, 1, crc);
        tulis(0x0084, halaman, 2, crc);
        delay(80);
      }
      DWINSerial.end();
    }
  }
  Serial.println("===== SELESAI. Lihat angka Nitrogen. Ulang 30 detik lagi. =====");
  delay(30000);
}