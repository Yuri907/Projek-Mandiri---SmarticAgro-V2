/**
 * Migration: Create lands tables (FR-11: registrasi pengguna beserta data lahan)
 * Created: 2026-12-21
 *
 * Tabel lama tidak diubah. Lahan dihubungkan lewat tabel penghubung,
 * jadi pengukuran/rekomendasi lama tetap ada tanpa lahan.
 */

module.exports = {
    async up(client) {
        await client.query(`
            CREATE TABLE IF NOT EXISTS lands (
                id SERIAL PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                name VARCHAR(60) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        `);
        await client.query(`CREATE INDEX IF NOT EXISTS idx_lands_user_id ON lands(user_id);`);

        await client.query(`
            CREATE TABLE IF NOT EXISTS sensor_data_lands (
                sensor_data_id INTEGER PRIMARY KEY REFERENCES sensor_data(id) ON DELETE CASCADE,
                land_id INTEGER NOT NULL REFERENCES lands(id) ON DELETE CASCADE
            );
        `);

        await client.query(`
            CREATE TABLE IF NOT EXISTS recommendation_lands (
                recommendation_id INTEGER PRIMARY KEY REFERENCES recommendation_history(id) ON DELETE CASCADE,
                land_id INTEGER NOT NULL REFERENCES lands(id) ON DELETE CASCADE
            );
        `);
    },

    async down(client) {
        await client.query(`DROP TABLE IF EXISTS recommendation_lands;`);
        await client.query(`DROP TABLE IF EXISTS sensor_data_lands;`);
        await client.query(`DROP TABLE IF EXISTS lands;`);
    }
};
