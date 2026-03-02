<?php
/**
 * Get AI Evaluation Metrics API
 * 
 * Purpose: Retrieve real-world performance metrics for AI predictions
 * Called by: Admin dashboard, analytics pages
 * 
 * Features:
 * - Returns confusion matrix (TP, FP, TN, FN)
 * - Calculates accuracy, precision, recall, F1 score
 * - Supports filtering by date range
 * - Shows both cost and time prediction metrics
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

// Only allow GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'error' => 'Method not allowed. Use GET.'
    ]);
    exit();
}

// Get query parameters
$action = $_GET['action'] ?? 'latest';
$metric_type = $_GET['metric_type'] ?? 'both'; // 'cost', 'time', or 'both'
$start_date = $_GET['start_date'] ?? null;
$end_date = $_GET['end_date'] ?? null;

try {
    $database = new Database();
    $conn = $database->getConnection();
    
    $response = [
        'success' => true,
        'data' => []
    ];
    
    switch ($action) {
        case 'latest':
            // Get latest evaluation metrics
            $query = "SELECT * FROM v_latest_evaluation_metrics";
            
            if ($metric_type !== 'both') {
                $query .= " WHERE metric_type = ?";
            }
            
            $stmt = $conn->prepare($query);
            
            if ($metric_type !== 'both') {
                $stmt->bind_param("s", $metric_type);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $metrics = [];
            while ($row = $result->fetch_assoc()) {
                $metrics[] = $row;
            }
            
            $response['data']['metrics'] = $metrics;
            $stmt->close();
            break;
            
        case 'confusion_matrix':
            // Get confusion matrix summary
            $query = "SELECT * FROM v_confusion_matrix_summary";
            $result = $conn->query($query);
            
            $matrices = [];
            while ($row = $result->fetch_assoc()) {
                $matrices[] = $row;
            }
            
            $response['data']['confusion_matrices'] = $matrices;
            break;
            
        case 'calculate':
            // Trigger calculation of aggregate metrics
            $calc_query = "CALL calculate_aggregate_metrics()";
            $result = $conn->query($calc_query);
            
            $metrics = [];
            while ($row = $result->fetch_assoc()) {
                $metrics[] = $row;
            }
            
            $response['data']['calculated_metrics'] = $metrics;
            $response['message'] = 'Metrics calculated successfully';
            break;
            
        case 'history':
            // Get historical metrics
            $query = "SELECT * FROM ai_evaluation_metrics WHERE 1=1";
            $params = [];
            $types = "";
            
            if ($metric_type !== 'both') {
                $query .= " AND metric_type = ?";
                $params[] = $metric_type;
                $types .= "s";
            }
            
            if ($start_date) {
                $query .= " AND evaluation_date >= ?";
                $params[] = $start_date;
                $types .= "s";
            }
            
            if ($end_date) {
                $query .= " AND evaluation_date <= ?";
                $params[] = $end_date;
                $types .= "s";
            }
            
            $query .= " ORDER BY evaluation_date DESC, metric_type";
            
            $stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $history = [];
            while ($row = $result->fetch_assoc()) {
                // Convert decimals to percentages
                $row['accuracy_pct'] = round($row['accuracy'] * 100, 2);
                $row['precision_pct'] = round($row['precision_score'] * 100, 2);
                $row['recall_pct'] = round($row['recall_score'] * 100, 2);
                $row['f1_score_pct'] = round($row['f1_score'] * 100, 2);
                
                $history[] = $row;
            }
            
            $response['data']['history'] = $history;
            $stmt->close();
            break;
            
        case 'project_performance':
            // Get individual project performance
            $query = "SELECT * FROM v_ai_prediction_performance";
            $conditions = [];
            $params = [];
            $types = "";
            
            if (isset($_GET['project_id'])) {
                $conditions[] = "project_id = ?";
                $params[] = intval($_GET['project_id']);
                $types .= "i";
            }
            
            if (isset($_GET['status'])) {
                $conditions[] = "status = ?";
                $params[] = $_GET['status'];
                $types .= "s";
            }
            
            if (isset($_GET['correct_only']) && $_GET['correct_only'] === 'true') {
                $conditions[] = "(cost_prediction_correct = 1 OR time_prediction_correct = 1)";
            }
            
            if (isset($_GET['incorrect_only']) && $_GET['incorrect_only'] === 'true') {
                $conditions[] = "(cost_prediction_correct = 0 OR time_prediction_correct = 0)";
            }
            
            if (!empty($conditions)) {
                $query .= " WHERE " . implode(" AND ", $conditions);
            }
            
            $query .= " ORDER BY evaluation_completed_at DESC LIMIT 100";
            
            $stmt = $conn->prepare($query);
            
            if (!empty($params)) {
                $stmt->bind_param($types, ...$params);
            }
            
            $stmt->execute();
            $result = $stmt->get_result();
            
            $projects = [];
            while ($row = $result->fetch_assoc()) {
                $projects[] = $row;
            }
            
            $response['data']['projects'] = $projects;
            $response['data']['count'] = count($projects);
            $stmt->close();
            break;
            
        case 'config':
            // Get current configuration
            $query = "SELECT * FROM ai_evaluation_config ORDER BY config_key";
            $result = $conn->query($query);
            
            $config = [];
            while ($row = $result->fetch_assoc()) {
                $config[$row['config_key']] = [
                    'value' => $row['config_value'],
                    'description' => $row['description'],
                    'updated_at' => $row['updated_at']
                ];
            }
            
            $response['data']['config'] = $config;
            break;
            
        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid action. Valid actions: latest, confusion_matrix, calculate, history, project_performance, config'
            ]);
            exit();
    }
    
    http_response_code(200);
    echo json_encode($response);
    
    $conn->close();
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Server error: ' . $e->getMessage()
    ]);
}
?>
