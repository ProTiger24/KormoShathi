<?php
class Database {
    private $host = '127.0.0.1';
    private $db_name = 'kormoshathi';
    private $username = 'root';
    private $password = 'Abdul123'; // সরাসরি পাসওয়ার্ড বসানো হলো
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
        } catch(PDOException $exception) {
            error_log("Connection error: " . $exception->getMessage());
        }
        return $this->conn;
    }
}
?>
