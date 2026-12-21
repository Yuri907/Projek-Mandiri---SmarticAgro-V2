const pool = require('../config/database.config');

const accountIdFromRequest = (req) => Number(req.user?.id || req.user?.userId);

// Riwayat rekomendasi per akun. Akun hanya bisa membaca/menulis miliknya sendiri.
class RecommendationController {
    async list(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!userId) return res.status(401).json({ status: 'error', message: 'Akun tidak valid' });
            const result = await pool.query(
                `SELECT id, prediction, confidence::float8 AS confidence, top_crops, basis, created_at AS time
                 FROM recommendation_history WHERE user_id = $1
                 ORDER BY created_at DESC LIMIT 200`,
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
            res.status(201).json({ status: 'success', data: result.rows[0] });
        } catch (error) {
            console.error('Save recommendation error:', error.message);
            res.status(500).json({ status: 'error', message: 'Gagal menyimpan rekomendasi' });
        }
    }
}

module.exports = new RecommendationController();
