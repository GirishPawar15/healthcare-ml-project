<?php
/**
 * Example Environment Configuration
 * 
 * In Cloud (Render, Railway, Heroku, AWS):
 * Set environment variables directly in your service dashboard:
 *   DB_HOST (or MYSQLHOST)
 *   DB_PORT (or MYSQLPORT)
 *   DB_USER (or MYSQLUSER)
 *   DB_PASS (or MYSQLPASSWORD)
 *   DB_NAME (or MYSQLDATABASE)
 *   AI_SERVICE_URL (default: http://127.0.0.1:8000)
 * Or provide a full connection string in DATABASE_URL:
 *   DATABASE_URL=mysql://user:pass@host:port/dbname
 *
 * For local development:
 * Copy this file to config.local.php and update with your local MySQL credentials.
 */
return [
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'healthcare_platform',
    'DB_USER' => 'root',
    'DB_PASS' => '',
    'DB_CHARSET' => 'utf8mb4',
    'AI_SERVICE_URL' => 'http://127.0.0.1:8000',
];
