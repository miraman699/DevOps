<?php

declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;
use PDO;

final class AuthService
{
    public function __construct(private readonly PDO $pdo, private readonly int $tokenTtlSeconds = 86400)
    {
    }

    /**
     * @return array{user: array<string, mixed>, token: string}
     */
    public function register(string $name, string $email, string $password): array
    {
        $name = trim($name);
        $email = strtolower(trim($email));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new InvalidArgumentException('Name is required (max 80 characters)');
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('A valid email address is required');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Password must be at least 8 characters');
        }
        $exists = $this->pdo->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetchColumn() !== false) {
            throw new InvalidArgumentException('Email is already registered');
        }
        $stmt = $this->pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        $id = (int) $this->pdo->lastInsertId();

        return ['user' => $this->findUser($id) ?? [], 'token' => $this->issueToken($id)];
    }

    /**
     * @return array{user: array<string, mixed>, token: string}|null
     */
    public function login(string $email, string $password): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, password_hash FROM users WHERE email = ?');
        $stmt->execute([strtolower(trim($email))]);
        $row = $stmt->fetch();
        if (!is_array($row) || !password_verify($password, (string) $row['password_hash'])) {
            return null;
        }
        $id = (int) $row['id'];

        return ['user' => $this->findUser($id) ?? [], 'token' => $this->issueToken($id)];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function userForToken(?string $token): ?array
    {
        if ($token === null || $token === '') {
            return null;
        }
        $stmt = $this->pdo->prepare('SELECT user_id FROM api_tokens WHERE token_hash = ? AND expires_at > ?');
        $stmt->execute([hash('sha256', $token), time()]);
        $userId = $stmt->fetchColumn();

        return $userId === false ? null : $this->findUser((int) $userId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findUser(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT id, name, email, created_at FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    private function issueToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $stmt = $this->pdo->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)');
        $stmt->execute([$userId, hash('sha256', $token), time() + $this->tokenTtlSeconds]);

        return $token;
    }
}
