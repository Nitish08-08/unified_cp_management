<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/ai_coach_service.php';

echo "=== Testing AI Coach API and Dispatch Logic ===\n";

// 1. Test get_active_ai_config
$config = get_active_ai_config();
echo "Default Active AI Config: " . $config['label'] . " (Provider: " . $config['provider'] . ")\n";

// 2. Test Groq detection
$groqMock = get_active_ai_config('gsk_test1234567890abcdef');
echo "Mock Groq Key Config: " . $groqMock['label'] . " (Base URL: " . $groqMock['base_url'] . ")\n";
if ($groqMock['provider'] !== 'groq' || $groqMock['model'] !== 'llama-3.3-70b-versatile') {
    echo "FAIL: Groq auto-detection failed!\n";
    exit(1);
}
echo "✅ PASS: Groq auto-detection confirmed.\n";

// 3. Test student prompt: "what is time complexity of bfs in graph"
$stmt = $pdo->query("SELECT id FROM users WHERE role = 'student' LIMIT 1");
$studentId = (int)$stmt->fetchColumn() ?: 30001;

$res1 = generate_cp_coach_response($pdo, $studentId, "what is time complexity of bfs in graph");
if (!str_contains($res1['content'], 'O(V + E)') && !str_contains($res1['content'], '\mathcal{O}(V + E)')) {
    echo "FAIL: BFS Complexity check failed!\n";
    exit(1);
}
echo "✅ PASS: 'what is time complexity of bfs in graph' returned detailed O(V + E) analysis.\n";

// 4. Test student prompt: "how does dijkstra work"
$res2 = generate_cp_coach_response($pdo, $studentId, "how does dijkstra work");
if (!str_contains($res2['content'], 'Dijkstra') || !str_contains($res2['content'], 'priority_queue')) {
    echo "FAIL: Dijkstra explanation check failed!\n";
    exit(1);
}
echo "✅ PASS: 'how does dijkstra work' returned C++ priority_queue implementation.\n";

// 5. Test student prompt: "hi"
$res3 = generate_cp_coach_response($pdo, $studentId, "hi");
if (!str_contains($res3['content'], 'CP Coach here')) {
    echo "FAIL: Greeting check failed!\n";
    exit(1);
}
echo "✅ PASS: 'hi' returned personalized coaching greeting.\n";

echo "\nALL API TESTS PASSED SUCCESSFULLY!\n";
