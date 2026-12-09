<?php
/**
 * MDRRMO Emergency Incident List API
 * GET /api/incidents/list.php
 */

// JSON response headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

function respond(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Browser preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ]);
}

try {
    // Load database connection helper.
    // Expected location: repository-root/src/db_connection.php
    $databaseFile = dirname(__DIR__, 2) . '/src/db_connection.php';

    if (!file_exists($databaseFile)) {
        throw new RuntimeException('Database connection helper not found.');
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection function is missing.');
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Invalid database connection.');
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Optional filters
    $status = trim((string)($_GET['status'] ?? ''));
    $type = trim((string)($_GET['type'] ?? ''));

    $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT);
    $limit = max(1, min($limit ?: 100, 500));

    // Retrieve emergency reports
    $sql = "
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            reported_at
        FROM public.emergency_incidents
        WHERE 1 = 1
    ";

    $params = [];

    if ($status !== '') {
        $sql .= " AND status = :status";
        $params[':status'] = $status;
    }

    if ($type !== '') {
        $sql .= " AND emergency_type = :type";
        $params[':type'] = $type;
    }

    $sql .= " ORDER BY reported_at DESC LIMIT :limit";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $incidents = $stmt->fetchAll();

    foreach ($incidents as &$incident) {
        $incident['id'] = $incident['incident_id'];

        $incident['latitude'] = $incident['latitude'] !== null
            ? (float)$incident['latitude']
            : null;

        $incident['longitude'] = $incident['longitude'] !== null
            ? (float)$incident['longitude']
            : null;

        $incident['gps_accuracy'] = $incident['gps_accuracy'] !== null
            ? (float)$incident['gps_accuracy']
            : null;
    }

    unset($incident);

    respond(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents,
        'incidents' => $incidents
    ]);

} catch (Throwable $e) {
    error_log('MDRRMO list API error: ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports. Check the server logs.'
    ]);
}
