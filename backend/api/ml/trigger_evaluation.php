<?php
/**
 * Trigger AI Evaluation API
 * 
 * Purpose: Manually trigger evaluation for a completed project
 * Useful for re-evaluation or batch processing
 * 
 * Method: POST
 * Authentication: Required (admin only)
 * 
 * Request Body:
 * {
 *   "project_id": 123  // Optional, if not provided evaluates all eligible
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

$user_role = $_SESSION['role'];

// Only admin can manually trigger evaluations
if ($user_role !== 'admin') {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Admin role required to trigger evaluations'
    ]);
    exit();
}

// ============================================================================
// Input Validation
// ============================================================================

$input = json_decode(file_get_contents('php://input'), true);
$project_id = isset($input['project_id']) ? intval($input['project_id']) : null;
$force = isset($input['force']) ? filter_var($input['force'], FILTER_VALIDATE_BOOLEAN) : false;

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
// Evaluation Logic
// ============================================================================

$evaluated_projects = [];
$skipped_projects = [];
$errors = [];

if ($project_id) {
    // Evaluate single project
    $result = evaluateProject($conn, $project_id, $force);
    
    if ($result['success']) {
        $evaluated_projects[] = $result['data'];
    } else {
        $errors[] = $result['error'];
    }
} else {
    // Evaluate all eligible projects
    $eligible_query = "SELECT id, project_name, status, evaluation_completed_at
                       FROM construction_projects
                       WHERE status = 'completed'
                         AND (predicted_cost_risk_level IS NOT NULL 
                              OR predicted_time_risk_level IS NOT NULL)";
    
    if (!$force) {
        $eligible_query .= " AND evaluation_completed_at IS NULL";
    }
    
    $eligible_query .= " ORDER BY id";
    
    $result = $conn->query($eligible_query);
    
    while ($row = $result->fetch_assoc()) {
        $eval_result = evaluateProject($conn, $row['id'], $force);
        
        if ($eval_result['success']) {
            $evaluated_projects[] = $eval_result['data'];
        } else {
            $skipped_projects[] = [
                'project_id' => $row['id'],
                'project_name' => $row['project_name'],
                'reason' => $eval_result['error']
            ];
        }
    }
}

// ============================================================================
// Success Response
// ============================================================================

http_response_code(200);
echo json_encode([
    'success' => true,
    'message' => 'Evaluation process completed',
    'data' => [
        'evaluated_count' => count($evaluated_projects),
        'skipped_count' => count($skipped_projects),
        'error_count' => count($errors),
        'evaluated_projects' => $evaluated_projects,
        'skipped_projects' => $skipped_projects,
        'errors' => $errors
    ],
    'metadata' => [
        'triggered_by' => $_SESSION['user_id'],
        'triggered_at' => date('Y-m-d H:i:s'),
        'force_mode' => $force
    ]
], JSON_PRETTY_PRINT);

$conn->close();

// ============================================================================
// Helper Functions
// ============================================================================

function evaluateProject($conn, $project_id, $force = false) {
    // Check if project can be evaluated
    $check_query = "SELECT 
        id,
        project_name,
        status,
        predicted_cost_risk_level,
        predicted_time_risk_level,
        evaluation_completed_at,
        can_evaluate_project(id) as can_evaluate
    FROM construction_projects
    WHERE id = ?";
    
    $stmt = $conn->prepare($check_query);
    $stmt->bind_param("i", $project_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return [
            'success' => false,
            'error' => "Project $project_id not found"
        ];
    }
    
    $project = $result->fetch_assoc();
    
    // Check if already evaluated (unless force mode)
    if (!$force && $project['evaluation_completed_at']) {
        return [
            'success' => false,
            'error' => "Project already evaluated at " . $project['evaluation_completed_at']
        ];
    }
    
    // Check if project has predictions
    if (!$project['predicted_cost_risk_level'] && !$project['predicted_time_risk_level']) {
        return [
            'success' => false,
            'error' => "Project has no AI predictions to evaluate"
        ];
    }
    
    // Check if project is completed
    if ($project['status'] !== 'completed') {
        return [
            'success' => false,
            'error' => "Project is not completed (status: " . $project['status'] . ")"
        ];
    }
    
    // If force mode, clear previous evaluation
    if ($force && $project['evaluation_completed_at']) {
        $clear_query = "UPDATE construction_projects
                        SET evaluation_completed_at = NULL,
                            cost_ground_truth_label = NULL,
                            time_ground_truth_label = NULL,
                            cost_prediction_classification = NULL,
                            time_prediction_classification = NULL,
                            cost_prediction_correct = NULL,
                            time_prediction_correct = NULL
                        WHERE id = ?";
        $stmt = $conn->prepare($clear_query);
        $stmt->bind_param("i", $project_id);
        $stmt->execute();
    }
    
    // Call evaluation procedure
    $eval_query = "CALL evaluate_project_predictions(?)";
    $stmt = $conn->prepare($eval_query);
    $stmt->bind_param("i", $project_id);
    
    if (!$stmt->execute()) {
        return [
            'success' => false,
            'error' => "Evaluation failed: " . $stmt->error
        ];
    }
    
    // Get evaluation results
    $results_query = "SELECT 
        id,
        project_name,
        predicted_cost_risk_level,
        cost_ground_truth_label,
        cost_prediction_classification,
        cost_prediction_correct,
        predicted_time_risk_level,
        time_ground_truth_label,
        time_prediction_classification,
        time_prediction_correct,
        actual_cost_overrun_percentage,
        actual_time_overrun_percentage,
        evaluation_completed_at
    FROM construction_projects
    WHERE id = ?";
    
    $stmt = $conn->prepare($results_query);
    $stmt->bind_param("i", $project_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $evaluation = $result->fetch_assoc();
    
    return [
        'success' => true,
        'data' => [
            'project_id' => intval($evaluation['id']),
            'project_name' => $evaluation['project_name'],
            'cost_evaluation' => [
                'predicted' => $evaluation['predicted_cost_risk_level'],
                'actual' => $evaluation['cost_ground_truth_label'],
                'classification' => $evaluation['cost_prediction_classification'],
                'correct' => (bool)$evaluation['cost_prediction_correct'],
                'actual_overrun_pct' => floatval($evaluation['actual_cost_overrun_percentage'])
            ],
            'time_evaluation' => [
                'predicted' => $evaluation['predicted_time_risk_level'],
                'actual' => $evaluation['time_ground_truth_label'],
                'classification' => $evaluation['time_prediction_classification'],
                'correct' => (bool)$evaluation['time_prediction_correct'],
                'actual_overrun_pct' => floatval($evaluation['actual_time_overrun_percentage'])
            ],
            'evaluated_at' => $evaluation['evaluation_completed_at']
        ]
    ];
}
?>
