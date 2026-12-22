<?php
// config/database.php — PDO singleton connection
class Database {
    private $host     = "127.0.0.1";
    private $port     = 3307;
    private $dbname   = "price_plot";
    private $username = "root";
    private $password = "";
    private static $instance = null;
    private $conn;

    private function __construct() {
        try {
            if ($file = getenv('PRICELENS_SQLITE')) {
                $this->conn = new PDO('sqlite:' . $file, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $this->conn->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
                if ((int)$this->conn->query('PRAGMA user_version')->fetchColumn() === 0) {
                    $this->conn->beginTransaction();
                    $this->conn->exec(file_get_contents(__DIR__ . '/../database/portable.sql'));
                    $this->conn->exec('PRAGMA user_version=1');
                    $this->conn->commit();
                }
                return;
            }
            $this->conn = new PDO(
                "mysql:host={$this->host};port={$this->port};dbname={$this->dbname};charset=utf8mb4",
                $this->username,
                $this->password,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            error_log($e->getMessage());
            echo json_encode(['success' => false, 'error' => 'Database unavailable']);
            exit(1);
        }
    }

    public static function isPortable(): bool {
        return self::getConnection()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    }

    public static function getConnection(): PDO {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance->conn;
    }
}
