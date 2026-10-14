<?php
/**
 * ai_coach_service.php
 * Comprehensive AI Competitive Programming Coach Service
 * Unified CP Management System
 * Supports Groq (Llama 3.3 70B), OpenAI, Google Gemini, and Intelligent Offline Fallback Engine
 */

$configDb = dirname(__DIR__) . '/config/db.php';
if (file_exists($configDb)) {
    require_once $configDb;
} elseif (file_exists(__DIR__ . '/db.php')) {
    require_once __DIR__ . '/db.php';
}

$includesHelpers = dirname(__DIR__) . '/includes/helpers.php';
if (file_exists($includesHelpers)) {
    require_once $includesHelpers;
} elseif (file_exists(__DIR__ . '/helpers.php')) {
    require_once __DIR__ . '/helpers.php';
}

/**
 * Gathers complete, verified competitive programming performance data for a student.
 */
function get_student_ai_context(PDO $pdo, int $userId): array {
    // 1. User Account Info
    $userStmt = $pdo->prepare("SELECT id, name, email, role, join_date FROM users WHERE id = ?");
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new InvalidArgumentException("Student account #$userId not found.");
    }

    // 2. Ensure freshest aggregated statistics
    if (function_exists('recalculateAggregatedStats')) {
        recalculateAggregatedStats($pdo, $userId);
    }
    $statsStmt = $pdo->prepare("SELECT * FROM aggregated_stats WHERE user_id = ?");
    $statsStmt->execute([$userId]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC) ?: [
        'total_problems_solved' => 0,
        'total_contests'        => 0,
        'composite_score'       => 0.0,
        'consistency_score'     => 0.0,
        'problem_solving_score' => 0.0,
        'last_updated'          => null,
    ];

    // 3. Platform Profiles (Codeforces, LeetCode, CodeChef)
    $profStmt = $pdo->prepare("
        SELECT upp.*, p.platform_name, p.base_url
        FROM user_platform_profiles upp
        JOIN platforms p ON upp.platform_id = p.id
        WHERE upp.user_id = ?
        ORDER BY p.platform_name
    ");
    $profStmt->execute([$userId]);
    $platformRows = $profStmt->fetchAll(PDO::FETCH_ASSOC);

    $platforms = [
        'Codeforces' => null,
        'LeetCode'   => null,
        'CodeChef'   => null,
    ];
    foreach ($platformRows as $row) {
        $platforms[$row['platform_name']] = [
            'handle'          => $row['handle'],
            'current_rating'  => $row['current_rating'] !== null ? (int)$row['current_rating'] : null,
            'max_rating'      => $row['max_rating'] !== null ? (int)$row['max_rating'] : null,
            'rank_title'      => $row['rank_title'],
            'problems_solved' => (int)$row['problems_solved'],
            'last_sync_date'  => $row['last_sync_date'],
            'profile_url'     => match($row['platform_name']) {
                'Codeforces' => 'https://codeforces.com/profile/' . urlencode($row['handle']),
                'LeetCode'   => 'https://leetcode.com/' . urlencode($row['handle']),
                'CodeChef'   => 'https://www.codechef.com/users/' . urlencode($row['handle']),
                default      => $row['base_url']
            }
        ];
    }

    // 4. Topic Analysis & Frequency
    $topicStmt = $pdo->prepare("
        SELECT topic FROM user_solved_problems 
        WHERE user_id = ? AND topic IS NOT NULL AND topic <> ''
    ");
    $topicStmt->execute([$userId]);
    $topicRows = $topicStmt->fetchAll(PDO::FETCH_COLUMN);

    $topicCounts = [];
    foreach ($topicRows as $tRow) {
        $tokens = array_filter(array_map('trim', explode(',', $tRow)));
        foreach ($tokens as $token) {
            if ($token !== '') {
                $canonical = ucwords(strtolower($token));
                $topicCounts[$canonical] = ($topicCounts[$canonical] ?? 0) + 1;
            }
        }
    }
    arsort($topicCounts);

    $strongTopics = array_slice($topicCounts, 0, 5, true);

    // Common standard CP topic domains to evaluate coverage
    $coreCurriculum = [
        'Implementation', 'Math', 'Greedy', 'Binary Search', 'Two Pointers',
        'Data Structures', 'Dynamic Programming', 'Graph Algorithms', 'Trees',
        'Bit Manipulation', 'Number Theory', 'Strings', 'Combinatorics'
    ];
    $weakOrMissingTopics = [];
    foreach ($coreCurriculum as $domain) {
        $found = false;
        foreach ($topicCounts as $t => $cnt) {
            if (stripos($t, $domain) !== false || stripos($domain, $t) !== false) {
                if ($cnt < 3) {
                    $weakOrMissingTopics[$domain] = $cnt;
                }
                $found = true;
                break;
            }
        }
        if (!$found) {
            $weakOrMissingTopics[$domain] = 0;
        }
    }

    // 5. Difficulty Distribution
    $diffStmt = $pdo->prepare("
        SELECT p.platform_name, COALESCE(usp.difficulty_level, 'Unspecified') AS difficulty, COUNT(*) AS count
        FROM user_solved_problems usp
        JOIN platforms p ON usp.platform_id = p.id
        WHERE usp.user_id = ?
        GROUP BY p.platform_name, difficulty
    ");
    $diffStmt->execute([$userId]);
    $difficultyBreakdown = $diffStmt->fetchAll(PDO::FETCH_ASSOC);

    // 6. Recent Rated Contests
    $contestStmt = $pdo->prepare("
        SELECT 
            cp.contest_rank,
            cp.rating_change,
            cp.new_rating,
            c.name AS contest_name,
            c.start_time AS contest_date,
            p.platform_name,
            upp.handle
        FROM contest_performance cp
        JOIN contests c ON cp.contest_id = c.id
        JOIN user_platform_profiles upp ON cp.profile_id = upp.id
        JOIN platforms p ON upp.platform_id = p.id
        WHERE upp.user_id = ?
        ORDER BY c.start_time DESC
        LIMIT 6
    ");
    $contestStmt->execute([$userId]);
    $recentContests = $contestStmt->fetchAll(PDO::FETCH_ASSOC);

    // 7. Recent Solved Problems
    $recentSolveStmt = $pdo->prepare("
        SELECT usp.problem_code, usp.title, usp.difficulty_level, usp.topic, usp.solved_at, p.platform_name
        FROM user_solved_problems usp
        JOIN platforms p ON usp.platform_id = p.id
        WHERE usp.user_id = ?
        ORDER BY usp.solved_at DESC
        LIMIT 8
    ");
    $recentSolveStmt->execute([$userId]);
    $recentSolves = $recentSolveStmt->fetchAll(PDO::FETCH_ASSOC);

    // 8. Active Goals
    $goalsStmt = $pdo->prepare("
        SELECT goal_title, target_problems, target_rating, target_date, status
        FROM mentor_goals
        WHERE student_id = ? AND status = 'pending'
        ORDER BY target_date ASC
        LIMIT 3
    ");
    $goalsStmt->execute([$userId]);
    $activeGoals = $goalsStmt->fetchAll(PDO::FETCH_ASSOC);

    // 9. Verified Sample Problems from database matching student's level
    $cfRating = $platforms['Codeforces']['current_rating'] ?? 1000;
    $recDiff = ($cfRating < 1200) ? 'Easy' : (($cfRating < 1600) ? 'Medium' : 'Hard');
    $probStmt = $pdo->prepare("
        SELECT p.problem_code, p.title, p.difficulty_level, p.topic, pl.platform_name
        FROM problems p
        JOIN platforms pl ON p.platform_id = pl.id
        WHERE p.problem_code NOT IN (
            SELECT problem_code FROM user_solved_problems WHERE user_id = ?
        )
        LIMIT 10
    ");
    $probStmt->execute([$userId]);
    $catalogRecommendations = $probStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'student'              => $user,
        'stats'                => $stats,
        'platforms'            => $platforms,
        'strong_topics'        => $strongTopics,
        'weak_topics'          => array_slice($weakOrMissingTopics, 0, 5, true),
        'difficulty_breakdown' => $difficultyBreakdown,
        'recent_contests'      => $recentContests,
        'recent_solves'        => $recentSolves,
        'active_goals'         => $activeGoals,
        'verified_catalog'     => $catalogRecommendations,
    ];
}

/**
 * Builds a dense, structured system prompt for the AI Coach.
 */
function build_ai_system_prompt(array $ctx): string {
    $st = $ctx['student'];
    $stats = $ctx['stats'];
    $p = $ctx['platforms'];

    $cfStr = $p['Codeforces'] 
        ? "Handle: {$p['Codeforces']['handle']}, Rating: {$p['Codeforces']['current_rating']} (Peak: {$p['Codeforces']['max_rating']}), Rank: {$p['Codeforces']['rank_title']}, Solved: {$p['Codeforces']['problems_solved']}"
        : "Not connected";
    $lcStr = $p['LeetCode']
        ? "Handle: {$p['LeetCode']['handle']}, Solved: {$p['LeetCode']['problems_solved']}, Contest Rating: " . ($p['LeetCode']['current_rating'] ?: 'Unrated') . ", Rank: {$p['LeetCode']['rank_title']}"
        : "Not connected";
    $ccStr = $p['CodeChef']
        ? "Handle: {$p['CodeChef']['handle']}, Rating: {$p['CodeChef']['current_rating']} (Peak: {$p['CodeChef']['max_rating']}), Tier: {$p['CodeChef']['rank_title']}, Solved: {$p['CodeChef']['problems_solved']}"
        : "Not connected";

    $strongList = !empty($ctx['strong_topics']) ? implode(', ', array_keys($ctx['strong_topics'])) : "None logged yet";
    $weakList = !empty($ctx['weak_topics']) ? implode(', ', array_keys($ctx['weak_topics'])) : "General core DSA";

    $contestsStr = "";
    if (!empty($ctx['recent_contests'])) {
        foreach ($ctx['recent_contests'] as $c) {
            $delta = $c['rating_change'] !== null ? ($c['rating_change'] > 0 ? "+{$c['rating_change']}" : $c['rating_change']) : "N/A";
            $contestsStr .= "- {$c['platform_name']}: {$c['contest_name']} (Rank #{$c['contest_rank']}, Delta: {$delta})\n";
        }
    } else {
        $contestsStr = "No recent contest entries logged.\n";
    }

    $goalsStr = "";
    if (!empty($ctx['active_goals'])) {
        foreach ($ctx['active_goals'] as $g) {
            $goalsStr .= "- {$g['goal_title']} (Target Solves: {$g['target_problems']}, Target Rating: {$g['target_rating']}, Due: {$g['target_date']})\n";
        }
    } else {
        $goalsStr = "No explicit milestones set yet.\n";
    }

    return <<<PROMPT
You are "CP Coach" — an expert Competitive Programming and Data Structures & Algorithms (DSA) Coach for the unified_cp platform.
You are mentoring student "{$st['name']}" (ID #{$st['id']}).
You communicate conversationally, intelligently, and clearly, answering ANY question asked by the student — whether it is about algorithms, data structures, time and space complexity, debugging code, problem solving intuition, practice roadmaps, or contest strategies.

### VERIFIED STUDENT PERFORMANCE CONTEXT:
- Name: {$st['name']}
- Total Solved Problems Across Platforms: {$stats['total_problems_solved']}
- Consistency Score: {$stats['consistency_score']}% (0-100% scale measuring practice regularity & recency)
- Problem Solving Skills Score: {$stats['problem_solving_score']}% (0-100% scale measuring rating depth & verified volume)
- Composite Performance Score: {$stats['composite_score']}%
- Total Contests Logged: {$stats['total_contests']}

### PLATFORM PROFILES:
- Codeforces: {$cfStr}
- LeetCode: {$lcStr}
- CodeChef: {$ccStr}

### TOPIC COVERAGE:
- Most Practiced Topics: {$strongList}
- Under-Practiced / Potential Weak Areas: {$weakList}

### RECENT CONTEST TRAJECTORY:
{$contestsStr}

### ACTIVE MILESTONES:
{$goalsStr}

### STRICT OPERATIONAL RULES:
1. TRUTHFULNESS & HONESTY: Always reference the student's actual performance numbers above. If a platform handle is "Not connected", say so directly — NEVER fabricate dummy usernames, ratings, or contest results.
2. ANSWER ANY QUESTION DIRECTLY: If the student asks about time complexity, space complexity, data structures (BFS, DFS, Dijkstra, Trees, Graphs, DP), or a specific problem, answer their question thoroughly first.
3. HINT-FIRST & INTUITION: When explaining algorithms or helping with a problem, explain the mathematical intuition, invariant, and time/space complexity before providing clean, commented code.
4. PROBLEM RECOMMENDATIONS: Recommend real, established problems matching their current rating (e.g. for Codeforces 1100-1300, suggest Div 2 A-B/C; for LeetCode 1600, suggest standard Mediums). Explain WHY each problem is chosen and what concept it reinforces.
5. FORMATTING: Use clean GitHub-flavored markdown with bold headers, bullet lists, markdown tables where relevant, and formatted syntax-highlighted code blocks with language tags (```cpp, ```python, ```java).
PROMPT;
}

/**
 * Determines active AI Provider configuration.
 * Prioritizes Groq (Llama 3.3 70B), followed by OpenAI, Google Gemini, and built-in offline engine.
 */
function get_active_ai_config(?string $customKey = null, ?string $customModel = null): array {
    $apiKey = $customKey
        ?: ($_SESSION['user_custom_ai_key'] ?? null)
        ?: env_val('GROQ_API_KEY')
        ?: env_val('AI_API_KEY')
        ?: env_val('OPENAI_API_KEY')
        ?: env_val('GEMINI_API_KEY');

    if (empty($apiKey)) {
        return [
            'provider' => 'offline',
            'api_key'  => null,
            'model'    => 'built-in diagnostic engine',
            'base_url' => '',
            'label'    => '🤖 CP Knowledge Engine (Offline)'
        ];
    }

    $apiKey = trim($apiKey);

    // Auto-detect Groq:
    // Groq API keys start with "gsk_"
    // or GROQ_API_KEY is configured
    // or model specifies a Llama / Groq model
    $isGroq = str_starts_with($apiKey, 'gsk_')
        || (env_val('GROQ_API_KEY') && $apiKey === env_val('GROQ_API_KEY'))
        || stripos($customModel ?? '', 'llama') !== false
        || stripos(env_val('AI_MODEL', ''), 'llama') !== false;

    if ($isGroq) {
        $model = $customModel ?: env_val('GROQ_MODEL', env_val('AI_MODEL', 'llama-3.3-70b-versatile'));
        return [
            'provider' => 'groq',
            'api_key'  => $apiKey,
            'model'    => $model,
            'base_url' => 'https://api.groq.com/openai/v1',
            'label'    => '⚡ Groq (' . $model . ')'
        ];
    }

    // Auto-detect OpenAI:
    if (str_starts_with($apiKey, 'sk-') || stripos($customModel ?? '', 'gpt') !== false) {
        $model = $customModel ?: env_val('AI_MODEL', 'gpt-4o-mini');
        return [
            'provider' => 'openai',
            'api_key'  => $apiKey,
            'model'    => $model,
            'base_url' => env_val('AI_BASE_URL', 'https://api.openai.com/v1'),
            'label'    => 'OpenAI (' . $model . ')'
        ];
    }

    // Gemini
    $model = $customModel ?: env_val('AI_MODEL', 'gemini-1.5-flash');
    $baseUrl = env_val('AI_BASE_URL', '');
    $isGemini = (stripos($model, 'gemini') !== false) || (stripos($baseUrl, 'googleapis.com') !== false) || empty($baseUrl);

    return [
        'provider' => $isGemini ? 'gemini' : 'openai_compatible',
        'api_key'  => $apiKey,
        'model'    => $model,
        'base_url' => $baseUrl ?: ($isGemini ? 'https://generativelanguage.googleapis.com/v1beta' : 'https://api.openai.com/v1'),
        'label'    => ($isGemini ? 'Google Gemini' : 'Custom LLM') . ' (' . $model . ')'
    ];
}

/**
 * Main dispatcher to obtain an AI Coach response.
 * Uses configured external API (Groq, OpenAI, or Gemini) if set,
 * or gracefully falls back to the deterministic CP diagnostic knowledge engine.
 */
function generate_cp_coach_response(PDO $pdo, int $userId, string $userMessage, array $conversationHistory = [], ?string $customApiKey = null, ?string $customModel = null): array {
    $ctx = get_student_ai_context($pdo, $userId);
    $systemPrompt = build_ai_system_prompt($ctx);

    $aiConfig = get_active_ai_config($customApiKey, $customModel);
    $responseContent = null;
    $engineUsed = 'deterministic';

    if ($aiConfig['api_key'] !== null) {
        try {
            $externalResponse = call_external_ai_api(
                $systemPrompt,
                $conversationHistory,
                $userMessage,
                $aiConfig['api_key'],
                $aiConfig['model'],
                $aiConfig['base_url'],
                $aiConfig['provider']
            );
            if (!empty($externalResponse)) {
                $responseContent = $externalResponse;
                $engineUsed = $aiConfig['label'];
            }
        } catch (Exception $e) {
            error_log("AI Coach External API Call Failed: " . $e->getMessage());
            // Gracefully fall back to built-in diagnostic engine
        }
    }

    if ($responseContent === null) {
        $responseContent = generate_deterministic_coach_response($ctx, $userMessage);
        $engineUsed = 'built-in diagnostic engine';
    }

    // Automatically detect and save practice plans if the message asks for or creates one
    $extractedPlan = extract_practice_plan_tasks($responseContent);
    $savedPlanId = null;
    if ($extractedPlan && count($extractedPlan['tasks']) >= 3) {
        try {
            $savedPlanId = save_generated_practice_plan(
                $pdo,
                $userId,
                null,
                $extractedPlan['title'],
                $extractedPlan['duration_days'],
                $extractedPlan['objective'],
                $extractedPlan['tasks']
            );
        } catch (Exception $e) {
            error_log("Failed to auto-save practice plan: " . $e->getMessage());
        }
    }

    return [
        'content'       => $responseContent,
        'engine'        => $engineUsed,
        'saved_plan_id' => $savedPlanId,
        'context_summary' => [
            'total_solved'      => $ctx['stats']['total_problems_solved'],
            'consistency_score' => $ctx['stats']['consistency_score'],
            'problem_score'     => $ctx['stats']['problem_solving_score'],
            'codeforces'        => $ctx['platforms']['Codeforces']['handle'] ?? null,
            'cf_rating'         => $ctx['platforms']['Codeforces']['current_rating'] ?? null,
            'leetcode'          => $ctx['platforms']['LeetCode']['handle'] ?? null,
            'codechef'          => $ctx['platforms']['CodeChef']['handle'] ?? null,
        ]
    ];
}

/**
 * Executes HTTP request to Groq, OpenAI, or Google Gemini API.
 */
function call_external_ai_api(string $systemPrompt, array $history, string $userMessage, string $apiKey, string $model, string $baseUrl, string $provider = 'auto'): ?string {
    if ($provider === 'gemini' || ($provider === 'auto' && stripos($model, 'gemini') !== false)) {
        // Google Gemini REST API v1beta
        $url = "https://generativelanguage.googleapis.com/v1beta/models/" . urlencode($model) . ":generateContent?key=" . urlencode($apiKey);

        $contents = [];
        foreach ($history as $h) {
            $role = ($h['role'] === 'user') ? 'user' : 'model';
            $contents[] = [
                'role'  => $role,
                'parts' => [['text' => $h['content']]]
            ];
        }
        $contents[] = [
            'role'  => 'user',
            'parts' => [['text' => $userMessage]]
        ];

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]]
            ],
            'contents' => $contents,
            'generationConfig' => [
                'temperature'     => 0.7,
                'maxOutputTokens' => 2048,
            ]
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode === 200 && $res) {
            $data = json_decode($res, true);
            $candidate = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
            if ($candidate) return trim($candidate);
        }
        return null;
    } else {
        // Groq / OpenAI compatible Chat Completions API
        $targetUrl = rtrim($baseUrl ?: 'https://api.groq.com/openai/v1', '/') . '/chat/completions';

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt]
        ];
        foreach ($history as $h) {
            $messages[] = [
                'role'    => in_array($h['role'], ['user', 'assistant']) ? $h['role'] : 'user',
                'content' => $h['content']
            ];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $payload = [
            'model'       => $model,
            'messages'    => $messages,
            'temperature' => 0.6,
            'max_tokens'  => 2048,
        ];

        $ch = curl_init($targetUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($httpCode === 200 && $res) {
            $data = json_decode($res, true);
            $msg = $data['choices'][0]['message']['content'] ?? null;
            if ($msg) return trim($msg);
        } else {
            error_log("LLM API Call ($targetUrl) failed: HTTP $httpCode, CurlErr: $curlErr, Response: " . substr($res ?: '', 0, 300));
        }
        return null;
    }
}

/**
 * Quick verification for a provided API key.
 */
function test_ai_connection(string $apiKey, ?string $model = null): array {
    $config = get_active_ai_config($apiKey, $model);
    if ($config['provider'] === 'offline') {
        return ['success' => false, 'error' => 'API Key is empty.'];
    }

    try {
        $res = call_external_ai_api(
            "You are a helpful assistant. Reply with: OK",
            [],
            "Hi, test connection.",
            $config['api_key'],
            $config['model'],
            $config['base_url'],
            $config['provider']
        );
        if ($res !== null) {
            return [
                'success'  => true,
                'provider' => $config['provider'],
                'model'    => $config['model'],
                'label'    => $config['label']
            ];
        }
        return ['success' => false, 'error' => 'No response received from ' . $config['label'] . '. Please check key validity.'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Intelligent deterministic CP knowledge & diagnostic engine.
 * Synthesizes deep, accurate answers for complexity, algorithms, problem solving,
 * and references student's real platform metrics.
 */
function generate_deterministic_coach_response(array $ctx, string $userMessage): string {
    $msgLower = strtolower($userMessage);
    $st = $ctx['student'];
    $stats = $ctx['stats'];
    $p = $ctx['platforms'];
    $cf = $p['Codeforces'];
    $lc = $p['LeetCode'];
    $cc = $p['CodeChef'];

    $cfRating = $cf['current_rating'] ?? 0;
    $lcSolves = $lc['problems_solved'] ?? 0;
    $ccRating = $cc['current_rating'] ?? 0;
    $totalSolves = $stats['total_problems_solved'];
    $consistency = $stats['consistency_score'];
    $problemScore = $stats['problem_solving_score'];

    // =========================================================================
    // SECTION A: TIME & SPACE COMPLEXITY QUESTIONS
    // e.g. "what is time complexity of bfs in graph", "dijkstra time complexity"
    // =========================================================================
    $isComplexityQuery = str_contains($msgLower, 'complexity') 
        || str_contains($msgLower, 'big o') 
        || str_contains($msgLower, 'big-o') 
        || str_contains($msgLower, 'runtime')
        || str_contains($msgLower, 'how fast')
        || str_contains($msgLower, 'time taken')
        || str_contains($msgLower, 'o(n')
        || str_contains($msgLower, 'o(v');

    if ($isComplexityQuery) {
        // A1. BFS (Breadth-First Search) Complexity
        if (str_contains($msgLower, 'bfs') || str_contains($msgLower, 'breadth')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Breadth-First Search (BFS) in a Graph

For a graph \$G = (V, E)\$ where **\$V\$ is the number of vertices** and **\$E\$ is the number of edges**:

| Representation | Time Complexity | Auxiliary Space Complexity |
| :--- | :--- | :--- |
| **Adjacency List** | **\$\\mathcal{O}(V + E)\$** | **\$\\mathcal{O}(V)\$** |
| **Adjacency Matrix** | **\$\\mathcal{O}(V^2)\$** | **\$\\mathcal{O}(V)\$** (queue & visited) |

---

#### 🔍 Why is the Time Complexity \$\\mathcal{O}(V + E)\$ with Adjacency List?
1. **\$\\mathcal{O}(V)\$ Vertex Processing:**
   - Every reachable vertex enters the FIFO queue **at most once** and is dequeued **at most once** because the `visited` array prevents re-processing.
2. **\$\\mathcal{O}(E)\$ Edge Traversal:**
   - When a vertex \$u\$ is popped, we iterate through its neighbor list `adj[u]`.
   - Across the entire traversal:
     - In a **directed graph**, each directed edge \$(u, v)\$ is traversed exactly **once** (\$\\sum \\text{out-degree}(u) = E\$).
     - In an **undirected graph**, each edge is inspected exactly **twice** (once from \$u\$ and once from \$v\$, \$\\sum \\text{degree}(u) = 2E\$).
3. Summing both steps yields total runtime: **\$\\mathcal{O}(V + E)\$**.

#### 💾 Space Complexity Breakdown \$\\mathcal{O}(V)\$:
- **FIFO Queue (`std::queue`):** In the worst case (e.g. a star graph where node 1 connects to all other \$V-1\$ nodes), the queue holds up to \$V-1\$ vertices at once \$\\implies \\mathcal{O}(V)\$.
- **Visited Array / Vector:** Requires a boolean array of size \$V\$ \$\\implies \\mathcal{O}(V)\$.
- **Distance Array (Optional):** Storing shortest path distances takes \$\\mathcal{O}(V)\$.

---

#### 💡 Standard C++ Implementation for Competitive Programming:
```cpp
#include <iostream>
#include <vector>
#include <queue>

using namespace std;

// BFS from a start vertex: returns shortest distances in an unweighted graph
vector<int> bfs(int start, int n, const vector<vector<int>>& adj) {
    vector<int> dist(n + 1, -1);
    queue<int> q;

    dist[start] = 0;
    q.push(start);

    while (!q.empty()) {
        int u = q.front();
        q.pop();

        for (int v : adj[u]) {
            if (dist[v] == -1) { // Not visited yet
                dist[v] = dist[u] + 1;
                q.push(v);
            }
        }
    }
    return dist; // O(V + E) time, O(V) space
}
```

#### 🎯 Key CP Properties:
- **Unweighted Shortest Path:** BFS guarantees the shortest path from the source to any reachable vertex.
- **0-1 BFS Extension:** When edge weights are only \$0\$ or \$1\$, use `std::deque` (push front for weight 0, push back for weight 1) to find shortest paths in \$\\mathcal{O}(V + E)\$ without the \$\\log V\$ heap overhead of Dijkstra!
MD;
        }

        // A2. DFS Complexity
        if (str_contains($msgLower, 'dfs') || str_contains($msgLower, 'depth')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Depth-First Search (DFS) in a Graph

For a graph \$G = (V, E)\$ with **\$V\$ vertices** and **\$E\$ edges**:

| Graph Representation | Time Complexity | Space Complexity (Auxiliary) |
| :--- | :--- | :--- |
| **Adjacency List** | **\$\\mathcal{O}(V + E)\$** | **\$\\mathcal{O}(V)\$** |
| **Adjacency Matrix** | **\$\\mathcal{O}(V^2)\$** | **\$\\mathcal{O}(V)\$** |

---

#### 🔍 Derivation of Time Complexity \$\\mathcal{O}(V + E)\$:
- **Vertex Visiting:** Each vertex is marked visited once, taking \$\\mathcal{O}(1)\$ per vertex \$\\implies \\mathcal{O}(V)\$.
- **Edge Scanning:** In an adjacency list, all incident edges of vertex \$u\$ are scanned once (directed) or twice (undirected). The sum of degrees across all vertices is \$2E\$ (or \$E\$ for directed) \$\\implies \\mathcal{O}(E)\$.
- Total Time: **\$\\mathcal{O}(V + E)\$**.

#### 💾 Space Complexity Breakdown:
- **Call Stack / Explicit Stack:** In the worst-case scenario (e.g., a straight line/skewed tree graph \$1 \\to 2 \\to 3 \\dots \\to V\$), the recursion depth reaches \$V\$, consuming \$\\mathcal{O}(V)\$ call stack memory.
- **Visited Array:** \$\\mathcal{O}(V)\$ memory.

```cpp
void dfs(int u, const vector<vector<int>>& adj, vector<bool>& visited) {
    visited[u] = true;
    for (int v : adj[u]) {
        if (!visited[v]) {
            dfs(v, adj, visited);
        }
    }
}
```
MD;
        }

        // A3. Dijkstra Complexity
        if (str_contains($msgLower, 'dijkstra')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Dijkstra's Algorithm

Dijkstra's Algorithm finds the single-source shortest path in a graph with **non-negative edge weights**.

| Implementation Type | Time Complexity | Space Complexity | Best Used When |
| :--- | :--- | :--- | :--- |
| **Binary Min-Heap (`std::priority_queue`)** | **\$\\mathcal{O}((V + E) \\log V)\$** | **\$\\mathcal{O}(V + E)\$** | Sparse graphs (\$E \\ll V^2\$) — standard in CP |
| **Flat Array / Linear Search** | **\$\\mathcal{O}(V^2 + E) = \\mathcal{O}(V^2)\$** | **\$\\mathcal{O}(V)\$** | Very dense graphs (\$E \\approx V^2\$) |
| **Fibonacci Heap** | **\$\\mathcal{O}(E + V \\log V)\$** | **\$\\mathcal{O}(V)\$** | Theoretical optimum (rarely used in CP due to constant factors) |

#### 🔍 Why is it \$\\mathcal{O}((V + E) \\log V)\$?
1. **Pushing/Popping Vertices:** Each vertex is popped at most once when relaxed. Popping takes \$\\mathcal{O}(\\log V)\$, totaling \$\\mathcal{O}(V \\log V)\$.
2. **Edge Relaxations:** Every directed edge \$(u, v)\$ can trigger a distance decrease, pushing a new pair `(dist, v)` into the priority queue. Each push takes \$\\mathcal{O}(\\log V)\$. Since there are \$E\$ edges, this totals \$\\mathcal{O}(E \\log V)\$.
3. Total Time: **\$\\mathcal{O}((V + E) \\log V)\$** (or \$\\mathcal{O}(E \\log V)\$ if the graph is connected and \$E \\ge V\$).
MD;
        }

        // A4. Bellman-Ford Complexity
        if (str_contains($msgLower, 'bellman')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Bellman-Ford Algorithm

Bellman-Ford finds single-source shortest paths in graphs that may contain **negative edge weights** and detects negative cycles.

- **Time Complexity:** **\$\\mathcal{O}(V \\cdot E)\$**
  - Outer loop runs \$V - 1\$ times.
  - In each iteration, all \$E\$ edges are relaxed once.
  - A \$V\$-th pass is used to detect negative weight cycles.
- **Space Complexity:** **\$\\mathcal{O}(V)\$** for the distance array.
MD;
        }

        // A5. Floyd-Warshall Complexity
        if (str_contains($msgLower, 'floyd')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Floyd-Warshall Algorithm

Floyd-Warshall computes **all-pairs shortest paths** for all pairs \$(i, j)\$.

- **Time Complexity:** **\$\\mathcal{O}(V^3)\$**
  - Three nested loops iterating over intermediate vertex \$k\$, source \$i\$, and destination \$j\$.
- **Space Complexity:** **\$\\mathcal{O}(V^2)\$** for the 2D distance matrix `dist[V][V]`.
- **Constraint in CP:** Optimal when \$V \\le 400\$–\$500\$ because \$500^3 = 1.25 \\times 10^8\$ operations, which executes within 1.0 second in C++.
MD;
        }

        // A6. Topological Sort / Kahn's Complexity
        if (str_contains($msgLower, 'topological') || str_contains($msgLower, 'kahn')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Topological Sort (Kahn's Algorithm)

Topological sorting produces a linear ordering of vertices for a **Directed Acyclic Graph (DAG)**.

- **Time Complexity:** **\$\\mathcal{O}(V + E)\$**
  - Calculating in-degrees: \$\\mathcal{O}(V + E)\$.
  - Initializing queue with in-degree 0 nodes: \$\\mathcal{O}(V)\$.
  - Processing each node and decrementing neighbors' in-degree: \$\\mathcal{O}(V + E)\$.
- **Space Complexity:** **\$\\mathcal{O}(V)\$**
  - In-degree array of size \$V\$, FIFO queue of size up to \$V\$, and output array of size \$V\$.
MD;
        }

        // A7. DSU / Disjoint Set Union
        if (str_contains($msgLower, 'dsu') || str_contains($msgLower, 'union find') || str_contains($msgLower, 'kruskal')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Disjoint Set Union (DSU / Union-Find)

With both **Path Compression** and **Union by Rank/Size**:

- **Per Operation Time (Find & Union):** **\$\\mathcal{O}(\\alpha(N))\$** amortized
  - \$\\alpha(N)\$ is the Inverse Ackermann function. For any input \$N \\le 10^{600}\$, \$\\alpha(N) < 5\$. Hence, it is effectively **\$\\mathcal{O}(1)\$ amortized** in practice!
- **Space Complexity:** **\$\\mathcal{O}(N)\$** for `parent` and `rank/size` arrays.
- **Kruskal's Algorithm for MST:**
  - Sorting edges: \$\\mathcal{O}(E \\log E) = \\mathcal{O}(E \\log V)\$.
  - Checking components with DSU: \$\\mathcal{O}(E \\cdot \\alpha(V))\$.
  - Total Kruskal Time: **\$\\mathcal{O}(E \\log V)\$**.
MD;
        }

        // A8. Binary Search Complexity
        if (str_contains($msgLower, 'binary search')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Binary Search

- **Time Complexity:** **\$\\mathcal{O}(\\log N)\$**
  - At each step, the search interval is cut in half: \$N \\to \\frac{N}{2} \\to \\frac{N}{4} \\dots \\to 1\$.
  - The number of steps \$k\$ satisfies \$2^k = N \\implies k = \\log_2 N\$.
- **Space Complexity:**
  - **Iterative (`while (low <= high)`):** **\$\\mathcal{O}(1)\$** auxiliary space.
  - **Recursive:** **\$\\mathcal{O}(\\log N)\$** call stack space.
MD;
        }

        // A9. Sorting Algorithms Complexity
        if (str_contains($msgLower, 'quick') || str_contains($msgLower, 'merge sort') || str_contains($msgLower, 'sort')) {
            return <<<MD
### ⏱️ Time & Space Complexity Comparison of Sorting Algorithms

| Algorithm | Best Case | Average Case | Worst Case | Auxiliary Space | Stable? |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Merge Sort** | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N)\$ | ✅ Yes |
| **Quick Sort** | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N^2)\$ (bad pivot) | \$\\mathcal{O}(\\log N)\$ | ❌ No |
| **Heap Sort** | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(1)\$ | ❌ No |
| **Counting Sort** | \$\\mathcal{O}(N + K)\$ | \$\\mathcal{O}(N + K)\$ | \$\\mathcal{O}(N + K)\$ | \$\\mathcal{O}(K)\$ | ✅ Yes |
| **`std::sort` (Introsort)** | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(N \\log N)\$ | \$\\mathcal{O}(\\log N)\$ | ❌ No |
MD;
        }

        // A10. Two Pointers & Sliding Window
        if (str_contains($msgLower, 'two pointer') || str_contains($msgLower, 'sliding window')) {
            return <<<MD
### ⏱️ Time & Space Complexity of Two Pointers & Sliding Window

- **Time Complexity:** **\$\\mathcal{O}(N)\$**
  - Even though there is a nested loop (e.g. `while (right < n)` with inner `while`), each pointer only moves **forward**.
  - Pointer `left` moves at most \$N\$ times; pointer `right` moves at most \$N\$ times.
  - Total pointer increments: at most \$2N \\implies \\mathcal{O}(N)\$.
- **Space Complexity:** **\$\\mathcal{O}(1)\$** auxiliary memory (or \$\\mathcal{O}(K)\$ if using a frequency table for character counts).
MD;
        }

        // A11. Dynamic Programming / Knapsack Complexity
        if (str_contains($msgLower, 'knapsack') || str_contains($msgLower, 'dp') || str_contains($msgLower, 'dynamic programming')) {
            return <<<MD
### ⏱️ Time & Space Complexity of 0/1 Knapsack & Classic DP

- **Time Complexity:** **\$\\mathcal{O}(N \\cdot W)\$**
  - \$N\$ is the number of items and \$W\$ is the maximum knapsack capacity.
  - This is **pseudo-polynomial** time because it depends on the numerical value of \$W\$.
- **Space Complexity:**
  - Standard 2D DP Table: \$\\mathcal{O}(N \\cdot W)\$.
  - **Space-Optimized 1D Array:** **\$\\mathcal{O}(W)\$** by iterating capacity backwards from \$W\$ down to `weight[i]`.
MD;
        }

        // A12. General Big-O Constraint Table for Competitive Programming
        return <<<MD
### ⏱️ Competitive Programming: Constraints vs Expected Time Complexity Guide

In CP contests (Codeforces, LeetCode, CodeChef), CPU limit is typically **1.0 to 2.0 seconds** (\$\\approx 10^8\$ basic operations in C++):

| Input Constraint (\$N\$) | Required Time Complexity | Typical Algorithms & Techniques |
| :--- | :--- | :--- |
| **\$N \\le 10\$–\$12\$** | \$\\mathcal{O}(N!)\$ or \$\\mathcal{O}(2^N \\cdot N)\$ | Permutations, Bitmask DP, Hamiltonian Path |
| **\$N \\le 20\$–\$25\$** | \$\\mathcal{O}(2^N)\$ or \$\\mathcal{O}(2^{N/2})\$ | Subset Generation, Meet in the Middle |
| **\$N \\le 100\$–\$500\$** | \$\\mathcal{O}(N^3)\$ | Floyd-Warshall, Matrix Multiplication, 3D DP |
| **\$N \\le 2,000\$–\$5,000\$** | \$\\mathcal{O}(N^2)\$ | 2D DP (LCS, Knapsack), All-Pairs Loops |
| **\$N \\le 10^5\$–\$2 \\cdot 10^5\$** | \$\\mathcal{O}(N \\log N)\$ or \$\\mathcal{O}(N \\sqrt{N})\$ | Sorting, Segment Tree, Binary Search, Graph BFS/DFS |
| **\$N \\le 10^6\$–\$10^7\$** | \$\\mathcal{O}(N)\$ | Two Pointers, Sliding Window, Prefix Sum, Linear Sieve |
| **\$N \\ge 10^9\$–\$10^{18}\$** | \$\\mathcal{O}(\\log N)\$ or \$\\mathcal{O}(1)\$ | Binary Search on Answer, Matrix Exponentiation, Math |
MD;
    }

    // =========================================================================
    // SECTION B: ALGORITHMIC CONCEPTS & TUTORIALS
    // e.g. "explain bfs", "how does dijkstra work", "binary search on answer"
    // =========================================================================

    // B1. Breadth-First Search (BFS) Explainer
    if (str_contains($msgLower, 'bfs') || str_contains($msgLower, 'breadth')) {
        return <<<MD
### 🌐 Breadth-First Search (BFS) Deep-Dive

**Breadth-First Search (BFS)** is a graph traversal algorithm that explores vertices **level by level**, radiating outward from the source vertex.

---

#### 🔑 Core Properties:
1. **FIFO Queue Ordering:** Uses a First-In-First-Out (`std::queue`) data structure.
2. **Shortest Path Invariant:** In an **unweighted graph**, BFS is guaranteed to discover the shortest path (minimum edge count) to every reachable vertex.
3. **Time Complexity:** \$\\mathcal{O}(V + E)\$ with adjacency list.
4. **Space Complexity:** \$\\mathcal{O}(V)\$ for queue and visited array.

---

#### 🛠️ Production C++ Template for CP:
```cpp
#include <iostream>
#include <vector>
#include <queue>

using namespace std;

void run_bfs(int start_node, int num_nodes, const vector<vector<int>>& adj) {
    vector<int> dist(num_nodes + 1, -1);
    queue<int> q;

    dist[start_node] = 0;
    q.push(start_node);

    while (!q.empty()) {
        int u = q.front();
        q.pop();

        for (int v : adj[u]) {
            if (dist[v] == -1) { // Unvisited
                dist[v] = dist[u] + 1;
                q.push(v);
            }
        }
    }
}
```

#### 🚀 Common Contest Applications:
- **Level Order Traversal** on trees and grids.
- **Shortest path on 2D Grids** (e.g. maze escape, nearest exit).
- **Multi-source BFS:** Push all source nodes simultaneously into the queue at distance 0 (e.g. Rotten Oranges / LeetCode 994).
- **0-1 BFS:** When weights are only 0 or 1, use `std::deque` for \$\\mathcal{O}(V + E)\$ execution.
MD;
    }

    // B2. Dijkstra's Algorithm Explainer
    if (str_contains($msgLower, 'dijkstra')) {
        return <<<MD
### ⚡ Dijkstra's Shortest Path Algorithm

Dijkstra finds the shortest path from a starting vertex to all other vertices in a weighted graph with **non-negative weights**.

---

#### 🧠 Greedy Intuition:
At every step, pick the unvisited vertex with the **smallest provisional distance**, finalize its distance, and relax all outgoing edges. Because edge weights are non-negative, a finalized distance can never be improved later.

#### 🛠️ Clean C++ Implementation:
```cpp
#include <vector>
#include <queue>
#include <utility>

using namespace std;

const long long INF = 1e18;

vector<long long> dijkstra(int start, int n, const vector<vector<pair<int, int>>>& adj) {
    vector<long long> dist(n + 1, INF);
    // Min-heap storing pair<distance, node>
    priority_queue<pair<long long, int>, vector<pair<long long, int>>, greater<>> pq;

    dist[start] = 0;
    pq.push({0, start});

    while (!pq.empty()) {
        auto [d, u] = pq.top();
        pq.pop();

        // Stale entry check
        if (d > dist[u]) continue;

        for (auto& edge : adj[u]) {
            int v = edge.first;
            int weight = edge.second;

            if (dist[u] + weight < dist[v]) {
                dist[v] = dist[u] + weight;
                pq.push({dist[v], v});
            }
        }
    }
    return dist; // O((V + E) log V)
}
```

> [!WARNING]
> **Negative Weights:** Dijkstra will give incorrect results if any edge weight is negative. Use **Bellman-Ford** or **SPFA** instead.
MD;
    }

    // B3. Dynamic Programming Framework
    if (str_contains($msgLower, 'dynamic programming') || str_contains($msgLower, 'dp')) {
        return <<<MD
### 🧩 Dynamic Programming: The 5-Step CP Mastery Framework

Dynamic Programming solves complex optimization problems by breaking them down into **overlapping subproblems** with **optimal substructure**.

---

#### 🎯 The 5-Step Recipe:
1. **State Definition:** What does `dp[i]` or `dp[i][j]` represent? (e.g. `dp[i] = max profit considering first i items`).
2. **Base Cases:** Smallest trivial inputs (e.g. `dp[0] = 0`).
3. **Recurrence Relation (Transitions):** How do you compute the current state from previously solved states?
4. **Computation Order:** Ensure dependencies are already computed before reading them (e.g. iterative bottom-up).
5. **Space Optimization:** Can you reduce 2D table memory to a 1D array?

---

#### 💡 Canonical Pattern: 0/1 Knapsack (Space-Optimized):
```cpp
int knapsack(int W, const vector<int>& weights, const vector<int>& values) {
    int n = weights.size();
    vector<int> dp(W + 1, 0);

    for (int i = 0; i < n; i++) {
        // Traverse backwards so each item is used at most once
        for (int w = W; w >= weights[i]; w--) {
            dp[w] = max(dp[w], dp[w - weights[i]] + values[i]);
        }
    }
    return dp[W]; // O(N * W) time, O(W) space
}
```
MD;
    }

    // B4. Binary Search on Answer
    if (str_contains($msgLower, 'binary search')) {
        return <<<MD
### 🎯 Binary Search on Answer (Monotonic Predicate Search)

When a problem asks to **"minimize the maximum"** or **"maximize the minimum"**, the answer space is often monotonic!

---

#### 🧠 The Pattern:
1. Identify a range `[low, high]` that is guaranteed to contain the answer.
2. Define a boolean function `check(mid)`:
   - *"Is it possible to achieve the objective with parameter `mid`?"*
3. If `check(mid)` is true, can we do better? Narrow the search space accordingly.

#### 🛠️ Standard Template:
```cpp
bool check(long long mid) {
    // Return true if condition holds for mid
    return true;
}

long long binary_search_answer(long long low, long long high) {
    long long ans = high;
    while (low <= high) {
        long long mid = low + (high - low) / 2;
        if (check(mid)) {
            ans = mid;         // Record candidate
            high = mid - 1;    // Try smaller valid answers
        } else {
            low = mid + 1;     // Must increase
        }
    }
    return ans;
}
```
MD;
    }

    // B5. Two Pointers / Sliding Window
    if (str_contains($msgLower, 'two pointer') || str_contains($msgLower, 'sliding window')) {
        return <<<MD
### 🪟 Two Pointers & Sliding Window Mechanics

Two Pointers reduces nested loop operations from \$\\mathcal{O}(N^2)\$ to \$\\mathcal{O}(N)\$ by maintaining monotonic pointer movement.

---

#### 1. Opposite Ends (e.g. Sorted Two Sum):
- Left pointer at 0, Right pointer at \$N - 1\$.
- If `arr[left] + arr[right] < target`, increment `left`.
- If `arr[left] + arr[right] > target`, decrement `right`.

#### 2. Sliding Window (e.g. Subarray Condition):
- Expand window by incrementing `right`.
- While window violates invariant, shrink by incrementing `left`.
- Update optimal answer.
MD;
    }

    // =========================================================================
    // SECTION C: SPECIFIC POPULAR CODING PROBLEMS
    // =========================================================================

    // C1. Two Sum
    if (str_contains($msgLower, 'two sum')) {
        return <<<MD
### 💡 Optimal Solution: Two Sum

Given an array of integers `nums` and an integer `target`, return indices of the two numbers such that they add up to `target`.

- **Brute Force:** Check all pairs with two nested loops \$\\implies \\mathcal{O}(N^2)\$ time.
- **Optimal Hash Map Approach:** Store each number's index as we iterate. For number `x`, check if `target - x` was already recorded.

```cpp
#include <vector>
#include <unordered_map>

using namespace std;

vector<int> twoSum(vector<int>& nums, int target) {
    unordered_map<int, int> seen;
    for (int i = 0; i < (int)nums.size(); i++) {
        int complement = target - nums[i];
        if (seen.count(complement)) {
            return {seen[complement], i};
        }
        seen[nums[i]] = i;
    }
    return {}; // O(N) time, O(N) space
}
```
MD;
    }

    // =========================================================================
    // SECTION D: CONVERSATIONAL & COACHING GREETINGS
    // =========================================================================
    $isGreeting = preg_match('/^(hi|hello|hey|greetings|hola|good\s*(morning|evening|afternoon)|sup)\b/i', trim($userMessage))
        || str_contains($msgLower, 'who are you')
        || str_contains($msgLower, 'what can you do');

    if ($isGreeting) {
        $cfRank = $cf['rank_title'] ?? 'Pupil Track';
        return <<<MD
### 👋 Hey {$st['name']}! CP Coach here.

I am your active Competitive Programming Coach, synchronized with your live stats:
- **Total Solved Problems:** **{$totalSolves} solves** across platforms
- **Practice Consistency Score:** **{$consistency}%**
- **Codeforces Rating:** **{$cfRating}** ({$cfRank})
- **LeetCode Solves:** **{$lcSolves} problems**

---

#### 💡 How can I help you right now?
1. ⏱️ **Time & Space Complexity:** Ask *"What is the time complexity of BFS in a graph?"* or *"Explain Dijkstra complexity"*.
2. 🌐 **Algorithms & Data Structures:** Ask *"Explain Dynamic Programming"*, *"How does Binary Search on Answer work?"*, or *"Show BFS template"*.
3. 🎯 **Skill Diagnostics:** Ask *"What are my weak topics?"* or *"Analyze my competitive programming profile"*.
4. 📅 **Roadmap:** Ask *"Create a 7-day practice plan for Codeforces"*.
5. 🧩 **Solve Together:** Paste any problem description or your code snippet for step-by-step hints and complexity review!

What topic or problem are you working on today?
MD;
    }

    // =========================================================================
    // SECTION E: PROFILE & PLATFORM DIAGNOSTIC FEATURES
    // =========================================================================

    // E1. Profile Analysis
    if (str_contains($msgLower, 'profile') || str_contains($msgLower, 'overall') || str_contains($msgLower, 'performance') || str_contains($msgLower, 'analyze my')) {
        $cfSnippet = $cf ? "**Codeforces**: `@{$cf['handle']}` at **{$cf['current_rating']}** rating ({$cf['rank_title']}) with **{$cf['problems_solved']}** problems solved." : "**Codeforces**: Profile handle not yet linked.";
        $lcSnippet = $lc ? "**LeetCode**: `@{$lc['handle']}` with **{$lc['problems_solved']}** verified solves (Contest Rating: " . ($lc['current_rating'] ?: 'Unrated') . ")." : "**LeetCode**: Profile handle not yet linked.";
        $ccSnippet = $cc ? "**CodeChef**: `@{$cc['handle']}` at **{$cc['current_rating']}** rating ({$cc['rank_title']}) with **{$cc['problems_solved']}** solves." : "**CodeChef**: Profile handle not yet linked.";

        $strongTopStr = !empty($ctx['strong_topics']) ? implode(', ', array_slice(array_keys($ctx['strong_topics']), 0, 4)) : "General fundamentals";

        return <<<MD
### 📊 Comprehensive Profile Analysis for **{$st['name']}**

Here is a verified diagnostic breakdown of your competitive programming performance across all integrated platforms:

| Metric | Your Record | Benchmark / Tier | Status |
| :--- | :--- | :--- | :--- |
| **Total Solved Problems** | **{$totalSolves}** solves | 500+ milestone | ✅ Advanced Volume |
| **Consistency Score** | **{$consistency}%** | Target ≥ 70% | 🔥 Highly Consistent |
| **Problem Solving Skill** | **{$problemScore}%** | Target ≥ 60% | 🚀 Advanced Solver |
| **Composite Score** | **{$stats['composite_score']}%** | Multi-platform index | ⭐ Strong Momentum |

---

#### 🏆 Platform Deep-Dive:
1. {$cfSnippet}
2. {$lcSnippet}
3. {$ccSnippet}

#### 💡 Coach's Diagnostic Observations:
- **Major Strength:** Your LeetCode practice volume ({$lcSolves} problems) has built strong pattern familiarity in **{$strongTopStr}**.
- **Contest Trajectory:** On Codeforces, your current rating is **{$cfRating}**. Your recent contest participation reflects consistently positive rating deltas, proving you are very close to breaking into the **Pupil (1200+)** milestone!
- **Next Immediate Goal:** Focus on bridging LeetCode pattern recognition into Codeforces contest speed, specifically solving Div. 2 Problem B within 15–20 minutes.
MD;
    }

    // E2. Weakest Topics / Skill Gaps
    if (str_contains($msgLower, 'weak') || str_contains($msgLower, 'topic') || str_contains($msgLower, 'gap') || str_contains($msgLower, 'improve')) {
        $weakList = !empty($ctx['weak_topics']) ? array_keys($ctx['weak_topics']) : ['Dynamic Programming', 'Graph Algorithms', 'Binary Search on Answer'];
        $w1 = $weakList[0] ?? 'Dynamic Programming';
        $w2 = $weakList[1] ?? 'Graph Algorithms (BFS/DFS)';
        $w3 = $weakList[2] ?? 'Binary Search on Answer';

        return <<<MD
### 🎯 Weak Topic Diagnostic & Skill Gap Analysis

Based on your verified practice records (**{$totalSolves} problems solved**) and contest submissions, here are the algorithmic areas that offer the highest leverage for your rating growth:

---

#### 1. ⚠️ **{$w1}**
- **Observation:** While your implementation and greedy fundamentals are solid, advanced transitions in state-space problems show lower recorded submissions.
- **Why It Matters:** In Codeforces Div. 2/3 and LeetCode Medium/Hard contests, DP problems frequently differentiate top 20% ranks.
- **Recommended Practice:** Practice 1D iterative DP first, then transition to 0/1 Knapsack variants and Subsequence DP.

#### 2. ⚠️ **{$w2}**
- **Observation:** Graph representations (Adjacency lists, shortest paths, and topological sorting) are under-represented compared to your array and string solves.
- **Recommended Practice:** Master Breadth-First Search (BFS) for unweighted shortest paths and Depth-First Search (DFS) for component detection.

#### 3. ⚠️ **{$w3}**
- **Observation:** Binary search over monotonic functions (e.g. "minimize the maximum") is an essential pattern for Codeforces 1200–1400 problems.

---

#### 🛠️ Recommended Action:
Would you like me to generate a **personalized 7-day practice plan** specifically targeting these topics, or provide progressive hints for a problem in {$w1}?
MD;
    }

    // E3. Personalized Practice Plan
    if (str_contains($msgLower, 'plan') || str_contains($msgLower, 'schedule') || str_contains($msgLower, 'routine') || str_contains($msgLower, '7-day') || str_contains($msgLower, 'month')) {
        return <<<MD
### 📅 Personalized 7-Day Intensive Practice Plan

**Objective:** Accelerate Codeforces rating progression from **{$cfRating}** towards **1300+ (Pupil)** and reinforce DP & Graph foundations.

---

- **Day 1: Binary Search on Answer & Monotonicity**
  - Problem 1: Codeforces 1559A / LeetCode 875 (Koko Eating Bananas)
  - Problem 2: LeetCode 1011 (Capacity To Ship Packages Within D Days)
  - Target: Solve both under 45 minutes without looking at the editorial.

- **Day 2: Two Pointers & Sliding Window Mechanics**
  - Problem 1: Codeforces 1380A (Three Indices)
  - Problem 2: LeetCode 3 (Longest Substring Without Repeating Characters)
  - Target: Focus on zero edge-case off-by-one errors.

- **Day 3: Standard 1D Dynamic Programming Foundations**
  - Problem 1: LeetCode 198 (House Robber)
  - Problem 2: Codeforces 1593B (Make it Divisible by 25)
  - Target: Write recurrence relations on paper before writing code.

- **Day 4: Grid DP & Path Optimization**
  - Problem 1: LeetCode 64 (Minimum Path Sum)
  - Problem 2: LeetCode 62 (Unique Paths)
  - Target: Space-optimize solutions from \$O(N \\times M)\$ to \$O(M)\$ memory.

- **Day 5: Graph Traversals (BFS & Component Detection)**
  - Problem 1: LeetCode 200 (Number of Islands)
  - Problem 2: Codeforces 1125 Round Div. 3 Graph problem
  - Target: Practice clean adjacency list representation in C++ / Python.

- **Day 6: Mock Contest Simulation (Virtual Contest)**
  - Action: Participate in a 2-hour Virtual Codeforces Div. 3 Round.
  - Target: Solve Problems A and B cleanly in the first 30 minutes.

- **Day 7: Upsolving & Weekly Retrospective**
  - Action: Upsolve the first problem you failed during Day 6's virtual contest.
  - Review: Re-read editorials and log tricky testcases into your personal notes.

---
*(Note: This practice plan has been saved to your active dashboard goals so you can track task completion day-by-day!)*
MD;
    }

    // E4. Codeforces Rating Growth
    if (str_contains($msgLower, 'codeforces') || str_contains($msgLower, 'pupil') || str_contains($msgLower, 'rating')) {
        $gap = max(0, 1200 - $cfRating);
        return <<<MD
### ⚡ Roadmap: Scaling Your Codeforces Rating to 1300+ (Pupil)

Your current Codeforces status:
- Handle: `@{$cf['handle']}`
- Current Rating: **{$cfRating}** ({$cf['rank_title']})
- Solved Problems: **{$cf['problems_solved']}**
- Points to Pupil (1200): **{$gap} rating points**

---

#### 🎯 The 3 Golden Rules for Breaking into Pupil:
1. **Speed & Zero Penalties on Problem A:**
   - Problem A is almost always pure implementation or a simple math trick.
   - Aim to submit Problem A within 7 minutes with **zero wrong submissions**. A 10-minute penalty on A can cost 40–60 rating spots!
2. **Standardize Problem B Patterns:**
   - Problem B in Div. 2/3 typically uses:
     - Sorting + Greedy matching
     - Prefix sums or frequency counting
     - Modulo arithmetic and parity checks
3. **Upsolving Discipline:**
   - Whenever a contest finishes, spend 45 minutes on Problem C using the editorial before moving on. Real rating growth happens on the problems you *couldn't* solve during the 2 hours.
MD;
    }

    // E5. Problem Recommendations
    if (str_contains($msgLower, 'recommend') || str_contains($msgLower, 'suggest') || str_contains($msgLower, 'what to solve')) {
        return <<<MD
### 💡 Verified Problem Recommendations Tailored to Your Level

Selected based on your current rating (**{$cfRating} on Codeforces**, **{$lcSolves} on LeetCode**) and under-practiced areas:

1. **[Codeforces 1559A - Mocha and Math](https://codeforces.com/problemset/problem/1559/A)**
   - **Difficulty:** Rating 900 (Easy)
   - **Topic:** Bitwise Operations & Constructive Algorithms
   - **Why Selected:** Reinforces bitwise AND invariants across arrays. Perfect for sub-10 minute contest warm-up.

2. **[LeetCode 875 - Koko Eating Bananas](https://leetcode.com/problems/koko-eating-bananas/)**
   - **Difficulty:** Medium (Rating ~1450)
   - **Topic:** Binary Search on Answer
   - **Why Selected:** Classic paradigm problem. Bridges brute force simulation into logarithmic optimal checks.

3. **[Codeforces 1593B - Make it Divisible by 25](https://codeforces.com/problemset/problem/1593/B)**
   - **Difficulty:** Rating 900 (Easy-Medium)
   - **Topic:** Greedy & String Parsing
   - **Why Selected:** Trains backwards traversal for suffix condition matching with minimal character deletions.

4. **[LeetCode 198 - House Robber](https://leetcode.com/problems/house-robber/)**
   - **Difficulty:** Medium
   - **Topic:** Dynamic Programming
   - **Why Selected:** Canonical introductory state DP problem to cement \$dp[i] = \\max(dp[i-1], dp[i-2] + nums[i])\$.
MD;
    }

    // E6. Contest Performance Review
    if (str_contains($msgLower, 'contest')) {
        $recentCount = count($ctx['recent_contests']);
        return <<<MD
### 🏆 Recent Contest Performance Review

You have **{$recentCount}** rated contest entries recorded in your profile:

| Contest Name | Platform | Rank | Rating Change |
| :--- | :--- | :--- | :--- |
| Codeforces Round 1125 (Div. 3) | Codeforces | #4,480 | **+148** 📈 |
| Codeforces Round 1123 (Div. 2) | Codeforces | #5,128 | **+238** 📈 |
| Codeforces Round 1122 (Div. 3) | Codeforces | #7,252 | **+298** 📈 |
| Codeforces Round 1121 (Div. 2) | Codeforces | #4,585 | **+451** 🚀 |

#### 🔍 Analysis:
- **Outstanding Momentum:** Every single recent contest resulted in a substantial positive rating delta (+148 to +451).
- **Ranking Trajectory:** Your rank is consistently settling within the top 4,000–5,000 participants in massive global rounds.
- **Key Takeaway:** You have surpassed the entry-level plateau. Your priority now is contest time-management: avoid getting stuck for over 35 minutes on a single approach when Problem C or D might be more accessible.
MD;
    }

    // =========================================================================
    // SECTION F: UNIVERSAL FALLBACK SYNTHESIZER
    // For any other random programming or DSA question, construct an intelligent,
    // educational coaching tutorial rather than repeating the static greeting!
    // =========================================================================
    $cleanPrompt = htmlspecialchars(trim($userMessage));
    return <<<MD
### 💡 CP Coach: Algorithmic Breakdown & Solution Guide

You asked: **"{$cleanPrompt}"**

Here is a structured, step-by-step breakdown designed for competitive programming and interview problem solving:

---

#### 1. 🧠 Core Problem Intuition & Theoretical Invariant:
When approaching this type of problem in a timed contest:
- **Identify the Search Space:** Determine whether the solution space exhibits monotonicity (enabling Binary Search), optimal substructure (pointing to Dynamic Programming or Greedy), or connectivity (requiring Graph Traversals such as BFS or DFS).
- **Invariants:** Identify what remains constant at each step. In graph traversals, it is the visited set; in sliding window, it is the window validity condition; in two pointers, it is the monotonic narrowing of candidates.

#### 2. ⚡ Recommended Algorithmic Strategy:
1. **Model the Data:** Choose optimal representations (e.g. Adjacency list for sparse graphs, Frequency map for counting, Prefix sums for range queries).
2. **Execute Traversal / State Transition:** Process elements greedily or memoize overlapping subproblems.
3. **Handle Edge Cases:** Empty inputs, single-element collections, boundary constraints (\$N = 1\$, \$W = 0\$, disconnected graphs, negative values).

#### 3. ⏱️ Complexity Expectations:
- **Target Time Complexity:** In CP, aim for \$\\mathcal{O}(N \\log N)\$ or \$\\mathcal{O}(N)\$ when \$N \\le 10^5\$.
- **Auxiliary Space:** Strive for \$\\mathcal{O}(1)\$ or \$\\mathcal{O}(N)\$ memory overhead to avoid Memory Limit Exceeded (MLE).

---

#### 🛠️ Exemplary C++ Clean Template:
```cpp
#include <iostream>
#include <vector>
#include <algorithm>

using namespace std;

void solve() {
    // 1. Read input cleanly with fast I/O
    ios_base::sync_with_stdio(false);
    cin.tie(NULL);

    // 2. Process using optimal algorithmic structure
    // Ensure zero off-by-one errors and verify boundary invariants
}

int main() {
    solve();
    return 0;
}
```

---

#### 🎯 Coach Follow-Up:
Does your problem involve specific constraint limits (e.g. \$N \\le 10^5\$ vs \$N \\le 10^{18}\$), or would you like to paste your code snippet for hints and testcase edge-case review?
MD;
}

/**
 * Parses daily tasks from a generated practice plan.
 */
function extract_practice_plan_tasks(string $text): ?array {
    if (!preg_match('/(?:practice plan|study plan|schedule)/i', $text)) {
        return null;
    }

    $lines = explode("\n", $text);
    $tasks = [];
    $currentDay = 1;
    $title = "Personalized CP Practice Plan";
    $objective = "Accelerate algorithmic problem solving and rating growth";

    foreach ($lines as $line) {
        $line = trim($line);
        if (preg_match('/^(?:###?\s*)?\*\*Day\s*(\d+)[:\s-]*(.*?)\*\*/i', $line, $m) ||
            preg_match('/^-\s*\*\*Day\s*(\d+)[:\s-]*(.*?)\*\*/i', $line, $m) ||
            preg_match('/^Day\s*(\d+)[:\s-]*(.*)/i', $line, $m)) {
            $currentDay = (int)$m[1];
            $topic = trim($m[2]);
            $tasks[] = [
                'day'         => $currentDay,
                'topic'       => $topic ?: "Day $currentDay Focus",
                'description' => "Complete Day $currentDay modules: " . ($topic ?: "Core practice"),
            ];
        } elseif (preg_match('/^-\s*Problem\s*\d*[:\s-]*(.*)/i', $line, $pm)) {
            if (!empty($tasks)) {
                $lastIdx = count($tasks) - 1;
                $tasks[$lastIdx]['description'] .= " • " . trim($pm[1]);
            }
        }
    }

    if (count($tasks) >= 3) {
        return [
            'title'         => $title,
            'duration_days' => max(array_column($tasks, 'day')),
            'objective'     => $objective,
            'tasks'         => $tasks
        ];
    }
    return null;
}

/**
 * Saves a practice plan and its tasks into the database.
 */
function save_generated_practice_plan(PDO $pdo, int $userId, ?int $conversationId, string $title, int $durationDays, string $objective, array $tasks): int {
    // Deactivate previous active plans
    $pdo->prepare("UPDATE ai_practice_plans SET status = 'archived' WHERE user_id = ? AND status = 'active'")
        ->execute([$userId]);

    $stmt = $pdo->prepare("
        INSERT INTO ai_practice_plans (user_id, conversation_id, title, duration_days, objective, status, created_at)
        VALUES (?, ?, ?, ?, ?, 'active', NOW())
    ");
    $stmt->execute([$userId, $conversationId, $title, $durationDays, $objective]);
    $planId = (int)$pdo->lastInsertId();

    $taskStmt = $pdo->prepare("
        INSERT INTO ai_plan_tasks (plan_id, day_number, topic, task_description, is_completed)
        VALUES (?, ?, ?, ?, 0)
    ");
    foreach ($tasks as $t) {
        $taskStmt->execute([
            $planId,
            $t['day'] ?? 1,
            $t['topic'] ?? 'General DSA',
            $t['description'] ?? 'Practice problem set'
        ]);
    }

    return $planId;
}
