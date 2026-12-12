<?php
/**
 * groq_service.php
 * Official Groq API Integration Client for Student AI Coach
 * Unified CP Management System
 * Endpoint: https://api.groq.com/openai/v1/chat/completions
 */

$configDb = dirname(__DIR__) . '/config/db.php';
if (file_exists($configDb)) {
    require_once $configDb;
} elseif (file_exists(__DIR__ . '/db.php')) {
    require_once __DIR__ . '/db.php';
}

/**
 * Returns available Groq models suitable for Competitive Programming & Code Tutoring.
 */
function get_supported_groq_models(): array {
    return [
        'qwen/qwen3.8-27b' => [
            'name'        => 'Qwen 3.8 27B',
            'description' => 'Advanced coding, reasoning, and multi-lingual algorithmic tutoring by Alibaba Cloud on Groq.',
            'recommended' => true,
            'max_tokens'  => 4096,
        ],
        'llama-3.3-70b-versatile' => [
            'name'        => 'Llama 3.3 70B Versatile',
            'description' => 'Flagship Groq model: State-of-the-art coding, algorithm reasoning, and tutor communication.',
            'recommended' => false,
            'max_tokens'  => 4096,
        ],
        'llama-3.1-8b-instant' => [
            'name'        => 'Llama 3.1 8B Instant',
            'description' => 'Ultra-fast, lightweight model ideal for quick hints and lower rate-limit overhead.',
            'recommended' => false,
            'max_tokens'  => 2048,
        ],
        'mixtral-8x7b-32768' => [
            'name'        => 'Mixtral 8x7B (32k Context)',
            'description' => 'High-capacity MoE model with large context window for extensive codebases.',
            'recommended' => false,
            'max_tokens'  => 2048,
        ],
    ];
}

/**
 * Retrieves the effective Groq API Key (server environment or session).
 * Never exposes the key to frontend scripts.
 */
function get_groq_api_key(?string $overrideKey = null): ?string {
    if ($overrideKey !== null) {
        $trimmed = trim($overrideKey);
        return $trimmed !== '' ? $trimmed : null;
    }
    if (!empty($_SESSION['user_custom_ai_key'])) {
        return trim($_SESSION['user_custom_ai_key']);
    }
    $envKey = env_val('GROQ_API_KEY');
    if (!empty($envKey)) {
        return trim($envKey);
    }
    // Also check generic AI_API_KEY if it's a Groq key (starts with gsk_)
    $genericKey = env_val('AI_API_KEY');
    if (!empty($genericKey) && str_starts_with(trim($genericKey), 'gsk_')) {
        return trim($genericKey);
    }
    return null;
}

/**
 * Retrieves the configured Groq Model name.
 */
function get_groq_model(?string $overrideModel = null): string {
    if ($overrideModel !== null && trim($overrideModel) !== '') {
        return trim($overrideModel);
    }
    if (!empty($_SESSION['user_custom_ai_model'])) {
        return trim($_SESSION['user_custom_ai_model']);
    }
    return env_val('GROQ_MODEL', 'qwen/qwen3.8-27b');
}

/**
 * Executes a Chat Completion request to Groq API.
 *
 * @param string $systemPrompt       Dense system prompt with student context and CP rules
 * @param array  $conversationHistory Previous message turns [['role' => 'user'|'assistant', 'content' => '...']]
 * @param string $userMessage        Current student question or code snippet
 * @param string|null $apiKey        Optional API key override
 * @param string|null $model         Optional Model override
 * @return array ['success' => bool, 'content' => ?string, 'model' => string, 'error' => ?string, 'rate_limited' => bool]
 */
function call_groq_chat_completion(string $systemPrompt, array $conversationHistory, string $userMessage, ?string $apiKey = null, ?string $model = null): array {
    $resolvedKey = get_groq_api_key($apiKey);
    $resolvedModel = get_groq_model($model);

    if (empty($resolvedKey)) {
        return [
            'success'      => false,
            'content'      => null,
            'model'        => $resolvedModel,
            'error'        => 'GROQ_API_KEY is not configured on the server. Please set GROQ_API_KEY in your .env or Vercel settings, or connect a key in the AI Model dialog.',
            'rate_limited' => false,
            'status_code'  => 401,
        ];
    }

    $targetUrl = 'https://api.groq.com/openai/v1/chat/completions';

    // Build OpenAI-compatible messages array
    $messages = [
        ['role' => 'system', 'content' => $systemPrompt]
    ];

    // Bounded conversation history (last 8 messages to conserve rate limit tokens)
    $boundedHistory = array_slice($conversationHistory, -8);
    foreach ($boundedHistory as $turn) {
        $role = ($turn['role'] === 'user') ? 'user' : 'assistant';
        $content = trim($turn['content'] ?? '');
        if ($content !== '') {
            $messages[] = ['role' => $role, 'content' => $content];
        }
    }

    // Append current user message
    $messages[] = ['role' => 'user', 'content' => $userMessage];

    // Determine max completion tokens depending on model constraints
    // Groq enforces a 1000 OTPM limit on free-tier Qwen models
    $maxTokens = 2048;
    if (str_contains($resolvedModel, 'qwen')) {
        $maxTokens = 950;
    }

    $payload = [
        'model'       => $resolvedModel,
        'messages'    => $messages,
        'temperature' => 0.6,
        'max_tokens'  => $maxTokens,
    ];

    $ch = curl_init($targetUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $resolvedKey,
            'User-Agent: UnifiedCP-Coach/2.0',
        ],
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);

    $rawResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    // 1. Network / cURL Level Errors
    if ($rawResponse === false || !empty($curlErr)) {
        error_log("Groq API cURL failure: " . $curlErr);
        return [
            'success'      => false,
            'content'      => null,
            'model'        => $resolvedModel,
            'error'        => 'Network connection to Groq API timed out. Please check your internet connection and try again.',
            'rate_limited' => false,
            'status_code'  => 0,
        ];
    }

    $data = json_decode($rawResponse, true);

    // 2. HTTP 200 Success
    if ($httpCode === 200 && isset($data['choices'][0]['message']['content'])) {
        $content = trim($data['choices'][0]['message']['content']);
        return [
            'success'      => true,
            'content'      => $content,
            'model'        => $data['model'] ?? $resolvedModel,
            'error'        => null,
            'rate_limited' => false,
            'status_code'  => 200,
        ];
    }

    // 3. HTTP 429 Rate Limit
    if ($httpCode === 429) {
        $groqMsg = $data['error']['message'] ?? 'Groq API rate limit reached.';
        error_log("Groq API 429 Rate Limit: " . $groqMsg);
        return [
            'success'      => false,
            'content'      => null,
            'model'        => $resolvedModel,
            'error'        => 'Groq API free-tier rate limit reached. Please wait a few moments before trying again, or try switching to llama-3.1-8b-instant.',
            'rate_limited' => true,
            'status_code'  => 429,
        ];
    }

    // 4. HTTP 401 Authentication Failure
    if ($httpCode === 401) {
        return [
            'success'      => false,
            'content'      => null,
            'model'        => $resolvedModel,
            'error'        => 'Invalid Groq API Key. Please verify your credentials at console.groq.com/keys.',
            'rate_limited' => false,
            'status_code'  => 401,
        ];
    }

    // 5. Other HTTP Errors (400, 500, 503)
    $errorMessage = $data['error']['message'] ?? ('Groq API returned HTTP error ' . $httpCode);
    error_log("Groq API Error ($httpCode): " . $errorMessage);

    return [
        'success'      => false,
        'content'      => null,
        'model'        => $resolvedModel,
        'error'        => 'AI Service temporarily unavailable: ' . htmlspecialchars($errorMessage),
        'rate_limited' => false,
        'status_code'  => $httpCode,
    ];
}

/**
 * Validates a Groq API key with a minimal handshake probe.
 */
function verify_groq_key_handshake(string $apiKey, string $model = 'qwen/qwen3.8-27b'): array {
    $res = call_groq_chat_completion(
        "You are a test probe. Answer with only: PONG",
        [],
        "PING",
        $apiKey,
        $model
    );
    if ($res['success']) {
        return ['valid' => true, 'model' => $res['model']];
    }
    return ['valid' => false, 'error' => $res['error']];
}

/**
 * Returns active AI configuration status for UI and API status checks.
 */
function get_active_ai_config(?string $customKey = null, ?string $customModel = null): array {
    $apiKey = get_groq_api_key($customKey);
    $model = get_groq_model($customModel);

    if (empty($apiKey)) {
        return [
            'provider'          => 'groq',
            'api_key'           => null,
            'model'             => $model,
            'label'             => 'Groq (' . $model . ') — Not Configured',
            'is_configured'     => false,
            'is_custom_key_set' => !empty($_SESSION['user_custom_ai_key']),
        ];
    }

    return [
        'provider'          => 'groq',
        'api_key'           => $apiKey,
        'model'             => $model,
        'label'             => '⚡ Groq (' . $model . ')',
        'is_configured'     => true,
        'is_custom_key_set' => !empty($_SESSION['user_custom_ai_key']),
    ];
}

/**
 * Universal key testing function.
 */
function test_ai_connection(string $apiKey, ?string $model = null): array {
    $check = verify_groq_key_handshake($apiKey, $model ?: 'qwen/qwen3.8-27b');
    if (!empty($check['valid'])) {
        return [
            'success'  => true,
            'provider' => 'groq',
            'model'    => $check['model'],
            'label'    => '⚡ Groq (' . $check['model'] . ')'
        ];
    }
    return [
        'success'  => false,
        'error'    => $check['error'] ?? 'Groq API Key verification probe failed.'
    ];
}

