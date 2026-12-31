<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use App\Models\Company;

/**
 * Session Service for JWT-based double cookie authentication
 *
 * Uses two HTTP-only cookies:
 * - session: Short-lived (7 hours) for accessing protected routes
 * - refresh_session: Long-lived (30 days) for refreshing expired sessions
 */
class SessionService
{
    private const string SESSION_COOKIE_NAME = "session";
    private const string REFRESH_COOKIE_NAME = "refresh_session";
    private const SESSION_MAX_AGE = 60 * 60 * 7; // 7 hours
    private const REFRESH_MAX_AGE = 60 * 60 * 24 * 30; // 30 days

    private string $secret;
    private bool $isProduction;

    public function __construct()
    {
        $config = require __DIR__ . "/../../config/app.php";
        $this->secret = $config["session_secret"];

        if (strlen($this->secret) < 32) {
            throw new \RuntimeException("SESSION_SECRET is missing or shorter than 32 characters");
        }
        $this->isProduction = $config["env"] === "production";
    }

    /**
     * Create both session and refresh cookies
     */
    public function createSession(string $companyId): void
    {
        $now = time();

        // Create session token (7h)
        $sessionPayload = [
            "companyId" => $companyId,
            "type" => "session",
            "iat" => $now,
            "exp" => $now + self::SESSION_MAX_AGE,
        ];
        $sessionToken = JWT::encode($sessionPayload, $this->secret, "HS256");

        // Create refresh token (30 days)
        $refreshPayload = [
            "companyId" => $companyId,
            "type" => "refresh",
            "iat" => $now,
            "exp" => $now + self::REFRESH_MAX_AGE,
        ];
        $refreshToken = JWT::encode($refreshPayload, $this->secret, "HS256");

        // Set session cookie
        $this->setCookie(
            self::SESSION_COOKIE_NAME,
            $sessionToken,
            $now + self::SESSION_MAX_AGE,
        );

        // Set refresh cookie
        $this->setCookie(
            self::REFRESH_COOKIE_NAME,
            $refreshToken,
            $now + self::REFRESH_MAX_AGE,
        );
    }

    /**
     * Verify JWT token
     */
    private function verifyJwt(string $token): ?array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret, "HS256"));
            return (array) $decoded;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Verify refresh token and return companyId
     */
    public function verifyRefreshToken(): ?string
    {
        $token = $_COOKIE[self::REFRESH_COOKIE_NAME] ?? null;

        if (!$token) {
            return null;
        }

        $payload = $this->verifyJwt($token);

        if (!$payload || ($payload["type"] ?? null) !== "refresh") {
            return null;
        }

        return $payload["companyId"] ?? null;
    }

    /**
     * Get current company ID from session cookie
     */
    public function getCurrentCompanyId(): ?string
    {
        $token = $_COOKIE[self::SESSION_COOKIE_NAME] ?? null;

        if (!$token) {
            return null;
        }

        $payload = $this->verifyJwt($token);

        if (!$payload || ($payload["type"] ?? null) !== "session") {
            return null;
        }

        return $payload["companyId"] ?? null;
    }

    /**
     * Get authenticated company from current request
     */
    public function getAuthenticatedCompany(): ?Company
    {
        $companyId = $this->getCurrentCompanyId();

        if (!$companyId) {
            return null;
        }

        return Company::find($companyId);
    }

    /**
     * Check if user is authenticated
     */
    public function isAuthenticated(): bool
    {
        return $this->getCurrentCompanyId() !== null;
    }

    /**
     * Destroy both session and refresh cookies
     */
    public function destroySession(): void
    {
        $this->deleteCookie(self::SESSION_COOKIE_NAME);
        $this->deleteCookie(self::REFRESH_COOKIE_NAME);
    }

    /**
     * Set HTTP-only cookie
     */
    private function setCookie(string $name, string $value, int $expires): void
    {
        setcookie($name, $value, [
            "expires" => $expires,
            "path" => "/",
            "secure" => $this->isProduction,
            "httponly" => true,
            "samesite" => "Lax",
        ]);
    }

    /**
     * Delete cookie
     */
    private function deleteCookie(string $name): void
    {
        setcookie($name, "", [
            "expires" => time() - 3600,
            "path" => "/",
            "secure" => $this->isProduction,
            "httponly" => true,
            "samesite" => "Lax",
        ]);

        unset($_COOKIE[$name]);
    }

    /**
     * Get session cookie name
     */
    public static function getSessionCookieName(): string
    {
        return self::SESSION_COOKIE_NAME;
    }

    /**
     * Get refresh cookie name
     */
    public static function getRefreshCookieName(): string
    {
        return self::REFRESH_COOKIE_NAME;
    }
}
