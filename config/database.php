<?php
class Database {
    private $host;
    private $port;
    private $db_name;
    private $username;
    private $password;
    public $conn;

    // Local e .env file thakle load kore (Render e env var already set thake)
    private function loadEnvFile() {
        $file = __DIR__ . '/../.env';
        if (!is_readable($file)) return;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            list($k, $v) = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v, " \t\"'");
            if (getenv($k) === false) {
                putenv("$k=$v");
                $_ENV[$k] = $v;
            }
        }
    }

    private function env($key, $default = '') {
        $v = getenv($key);
        if ($v === false || $v === '') {
            $v = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
        }
        return $v;
    }

    public function __construct() {
        $this->loadEnvFile();
        $this->host     = $this->env('DB_HOST', '127.0.0.1');
        $this->port     = $this->env('DB_PORT', '3306');
        $this->db_name  = $this->env('DB_NAME');
        $this->username = $this->env('DB_USER');
        $this->password = $this->env('DB_PASS');
    }

    public function getConnection() {
        $this->conn = null;
        try {
            $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->db_name};charset=utf8mb4";
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ];

            // Cloud DB (Aiven/TiDB etc.) e SSL lagle Render env e DB_SSL=true dao
            if ($this->env('DB_SSL') === 'true') {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $this->env('DB_SSL_CA', '/etc/ssl/certs/ca-certificates.crt');
                $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
            }

            $this->conn = new PDO($dsn, $this->username, $this->password, $options);
        } catch (PDOException $exception) {
            error_log("Connection error: " . $exception->getMessage() . " | host={$this->host} port={$this->port} db={$this->db_name} user={$this->username}");
        }
        return $this->conn;
    }
}
