/**
 * Migration: Create recommendation_history table
 * Created: 2026-12-21
 */

module.exports = {
    async up(client) {
        console.log('  📋 Creating recommendation_history table...');

        await client.query(`
            CREATE TABLE IF NOT EXISTS recommendation_history (
                id SERIAL PRIMARY KEY,
                user_id INTEGER REFERENCES users(id) ON DELETE CASCADE,
                prediction VARCHAR(100) NOT NULL,
                confidence DOUBLE PRECISION,
                top_crops JSONB NOT NULL,
                basis JSONB NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            );
        `);

        await client.query(`
            CREATE INDEX IF NOT EXISTS idx_recommendation_history_user_id
            ON recommendation_history(user_id, created_at DESC);
        `);

        console.log('  ✅ Recommendation_history table created');
    },

    async down(client) {
        await client.query(`DROP TABLE IF EXISTS recommendation_history CASCADE;`);
    }
};
