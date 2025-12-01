<?php
require_once 'config.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'backup') {
    $password = $_POST['password'];
    $user_id = $_SESSION['user_id'];
    
    // Verify password
    $user_sql = "SELECT password, full_name FROM users WHERE id = $user_id";
    $user_result = $conn->query($user_sql);
    $user = $user_result->fetch_assoc();
    
    if (!password_verify($password, $user['password'])) {
        $_SESSION['error'] = 'Invalid password. Backup cancelled.';
        header('Location: backup.php');
        exit();
    }
    
    // Create backup directory if it doesn't exist
    $backup_path = 'backups/';
    if (!file_exists($backup_path)) {
        mkdir($backup_path, 0777, true);
    }
    
    // Create backup data structure
    $backup_data = [
        'metadata' => [
            'system' => 'CICS Funds Management',
            'backup_date' => date('Y-m-d H:i:s'),
            'backup_timestamp' => time(),
            'performed_by' => [
                'user_id' => $user_id,
                'full_name' => $user['full_name']
            ],
            'system_info' => [
                'php_version' => PHP_VERSION,
                'mysql_version' => $conn->get_server_info(),
                'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'N/A'
            ]
        ],
        'database' => []
    ];
    
    // Use your actual table names from your database
    $tables = ['users', 'collections', 'disbursements', 'backups'];
    
    foreach ($tables as $table) {
        $result = $conn->query("SELECT * FROM $table");
        $table_data = [];
        
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                // Convert any NULL values to empty strings for better JSON handling
                foreach ($row as $key => $value) {
                    if ($value === null) {
                        $row[$key] = '';
                    }
                }
                $table_data[] = $row;
            }
        }
        
        $backup_data['database'][$table] = [
            'record_count' => count($table_data),
            'data' => $table_data
        ];
    }
    
    // Add table structure information
    $backup_data['database_structure'] = [];
    foreach ($tables as $table) {
        $structure_result = $conn->query("DESCRIBE $table");
        $table_structure = [];
        
        if ($structure_result) {
            while ($structure = $structure_result->fetch_assoc()) {
                $table_structure[] = $structure;
            }
        }
        
        $backup_data['database_structure'][$table] = $table_structure;
    }
    
    // Add summary statistics
    $backup_data['summary'] = [
        'total_collections' => $conn->query("SELECT COUNT(*) as count FROM collections")->fetch_assoc()['count'],
        'total_disbursements' => $conn->query("SELECT COUNT(*) as count FROM disbursements")->fetch_assoc()['count'],
        'total_users' => $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'],
        'total_backups' => $conn->query("SELECT COUNT(*) as count FROM backups")->fetch_assoc()['count'],
        'total_collections_amount' => $conn->query("SELECT SUM(amount) as total FROM collections")->fetch_assoc()['total'] ?? 0,
        'total_disbursements_amount' => $conn->query("SELECT SUM(amount) as total FROM disbursements")->fetch_assoc()['total'] ?? 0,
        'current_balance' => ($conn->query("SELECT SUM(amount) as total FROM collections")->fetch_assoc()['total'] ?? 0) - 
                           ($conn->query("SELECT SUM(amount) as total FROM disbursements")->fetch_assoc()['total'] ?? 0)
    ];
    
    // Generate backup filename
    $backup_file = 'cics_backup_' . date('Y-m-d_H-i-s') . '.json';
    $full_path = $backup_path . $backup_file;
    
    // Save JSON file with pretty printing for readability
    $json_data = json_encode($backup_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
    if (file_put_contents($full_path, $json_data)) {
        // Record backup in database
        $sql = "INSERT INTO backups (backup_file, performed_by) VALUES ('$backup_file', $user_id)";
        
        if ($conn->query($sql)) {
            $_SESSION['success'] = 'JSON Backup completed successfully. File saved as: ' . $backup_file;
        } else {
            $_SESSION['error'] = 'Backup created but failed to record in database.';
        }
    } else {
        $_SESSION['error'] = 'Failed to create backup file. Check directory permissions.';
    }
    
    header('Location: backup.php');
    exit();
}
?>