# 📘 Unified Competitive Programming Management System: Complete Architecture & Engineering Reference

---

## 📑 Table of Contents
1. [Executive Summary & Problem Statement](#1-executive-summary--problem-statement)
2. [High-Level Architecture & Flow Diagrams](#2-high-level-architecture--flow-diagrams)
3. [Technology Stack & Infrastructure](#3-technology-stack--infrastructure)
4. [Complete Project Structure & File Guide](#4-complete-project-structure--file-guide)
5. [Core Functional Modules](#5-core-functional-modules)
   - [5.1 Authentication & Role-Based Access Control (RBAC)](#51-authentication--role-based-access-control-rbac)
   - [5.2 Platform Synchronizations (Codeforces, LeetCode, CodeChef)](#52-platform-synchronizations-codeforces-leetcode-codechef)
   - [5.3 Statistical Engine & Scoring Formulas](#53-statistical-engine--scoring-formulas)
   - [5.4 Mentor Command Center & Relationship Workflow](#54-mentor-command-center--relationship-workflow)
   - [5.5 Student AI Coach (Groq API & Qwen 3.8 27B / Llama 3.3 70B)](#55-student-ai-coach-groq-api--qwen-38-27b--llama-33-70b)
   - [5.6 Vector Search & RAG Foundation (Qdrant Cloud)](#56-vector-search--rag-foundation-qdrant-cloud)
6. [Database Schema & Data Models](#6-database-schema--data-models)
7. [API Endpoints Reference](#7-api-endpoints-reference)
8. [Security & Access Control Specifications](#8-security--access-control-specifications)
9. [Configuration, Deployment & DevOps Guide](#9-configuration-deployment--devops-guide)
10. [Automated Testing & Verification Suite](#10-automated-testing--verification-suite)

---

## 1. Executive Summary & Problem Statement

### The Problem
Competitive programmers routinely practice across multiple disparate platforms: **Codeforces** (for live timed contests and algorithmic rating), **LeetCode** (for technical interview preparation and topic-wise DSA), and **CodeChef** (for community challenges and long-form contest problems). This fragmentation causes severe pain points:
- **No Consolidated Picture:** Students cannot view their true cross-platform trajectory, combined solve counts, or aggregate consistency metrics.
- **Mentor Blindspots:** Academic mentors, competitive programming clubs, and team coaches lack a single dashboard to monitor student cohorts, compare progress, and diagnose weak topic areas across platforms.
- **Generic AI Guidance:** Standard LLM chatbots fail to understand competitive programming context, while rigid rule-based bots provide canned answers that recite personal statistics instead of solving technical algorithmic questions.

### The Solution: Unified CP Management
A modular, production-ready web application built in **PHP 8.x** and **MySQL / TiDB Cloud Serverless** that combines:
1. **Automated Cross-Platform Sync:** Aggregates live ratings, solve counts, and contest histories from Codeforces (REST API), LeetCode (GraphQL API), and CodeChef (DOM Scraper).
2. **Proprietary Scoring Formulas:** Computes Composite Performance, Consistency Score, and Problem Solving Skills Score.
3. **Mentor Command Center:** Secure, IDOR-protected portal for tracking assigned cohorts with search, platform filters, feedback, and student drilldown.
4. **Groq-Powered Student AI Coach:** Ultra-low latency, dynamic conversational AI utilizing **Qwen 3.8 27B** and **Llama 3.3 70B**, featuring zero canned fallbacks, strict negative constraints against unsolicited stat recitation, multi-turn memory, sliding-window rate limiting, and in-browser key/model configuration.
5. **Qdrant Cloud Integration:** Vector database connectivity for knowledge retrieval and future RAG pipelines.

---

## 2. High-Level Architecture & Flow Diagrams

### System Architecture Overview

```mermaid
flowchart TD
    subgraph Clients["Frontend Clients (Browser)"]
        StudentUI["Student Dashboard & AI Coach<br/>(public/dashboard.php, ai_coach.php)"]
        MentorUI["Mentor Command Center<br/>(public/mentor_dashboard.php, mentor_student_detail.php)"]
    end

    subgraph Server["Application Server (Vercel Serverless / PHP 8.x)"]
        Router["Front Controller & Router<br/>(api/index.php, public/index.php)"]
        Auth["RBAC & Session Guards<br/>(includes/helpers.php)"]
        
        subgraph Services["Core Backend Services"]
            SyncCF["Codeforces Sync<br/>(services/sync_cf.php)"]
            SyncLC["LeetCode Sync<br/>(services/sync_lc.php)"]
            SyncCC["CodeChef Sync<br/>(services/sync_cc.php)"]
            GroqEngine["Groq AI Client<br/>(services/groq_service.php)"]
            CoachService["AI Context & Planner<br/>(services/ai_coach_service.php)"]
        end
    end

    subgraph DataTier["Data & Cloud Services"]
        TiDB[("TiDB Cloud Serverless MySQL<br/>SSL via certs/ca.pem")]
        GroqAPI[("Groq API<br/>(Qwen 3.8 27B / Llama 3.3 70B)")]
        Qdrant[("Qdrant Cloud<br/>Vector Database")]
        Platforms[("External Platforms<br/>(Codeforces, LeetCode, CodeChef)")]
    end

    StudentUI --> Router
    MentorUI --> Router
    Router --> Auth
    Auth --> Services

    SyncCF -->|REST API| Platforms
    SyncLC -->|GraphQL API| Platforms
    SyncCC -->|HTTPS Scraper| Platforms

    GroqEngine -->|HTTPS POST| GroqAPI
    CoachService --> GroqEngine
    CoachService --> TiDB
    Services --> TiDB
    CoachService -.->|Future RAG| Qdrant
```

---

### Student & Mentor Relationship Lifecycle

```mermaid
sequenceDiagram
    autonumber
    actor Mentor as Mentor / Coach
    actor Student as Student / Mentee
    participant System as Unified CP Backend
    participant DB as TiDB Cloud Database

    Note over Mentor,Student: 1. Registration & Security
    Student->>System: Register as Student (public/register.php)
    System->>DB: INSERT INTO users (role='student')
    Mentor->>System: Register as Mentor with MENTOR_SECRET_KEY (public/mentor_register.php)
    System->>DB: INSERT INTO users (role='mentor')

    Note over Mentor,Student: 2. Mentor Invitation Workflow
    Mentor->>System: Search student by email or username
    System->>DB: Query student existence
    Mentor->>System: Submit Mentorship Invitation (public/mentor_dashboard.php)
    System->>DB: INSERT INTO mentor_student_relationships (mentor_id, student_id, status='pending')

    Note over Mentor,Student: 3. Student Authorization & Acceptance
    Student->>System: View pending invites on Dashboard
    Student->>System: Accept Invitation
    System->>DB: UPDATE mentor_student_relationships SET status='accepted'

    Note over Mentor,Student: 4. IDOR-Protected Monitoring
    Mentor->>System: Access mentor_student_detail.php?student_id=X
    System->>DB: Verify active accepted relationship exists
    alt Relationship Accepted
        System->>Mentor: Render full cross-platform analytics & feedback portal
    else Unauthorized / Pending
        System->>Mentor: HTTP 403 Forbidden Access Denied
    end
```

---

### Groq AI Coach Execution Pipeline

```mermaid
flowchart LR
    UserMsg["Student Question<br/>(e.g., 'Time complexity of BFS?')"] --> API["public/ai_coach_api.php"]
    
    API --> RateCheck{"Rate Limit Check<br/>(15 req/min)"}
    RateCheck -->|Exceeded| Err429["HTTP 429 Error"]
    RateCheck -->|Passed| BuildContext["services/ai_coach_service.php<br/>Extract Student Metrics"]
    
    BuildContext --> IntentCheck{"Prompt Intent Classification"}
    IntentCheck -->|General Algorithmic Query| PureAlgo["Strict Negative Prompt:<br/>No personal stats recitation"]
    IntentCheck -->|Profile / Plan Query| ProfilePrompt["Inject Structured<br/>Student Profile Data"]
    
    PureAlgo --> GroqCall["services/groq_service.php<br/>cURL to Groq API"]
    ProfilePrompt --> GroqCall
    
    GroqCall --> KeyResolve{"Key Resolution<br/>Session > .env"}
    KeyResolve -->|No Key| HonestErr["HTTP 401 Error with 1-Click Retry"]
    KeyResolve -->|Valid Key| CallGroq["Invoke qwen/qwen3.8-27b<br/>(max_tokens: 950)"]
    
    CallGroq --> ParseResponse["Extract Assistant Message & Detect Plans"]
    ParseResponse --> SaveDB["Persist to ai_messages<br/>(Auto-save detected plans)"]
    SaveDB --> Render["Stream to Frontend with Syntax Highlighting"]
```

---

## 3. Technology Stack & Infrastructure

| Component | Technology | Rationale |
| :--- | :--- | :--- |
| **Backend Runtime** | PHP 8.2+ | Serverless-ready, fast cold starts, native cURL & PDO drivers |
| **Primary Database** | TiDB Cloud Serverless (MySQL 8.0 compatible) | Distributed, auto-scaling SQL with SSL encryption (`certs/ca.pem`) |
| **Frontend Architecture** | Modern Vanilla JavaScript (ES6+), Semantic HTML5, Custom CSS3 | Lightweight, zero build-step overhead, instant page loads, mobile responsive |
| **AI Inference Engine** | Groq API (`https://api.groq.com/openai/v1/chat/completions`) | Ultra-fast LPU inference (300–800 tokens/sec) enabling instantaneous tutoring |
| **Default AI Model** | `qwen/qwen3.8-27b` | High-performance reasoning, advanced coding, and DSA tutoring |
| **Fallback AI Model** | `llama-3.3-70b-versatile` | Meta's flagship open-weights model for deep architectural problem solving |
| **Vector Database** | Qdrant Cloud | Vector indexing and hybrid search for CP problem embeddings |
| **Deployment Platform** | Vercel Serverless (`vercel-php@0.9.0`) | Automated continuous deployment via Git with zero server maintenance |

---

## 4. Complete Project Structure & File Guide

```
unified_cp_management/
│
├── public/                               # Publicly accessible web root
│   ├── index.php                         # Application entry router; handles redirection
│   ├── index.html                        # Marketing landing page with feature cards
│   ├── login.php                         # Unified authentication portal (student & mentor)
│   ├── register.php                      # Student account creation page
│   ├── logout.php                        # Destroys session and cleans authentication cookies
│   ├── dashboard.php                     # Student command center (analytics, charts, badges)
│   ├── ai_coach.php                      # Student AI Coach interface & settings modal
│   ├── ai_coach_api.php                  # REST API for AI Coach (rate limits, IDOR checks)
│   ├── mentor_dashboard.php              # Mentor Command Center: cohort overview & search
│   ├── mentor_register.php               # Mentor signup secured by MENTOR_SECRET_KEY
│   ├── mentor_student_detail.php         # Mentor student drilldown & feedback interface
│   ├── manage_platforms.php              # Connect & update handles for CF, LC, CC
│   ├── record_contest.php                # Manual contest entry logger & historical log
│   ├── add_problem.php                   # Manual problem solver log with topic tags
│   ├── refresh_cf.php                    # Triggers live Codeforces sync and redirects
│   ├── refresh_lc.php                    # Triggers live LeetCode sync and redirects
│   ├── refresh_cc.php                    # Triggers live CodeChef sync and redirects
│   └── assets/                           # Static assets directory
│       ├── css/style.css                 # Global CSS variables, themes, cards, layouts
│       └── js/main.js                    # UI interactions, search filters, modal handling
│
├── config/                               # Core configuration
│   └── db.php                            # TiDB Cloud PDO connection handler & .env parser
│
├── includes/                             # Shared UI components and logic
│   ├── header.php                        # Global navbar with role badges and logout
│   ├── footer.php                        # Global footer and copyright
│   └── helpers.php                       # Mathematical formulas, auth guards, mentor queries
│
├── services/                             # Business logic & external API integrations
│   ├── groq_service.php                  # Groq API client with model registry & rate limits
│   ├── ai_coach_service.php              # System prompts, student context, practice plan parser
│   ├── sync_cf.php                       # Codeforces REST API scraper & rating calculator
│   ├── sync_lc.php                       # LeetCode GraphQL fetcher & submission parser
│   └── sync_cc.php                       # CodeChef web scraper & rating tracker
│
├── database/                             # Database scripts
│   ├── clean_schema.sql                  # Production DDL schema with foreign keys
│   └── competitive_cp.sql                # Full database dump with sample platforms & data
│
├── tests/                                # Automated verification test suites
│   ├── test_ai_coach_audit.php           # Audit suite verifying Tests A–G, IDOR & prompt logic
│   ├── test_groq_service.php             # Groq client model registry, live probe & 429 tests
│   ├── test_db.php                       # Database connection and SSL verification test
│   └── test_mentor_workflow.php          # Mentor invitation and relationship test
│
├── certs/                                # Security certificates
│   └── ca.pem                            # TiDB Cloud SSL root certificate authority
│
├── api/                                  # Vercel serverless gateway
│   └── index.php                         # Serverless routing bridge for Vercel
│
├── index.php                             # Local development root router
├── vercel.json                           # Vercel deployment and routing rules
├── .env.example                          # Environment configuration template
├── .gitignore                            # Git ignore file protecting .env and logs
└── README.md                             # GitHub README documentation
```

---

## 5. Core Functional Modules

### 5.1 Authentication & Role-Based Access Control (RBAC)
- **Two Distinct Roles:** `student` and `mentor`.
- **Passkey-Guarded Mentor Registration:** Anyone can sign up as a student, but becoming a mentor requires entering the institutional passkey (`MENTOR_SECRET_KEY`) defined in the environment.
- **Session Protection:** All dashboard pages enforce `requireAuth('student')` or `requireAuth('mentor')`. Unauthorized requests are redirected to `login.php`.
- **Session Hardening:** Cookies use `HttpOnly`, `SameSite=Lax`, and `Secure` (when running over HTTPS).

---

### 5.2 Platform Synchronizations (Codeforces, LeetCode, CodeChef)

#### 1. Codeforces (`services/sync_cf.php`)
- Queries the official Codeforces API:
  - `https://codeforces.com/api/user.info?handles={handle}` → Extracts current rating, max rating, and rank title.
  - `https://codeforces.com/api/user.status?handle={handle}&from=1&count=1000` → Parses distinct solved problems and topic tags.
  - `https://codeforces.com/api/user.rating?handle={handle}` → Syncs official contest participation history and rating deltas.

#### 2. LeetCode (`services/sync_lc.php`)
- Uses LeetCode’s official GraphQL endpoint: `https://leetcode.com/graphql`.
- Dispatches structured queries to extract:
  - `matchedUser(username: $username)` → Total solves broken down by Easy, Medium, and Hard.
  - `userContestRanking(username: $username)` → Contest rating, global ranking, and attended contests.

#### 3. CodeChef (`services/sync_cc.php`)
- Performs HTTPS request to `https://www.codechef.com/users/{handle}`.
- Parses the DOM using DOMDocument & XPath to extract star rating (e.g. 3★), current rating, peak rating, and global rank.

---

### 5.3 Statistical Engine & Scoring Formulas
Located in [`includes/helpers.php`](file:///c:/project/unified_cp_management/includes/helpers.php), the `recalculateAggregatedStats()` function recomputes 3 scores for each student:

#### 1. Composite Performance Score ($0 - 100$)
$$S_{\text{composite}} = \frac{R_{\text{effective}} - R_{\text{min}}}{R_{\text{target}} - R_{\text{min}}} \times 100$$
Where $R_{\text{effective}} = (0.7 \times R_{\text{current}}) + (0.3 \times R_{\text{max}})$, evaluated against platform benchmarks (Codeforces: 800–2000, LeetCode: 1200–2200, CodeChef: 1200–2000).

#### 2. Consistency Score ($0 - 100$)
Evaluates contest participation and problem volume over recent time intervals:
$$S_{\text{consistency}} = \min\left(100, (\text{Contests} \times 10) + \left(\frac{\text{Problems Solved}}{10}\right)\right)$$

#### 3. Problem Solving Skills Score ($0 - 100$)
Weighted blend reflecting total problem volume ($40\%$) and rating attainment ($60\%$):
$$S_{\text{problem}} = \min(100, (0.4 \times S_{\text{volume}}) + (0.6 \times S_{\text{composite}}))$$

---

### 5.4 Mentor Command Center & Relationship Workflow
The mentor feature enables educational institutions and coding clubs to supervise students:
1. **Student Search & Filtering:** Mentors search students by email or handle, filtering by platform or low consistency score.
2. **Explicit Invitation Model:** A mentor sends an invitation (`mentor_student_relationships` status = `pending`). The student must log in and click **Accept**.
3. **IDOR Prevention:** In [`public/mentor_student_detail.php`](file:///c:/project/unified_cp_management/public/mentor_student_detail.php), before any data is rendered, the backend executes:
   ```sql
   SELECT id FROM mentor_student_relationships 
   WHERE mentor_id = ? AND student_id = ? AND status = 'accepted'
   ```
   If no accepted relationship exists, execution terminates immediately with `HTTP 403 Forbidden`.

---

### 5.5 Student AI Coach (Groq API & Qwen 3.8 27B / Llama 3.3 70B)
Built with direct cURL communication to Groq's API (`services/groq_service.php`):

#### 1. Model Selection & Hierarchy
- **Default:** `qwen/qwen3.8-27b` (high-speed coding & algorithmic reasoning).
- **Secondary:** `llama-3.3-70b-versatile` (deep architectural questions).
- **Lightweight:** `llama-3.1-8b-instant` (instant hints).

#### 2. Key Resolution Hierarchy
1. Session override (`$_SESSION['user_custom_ai_key']`, saved via UI modal).
2. Server environment variable `GROQ_API_KEY` (from `.env` or Vercel).
3. If neither is available: returns clean `HTTP 401` structured JSON with a 1-click retry option in the UI — **never returns canned/mock answers**.

#### 3. System Prompt Strict Negative Constraints
To prevent the model from repeating student statistics on theoretical questions:
```text
CRITICAL: DO NOT recite or mention the student's profile statistics, solve counts, 
or ratings for general questions (Algorithms, Data Structures, Complexity Analysis, 
Debugging, Concept Explanation, Math, General Knowledge).
ONLY discuss their personal statistics when the student explicitly asks about 
their profile, performance, progress, weak areas, personalized practice plan, or contest prep.
```

#### 4. Token Budgeting & OTPM Optimization
Groq enforces a 1000 Output Tokens Per Minute (OTPM) rate limit on free-tier Qwen models. The service dynamically caps `max_tokens` at `950` for Qwen models to prevent HTTP 429 quota exhaustion.

#### 5. Sliding-Window Rate Limiter
The chat endpoint enforces a 15 request/minute limit per session using timestamp tracking:
```php
$_SESSION['ai_request_timestamps'] = array_filter(
    $_SESSION['ai_request_timestamps'] ?? [],
    fn($t) => (time() - $t) < 60
);
if (count($_SESSION['ai_request_timestamps']) >= 15) {
    http_response_code(429);
    echo json_encode(['success' => false, 'error' => 'Rate limit exceeded (15 req/min).']);
    exit;
}
```

---

### 5.6 Vector Search & RAG Foundation (Qdrant Cloud)
The system connects to **Qdrant Cloud Vector Database**:
- **Environment Variables:** `QDRANT_URL` and `QDRANT_API_KEY`.
- **Purpose:** Vector storage for competitive programming problem descriptions, editorial solutions, and topic embeddings, enabling semantic search and context retrieval for the AI Coach.

---

## 6. Database Schema & Data Models

### Entity Relationship Diagram

```mermaid
erDiagram
    users ||--o{ user_platform_profiles : owns
    users ||--o{ aggregated_stats : has
    users ||--o{ ai_conversations : owns
    users ||--o{ student_practice_plans : receives
    users ||--o{ mentor_student_relationships : participates
    users ||--o{ mentor_notes : receives

    platforms ||--o{ user_platform_profiles : targets
    user_platform_profiles ||--o{ contest_performance : records
    ai_conversations ||--o{ ai_messages : contains
    student_practice_plans ||--o{ practice_plan_tasks : consists_of

    users {
        int id PK
        string email UK
        string password_hash
        string name
        enum role "student, mentor"
        datetime created_at
    }

    user_platform_profiles {
        int id PK
        int user_id FK
        int platform_id FK
        string platform_handle
        int current_rating
        int max_rating
        int problems_solved
        datetime last_synced_at
    }

    aggregated_stats {
        int id PK
        int user_id FK
        int total_problems_solved
        decimal consistency_score
        decimal problem_solving_score
        decimal composite_performance
        datetime updated_at
    }

    ai_conversations {
        int id PK
        int user_id FK
        string title
        datetime created_at
        datetime updated_at
    }

    ai_messages {
        int id PK
        int conversation_id FK
        enum sender "user, assistant"
        text content
        datetime created_at
    }

    mentor_student_relationships {
        int id PK
        int mentor_id FK
        int student_id FK
        enum status "pending, accepted, rejected"
        datetime created_at
    }

    student_practice_plans {
        int id PK
        int user_id FK
        string plan_title
        int duration_days
        string target_objective
        datetime created_at
    }

    practice_plan_tasks {
        int id PK
        int plan_id FK
        int day_number
        string task_title
        string topic_tag
        boolean is_completed
    }
```

---

## 7. API Endpoints Reference

### AI Coach REST API (`public/ai_coach_api.php`)

All requests require authenticated student sessions and valid CSRF tokens.

| Action | HTTP Method | Parameters | Description |
| :--- | :--- | :--- | :--- |
| `send_message` | `POST` | `conversation_id`, `message` | Sends prompt to Groq, stores user/assistant turns, returns JSON answer |
| `create_conversation` | `POST` | `title` | Starts a new AI chat thread |
| `get_conversations` | `GET` | — | Lists user's previous chat conversations |
| `get_messages` | `GET` | `conversation_id` | Retrieves message history for a specific conversation (IDOR safe) |
| `delete_conversation` | `POST` | `conversation_id` | Deletes a conversation thread and its associated messages |
| `get_ai_status` | `GET` | — | Returns active AI provider, model name, and configuration state |
| `set_custom_api_key` | `POST` | `api_key`, `model` | Validates and connects user's personal Groq API key in session |
| `get_practice_plans` | `GET` | — | Lists AI-generated practice roadmaps and task completion states |
| `toggle_task` | `POST` | `task_id`, `completed` | Toggles completion checkmark for a practice plan task |

---

## 8. Security & Access Control Specifications

1. **Insecure Direct Object Reference (IDOR) Mitigation:**
   - Every database query for conversations, messages, or student details incorporates the authenticated `user_id`:
     ```php
     $stmt = $pdo->prepare("SELECT * FROM ai_conversations WHERE id = ? AND user_id = ?");
     $stmt->execute([$convId, $_SESSION['user_id']]);
     ```
   - Mentors accessing student detail pages are strictly checked against accepted relationship records.
2. **Credential Sanitization & Leak Prevention:**
   - `.env` is registered in `.gitignore` and verified using `git check-ignore .env`.
   - The Groq API key is consumed only on the backend via PHP cURL; it is never exposed in client-side HTML, JavaScript, or network payloads.
3. **Cross-Site Request Forgery (CSRF) Protection:**
   - All state-altering API POST requests require a valid CSRF token stored in `$_SESSION['csrf_token']`.
4. **Input Sanitization & Output Encoding:**
   - Database operations use parameterized PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`).
   - All dynamic output in HTML templates is escaped with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')`.

---

## 9. Configuration, Deployment & DevOps Guide

### Environment Configuration (`.env`)

```ini
# TiDB Cloud Serverless Connection
DB_HOST=gateway01.ap-northeast-1.prod.aws.tidbcloud.com
DB_PORT=4000
DB_NAME=competitive_cp
DB_USER=root
DB_PASS=your_tidb_password
MYSQL_ATTR_SSL_CA=certs/ca.pem

# Mentor Security Passkey
MENTOR_SECRET_KEY=MENTOR2026

# Groq AI Configuration
GROQ_API_KEY=gsk_your_groq_key
GROQ_MODEL=qwen/qwen3.8-27b

# Qdrant Vector Cloud
QDRANT_URL=https://your-cluster.qdrant.io
QDRANT_API_KEY=your_qdrant_api_key
```

### Vercel Serverless Deployment Configuration (`vercel.json`)

```json
{
  "version": 2,
  "framework": null,
  "functions": {
    "api/index.php": {
      "runtime": "vercel-php@0.9.0"
    }
  },
  "routes": [
    {
      "src": "/assets/(.*)",
      "dest": "/public/assets/$1"
    },
    {
      "src": "/(.*)",
      "dest": "/api/index.php"
    }
  ]
}
```

---

## 10. Automated Testing & Verification Suite

The repository contains automated PHP verification scripts in the `tests/` directory:

| Test Script | Target | Verification Performed |
| :--- | :--- | :--- |
| [`tests/test_ai_coach_audit.php`](file:///c:/project/unified_cp_management/tests/test_ai_coach_audit.php) | AI Coach Full Audit | **Test F:** Honest error handling on missing key.<br/>**Test G:** IDOR access control between students.<br/>**Tests A–E:** Prompt negative constraints and student data context separation.<br/>**Test C:** Multi-turn history formatting. |
| [`tests/test_groq_service.php`](file:///c:/project/unified_cp_management/tests/test_groq_service.php) | Groq Service Client | Validates `qwen/qwen3.8-27b` model registry, key handshake probe, live responses across 8 prompts, and 15 req/min rate limiters. |
| [`tests/test_db.php`](file:///c:/project/unified_cp_management/tests/test_db.php) | Database Connectivity | Validates SSL handshake with TiDB Cloud and schema integrity. |
| [`tests/test_mentor_workflow.php`](file:///c:/project/unified_cp_management/tests/test_mentor_workflow.php) | Mentorship Security | Validates invitation lifecycle and IDOR prevention for unauthorized mentors. |

### Running the Tests

```bash
# 1. Run AI Coach audit suite
php tests/test_ai_coach_audit.php

# 2. Run Groq API service test
php tests/test_groq_service.php

# 3. Syntax check across all backend files
php -l public/ai_coach.php
php -l public/ai_coach_api.php
php -l services/ai_coach_service.php
php -l services/groq_service.php
```

---
*Created for competitive programmers, algorithm coaches, and computer science faculties.*
