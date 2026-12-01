<?php
function enrollment_connection(): mysqli {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    $dbConfig = ['host' => 'localhost', 'user' => 'root', 'pass' => '', 'name' => 'rizing_enrollment', 'port' => 3306];
    if (is_file(__DIR__ . '/db.local.php')) {
        $dbConfig = array_merge($dbConfig, (array)require __DIR__ . '/db.local.php');
    }
    // The automated tests (tests/run_tests.py) point the app at a separate test database with these
    // environment variables, so they never touch your real data. Leave them unset in normal use.
    foreach (['host' => 'ENROLL_DB_HOST', 'user' => 'ENROLL_DB_USER', 'pass' => 'ENROLL_DB_PASS', 'name' => 'ENROLL_DB_NAME', 'port' => 'ENROLL_DB_PORT'] as $key => $env) {
        if (getenv($env) !== false) { $dbConfig[$key] = getenv($env); }
    }

    // Connect to the server first (no database selected) so a missing database can be created.
    $conn = new mysqli($dbConfig['host'], $dbConfig['user'], $dbConfig['pass'], '', (int)$dbConfig['port']);
    $conn->set_charset("utf8mb4");
    enrollment_ensure_database($conn, (string)$dbConfig['name']);
    return $conn;
}

/**
 * Automatic setup: if the database or its tables do not exist yet, build them from
 * database/rizing_enrollment.sql, so no manual phpMyAdmin import is needed.
 * An existing database that already has its tables is never modified.
 */
function enrollment_ensure_database(mysqli $conn, string $name): void {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
        throw new mysqli_sql_exception("Invalid database name in settings.");
    }
    if (enrollment_is_installed($conn, $name)) {
        $conn->select_db($name);
        return;
    }

    // Only one request runs the setup; any others wait for it and then re-check.
    $lock = $conn->query("SELECT GET_LOCK('rizing_enrollment_setup', 60)")->fetch_row()[0];
    try {
        if (!enrollment_is_installed($conn, $name)) {
            $schemaFile = __DIR__ . '/../database/rizing_enrollment.sql';
            $schema = file_get_contents($schemaFile);
            if ($schema === false) {
                throw new mysqli_sql_exception("Cannot read $schemaFile.");
            }
            // The schema file names `rizing_enrollment`; use the configured name instead.
            $schema = str_replace('`rizing_enrollment`', "`$name`", $schema);
            $conn->multi_query($schema);
            do {
                if ($result = $conn->store_result()) { $result->free(); }
            } while ($conn->more_results() && $conn->next_result());
            error_log("Rizing enrollment: created database `$name` from database/rizing_enrollment.sql");
        }
    } finally {
        if ($lock) { $conn->query("DO RELEASE_LOCK('rizing_enrollment_setup')"); }
    }
    $conn->select_db($name);
}

function enrollment_is_installed(mysqli $conn, string $name): bool {
    $stmt = $conn->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = ? AND table_name = 'usertbl'");
    $stmt->bind_param('s', $name);
    $stmt->execute();
    $found = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $found;
}
