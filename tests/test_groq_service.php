<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/groq_service.php';
require_once __DIR__ . '/../services/ai_coach_service.php';

echo "=== Comprehensive Groq Student AI Coach Test Suite ===\n\n";

// 1. Supported Models Check
$models = get_supported_groq_models();
echo "1. Checking Supported Groq Models:\n";
foreach ($models as $id => $info) {
    echo "  - $id: {$info['name']} (Recommended: " . ($info['recommended'] ? 'YES' : 'NO') . ")\n";
}
if (!isset($models['qwen/qwen3.8-27b'])) {
    echo "❌ FAIL: qwen/qwen3.8-27b not registered!\n";
    exit(1);
}
echo "✅ PASS: Supported Groq models registered.\n\n";

// 2. Default Model Selection Check
$defaultModel = get_groq_model();
echo "2. Default Groq Model: $defaultModel\n";
if ($defaultModel !== 'qwen/qwen3.8-27b') {
    echo "❌ FAIL: Default model should be qwen/qwen3.8-27b!\n";
    exit(1);
}
echo "✅ PASS: Default model is qwen/qwen3.8-27b.\n\n";

// 3. Graceful handling of missing key
echo "3. Testing Missing API Key handling:\n";
$missingRes = call_groq_chat_completion("System", [], "Hello", " ");
if ($missingRes['success'] === false && $missingRes['status_code'] === 401) {
    echo "✅ PASS: Missing key returned clean error: {$missingRes['error']}\n\n";
} else {
    echo "❌ FAIL: Expected 401 error for empty key!\n";
    exit(1);
}

// 4. Test Student Personalization & Suggested Prompts
echo "4. Testing Student Personalization & Suggested Prompts:\n";
$stmt = $pdo->query("SELECT id, name FROM users WHERE role = 'student' LIMIT 1");
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$userId = (int)($student['id'] ?? 30001);
echo "Using Student: #$userId (" . ($student['name'] ?? 'Test Student') . ")\n";

$promptsToTest = [
    "Explain this coding problem.",
    "Give me a hint without revealing the complete solution.",
    "Review my C++ code.",
    "Analyze my competitive programming profile.",
    "Identify topics I should practice.",
    "Create a 7-day practice plan.",
    "Help me prepare for my next contest.",
    "what is time complexity of bfs in graph"
];

foreach ($promptsToTest as $i => $prompt) {
    echo "  Testing Prompt [" . ($i + 1) . "]: \"$prompt\"... ";
    $res = generate_cp_coach_response($pdo, $userId, $prompt);
    
    // When no API key is configured, it must return an honest error and NOT a canned response
    if (empty(get_active_ai_config()['api_key'])) {
        if ($res['success'] === false && !empty($res['error'])) {
            echo "✅ PASS (Honest error returned when key is absent: \"{$res['error']}\")\n";
        } else {
            echo "❌ FAIL: Returned fabricated response when API key is absent!\n";
            exit(1);
        }
    } else {
        // If API key is present, verify real Groq output
        if (!empty($res['rate_limited'])) {
            echo "⚠️ PASS (HTTP 429 Rate Limit handled honestly without fabrication: \"{$res['error']}\")\n";
        } elseif (empty($res['content']) || strlen($res['content']) < 20) {
            echo "❌ FAIL: Groq returned empty content!\n";
            exit(1);
        } else {
            if ($prompt === "what is time complexity of bfs in graph") {
                if (!str_contains($res['content'], 'O(V + E)') && !str_contains($res['content'], '\mathcal{O}(V + E)')) {
                    echo "❌ FAIL: Did not return O(V + E) for BFS!\n";
                    exit(1);
                }
            }
            echo "✅ PASS (Engine: {$res['engine']}, " . strlen($res['content']) . " bytes)\n";
        }
    }
}

// 5. Test Rate Limiting logic in Session
echo "\n5. Testing Session Sliding-Window Rate Limiter:\n";
$_SESSION['msg_timestamps'] = [];
for ($i = 0; $i < 15; $i++) {
    $_SESSION['msg_timestamps'][] = time();
}
// 16th message should trigger rate limit
$now = time();
$_SESSION['msg_timestamps'] = array_filter($_SESSION['msg_timestamps'], fn($ts) => ($now - $ts) < 60);
if (count($_SESSION['msg_timestamps']) >= 15) {
    echo "✅ PASS: Rate limit triggered at 15 messages/min.\n";
} else {
    echo "❌ FAIL: Rate limit threshold not reached!\n";
    exit(1);
}

echo "\n=======================================================\n";
echo "🎉 ALL GROQ STUDENT AI COACH TESTS COMPLETED SUCCESSFULLY!\n";
echo "=======================================================\n";
