<?php
/**
 * Get AI Evaluation Metrics API
 * 
 * Purpose: Retrieve real-world performance metrics for AI predictions
 * Returns confusion matrix, accuracy, precision, recall, F1 score
 * 
 * Method: GET
 * Authentication: Required (admin or contractor)
 * 
 * Query Parameters:
 * - metric_type: 'cost' or 'time' or 'both' (default: 'both')
 * - date_from: Start date for metrics (optional)
 * - date_to: End date for metrics (optional)
 * - include_breakdown: Include confusion matrix breakdown (default: true)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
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

// Only admin and contractors can view metrics
if (!in_array($user_role, ['admin', 'contractor'])) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'error' => 'Insufficient permissions. Admin or contractor role required.'
    ]);
    exit();
}

// ============================================================================
// Input Parameters
// ============================================================================

$metric_type = isset($_GET['metric_type']) ? $_GET['metric_type'] : 'both';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : null;
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : null;
$include_breakdown = isset($_GET['include_breakdown']) ? 
    filter_var($_GET['include_breakdown'], FILTER_VALIDATE_BOOLEAN) : true;

// Validate metric_type
if (!in_array($metric_type, ['cost', 'time', 'both'])) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'Invalid metric_type. Must be cost, time, or both'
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
// Get Latest Metrics
// ============================================================================

$response = [
    'success' => true,
    'data' => [],
    'metadata' => [
        'generated_at' => date('Y-m-d H:i:s'),
        'metric_type' => $metric_type
    ]
];

// Build query based on metric type
$metrics_query = "SELECT * FROM v_latest_ai_metrics WHERE 1=1";

if ($metric_type !== 'both') {
    $metrics_query .= " AND metric_type = ?";
}

if ($date_from) {
    $metrics_query .= " AND evaluation_date >= ?";
}

if ($date_to) {
    $metrics_query .= " AND evaluation_date <= ?";
}

$metrics_query .= " ORDER BY metric_type, evaluation_date DESC";

$stmt = $conn->prepare($metrics_query);

// Bind parameters dynamically
$params = [];
$types = '';

if ($metric_type !== 'both') {
    $params[] = $metric_type;
    $types .= 's';
}

if ($date_from) {
    $params[] = $date_from;
    $types .= 's';
}

if ($date_to) {
    $params[] = $date_to;
    $types .= 's';
}

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$metrics = [];
while ($row = $result->fetch_assoc()) {
    $metrics[] = [
        'metric_type' => $row['metric_type'],
        'evaluation_date' => $row['evaluation_date'],
        'total_projects' => intval($row['total_projects']),
        'confusion_matrix' => [
            'true_positives' => intval($row['true_positives']),
            'false_positives' => intval($row['false_positives']),
            'true_negatives' => intval($row['true_negatives']),
            'false_negatives' => intval($row['false_negatives'])
        ],
        'performance_metrics' => [
            'accuracy' => floatval($row['accuracy']),
            'precision' => floatval($row['precision_score']),
            'recall' => floatval($row['recall_score']),
            'f1_score' => floatval($row['f1_score']),
            'specificity' => floatval($row['specificity']),
            'false_positive_rate' => floatval($row['false_positive_rate'])
        ],
        'created_at' => $row['created_at']
    ];
}

$response['data']['metrics'] = $metrics;


// ============================================================================
// Get Confusion Matrix Breakdown (if requested)
// ============================================================================

if ($include_breakdown) {
    $breakdown_query = "SELECT * FROM v_confusion_matrix_breakdown";
    
    if ($metric_type !== 'both') {
        $breakdown_query .= " WHERE metric_type = ?";
    }
    
    $breakdown_query .= " ORDER BY metric_type, classification";
    
    $stmt = $conn->prepare($breakdown_query);
    
    if ($metric_type !== 'both') {
        $stmt->bind_param("s", $metric_type);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $breakdown = [];
    while ($row = $result->fetch_assoc()) {
        if (!isset($breakdown[$row['metric_type']])) {
            $breakdown[$row['metric_type']] = [];
        }
        $breakdown[$row['metric_type']][] = [
            'classification' => $row['classification'],
            'count' => intval($row['count']),
            'percentage' => floatval($row['percentage'])
        ];
    }
    
    $response['data']['breakdown'] = $breakdown;
}

// ============================================================================
// Get Configuration (thresholds)
// ============================================================================

$config_query = "SELECT config_key, config_value, description 
                 FROM ai_evaluation_config 
                 WHERE config_key IN ('cost_overrun_threshold', 'time_overrun_threshold', 'model_version')";

$result = $conn->query($config_query);
$config = [];

while ($row = $result->fetch_assoc()) {
    $config[$row['config_key']] = [
        'value' => $row['config_value'],
        'description' => $row['description']
    ];
}

$response['data']['configuration'] = $config;

// ============================================================================
// Get Summary Statistics
// ============================================================================

$summary_query = "SELECT 
    COUNT(*) as total_evaluated_projects,
    SUM(CASE WHEN cost_prediction_correct = 1 THEN 1 ELSE 0 END) as cost_correct_count,
    SUM(CASE WHEN time_prediction_correct = 1 THEN 1 ELSE 0 END) as time_correct_count,
    SUM(CASE WHEN cost_prediction_correct = 1 AND time_prediction_correct = 1 THEN 1 ELSE 0 END) as both_correct_count,
    COUNT(DISTINCT model_version) as model_versions_used,
    MIN(evaluation_completed_at) as first_evaluation,
    MAX(evaluation_completed_at) as latest_evaluation
FROM construction_projects
WHERE evaluation_completed_at IS NOT NULL";

$result = $conn->query($summary_query);
$summary = $result->fetch_assoc();

$response['data']['summary'] = [
    'total_evaluated_projects' => intval($summary['total_evaluated_projects']),
    'cost_predictions_correct' => intval($summary['cost_correct_count']),
    'time_predictions_correct' => intval($summary['time_correct_count']),
    'both_predictions_correct' => intval($summary['both_correct_count']),
    'model_versions_used' => intval($summary['model_versions_used']),
    'first_evaluation_date' => $summary['first_evaluation'],
    'latest_evaluation_date' => $summary['latest_evaluation']
];

// ============================================================================
// Get Recent Evaluations (last 10)
// ============================================================================

$recent_query = "SELECT 
    cp.id as project_id,
    cp.project_name,
    cp.predicted_cost_risk_level,
    cp.cost_ground_truth_label,
    cp.cost_prediction_classification,
    cp.predicted_time_risk_level,
    cp.time_ground_truth_label,
    cp.time_prediction_classification,
    cp.evaluation_completed_at
FROM construction_projects cp
WHERE cp.evaluation_completed_at IS NOT NULL
ORDER BY cp.evaluation_completed_at DESC
LIMIT 10";

$result = $conn->query($recent_query);
$recent_evaluations = [];

while ($row = $result->fetch_assoc()) {
    $recent_evaluations[] = [
        'project_id' => intval($row['project_id']),
        'project_name' => $row['project_name'],
        'cost' => [
            'predicted' => $row['predicted_cost_risk_level'],
            'actual' => $row['cost_ground_truth_label'],
            'classification' => $row['cost_prediction_classification']
        ],
        'time' => [
            'predicted' => $row['predicted_time_risk_level'],
            'actual' => $row['time_ground_truth_label'],
            'classification' => $row['time_prediction_classification']
        ],
        'evaluated_at' => $row['evaluation_completed_at']
    ];
}

$response['data']['recent_evaluations'] = $recent_evaluations;

// ============================================================================
// Calculate Interpretation
// ============================================================================

$interpretation = [];

foreach ($metrics as $metric) {
    $type = $metric['metric_type'];
    $perf = $metric['performance_metrics'];
    
    $quality = 'Poor';
    if ($perf['f1_score'] >= 90) {
        $quality = 'Excellent';
    } elseif ($perf['f1_score'] >= 80) {
        $quality = 'Good';
    } elseif ($perf['f1_score'] >= 70) {
        $quality = 'Fair';
    }
    
    $interpretation[$type] = [
        'overall_quality' => $quality,
        'f1_score' => $perf['f1_score'],
        'interpretation' => [
            'accuracy' => $perf['accuracy'] . '% of predictions were correct overall',
            'precision' => $perf['precision'] . '% of High risk predictions were actually High',
            'recall' => $perf['recall'] . '% of actual High risk projects were predicted as High',
            'f1_score' => 'Balanced score of ' . $perf['f1_score'] . '% (' . $quality . ')'
        ],
        'recommendations' => generateRecommendations($perf)
    ];
}

$response['data']['interpretation'] = $interpretation;

// ============================================================================
// Success Response
// ============================================================================

http_response_code(200);
echo json_encode($response, JSON_PRETTY_PRINT);

$conn->close();

// ============================================================================
// Helper Functions
// ============================================================================

function generateRecommendations($metrics) {
    $recommendations = [];
    
    if ($metrics['accuracy'] < 80) {
        $recommendations[] = 'Consider retraining models with more recent project data';
    }
    
    if ($metrics['precision'] < 70) {
        $recommendations[] = 'High false positive rate - model may be too conservative';
    }
    
    if ($metrics['recall'] < 70) {
        $recommendations[] = 'High false negative rate - model may be missing risky projects';
    }
    
    if ($metrics['f1_score'] >= 90) {
        $recommendations[] = 'Model performance is excellent - continue monitoring';
    }
    
    if (empty($recommendations)) {
        $recommendations[] = 'Model performance is acceptable - continue monitoring';
    }
    
    return $recommendations;
}
?>
