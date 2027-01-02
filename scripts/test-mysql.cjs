"use strict";

const mysql = require("mysql2/promise");

async function testConnection() {
    const required = [
        "TRACEGEO_TEST_DB_CONNECTION",
        "TRACEGEO_TEST_MYSQL_HOST",
        "TRACEGEO_TEST_MYSQL_PORT",
        "TRACEGEO_TEST_MYSQL_DATABASE",
        "TRACEGEO_TEST_MYSQL_USERNAME",
        "TRACEGEO_TEST_MYSQL_PASSWORD"
    ];

    const missing = required.filter(name => !process.env[name]);

    if (missing.length) {
        console.error("FAILED: Missing environment variables:");
        missing.forEach(name => console.error(name));
        process.exitCode = 1;
        return;
    }

    if (
        process.env.TRACEGEO_TEST_DB_CONNECTION !== "mysql" ||
        process.env.TRACEGEO_TEST_MYSQL_HOST !== "127.0.0.1" ||
        process.env.TRACEGEO_TEST_MYSQL_DATABASE !== "tracegeo_new" ||
        process.env.TRACEGEO_TEST_MYSQL_USERNAME !== "tracegeo_new"
    ) {
        console.error("FAILED: Test database isolation checks did not pass.");
        process.exitCode = 1;
        return;
    }

    let connection;

    try {
        connection = await mysql.createConnection({
            host: process.env.TRACEGEO_TEST_MYSQL_HOST,
            port: Number(process.env.TRACEGEO_TEST_MYSQL_PORT),
            database: process.env.TRACEGEO_TEST_MYSQL_DATABASE,
            user: process.env.TRACEGEO_TEST_MYSQL_USERNAME,
            password: process.env.TRACEGEO_TEST_MYSQL_PASSWORD,
            connectTimeout: 5000,
            allowPublicKeyRetrieval: true
        });

        const [rows] = await connection.query(`
            SELECT
                DATABASE() AS database_name,
                VERSION() AS mysql_version,
                @@hostname AS server,
                @@port AS port
        `);

        console.log("SUCCESS: MySQL connection established.");
        console.log("Database:", rows[0].database_name);
        console.log("MySQL version:", rows[0].mysql_version);
        console.log("Server:", rows[0].server);
        console.log("Port:", rows[0].port);

    } catch (error) {
        console.error("FAILED: MySQL connection could not be established.");
        console.error("Error code:", error.code || "UNKNOWN");
        console.error("SQL state:", error.sqlState || "UNKNOWN");
        process.exitCode = 1;

    } finally {
        if (connection) {
            await connection.end().catch(() => {
                console.error("Warning: Connection cleanup failed.");
            });
        }
    }
}

testConnection().catch(() => {
    console.error("Unexpected test execution failure.");
    process.exitCode = 1;
});
