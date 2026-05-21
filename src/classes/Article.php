<?php
require_once __DIR__ . "/Database.php";

class Article {
    private $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    public function getAll() {
        return $this->db->query(
            "SELECT a.*, u.username FROM articles a
             JOIN users u ON a.user_id = u.id
             ORDER BY a.created_at DESC"
        );
    }

    public function search($term) {
        $like = "%$term%";
        return $this->db->query(
            "SELECT a.*, u.username FROM articles a
             JOIN users u ON a.user_id = u.id
             WHERE a.title LIKE ? OR a.content LIKE ?
             ORDER BY a.created_at DESC",
            [$like, $like]
        );
    }

    public function findById($id) {
        $rows = $this->db->query(
            "SELECT a.*, u.username FROM articles a
             JOIN users u ON a.user_id = u.id
             WHERE a.id = ? LIMIT 1",
            [$id]
        );
        return $rows ? $rows[0] : false;
    }

    public function create($userId, $title, $content, $imagePath, $imageUrl) {
        return $this->db->execute(
            "INSERT INTO articles (user_id, title, content, image_path, image_url)
             VALUES (?, ?, ?, ?, ?)",
            [$userId, $title, $content, $imagePath, $imageUrl]
        );
    }

    public function update($id, $title, $content, $imagePath, $imageUrl) {
        if ($imagePath) {
            $this->db->execute(
                "UPDATE articles SET title=?, content=?, image_path=?, image_url=? WHERE id=?",
                [$title, $content, $imagePath, $imageUrl, $id]
            );
        } else {
            $this->db->execute(
                "UPDATE articles SET title=?, content=?, image_url=? WHERE id=?",
                [$title, $content, $imageUrl, $id]
            );
        }
    }

    public function delete($id) {
        $this->db->execute("DELETE FROM articles WHERE id = ?", [$id]);
    }

    public function getByUser($userId) {
        return $this->db->query(
            "SELECT * FROM articles WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );
    }
}
