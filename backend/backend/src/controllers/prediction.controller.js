const axios = require('axios');
const path = require('path');
const mqttService = require('../services/mqtt.service');
const legacyPool = require('../config/legacy-database.config');

const ML_SERVICE_URL = process.env.ML_SERVICE_URL || 'http://localhost:8000';

/**
 * Suhu & kelembapan udara untuk model 9 parameter. Dipakai nilai dari
 * request; jika tidak ada (mis. pengukuran tersimpan), dipakai kiriman
 * MQTT terakhir dari alat, lalu data alat terakhir di database (read-only).
 */
async function airValues(body) {
    const latest = mqttService.getLatestData();
    const num = (value) => {
        const n = parseFloat(value);
        return Number.isFinite(n) ? n : null;
    };
    let airTemperature = num(body && body.air_temperature);
    let airHumidity = num(body && body.air_humidity);
    if (airTemperature === null) airTemperature = num(latest.air_temperature);
    if (airHumidity === null) airHumidity = num(latest.air_humidity);
    if (airTemperature === null || airHumidity === null) {
        try {
            const result = await legacyPool.query(
                `SELECT air_temperature::float8 AS air_temperature, air_humidity::float8 AS air_humidity
                   FROM sensor_data
                  WHERE air_temperature IS NOT NULL AND air_humidity IS NOT NULL
                  ORDER BY received_at DESC
                  LIMIT 1`
            );
            const row = result.rows[0];
            if (row) {
                if (airTemperature === null) airTemperature = num(row.air_temperature);
                if (airHumidity === null) airHumidity = num(row.air_humidity);
            }
        } catch (error) {
            console.error('Read air data error:', error.message);
        }
    }
    return { air_temperature: airTemperature, air_humidity: airHumidity };
}

/** Teruskan error validasi dari layanan model (422) ke aplikasi. */
function sendMlError(res, apiError) {
    const status = apiError.response && apiError.response.status;
    if (status === 422) {
        const detail = apiError.response.data && apiError.response.data.detail;
        return res.status(400).json({
            status: 'error',
            code: 'INVALID_SENSOR',
            message: typeof detail === 'string' ? detail : 'Data sensor tidak valid. Silakan ukur ulang.'
        });
    }
    console.error('ML API error:', apiError.message);
    return res.status(500).json({
        status: 'error',
        message: 'Prediction failed. ML service is unreachable or returned an error.'
    });
}

class PredictionController {
    async predictCrop(req, res) {
        try {
            const { N, P, K, temperature, humidity, pH, ec, altitude } = req.body;

            // Validasi input
            const requiredFields = ['N', 'P', 'K', 'temperature', 'humidity', 'pH', 'ec'];
            const missingFields = requiredFields.filter(field => req.body[field] === undefined);

            if (missingFields.length > 0) {
                return res.status(400).json({
                    status: 'error',
                    message: `Missing required fields: ${missingFields.join(', ')}`
                });
            }

            // Spesifikasi: jika ada parameter bernilai 0, sistem tidak boleh merekomendasikan.
            const zeroFields = requiredFields.filter(field => parseFloat(req.body[field]) === 0);
            if (zeroFields.length > 0) {
                return res.status(400).json({
                    status: 'error',
                    code: 'ZERO_VALUE',
                    zero_fields: zeroFields,
                    message: `Tidak bisa direkomendasikan: ${zeroFields.join(', ')} bernilai 0`
                });
            }

            const air = await airValues(req.body);
            if (air.air_temperature === null || air.air_humidity === null) {
                return res.status(400).json({
                    status: 'error',
                    code: 'NO_AIR_DATA',
                    message: 'Data suhu & kelembapan udara belum diterima dari alat. Nyalakan alat lalu coba lagi.'
                });
            }

            // Prepare input data
            const inputData = {
                N: parseFloat(N),
                P: parseFloat(P),
                K: parseFloat(K),
                temperature: parseFloat(temperature),
                humidity: parseFloat(humidity),
                pH: parseFloat(pH),
                ec: parseFloat(ec),
                ...air,
                altitude: parseFloat(altitude || 0)
            };

            // Call FastAPI ML Service
            try {
                const response = await axios.post(`${ML_SERVICE_URL}/predict`, inputData);
                res.json(response.data);
            } catch (apiError) {
                return sendMlError(res, apiError);
            }

        } catch (error) {
            console.error('Prediction error:', error);
            res.status(500).json({
                status: 'error',
                message: error.message
            });
        }
    }

    async predictFromLatestSensor(req, res) {
        try {
            // Ambil data sensor terbaru dari MQTT
            const latestData = mqttService.getLatestData();

            // Check jika data sensor valid
            if (latestData.status_mqtt !== 'CONNECTED') {
                return res.status(503).json({
                    status: 'error',
                    message: 'MQTT not connected. Cannot get sensor data.'
                });
            }

            // Check jika ada data sensor (bukan semua 0)
            const hasValidData = latestData.N > 0 || latestData.P > 0 || latestData.K > 0;
            if (!hasValidData) {
                return res.status(400).json({
                    status: 'error',
                    message: 'No valid sensor data available. All values are zero.'
                });
            }

            // Prepare input data with altitude
            const inputData = {
                N: parseFloat(latestData.N),
                P: parseFloat(latestData.P),
                K: parseFloat(latestData.K),
                temperature: parseFloat(latestData.temperature),
                humidity: parseFloat(latestData.humidity),
                pH: parseFloat(latestData.pH),
                ec: parseFloat(latestData.ec),
                ...(await airValues(req.body)),
                altitude: parseFloat(req.query.altitude || req.body.altitude || 0) 
            };

            try {
                const response = await axios.post(`${ML_SERVICE_URL}/predict`, inputData);
                const parsedResult = response.data;
                
                // Prepare response for mobile
                const finalResponse = {
                    ...parsedResult,
                    sensor_data: {
                        N: latestData.N,
                        P: latestData.P,
                        K: latestData.K,
                        temperature: latestData.temperature,
                        humidity: latestData.humidity,
                        pH: latestData.pH,
                        ec: latestData.ec,
                        timestamp: latestData.timestamp
                    }
                };
                
                // Send response to mobile
                res.json(finalResponse);
                
                // Publish recommendation to MQTT for ESP32/LCD
                if (parsedResult.data && parsedResult.data.top_crops) {
                    // Ambil top 3 tanaman dengan format crop dan probability
                    const top3 = parsedResult.data.top_crops
                        .slice(0, 3)
                        .map(item => ({
                            crop: item.crop,
                            probability: item.probability
                        }));
                    
                    mqttService.publishRecommendation(top3);
                    console.log('Rekomendasi dipublish ke MQTT:', top3);
                }
            } catch (apiError) {
                return sendMlError(res, apiError);
            }

        } catch (error) {
            console.error('Prediction error:', error);
            res.status(500).json({
                status: 'error',
                message: error.message || 'Terjadi kesalahan saat prediksi'
            });
        }
    }
}

module.exports = new PredictionController();
