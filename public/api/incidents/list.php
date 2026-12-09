
<?php
declare(strict_types=1);

/**
 * MDRRMO Emergency Incident List API
 * GET /api/incidents/list.php
 */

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

// Handle browser preflight requests.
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
    /*
     * Expected repository structure:
     *
     * public/
     *   api/
     *     incidents/
     *       list.php
     *
     * src/
     *   db_connection.php
     *
     * From public/api/incidents, go two levels up
     * to public, then to the repository root.
     */

    $databaseFile = dirname(__DIR__, 2) . '/src/db_connection.php';

    if (!file_exists($databaseFile)) {
        throw new RuntimeException(
            'Database helper not found: ' . $databaseFile
        );
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'getDatabaseConnection() is not defined.'
        );
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException(
            'Database connection is invalid.'
        );
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Optional filters.
    $status = isset($_GET['status'])
        ? trim((string) $_GET['status'])
        : '';

    $type = isset($_GET['type'])
        ? trim((string) $_GET['type'])
        : '';

    $limit = isset($_GET['limit'])
        ? (int) $_GET['limit']
        : 100;

    $limit = max(1, min($limit, 500));

    // Build query safely.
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

    // Normalize values for the Command Center.
    foreach ($incidents as &$incident) {
        if (isset($incident['incident_id'])) {
            $incident['id'] = $incident['incident_id'];
        }

        if (isset($incident['latitude'])) {
            $incident['latitude'] = $incident['latitude'] !== null
                ? (float) $incident['latitude']
                : null;
        }

        if (isset($incident['longitude'])) {
            $incident['longitude'] = $incident['longitude'] !== null
                ? (float) $incident['longitude']
                : null;
        }

        if (isset($incident['gps_accuracy'])) {
            $incident['gps_accuracy'] = $incident['gps_accuracy'] !== null
                ? (float) $incident['gps_accuracy']
                : null;
        }

        if (isset($incident['persons_affected'])) {
            $incident['persons_affected'] =
                (int) $incident['persons_affected'];
        }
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
    error_log(
        'MDRRMO Incident List API Error: ' . $e->getMessage()
    );

    respond(500, [
        'success' => false,
        'message' => 'Unable to retrieve emergency reports.',
        'error' => $e->getMessage()
    ]);
}
