<?php
/**
 * Construction Risk Prediction API
 * 
 * This endpoint provides real-time risk assessment for construction projects
 * using trained ML models for cost overrun and time delay risks.
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit();
}

try {
    // Get input data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }
    
    // Validate required fields
    $required_fields = [
        'plot_size_sqft',
        'building_size_sqft', 
        'num_floors',
        'budget_amount',
        'num_bedrooms',
        'num_bathrooms'
    ];
    
    foreach ($required_fields as $field) {
        if (!isset($input[$field]) || !is_numeric($input[$field])) {
            throw new Exception("Missing or invalid field: $field");
        }
    }
    
    // Prepare Python script path
    $ml_dir = dirname(__DIR__, 2) . '/ml';
    $python_script = $ml_dir . '/predict_risks_api.py';
    
    // Create temporary input file
    $temp_input = tempnam(sys_get_temp_dir(), 'risk_input_');
    file_put_contents($temp_input, json_encode($input));
    
    // Execute Python prediction script
    $command = "python \"$python_script\" \"$temp_input\" 2>&1";
    $output = shell_exec($command);
    
    // Clean up temporary file
    unlink($temp_input);
    
    if ($output === null) {
        throw new Exception('Failed to execute Python script');
    }
    
    // Parse Python output
    $result = json_decode(trim($output), true);
    
    if (!$result) {
        throw new Exception('Invalid Python script output: ' . $output);
    }
    
    if (isset($result['error'])) {
        throw new Exception($result['error']);
    }
    
    // Return successful prediction
    echo json_encode([
        'success' => true,
        'data' => $result,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}
?>