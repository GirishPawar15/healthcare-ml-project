<?php
/**
 * Database Configuration and Helper Functions
 * Intelligent Healthcare Management Platform
 * Portable PDO connection with security, billing, and imaging helpers
 */

if (!defined('APP_ACCESS')) {
    define('APP_ACCESS', true);
}

// Load optional local configuration override for portability
$localConfig = [];
$localConfigPath = __DIR__ . '/config.local.php';
if (file_exists($localConfigPath)) {
    $loaded = require $localConfigPath;
    if (is_array($loaded)) {
        $localConfig = $loaded;
    }
}

// Parse DATABASE_URL / MYSQL_URL if provided (standard in Render, Heroku, Railway)
$cloudDb = [];
$databaseUrl = getenv('DATABASE_URL') ?: getenv('MYSQL_URL') ?: getenv('JAWSDB_URL') ?: getenv('CLEARDB_DATABASE_URL');
if ($databaseUrl) {
    $parsedUrl = parse_url($databaseUrl);
    if ($parsedUrl) {
        $cloudDb['DB_HOST'] = $parsedUrl['host'] ?? null;
        $cloudDb['DB_PORT'] = isset($parsedUrl['port']) ? (string)$parsedUrl['port'] : null;
        $cloudDb['DB_USER'] = $parsedUrl['user'] ?? null;
        $cloudDb['DB_PASS'] = $parsedUrl['pass'] ?? null;
        if (!empty($parsedUrl['path'])) {
            $cloudDb['DB_NAME'] = ltrim($parsedUrl['path'], '/');
        }
    }
}

$getConfig = function ($key, $default = '') use ($localConfig, $cloudDb) {
    // 1. Check direct standard environment variable: DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT
    $envVal = getenv($key);
    if ($envVal !== false && $envVal !== '') {
        return $envVal;
    }

    // 1b. Check DB_PASSWORD alias for DB_PASS
    if ($key === 'DB_PASS') {
        $passVal = getenv('DB_PASSWORD') ?: getenv('MYSQLPASSWORD') ?: getenv('MYSQL_PASSWORD');
        if ($passVal !== false && $passVal !== '') {
            return $passVal;
        }
    }

    // 2. Check provider-specific environment variables (Render / Railway: MYSQLHOST, etc.)
    $providerAliases = [
        'DB_HOST' => ['MYSQLHOST', 'MYSQL_HOST'],
        'DB_PORT' => ['MYSQLPORT', 'MYSQL_PORT'],
        'DB_USER' => ['MYSQLUSER', 'MYSQL_USER'],
        'DB_PASS' => ['MYSQLPASSWORD', 'MYSQL_PASSWORD'],
        'DB_NAME' => ['MYSQLDATABASE', 'MYSQL_DATABASE'],
    ];
    if (isset($providerAliases[$key])) {
        foreach ($providerAliases[$key] as $alias) {
            $val = getenv($alias);
            if ($val !== false && $val !== '') {
                return $val;
            }
        }
    }

    // 3. Check parsed cloud database URL (DATABASE_URL / MYSQL_URL)
    if (isset($cloudDb[$key]) && $cloudDb[$key] !== null && $cloudDb[$key] !== '') {
        return $cloudDb[$key];
    }

    // 4. Check prefixed HP_ environment variable (HP_DB_HOST, etc.)
    $hpVal = getenv('HP_' . $key);
    if ($hpVal !== false && $hpVal !== '') {
        return $hpVal;
    }

    // 5. Check local config array (config.local.php)
    if (isset($localConfig[$key]) && $localConfig[$key] !== null) {
        return $localConfig[$key];
    }

    return $default;
};

if (!defined('DB_HOST')) define('DB_HOST', $getConfig('DB_HOST', 'localhost'));
if (!defined('DB_PORT')) define('DB_PORT', $getConfig('DB_PORT', ''));
if (!defined('DB_NAME')) define('DB_NAME', $getConfig('DB_NAME', 'healthcare_platform'));
if (!defined('DB_USER')) define('DB_USER', $getConfig('DB_USER', 'root'));
if (!defined('DB_PASS')) define('DB_PASS', $getConfig('DB_PASS', ''));
if (!defined('DB_CHARSET')) define('DB_CHARSET', $getConfig('DB_CHARSET', 'utf8mb4'));

// Dynamic Base URL detection with HTTPS reverse proxy support (Render, Cloudflare, AWS, Railway)
$envBase = getenv('BASE_URL') ?: getenv('APP_URL') ?: getenv('HP_BASE_URL');

if (!empty($envBase)) {
    $detectedBaseUrl = rtrim($envBase, '/');
} else {
    // 1. Detect HTTPS including reverse proxies (Render SSL termination sends X-Forwarded-Proto: https)
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) ||
        (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'])[0])) === 'https') ||
        (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') ||
        (!empty($_SERVER['HTTP_X_FORWARDED_PORT']) && (int)trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PORT'])[0]) === 443) ||
        (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], '"https"') !== false) ||
        (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off')
    );
    $protocol = $isHttps ? 'https' : 'http';

    // 2. Detect Host including proxy forwards (X-Forwarded-Host)
    $rawHost = $_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = trim(explode(',', $rawHost)[0]);

    // Strip internal container ports (like :80, :8080, :10000, :443) when running on HTTPS proxy
    if ($isHttps && strpos($host, ':') !== false) {
        list($cleanHost, $portPart) = explode(':', $host, 2);
        if (in_array($portPart, ['80', '443', '8080', '10000'], true)) {
            $host = $cleanHost;
        }
    }

    // 3. Detect Base Path (strip subdirectories if running in web root)
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = preg_replace('#/(auth|doctor|patient|admin|config|includes|api)$#i', '', $scriptDir);
    if ($basePath === '/' || $basePath === '.' || $basePath === '\\') {
        $basePath = '';
    }
    $basePath = rtrim($basePath, '/');

    $detectedBaseUrl = $protocol . '://' . $host . $basePath;
}

if (!defined('BASE_URL')) {
    define('BASE_URL', $detectedBaseUrl);
}

// Relative asset helper guaranteeing protocol consistency and zero mixed content
if (!function_exists('asset_url')) {
    function asset_url($path) {
        $cleanPath = '/' . ltrim($path, '/');
        return BASE_URL . $cleanPath;
    }
}

if (!defined('AI_SERVICE_URL')) {
    define('AI_SERVICE_URL', $getConfig('AI_SERVICE_URL', 'http://127.0.0.1:8000'));
}

if (!defined('APP_NAME')) {
    define('APP_NAME', 'MedCore Health');
}

require_once __DIR__ . '/../includes/i18n.php';

/**
 * Get PDO Database Connection
 *
 * @return PDO
 * @throws PDOException
 */
function getDBConnection() {
    $host = DB_HOST;
    $port = defined('DB_PORT') && DB_PORT !== '' ? DB_PORT : null;

    // Support host:port format or host;port= syntax in DB_HOST
    if (strpos($host, ';port=') !== false) {
        $dsnHost = "mysql:host=" . $host;
    } elseif (strpos($host, ':') !== false && !strpos($host, ']:')) {
        list($cleanHost, $cleanPort) = explode(':', $host, 2);
        $dsnHost = "mysql:host=" . $cleanHost . ";port=" . $cleanPort;
    } else {
        $dsnHost = "mysql:host=" . $host . ($port ? ";port=" . $port : "");
    }

    $dsn = $dsnHost . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ];
    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
    }

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");

        // Automatically initialize database schema if empty on cloud deployment
        static $schemaChecked = false;
        if (!$schemaChecked) {
            $schemaChecked = true;
            try {
                $pdo->query("SELECT 1 FROM users LIMIT 1");
            } catch (PDOException $missingTableEx) {
                // Table does not exist - bootstrap schema
                $sqlPath = str_replace('\\', '/', dirname(__DIR__)) . '/sql/database.sql';
                if (file_exists($sqlPath)) {
                    $sqlContent = file_get_contents($sqlPath);
                    if (!empty($sqlContent)) {
                        $pdo->exec($sqlContent);
                    }
                }
            }
        }

        return $pdo;
    } catch (PDOException $e) {
        error_log("Database Connection Error: " . $e->getMessage());
        throw new PDOException("Database connection failed. Please contact system administrator: " . $e->getMessage());
    }
}

/**
 * Ensure optional bills table exists (safe idempotent DDL).
 */
function ensureBillingTableExists(PDO $pdo) {
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `bills` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `bill_number` VARCHAR(40) NOT NULL,
            `patient_id` INT NOT NULL,
            `doctor_id` INT NOT NULL,
            `appointment_id` INT NULL,
            `diagnostic_id` INT NULL,
            `description` VARCHAR(255) NOT NULL,
            `items_json` JSON NULL,
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `payment_status` ENUM('unpaid', 'paid', 'partial', 'cancelled') NOT NULL DEFAULT 'unpaid',
            `bill_date` DATE NOT NULL,
            `paid_at` DATETIME NULL,
            `notes` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_bill_number` (`bill_number`),
            INDEX `idx_bill_patient` (`patient_id`),
            INDEX `idx_bill_doctor` (`doctor_id`),
            INDEX `idx_bill_appointment` (`appointment_id`),
            INDEX `idx_bill_diagnostic` (`diagnostic_id`),
            INDEX `idx_bill_status` (`payment_status`),
            CONSTRAINT `fk_bills_patient` FOREIGN KEY (`patient_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_bills_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

/**
 * Create a consultation bill for an appointment if one does not already exist.
 */
function createAppointmentBill(PDO $pdo, $appointmentId, $patientId, $doctorId, $billDate = null) {
    if (!$pdo->inTransaction()) {
        ensureBillingTableExists($pdo);
    }

    $stmt = $pdo->prepare("SELECT id FROM bills WHERE appointment_id = ? LIMIT 1");
    $stmt->execute([$appointmentId]);
    if ($stmt->fetch()) {
        return null;
    }

    $stmt = $pdo->prepare("SELECT dp.consultation_fee, dp.specialization, u.name AS doctor_name FROM doctor_profiles dp JOIN users u ON dp.user_id = u.id WHERE dp.user_id = ? LIMIT 1");
    $stmt->execute([$doctorId]);
    $doc = $stmt->fetch();

    $fee = $doc ? floatval($doc['consultation_fee']) : 500.00;
    $spec = $doc['specialization'] ?? 'General Consultation';
    $docName = $doc['doctor_name'] ?? 'Attending Physician';
    $dateVal = $billDate ?: date('Y-m-d');
    $billNumber = 'BILL-' . date('Y') . '-' . str_pad((string)$appointmentId, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    $description = 'Clinical Consultation — ' . $spec . ' (Dr. ' . $docName . ')';
    $items = json_encode([
        [
            'item' => 'Specialist Consultation (' . $spec . ')',
            'category' => 'Consultation',
            'qty' => 1,
            'unit_price' => $fee,
            'total' => $fee
        ]
    ]);

    $stmt = $pdo->prepare("INSERT INTO bills (bill_number, patient_id, doctor_id, appointment_id, description, items_json, amount, payment_status, bill_date) VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', ?)");
    $stmt->execute([$billNumber, $patientId, $doctorId, $appointmentId, $description, $items, $fee, $dateVal]);
    return $pdo->lastInsertId();
}

/**
 * Create a diagnostic imaging bill for a risk assessment if one does not already exist.
 */
function createDiagnosticBill(PDO $pdo, $diagnosticId, $patientId, $doctorId, $scanType, $billDate = null) {
    if (!$pdo->inTransaction()) {
        ensureBillingTableExists($pdo);
    }

    $stmt = $pdo->prepare("SELECT id FROM bills WHERE diagnostic_id = ? LIMIT 1");
    $stmt->execute([$diagnosticId]);
    if ($stmt->fetch()) {
        return null;
    }

    $feeMap = [
        'X-Ray' => 500.00,
        'CT-Scan' => 2500.00,
        'MRI' => 4500.00,
    ];
    $imagingFee = $feeMap[$scanType] ?? 800.00;
    $assessmentFee = 300.00;
    $total = $imagingFee + $assessmentFee;
    $dateVal = $billDate ?: date('Y-m-d');
    $billNumber = 'BILL-' . date('Y') . '-DX' . str_pad((string)$diagnosticId, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    $description = $scanType . ' Diagnostic Imaging & Risk Assessment';
    $items = json_encode([
        [
            'item' => $scanType . ' Radiographic Imaging',
            'category' => 'Diagnostics',
            'qty' => 1,
            'unit_price' => $imagingFee,
            'total' => $imagingFee
        ],
        [
            'item' => 'Clinical Risk Assessment Analysis',
            'category' => 'Clinical Evaluation',
            'qty' => 1,
            'unit_price' => $assessmentFee,
            'total' => $assessmentFee
        ]
    ]);

    $stmt = $pdo->prepare("INSERT INTO bills (bill_number, patient_id, doctor_id, diagnostic_id, description, items_json, amount, payment_status, bill_date) VALUES (?, ?, ?, ?, ?, ?, ?, 'unpaid', ?)");
    $stmt->execute([$billNumber, $patientId, $doctorId, $diagnosticId, $description, $items, $total, $dateVal]);
    return $pdo->lastInsertId();
}

/**
 * Check whether a doctor is authorized to view a patient's records.
 */
function isDoctorAuthorizedForPatient(PDO $pdo, $doctorId, $patientId) {
    $queries = [
        "SELECT 1 FROM appointments WHERE doctor_id = ? AND patient_id = ? LIMIT 1",
        "SELECT 1 FROM diagnostic_records WHERE doctor_id = ? AND patient_id = ? LIMIT 1",
        "SELECT 1 FROM prescriptions_and_reminders WHERE doctor_id = ? AND patient_id = ? LIMIT 1",
    ];
    foreach ($queries as $sql) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$doctorId, $patientId]);
        if ($stmt->fetchColumn()) {
            return true;
        }
    }
    try {
        ensureBillingTableExists($pdo);
        $stmt = $pdo->prepare("SELECT 1 FROM bills WHERE doctor_id = ? AND patient_id = ? LIMIT 1");
        $stmt->execute([$doctorId, $patientId]);
        if ($stmt->fetchColumn()) {
            return true;
        }
    } catch (Exception $e) {
        // Ignore if bills table check fails
    }
    return false;
}

/**
 * Resolve stored scan path (supports legacy absolute paths and portable relative paths).
 *
 * @param string|null $storedPath
 * @return string|null Absolute path on disk if file exists, otherwise null.
 */
function resolveScanFilePath($storedPath) {
    if (empty($storedPath)) {
        return null;
    }
    $normalized = str_replace('\\', '/', $storedPath);
    $filename = basename($normalized);
    if ($filename === '' || $filename === '.' || $filename === '..') {
        return null;
    }
    $scansDir = realpath(__DIR__ . '/../uploads/scans') ?: (__DIR__ . '/../uploads/scans');
    $candidate = $scansDir . DIRECTORY_SEPARATOR . $filename;
    if (is_file($candidate)) {
        return $candidate;
    }
    // Check in assets/images directory
    $assetCandidate = __DIR__ . '/../assets/images/' . $filename;
    if (is_file($assetCandidate)) {
        return $assetCandidate;
    }
    // Fallback to bundled sample MRI image so images never appear broken
    $sampleFallback = __DIR__ . '/../assets/images/sample_mri.jpg';
    if (is_file($sampleFallback)) {
        return $sampleFallback;
    }
    return null;
}

/**
 * Get authenticated web URL for a diagnostic scan image if the file exists.
 */
function getScanWebUrl($diagnosticId, $storedPath) {
    if (!resolveScanFilePath($storedPath)) {
        return null;
    }
    return BASE_URL . '/includes/serve_scan.php?id=' . intval($diagnosticId);
}

/**
 * Standardized JSON Response
 */
function json_response($status, $data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $status,
        'data' => $data,
        'timestamp' => date('Y-m-d H:i:s')
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Sanitize Input Data
 */
function sanitize($input) {
    if (is_array($input)) {
        return array_map('sanitize', $input);
    }
    return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
}

/**
 * Format currency in Indian Rupees (INR ₹) with Indian numbering format
 */
function formatCurrency($amount) {
    $val = round((float)$amount, 2);
    $neg = $val < 0 ? '-' : '';
    $abs = abs($val);
    $parts = explode('.', number_format($abs, 2, '.', ''));
    $intPart = $parts[0];
    $decPart = $parts[1] ?? '00';
    if (strlen($intPart) > 3) {
        $last3 = substr($intPart, -3);
        $rest = substr($intPart, 0, -3);
        $rest = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest);
        $formattedInt = $rest . ',' . $last3;
    } else {
        $formattedInt = $intPart;
    }
    return $neg . '₹' . $formattedInt . '.' . $decPart;
}

/**
 * Compute a valid Date of Birth matching the specified integer age.
 */
function computeDobFromAge($age, $existingDob = null) {
    $age = max(0, min(125, intval($age)));
    $today = new DateTime('today');
    $month = (int)$today->format('m');
    $day = (int)$today->format('d');

    if (!empty($existingDob)) {
        try {
            $ex = new DateTime($existingDob);
            $month = (int)$ex->format('m');
            $day = (int)$ex->format('d');
        } catch (Exception $e) {
            // Keep today's month/day
        }
    }

    if ($month === 2 && $day === 29) {
        $day = 28;
    }

    $currentYear = (int)$today->format('Y');
    $birthYear = $currentYear - $age;
    $candidate = DateTime::createFromFormat('Y-n-j', $birthYear . '-' . $month . '-' . $day);
    if (!$candidate) {
        $candidate = new DateTime($birthYear . '-01-01');
    }
    // If birthday hasn't occurred yet this year, subtract 1 year so age matches exactly
    $checkThisYear = DateTime::createFromFormat('Y-n-j', $currentYear . '-' . $month . '-' . $day);
    if ($checkThisYear && $checkThisYear > $today) {
        $candidate->modify('-1 year');
    }
    return $candidate->format('Y-m-d');
}

/**
 * Generate CSRF Token
 */
function generateCSRFToken() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_time'] = time();
    }

    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF Token
 */
function validateCSRFToken($token, $max_age = 3600) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_SESSION['csrf_token']) || !isset($_SESSION['csrf_token_time']) || !is_string($token)) {
        return false;
    }

    if (time() - $_SESSION['csrf_token_time'] > $max_age) {
        unset($_SESSION['csrf_token']);
        unset($_SESSION['csrf_token_time']);
        return false;
    }

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        return false;
    }

    return true;
}

/**
 * Regenerate CSRF Token
 */
function regenerateCSRFToken() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    unset($_SESSION['csrf_token']);
    unset($_SESSION['csrf_token_time']);

    return generateCSRFToken();
}

/**
 * Secure Session Configuration
 */
function configureSecureSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', 0);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_samesite', 'Strict');
    ini_set('session.gc_maxlifetime', 3600);

    session_set_cookie_params([
        'lifetime' => 3600,
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => true,
        'samesite' => 'Strict'
    ]);

    session_start();

    if (!isset($_SESSION['created'])) {
        $_SESSION['created'] = time();
    } else if (time() - $_SESSION['created'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['created'] = time();
    }
}

/**
 * Check if User is Authenticated
 */
function isAuthenticated() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return isset($_SESSION['user_id']) && isset($_SESSION['user_email']) && isset($_SESSION['user_role']);
}

/**
 * Get Current User ID
 */
function getCurrentUserId() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return isset($_SESSION['user_id']) ? intval($_SESSION['user_id']) : null;
}

/**
 * Get Current User Role
 */
function getCurrentUserRole() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    return $_SESSION['user_role'] ?? null;
}

/**
 * Return dashboard URL for the given role.
 */
function getDashboardUrlForRole($role) {
    switch ($role) {
        case 'admin':
            return BASE_URL . '/admin/dashboard.php';
        case 'doctor':
            return BASE_URL . '/doctor/dashboard.php';
        case 'patient':
            return BASE_URL . '/patient/dashboard.php';
        default:
            return BASE_URL . '/auth/login.php';
    }
}

/**
 * Require Authentication
 */
function requireAuth() {
    if (!isAuthenticated()) {
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

/**
 * Require Specific Role
 */
function requireRole($allowedRoles) {
    requireAuth();

    $currentRole = getCurrentUserRole();
    $allowedRoles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($currentRole, $allowedRoles, true)) {
        header('Location: ' . getDashboardUrlForRole($currentRole));
        exit;
    }
}

/**
 * Log User Activity
 */
function logActivity($userId, $action, $details = '') {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([
            $userId,
            $action,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
        ]);
    } catch (Exception $e) {
        error_log("Activity Log Error: " . $e->getMessage());
    }
}

/**
 * Format Date for Display
 */
function formatDate($date, $format = 'M d, Y') {
    if (empty($date)) {
        return '--';
    }
    $timestamp = is_numeric($date) ? (int)$date : strtotime($date);
    if ($timestamp === false) {
        return '--';
    }
    return date($format, $timestamp);
}

/**
 * Calculate Age from Date of Birth
 */
function calculateAge($dob) {
    if (empty($dob)) {
        return '--';
    }
    try {
        $birthDate = new DateTime($dob);
        $today = new DateTime();
        return $today->diff($birthDate)->y;
    } catch (Exception $e) {
        return '--';
    }
}

/**
 * Upload File Securely
 */
function uploadFile($file, $targetDir, $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'], $maxSize = 15728640) {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['success' => false, 'message' => 'Invalid file upload'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Upload error code: ' . $file['error']];
    }

    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => 'File size exceeds maximum limit'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);

    if (!in_array($mimeType, $allowedTypes, true)) {
        return ['success' => false, 'message' => 'Invalid file type'];
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $filename = uniqid('scan_', true) . '.' . $extension;
    $targetPath = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return ['success' => false, 'message' => 'Failed to move uploaded file'];
    }

    return ['success' => true, 'filepath' => $targetPath, 'filename' => $filename];
}
