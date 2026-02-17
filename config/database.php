<?php
class Database {
    private $host = "localhost";
    private $db_name = "bulk_sms";
    private $username = "root";
    private $password = "";
    public $conn;
    
    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name,
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->conn->exec("set names utf8");
        } catch(PDOException $exception) {
            echo "Connection error: " . $exception->getMessage();
        }
        return $this->conn;
    }
}

// Create database connection
$database = new Database();
$db = $database->getConnection();
// Ensure compatibility with code expecting `$pdo`
$pdo = $db;

// Start session
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
?>