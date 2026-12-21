const pool = require('../config/database.config');

const accountIdFromRequest = (req) => Number(req.user?.id || req.user?.userId);
const MAX_NAME = 60;

const cleanName = (value) => (typeof value === 'string' ? value.trim().replace(/\s+/g, ' ') : '');

// Lahan milik akun dari token. ID akun tidak pernah diambil dari klien.
class LandController {
    async list(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!userId) return res.status(401).json({ status: 'error', message: 'Akun tidak valid' });
            const result = await pool.query(
                'SELECT id, name, created_at FROM lands WHERE user_id = $1 ORDER BY created_at, id',
                [userId]
            );
            res.json({ status: 'success', data: result.rows });
        } catch (error) {
            console.error('List lands error:', error.message);
            res.status(500).json({ status: 'error', message: 'Gagal memuat data lahan' });
        }
    }

    async create(req, res) {
        try {
            const userId = accountIdFromRequest(req);
            if (!userId) return res.status(401).json({ status: 'error', message: 'Akun tidak valid' });
            const name = cleanName(req.body?.name);
            if (!name) return res.status(400).json({ status: 'error', message: 'Nama lahan harus diisi' });
            if (name.length > MAX_NAME) {
                return res.status(400).json({ status: 'error', message: `Nama lahan maksimal ${MAX_NAME} karakter` });
            }
            const land = await LandController.insert(userId, name);
            res.status(201).json({ status: 'success', data: land });
        } catch (error) {
            console.error('Create land error:', error.message);
            res.status(500).json({ status: 'error', message: 'Gagal menyimpan lahan' });
        }
    }

    static async insert(userId, name) {
        const result = await pool.query(
            'INSERT INTO lands (user_id, name) VALUES ($1, $2) RETURNING id, name, created_at',
            [userId, name]
        );
        return result.rows[0];
    }

    /// Id lahan dari klien hanya dipakai jika lahan itu milik akun ini.
    static async ownedLandId(userId, value) {
        const landId = Number(value);
        if (!Number.isInteger(landId) || landId < 1) return null;
        const result = await pool.query('SELECT id FROM lands WHERE id = $1 AND user_id = $2', [landId, userId]);
        return result.rowCount ? landId : null;
    }
}

const controller = new LandController();
controller.cleanName = cleanName;
controller.MAX_NAME = MAX_NAME;
controller.insert = LandController.insert;
controller.ownedLandId = LandController.ownedLandId;
module.exports = controller;
