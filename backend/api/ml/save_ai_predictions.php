<?php
/**
 * Save AI Predictions API
 * 
 * Purpose: Store AI risk predictions permanently when project is confirmed
 * Ensures predictions are immutable and can be evaluated later
 * 
 * Method: POST
 * Authentication: Required (homeowner or admin)
 * 
 * Request Body:
 * {
 *   "project_id": 123,
 *   "cost_risk_level": "High",
 *   "cost_probability": 95.5,
 *   "time_risk_level": "Low",
 *   "time_probability": 15.2
 * }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once __DIR__ . '/../../config/database.php';
session_start();

// ============================================================================
// Authentication Check
// ============================================================================

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Authentication required'
    ]);
    exit();
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

// ============================================================================
// Input Validation
// ============================================================================

$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid JSON input'
    ]);
    exit();
}

$required_fields = ['project_id'];
foreach ($required_fields as $field) {
    if (!isset($input[$field])) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => "Missing required field: $field"
        ]);
        exit();
    }
}

$project_id = intval($input['project_id']);
$cost_risk_level = isset($input['cost_risk_level']) ? $input['cost_risk_level'] : null;
$cost_probability = isset($input['cost_probability']) ? floatval($input['cost_probability']) : null;
$time_risk_level = isset($input['time_risk_level']) ? $input['time_risk_level'] : null;
$time_probability = isset($input['time_probability']) ? floatval($input['time_probability']) : null;

// Validate risk levels
$valid_risk_levels = ['Low', 'Medium', 'High'];
if ($cost_risk_level && !in_array($cost_risk_level, $valid_risk_levels)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid cost_risk_level. Must be Low, Medium, or High'
    ]);
    exit();
}

if ($time_risk_level && !in_array($time_risk_level, $valid_risk_levels)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid time_risk_level. Must be Low, Medium, or High'
    ]);
    exit();
}


// ============================================================================
// Database Connection
// ============================================================================

try {
    $database = new Database();
    $conn = $database->getConnection();
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Database connection failed'
    ]);
    exit();
}

// ============================================================================
// Authorization Check
// ============================================================================

// Verify project exists and user has access
$check_query = "SELECT 
    cp.id,
    cp.homeowner_id,
    cp.status,
    cp.predictions_locked,
    cp.predicted_cost_risk_level,
    cp.actual_start_date
FROM construction_projects cp
WHERE cp.id = ?";

$stmt = $conn->prepare($check_query);
$stmt->bind_param("i", $project_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'error' => 'Project not found'
    ]);
    exit();
}

$project = $result->fetch_assoc();

// Check authorization
if ($user_role !== 'admin' && $project['homeowner_id'] != $user_id) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'You do not have permission to save predictions for this project'
    ]);
    exit();
}

// Check if predictions are already locked
if ($project['predictions_locked'] == 1) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Predictions are locked and cannot be modified. Project has already started.',
        'locked_at' => $project['actual_start_date']
    ]);
    exit();
}

// Check if predictions already exist (optional warning)
$has_existing_predictions = !empty($project['predicted_cost_risk_level']);

// ============================================================================
// Get Current Model Version
// ============================================================================

$version_query = "SELECT get_current_model_version() as model_version";
$version_result = $conn->query($version_query);
$model_version = 'v1.0.0'; // Default

if ($version_result && $version_result->num_rows > 0) {
    $version_row = $version_result->fetch_assoc();
    $model_version = $version_row['model_version'];
}

// ============================================================================
// Save Predictions
// ============================================================================

$update_query = "UPDATE construction_projects
SET 
    predicted_cost_risk_level = ?,
    predicted_cost_probability = ?,
    predicted_time_risk_level = ?,
    predicted_time_probability = ?,
    prediction_generated_at = NOW(),
    model_version = ?
WHERE id = ?
  AND predictions_locked = 0";

$stmt = $conn->prepare($update_query);
$stmt->bind_param(
    "sdsssi",
    $cost_risk_level,
    $cost_probability,
    $time_risk_level,
    $time_probability,
    $model_version,
    $project_id
);

if (!$stmt->execute()) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to save predictions',
        'details' => $stmt->error
    ]);
    exit();
}

if ($stmt->affected_rows === 0) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Predictions could not be saved. They may be locked.'
    ]);
    exit();
}

// ============================================================================
// Log to Audit Trail
// ============================================================================

$audit_query = "INSERT INTO ai_prediction_audit (
    project_id,
    action_type,
    cost_risk_level,
    cost_probability,
    time_risk_level,
    time_probability,
    model_version,
    performed_by,
    notes
) VALUES (?, 'prediction_saved', ?, ?, ?, ?, ?, ?, ?)";

$notes = $has_existing_predictions ? 'Predictions updated' : 'Initial predictions saved';

$stmt = $conn->prepare($audit_query);
$stmt->bind_param(
    "isdsdsis",
    $project_id,
    $cost_risk_level,
    $cost_probability,
    $time_risk_level,
    $time_probability,
    $model_version,
    $user_id,
    $notes
);
$stmt->execute();

// ============================================================================
// Success Response
// ============================================================================

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'AI predictions saved successfully',
    'data' => [
        'project_id' => $project_id,
        'cost_risk_level' => $cost_risk_level,
        'cost_probability' => $cost_probability,
        'time_risk_level' => $time_risk_level,
        'time_probability' => $time_probability,
        'model_version' => $model_version,
        'prediction_generated_at' => date('Y-m-d H:i:s'),
        'predictions_locked' => false,
        'was_updated' => $has_existing_predictions
    ],
    'info' => [
        'immutable' => 'Predictions will be locked when project starts',
        'evaluation' => 'Predictions will be evaluated automatically when project completes'
    ]
]);

$conn->close();
?>
