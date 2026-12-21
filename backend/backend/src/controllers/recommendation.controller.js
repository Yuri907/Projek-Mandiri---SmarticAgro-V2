const pool = require('../config/database.config');
const landController = require('./land.controller');

const accountIdFromRequest = (req) => Number(req.user?.id || req.user?.userId);

// Riwayat rekomendasi per akun. Akun hanya bisa membaca/menulis miliknya sendiri.
class RecommendationController {
    async list(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!userId) return res.status(401).json({ status: 'error', message: 'Akun tidak valid' });
            const result = await pool.query(
                `SELECT r.id, r.prediction, r.confidence::float8 AS confidence, r.top_crops, r.basis,
                        r.created_at AS time, lands.id AS land_id, lands.name AS land_name
                 FROM recommendation_history r
                 LEFT JOIN recommendation_lands rl ON rl.recommendation_id = r.id
                 LEFT JOIN lands ON lands.id = rl.land_id
                 WHERE r.user_id = $1
                 ORDER BY r.created_at DESC LIMIT 200`,
                [userId]
            );
            res.json({ status: 'success', data: result.rows });
        } catch (error) {
            console.error('Recommendation history error:', error.message);
            res.status(500).json({ status: 'error', message: 'Gagal memuat riwayat rekomendasi' });
        }
    }

    async save(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!userId) return res.status(401).json({ status: 'error', message: 'Akun tidak valid' });
            const { prediction, confidence, top_crops, basis } = req.body || {};
            if (!prediction || !Array.isArray(top_crops) || !basis || typeof basis !== 'object') {
                return res.status(400).json({ status: 'error', message: 'Data rekomendasi tidak lengkap' });
            }
            const result = await pool.query(
                `INSERT INTO recommendation_history (user_id, prediction, confidence, top_crops, basis)
                 VALUES ($1, $2, $3, $4, $5)
                 RETURNING id, prediction, confidence::float8 AS confidence, top_crops, basis, created_at AS time`,
                [userId, String(prediction), Number(confidence) || 0,
                 JSON.stringify(top_crops.slice(0, 3)), JSON.stringify(basis)]
            );
            const row = result.rows[0];
            const landId = await landController.ownedLandId(userId, req.body?.land_id);
            if (landId) {
                await pool.query(
                    'INSERT INTO recommendation_lands (recommendation_id, land_id) VALUES ($1, $2)',
                    [row.id, landId]
                );
                row.land_id = landId;
            }
            res.status(201).json({ status: 'success', data: row });
        } catch (error) {
            console.error('Save recommendation error:', error.message);
            res.status(500).json({ status: 'error', message: 'Gagal menyimpan rekomendasi' });
        }
    }
}

module.exports = new RecommendationController();
