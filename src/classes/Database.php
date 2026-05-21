<?php
class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $host = getenv("DB_HOST") ?: "db";
        $user = getenv("DB_USER") ?: "root";
        $pass = getenv("DB_PASS") ?: "rootpass";
        $name = getenv("DB_NAME") ?: "proiect_db";
        $dsn = "mysql:host=$host;dbname=$name;charset=utf8mb4";
        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    public static function getInstance() {
        if (!self::$instance) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function query($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function execute($sql, $params = []) {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $last = (int)$this->pdo->lastInsertId();
        return $last ? $last : $stmt->rowCount();
    }
}
