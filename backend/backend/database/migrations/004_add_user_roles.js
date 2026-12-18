/**
 * Migration: Add a role to every app account.
 */

module.exports = {
    async up(client) {
        await client.query(`
            ALTER TABLE users
            ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'petani'
        `);
        await client.query(`
            ALTER TABLE users
            DROP CONSTRAINT IF EXISTS users_role_check
        `);
        await client.query(`
            ALTER TABLE users
            ADD CONSTRAINT users_role_check CHECK (role IN ('petani', 'admin'))
        `);
    },

    async down(client) {
        await client.query(`ALTER TABLE users DROP COLUMN IF EXISTS role`);
    }
};
