const { Pool } = require('pg');

// Read-only access is granted only to public.sensor_data in mqtt_data.
module.exports = new Pool({
    host: process.env.DB_HOST || '127.0.0.1',
    port: parseInt(process.env.DB_PORT, 10) || 5432,
    database: process.env.LEGACY_DB_NAME || 'mqtt_data',
    user: process.env.DB_USER || 'postgres',
    password: process.env.DB_PASSWORD || '',
    max: 5,
    idleTimeoutMillis: 30000,
    connectionTimeoutMillis: 3000,
});
