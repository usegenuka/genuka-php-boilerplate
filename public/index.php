<?php

/**
 * Genuka PHP Boilerplate - Entry Point
 *
 * Simple router for API endpoints
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;
use App\Services\SessionService;
use App\Services\OAuthService;
use App\Services\SignedWebhook;
use App\Models\Company;

// Load environment variables
$dotenv = Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

// Get request info
$method = $_SERVER['REQUEST_METHOD'];
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// Helper functions
function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function redirect(string $url): void
{
    header("Location: $url");
    exit;
}

// Routes
try {
    switch (true) {
        // Home
        case $uri === '/' && $method === 'GET':
            $sessionService = new SessionService();
            $company = $sessionService->getAuthenticatedCompany();

            if ($company) {
                json_response([
                    'message' => "Bienvenue, {$company->name}!",
                    'authenticated' => true,
                    'company' => [
                        'id' => $company->id,
                        'name' => $company->name,
                        'handle' => $company->handle,
                    ],
                ]);
            }

            json_response([
                'message' => 'Bienvenue sur Genuka PHP Boilerplate',
                'authenticated' => false,
                'hint' => 'Installez l\'app via Genuka pour vous connecter',
            ]);
            break;

        // Health check
        case $uri === '/health' && $method === 'GET':
            json_response([
                'status' => 'ok',
                'service' => 'Genuka PHP Boilerplate',
            ]);
            break;

        // OAuth Callback
        case $uri === '/api/auth/callback' && $method === 'GET':
            $code = $_GET['code'] ?? null;
            $companyId = $_GET['company_id'] ?? null;
            $timestamp = $_GET['timestamp'] ?? null;
            $hmac = $_GET['hmac'] ?? null;
            $redirectTo = $_GET['redirect_to'] ?? '/';

            $oauthService = new OAuthService();

            if (!$oauthService->validateCallbackParams($code, $companyId, $timestamp, $hmac)) {
                json_response([
                    'error' => 'Missing required parameters',
                    'required' => ['code', 'company_id', 'timestamp', 'hmac'],
                ], 400);
            }

            $company = $oauthService->handleCallback($code, $companyId, $timestamp, $hmac, $redirectTo);

            // Create session
            $sessionService = new SessionService();
            $sessionService->createSession($companyId);

            // Decode redirect_to (may be double-encoded)
            $decodedRedirect = urldecode(urldecode($redirectTo));

            // If redirect is external or to different port, stay on this server
            $appUrl = $_ENV['APP_URL'] ?? 'http://localhost:8001';
            $parsedRedirect = parse_url($decodedRedirect);
            $parsedApp = parse_url($appUrl);

            // Check if same host and port
            $sameOrigin = (
                ($parsedRedirect['host'] ?? '') === ($parsedApp['host'] ?? 'localhost') &&
                ($parsedRedirect['port'] ?? 80) === ($parsedApp['port'] ?? 80)
            );

            // Redirect to same origin or fallback to home
            $finalRedirect = $sameOrigin ? $decodedRedirect : '/';
            redirect($finalRedirect);
            break;

        // Check auth status
        case $uri === '/api/auth/check' && $method === 'GET':
            $sessionService = new SessionService();
            json_response([
                'authenticated' => $sessionService->isAuthenticated(),
            ]);
            break;

        // Refresh session
        case $uri === '/api/auth/refresh' && $method === 'POST':
            $sessionService = new SessionService();
            $companyId = $sessionService->verifyRefreshToken();

            if (!$companyId) {
                json_response([
                    'error' => 'Invalid or expired refresh token',
                    'code' => 'REFRESH_TOKEN_INVALID',
                ], 401);
            }

            $company = Company::find($companyId);

            if (!$company) {
                json_response([
                    'error' => 'Company not found',
                    'code' => 'COMPANY_NOT_FOUND',
                ], 404);
            }

            if (!$company->refresh_token) {
                json_response([
                    'error' => 'No refresh token available. Please reinstall the app.',
                    'code' => 'NO_REFRESH_TOKEN',
                ], 401);
            }

            try {
                $oauthService = new OAuthService();
                $tokenData = $oauthService->refreshAccessToken($company->refresh_token);

                // Calculate new expiration
                $expiresInMinutes = $tokenData['expires_in_minutes'] ?? 60;
                $tokenExpiresAt = date('Y-m-d H:i:s', time() + ($expiresInMinutes * 60));

                // Update company
                $company->update([
                    'access_token' => $tokenData['access_token'],
                    'refresh_token' => $tokenData['refresh_token'] ?? $company->refresh_token,
                    'token_expires_at' => $tokenExpiresAt,
                ]);

                // Create new session
                $sessionService->createSession($companyId);

                json_response([
                    'success' => true,
                    'message' => 'Session refreshed successfully',
                ]);
            } catch (\Exception $e) {
                json_response([
                    'error' => 'Failed to refresh session. Please reinstall the app.',
                    'code' => 'REFRESH_FAILED',
                ], 401);
            }
            break;

        // Get current company
        case $uri === '/api/auth/me' && $method === 'GET':
            $sessionService = new SessionService();
            $company = $sessionService->getAuthenticatedCompany();

            if (!$company) {
                json_response([
                    'error' => 'Not authenticated',
                    'code' => 'UNAUTHORIZED',
                ], 401);
            }

            json_response($company->toArray());
            break;

        // Logout
        case $uri === '/api/auth/logout' && $method === 'POST':
            $sessionService = new SessionService();
            $sessionService->destroySession();

            json_response([
                'success' => true,
                'message' => 'Successfully logged out',
            ]);
            break;

        // Webhook
        case $uri === '/api/auth/webhook' && $method === 'POST':
            $config = require __DIR__ . '/../config/app.php';
            $body = SignedWebhook::read((string) file_get_contents('php://input'), $config['genuka']['client_secret']);

            if ($body === null) {
                json_response(['error' => 'Invalid signature'], 401);
                break;
            }

            $eventType = $body['type'];
            $eventData = $body['data'];
            $companyId = $body['company_id'];

            error_log("Webhook received: $eventType for company $companyId");

            // Process webhook based on event type
            switch ($eventType) {
                case 'company.updated':
                    if ($companyId && !empty($eventData)) {
                        $company = Company::find($companyId);
                        if ($company) {
                            $company->update([
                                'name' => $eventData['name'] ?? $company->name,
                                'description' => $eventData['description'] ?? $company->description,
                            ]);
                        }
                    }
                    break;

                case 'company.deleted':
                    if ($companyId) {
                        Company::delete($companyId);
                    }
                    break;

                default:
                    // Log other events for custom handling
                    error_log("Unhandled webhook event: $eventType");
            }

            json_response(['success' => true]);
            break;

        // 404
        default:
            json_response([
                'error' => 'Not Found',
                'path' => $uri,
            ], 404);
    }
} catch (\InvalidArgumentException $e) {
    json_response(['error' => $e->getMessage()], 400);
} catch (\Exception $e) {
    $config = require __DIR__ . '/../config/app.php';
    $debug = $config['debug'] ?? false;

    json_response([
        'error' => $debug ? $e->getMessage() : 'Internal server error',
    ], 500);
}
