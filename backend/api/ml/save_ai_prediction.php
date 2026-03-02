<?php
/**
 * Save AI Prediction API
 * 
 * Purpose: Store AI prediction results when homeowner confirms project submission
 * Called by: Frontend after AI risk assessment and user confirmation
 * 
 * Features:
 * - Saves prediction immutably (locked after work begins)
 * - Stores model version for tracking
 * - Logs prediction event for audit trail
 * - Backward compatible (only saves if predictions exist)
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

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed. Use POST.'
    ]);
    exit();
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Validate required fields
$required_fields = [
    'project_id',
    'cost_risk_level',
    'cost_probability',
    'time_risk_level',
    'time_probability'
];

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

// Extract and validate inputs
$project_id = intval($input['project_id']);
$cost_risk_level = $input['cost_risk_level'];
$cost_probability = floatval($input['cost_probability']);
$time_risk_level = $input['time_risk_level'];
$time_probability = floatval($input['time_probability']);
$model_version = $input['model_version'] ?? 'v1.0.0';

// Validate risk levels
$valid_risk_levels = ['Low', 'Medium', 'High'];
if (!in_array($cost_risk_level, $valid_risk_levels)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid cost_risk_level. Must be Low, Medium, or High.'
    ]);
    exit();
}

if (!in_array($time_risk_level, $valid_risk_levels)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid time_risk_level. Must be Low, Medium, or High.'
    ]);
    exit();
}

// Validate probabilities (0-1 range)
if ($cost_probability < 0 || $cost_probability > 1) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'cost_probability must be between 0 and 1'
    ]);
    exit();
}

if ($time_probability < 0 || $time_probability > 1) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'time_probability must be between 0 and 1'
    ]);
    exit();
}

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    // Check if project exists
    $check_query = "SELECT id, predictions_locked FROM construction_projects WHERE id = ?";
    $check_stmt = $conn->prepare($check_query);
    $check_stmt->bind_param("i", $project_id);
    $check_stmt->execute();
    $result = $check_stmt->get_result();
    
    if ($result->num_rows === 0) {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'error' => 'Project not found'
        ]);
        exit();
    }
    
    $project = $result->fetch_assoc();
    
    // Check if predictions are locked
    if ($project['predictions_locked'] == 1) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error' => 'Predictions are locked and cannot be modified. Work has already begun on this project.'
        ]);
        exit();
    }
    
    // Call stored procedure to save prediction
    $save_query = "CALL save_ai_prediction(?, ?, ?, ?, ?, ?)";
    $save_stmt = $conn->prepare($save_query);
    $save_stmt->bind_param(
        "isdsds",
        $project_id,
        $cost_risk_level,
        $cost_probability,
        $time_risk_level,
        $time_probability,
        $model_version
    );
    
    if ($save_stmt->execute()) {
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'AI prediction saved successfully',
            'data' => [
                'project_id' => $project_id,
                'cost_risk_level' => $cost_risk_level,
                'cost_probability' => $cost_probability,
                'time_risk_level' => $time_risk_level,
                'time_probability' => $time_probability,
                'model_version' => $model_version,
                'saved_at' => date('Y-m-d H:i:s'),
                'predictions_locked' => false
            ]
        ]);
    } else {
        throw new Exception('Failed to save prediction: ' . $save_stmt->error);
    }
    
    $save_stmt->close();
    $check_stmt->close();
    $conn->close();
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}
?>
