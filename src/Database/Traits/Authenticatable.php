<?php
namespace VLight\Database\Traits;

/**
 * **Authenticatable Trait**
 *
 * Password and API-token helpers for a user model. The table needs a
 * `password` column, and `auth_token` / `token_expires_at` (nullable) for tokens.
 * Tokens are stored as SHA-256 hashes: the plain token is only returned once.
 *
 * Example:
 *   $users = new Users();
 *   $users->setPassword($id, 'secret');
 *   $user = $users->where('email', $email)->first();
 *   if ($user && $users->checkPassword('secret', $user)) {
 *       $token = $users->generateAuthToken($user['id']);
 *   }
 *   $user = $users->findByToken($token);   // later requests
 *   $users->logout($user['id']);
 */
trait Authenticatable
{
    /**
     * The timestamp when the object was authenticated (in memory only).
     *
     * @var string|null
     */
    protected $authenticated_at;

    /**
     * Mark this instance as authenticated (in memory only).
     *
     * @return $this
     */
    public function authenticate()
    {
        $this->authenticated_at = date('Y-m-d H:i:s');
        return $this;
    }

    /**
     * Whether authenticate() was called on this instance.
     */
    public function isAuthenticated(): bool
    {
        return $this->authenticated_at !== null;
    }

    /**
     * Hash a plain password (password_hash, PASSWORD_DEFAULT).
     */
    public function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /**
     * Verify a plain password against a user row (its `password`) or a hash.
     *
     * @param array|string|null $userOrHash
     */
    public function checkPassword(string $password, $userOrHash): bool
    {
        $hash = is_array($userOrHash) ? ($userOrHash['password'] ?? null) : $userOrHash;
        return is_string($hash) && $hash !== '' && password_verify($password, $hash);
    }

    /**
     * Hash and store a new password for the user with this ID.
     *
     * @param int|string $id
     * @return mixed
     */
    public function setPassword($id, string $password)
    {
        return $this->updateRow($id, ['password' => $this->hashPassword($password)]);
    }

    /**
     * Create a token for the user with this ID, store its hash, and return the plain token.
     *
     * @param int|string $id
     * @param int $ttl Lifetime in seconds.
     */
    public function generateAuthToken($id, int $ttl = 3600): string
    {
        $token = bin2hex(random_bytes(32));
        $this->updateRow($id, [
            'auth_token' => hash('sha256', $token),
            'token_expires_at' => date('Y-m-d H:i:s', time() + $ttl),
        ]);
        return $token;
    }

    /**
     * The user row for a valid, unexpired token, or null.
     */
    public function findByToken(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        $result = $this->adapter->query(
            "SELECT * FROM {$this->table} WHERE auth_token = ? AND token_expires_at > ?",
            [hash('sha256', $token), date('Y-m-d H:i:s')]
        );
        $row = $this->adapter->fetch($result);
        return is_array($row) ? $row : null;
    }

    /**
     * Whether the token belongs to a user and hasn't expired.
     */
    public function checkToken(string $token): bool
    {
        return $this->findByToken($token) !== null;
    }

    /**
     * Clear the token of the user with this ID.
     *
     * @param int|string $id
     */
    public function logout($id): void
    {
        $this->updateRow($id, ['auth_token' => null, 'token_expires_at' => null]);
    }
}
