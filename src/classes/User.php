<?php
require_once __DIR__ . "/Database.php";

class User {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function login($username, $password) {
        $rows = $this->db->query(
            "SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1",
            [$username, $username]
        );
        if ($rows && password_verify($password, $rows[0]["password"])) {
            return $rows[0];
        }
        return false;
    }

    public function register($username, $email, $password) {
        $exists = $this->db->query(
            "SELECT id FROM users WHERE username = ? OR email = ?",
            [$username, $email]
        );
        if ($exists) return false;
        return $this->db->execute(
            "INSERT INTO users (username, email, password) VALUES (?, ?, ?)",
            [$username, $email, password_hash($password, PASSWORD_BCRYPT)]
        );
    }

    public function setRememberToken($userId, $token) {
        $this->db->execute(
            "UPDATE users SET remember_token = ? WHERE id = ?",
            [hash("sha256", $token), $userId]
        );
    }

    public function findByToken($token) {
        $rows = $this->db->query(
            "SELECT * FROM users WHERE remember_token = ? LIMIT 1",
            [hash("sha256", $token)]
        );
        return $rows ? $rows[0] : false;
    }

    public function findById($id) {
        $rows = $this->db->query(
            "SELECT * FROM users WHERE id = ? LIMIT 1",
            [$id]
        );
        return $rows ? $rows[0] : false;
    }

    public function clearToken($userId) {
        $this->db->execute(
            "UPDATE users SET remember_token = NULL WHERE id = ?",
            [$userId]
        );
    }

    public function updateProfileImage($userId, $path) {
        $this->db->execute(
            "UPDATE users SET profile_image = ? WHERE id = ?",
            [$path, $userId]
        );
    }
}
