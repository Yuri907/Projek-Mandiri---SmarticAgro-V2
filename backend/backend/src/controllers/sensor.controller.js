const mqttService = require('../services/mqtt.service');
const pool = require('../config/database.config');
const legacyPool = require('../config/legacy-database.config');
const landController = require('./land.controller');

const accountIdFromRequest = (req) => Number(req.user?.id || req.user?.userId);

const readNumber = (body, ...keys) => {
    for (const key of keys) {
        if (body[key] !== undefined && body[key] !== null && body[key] !== '') {
            const value = Number(body[key]);
            return Number.isFinite(value) ? value : null;
        }
    }
    return null;
};

class SensorController {
    async getLatestData(req, res) {
        try {
            res.json({ status: 'success', data: mqttService.getLatestData() });
        } catch (error) {
            res.status(500).json({ status: 'error', message: error.message });
        }
    }

    async requestSensorSample(req, res) {
        try {
            const result = await mqttService.requestSensorSample();
            res.status(202).json({
                status: 'success',
                message: 'Permintaan pembacaan sensor dikirim ke ESP32.',
                data: result
            });
        } catch (error) {
            res.status(503).json({
                status: 'error',
                message: error.message || 'Gagal meminta pembacaan sensor.'
            });
        }
    }

    // Catat pembacaan milik akun dari token terverifikasi. ID akun tidak diterima dari klien.
    async saveAccountReading(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!Number.isInteger(userId) || userId < 1) {
                return res.status(401).json({ status: 'error', message: 'ID akun tidak ditemukan.' });
            }

            const body = req.body || {};
            const values = [
                readNumber(body, 'N', 'nitrogen'),
                readNumber(body, 'P', 'phosphorus'),
                readNumber(body, 'K', 'potassium'),
                readNumber(body, 'temperature'),
                readNumber(body, 'humidity'),
                readNumber(body, 'pH', 'ph'),
                readNumber(body, 'ec'),
                readNumber(body, 'lat', 'latitude'),
                readNumber(body, 'lon', 'longitude'),
                readNumber(body, 'alt', 'altitude'),
                readNumber(body, 'sat', 'satellites') ?? 0
            ];

            if (values.slice(0, 7).some((value) => value === null)) {
                return res.status(400).json({ status: 'error', message: 'Nilai sensor tidak lengkap atau tidak valid.' });
            }

            const result = await pool.query(
                `INSERT INTO sensor_data
                    (user_id, nitrogen, phosphorus, potassium, temperature, humidity, ph, ec,
                     latitude, longitude, altitude, satellites)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12)
                 RETURNING id, user_id, created_at`,
                [userId, ...values]
            );

            // Lahan tempat pengukuran (opsional, harus milik akun ini).
            const landId = await landController.ownedLandId(userId, body.land_id);
            if (landId) {
                await pool.query(
                    'INSERT INTO sensor_data_lands (sensor_data_id, land_id) VALUES ($1, $2)',
                    [result.rows[0].id, landId]
                );
                result.rows[0].land_id = landId;
            }

            res.status(201).json({
                status: 'success',
                message: 'Pembacaan sensor tersimpan di histori akun.',
                data: result.rows[0]
            });
        } catch (error) {
            console.error('Save account sensor reading error:', error);
            res.status(500).json({ status: 'error', message: 'Gagal menyimpan pembacaan sensor.' });
        }
    }

    async getAccountHistory(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!Number.isInteger(userId) || userId < 1) {
                return res.status(401).json({ status: 'error', message: 'ID akun tidak ditemukan.' });
            }

            // Baca role terkini dari database, bukan mengandalkan role lama di JWT.
            const account = await pool.query('SELECT role FROM users WHERE id = $1', [userId]);
            if (account.rowCount === 0) {
                return res.status(401).json({ status: 'error', message: 'Akun tidak ditemukan.' });
            }

            const isAdmin = account.rows[0].role === 'admin';
            if (!isAdmin) {
                const result = await pool.query(
                    `SELECT sensor_data.id, sensor_data.user_id, nitrogen, phosphorus, potassium, temperature,
                            humidity, ph, ec, latitude, longitude, altitude, satellites, sensor_data.created_at,
                            lands.id AS land_id, lands.name AS land_name
                     FROM sensor_data
                     LEFT JOIN sensor_data_lands ON sensor_data_lands.sensor_data_id = sensor_data.id
                     LEFT JOIN lands ON lands.id = sensor_data_lands.land_id
                     WHERE sensor_data.user_id = $1 ORDER BY sensor_data.created_at DESC LIMIT 500`,
                    [userId]
                );

                return res.json({
                    status: 'success',
                    data: result.rows.map((row) => ({ ...row, source: 'account' })),
                    meta: { role: account.rows[0].role, count: result.rowCount }
                });
            }

            // Admin sees both per-account readings and the older shared ESP32 history.
            const [accountHistory, sensorHistory] = await Promise.all([
                pool.query(
                    `SELECT sensor_data.id, sensor_data.user_id, users.username AS account_username,
                            nitrogen, phosphorus, potassium, temperature, humidity, ph, ec,
                            latitude, longitude, altitude, satellites,
                            sensor_data.created_at AS created_at,
                            lands.id AS land_id, lands.name AS land_name
                     FROM sensor_data
                     LEFT JOIN users ON users.id = sensor_data.user_id
                     LEFT JOIN sensor_data_lands ON sensor_data_lands.sensor_data_id = sensor_data.id
                     LEFT JOIN lands ON lands.id = sensor_data_lands.land_id
                     ORDER BY sensor_data.created_at DESC LIMIT 2000`
                ),
                legacyPool.query(
                    `SELECT id, device_id, nitrogen, phosphorus, potassium,
                            soil_temperature AS temperature, soil_moisture AS humidity,
                            soil_ph AS ph, soil_ec AS ec, latitude, longitude, altitude,
                            received_at AS created_at
                     FROM public.sensor_data ORDER BY received_at DESC LIMIT 2000`
                )
            ]);

            const rows = [
                ...accountHistory.rows.map((row) => ({ ...row, source: 'account' })),
                ...sensorHistory.rows.map((row) => ({ ...row, user_id: null, source: 'device' }))
            ].sort((a, b) => new Date(b.created_at) - new Date(a.created_at)).slice(0, 2000);

            res.json({
                status: 'success',
                data: rows,
                meta: {
                    role: account.rows[0].role,
                    count: rows.length,
                    account_count: accountHistory.rowCount,
                    device_count: sensorHistory.rowCount
                }
            });
        } catch (error) {
            console.error('Get account sensor history error:', error);
            res.status(500).json({ status: 'error', message: 'Gagal mengambil histori akun.' });
        }
    }

    // Endpoint lama untuk menyimpan snapshot MQTT lokal, dipertahankan agar klien lama tetap kompatibel.
    async saveLatestData(req, res) {
        try {
            const data = mqttService.getLatestData();
            if (data.status_mqtt !== 'CONNECTED' || ![data.N, data.P, data.K].some((value) => Number(value) > 0)) {
                return res.status(400).json({ status: 'error', message: 'Data sensor belum tersedia atau MQTT belum terhubung.' });
            }

            const userId = accountIdFromRequest(req);
            if (!Number.isInteger(userId) || userId < 1) {
                return res.status(401).json({ status: 'error', message: 'ID akun tidak ditemukan.' });
            }

            const result = await pool.query(
                `INSERT INTO sensor_data
                    (user_id, nitrogen, phosphorus, potassium, temperature, humidity, ph, ec,
                     latitude, longitude, altitude, satellites)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10, $11, $12)
                 RETURNING id, created_at`,
                [userId, data.N, data.P, data.K, data.temperature, data.humidity, data.pH,
                    data.ec, data.lat, data.lon, data.alt, data.sat]
            );
            res.status(201).json({ status: 'success', message: 'Data sensor tersimpan', data: result.rows[0] });
        } catch (error) {
            console.error('Save MQTT sensor data error:', error);
            res.status(500).json({ status: 'error', message: 'Gagal menyimpan data sensor.' });
        }
    }

    getHealth(req, res) {
        const data = mqttService.getLatestData();
        res.json({ status: 'ok', mqtt_status: data.status_mqtt, uptime: process.uptime() });
    }
}

module.exports = new SensorController();
