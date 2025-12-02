<?php

namespace App\Services;

use App\Models\Company;

/**
 * OAuth Service for Genuka authentication
 */
class OAuthService
{
    private array $config;

    public function __construct()
    {
        $this->config = require __DIR__ . "/../../config/app.php";
    }

    /**
     * Handle OAuth callback from Genuka
     */
    public function handleCallback(
        string $code,
        string $companyId,
        string $timestamp,
        string $hmac,
        string $redirectTo,
    ): Company {
        // Verify HMAC signature
        $this->validateHmac($code, $companyId, $timestamp, $hmac, $redirectTo);

        // Validate timestamp
        $this->validateTimestamp($timestamp);

        // Exchange code for tokens
        $tokenData = $this->exchangeCodeForToken($code);

        // Fetch company info
        $companyInfo = $this->fetchCompanyInfo(
            $companyId,
            $tokenData["access_token"],
        );

        // Calculate token expiration
        $expiresInMinutes = (int) ($tokenData["expires_in_minutes"] ?? 60);
        $tokenExpiresAt = date("Y-m-d H:i:s", time() + $expiresInMinutes * 60);

        // Store company
        return Company::upsert([
            "id" => $companyId,
            "handle" => $companyInfo["handle"] ?? null,
            "name" => $companyInfo["name"] ?? "Company $companyId",
            "description" => $companyInfo["description"] ?? null,
            "logo_url" =>
                $companyInfo["logoUrl"] ?? ($companyInfo["logo_url"] ?? null),
            "authorization_code" => $code,
            "access_token" => $tokenData["access_token"],
            "refresh_token" => $tokenData["refresh_token"],
            "token_expires_at" => $tokenExpiresAt,
            "phone" =>
                $companyInfo["metadata"]["contact"] ??
                ($companyInfo["phone"] ?? null),
        ]);
    }

    /**
     * Refresh Genuka access token
     *
     * @param string $refreshToken
     *
     * @return array
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $url = $this->config["genuka"]["url"] . "/oauth/refresh";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode([
                "refresh_token" => $refreshToken,
                "client_id" => $this->config["genuka"]["client_id"],
                "client_secret" => $this->config["genuka"]["client_secret"],
            ]),
            CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => !$this->config["debug"],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \RuntimeException("Token refresh failed: $response");
        }

        $data = json_decode($response, true);

        return [
            "access_token" => $data["access_token"],
            "refresh_token" => $data["refresh_token"] ?? null,
            "expires_in_minutes" => $data["expires_in_minutes"] ?? 60,
        ];
    }

    /**
     * Validate HMAC signature
     */
    private function validateHmac(
        string $code,
        string $companyId,
        string $timestamp,
        string $hmac,
        string $redirectTo,
    ): void {
        $params = [
            "code" => $code,
            "company_id" => $companyId,
            "redirect_to" => $redirectTo,
            "timestamp" => $timestamp,
        ];

        ksort($params);
        $queryString = http_build_query($params);
        $expectedHmac = hash_hmac(
            "sha256",
            $queryString,
            $this->config["genuka"]["client_secret"],
        );

        if (!hash_equals($expectedHmac, $hmac)) {
            throw new \InvalidArgumentException("Invalid HMAC signature");
        }
    }

    /**
     * Validate timestamp
     */
    private function validateTimestamp(string $timestamp): void
    {
        $requestTime = (int) $timestamp;
        $currentTime = time();
        $age = abs($currentTime - $requestTime);

        if ($age > 300) {
            // 5 minutes
            throw new \InvalidArgumentException("Request timestamp expired");
        }
    }

    /**
     * Exchange authorization code for tokens
     * @param string $code
     *
     * @return array
     */
    private function exchangeCodeForToken(string $code): array
    {
        $url = $this->config["genuka"]["url"] . "/oauth/token";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                "grant_type" => "authorization_code",
                "code" => $code,
                "client_id" => $this->config["genuka"]["client_id"],
                "client_secret" => $this->config["genuka"]["client_secret"],
                "redirect_uri" => $this->config["genuka"]["redirect_uri"],
            ]),
            CURLOPT_HTTPHEADER => [
                "Content-Type: application/x-www-form-urlencoded",
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => !$this->config["debug"],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \RuntimeException("Token exchange failed: $response");
        }

        $data = json_decode($response, true);

        if (!isset($data["access_token"])) {
            throw new \RuntimeException("Access token not found in response");
        }

        return [
            "access_token" => $data["access_token"],
            "refresh_token" => $data["refresh_token"] ?? null,
            "expires_in_minutes" => $data["expires_in_minutes"] ?? 60,
        ];
    }

    /**
     * Fetch company info from Genuka API
     *
     * @param string $accessToken
     * @param string $companyId
     *
     * @return array
     */
    private function fetchCompanyInfo(
        string $companyId,
        string $accessToken,
    ): array {
        $url = $this->config["genuka"]["url"] . "/companies/$companyId";

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $accessToken,
                "Content-Type: application/json",
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_SSL_VERIFYPEER => !$this->config["debug"],
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            // Return minimal info if API call fails
            return ["name" => "Company $companyId"];
        }

        return json_decode($response, true) ?: ["name" => "Company $companyId"];
    }

    /**
     * Validate that all required parameters are present
     */
    public function validateCallbackParams(
        ?string $code,
        ?string $companyId,
        ?string $timestamp,
        ?string $hmac,
    ): bool {
        return !empty($code) &&
            !empty($companyId) &&
            !empty($timestamp) &&
            !empty($hmac);
    }
}
