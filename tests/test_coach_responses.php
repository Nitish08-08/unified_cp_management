<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../services/ai_coach_service.php';

echo "=== Verifying AI CP Coach Dynamic Knowledge & Complexity Engine ===\n\n";

// Get student #30001 (or first student)
$stmt = $pdo->query("SELECT id, name FROM users WHERE role = 'student' LIMIT 1");
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$userId = (int)($student['id'] ?? 30001);

$testPrompts = [
    "what is time complexity of bfs in graph",
    "explain binary search",
    "how to solve two sum",
    "hi",
    "can you help me design a segment tree with lazy propagation"
];

foreach ($testPrompts as $idx => $prompt) {
    echo "------------------------------------------------------------\n";
    echo "TEST #" . ($idx + 1) . ": Prompt = \"$prompt\"\n";
    $output = generate_cp_coach_response($pdo, $userId, $prompt);
    echo "Engine Used: " . $output['engine'] . "\n";
    echo "Response Length: " . strlen($output['content']) . " bytes\n";
    echo "Response Preview (First 350 chars):\n";
    echo substr($output['content'], 0, 350) . "...\n\n";

    // Verify it is NOT the static greeting for non-greeting queries!
    if ($prompt === "what is time complexity of bfs in graph") {
        if (str_contains($output['content'], 'O(V + E)') || str_contains($output['content'], '\mathcal{O}(V + E)')) {
            echo "✅ PASS: Correctly provided O(V + E) time complexity analysis for BFS in graph!\n";
        } else {
            echo "❌ FAIL: Did not return BFS time complexity!\n";
            exit(1);
        }
    }
}

echo "\nALL COACH RESPONSE VERIFICATIONS PASSED!\n";
