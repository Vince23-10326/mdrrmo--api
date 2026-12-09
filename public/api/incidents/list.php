
<?php
declare(strict_types=1);

/**
 * MDRRMO Emergency Incident List API
 * GET /api/incidents/list.php
 */

// JSON response headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Return JSON response
function respond(int $status, array $data): void
{
    http_response_code($status);

    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );

    exit;
}

// Handle browser preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Allow GET requests only
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    respond(405, [
        'success' => false,
        'message' => 'Method not allowed. Use GET.'
    ]);
}

try {

    /*
     * DATABASE CONNECTION
     *
     * Dockerfile:
     * COPY src/ /var/www/src/
     *
     * Therefore the correct location is:
     * /var/www/src/db_connection.php
     */

    $databaseFile = '/var/www/src/db_connection.php';

    if (!is_file($databaseFile)) {
        error_log(
            'MDRRMO ERROR: Database helper does not exist at: '
            . $databaseFile
        );

        throw new RuntimeException(
            'Database connection helper not found.'
        );
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() function is missing.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Database connection did not return a PDO instance.'
        );
    }

    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    /*
     * OPTIONAL FILTERS
     */

    $status = trim((string)($_GET['status'] ?? ''));
    $type = trim((string)($_GET['type'] ?? ''));

    $limit = filter_var(
        $_GET['limit'] ?? 100,
        FILTER_VALIDATE_INT
    );

    $limit = max(1, min($limit ?: 100, 500));

    /*
     * FETCH EMERGENCY INCIDENTS
     */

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
        $stmt->bindValue(
            $key,
            $value,
            PDO::PARAM_STR
        );
    }

    $stmt->bindValue(
        ':limit',
        $limit,
        PDO::PARAM_INT
    );

    $stmt->execute();

    $incidents = $stmt->fetchAll();

    /*
     * FORMAT RESPONSE DATA
     */

    foreach ($incidents as &$incident) {

        $incident['id'] = $incident['incident_id'];

        $incident['latitude'] =
            $incident['latitude'] !== null
                ? (float)$incident['latitude']
                : null;

        $incident['longitude'] =
            $incident['longitude'] !== null
                ? (float)$incident['longitude']
                : null;

        $incident['gps_accuracy'] =
            $incident['gps_accuracy'] !== null
                ? (float)$incident['gps_accuracy']
                : null;
    }

    unset($incident);

    /*
     * SUCCESS RESPONSE
     */

    respond(200, [
        'success' => true,
        'message' => 'Emergency reports retrieved successfully.',
        'count' => count($incidents),
        'data' => $incidents,
        'incidents' => $incidents
    ]);

} catch (Throwable $e) {

    // Keep detailed errors in Render logs, not public responses.
    error_log(
        'MDRRMO list API error: '
        . get_class($e)
        . ': '
        . $e->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports. Check the server logs.'
    ]);
}
