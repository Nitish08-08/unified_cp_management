# Unified Competitive Programming Tracker & Mentor Command Center

Track **Codeforces**, **LeetCode**, and **CodeChef** progress in one place with **Groq-powered AI Coaching** & **Mentor Analytics** — built with **Python (Django + Django REST Framework)** on the backend and **HTML, CSS, JavaScript & React (Vite)** on the frontend.

## Tech Stack
- **Backend:** Python 3.10+, Django 5, Django REST Framework, Token Authentication, MySQL/TiDB Cloud (or SQLite for local dev)
- **Frontend:** React 19, React Router, Vite, HTML5, CSS3, JavaScript
- **AI Coach:** Groq API (`qwen/qwen3.8-27b`, `llama-3.3-70b-versatile`, `llama-3.1-8b-instant`, `mixtral-8x7b-32768`)

## Project Structure
```
unified_cp_management/
├── backend/                # Django REST API
│   ├── config/             # Django settings & root URLs
│   ├── core/               # Models, serializers, views, services (sync_cf, sync_lc, sync_cc, groq_service, ai_coach, scoring)
│   ├── manage.py
│   └── requirements.txt
├── frontend/               # React + Vite UI
│   ├── index.html
│   ├── package.json
│   └── src/
│       ├── pages/          # Landing, Login, Register, MentorRegister, Dashboard, Platforms, Contests, Problems, AICoach, MentorDashboard, MentorStudentDetail
│       ├── components/     # Navbar
│       └── context/        # AuthContext
├── certs/                  # SSL certificates
├── database/               # Reference SQL schema
└── .env.example
```

## Quick Start

### 1. Backend (Django)
```bash
python -m venv .venv
.venv\Scripts\activate
pip install -r backend/requirements.txt
cd backend
python manage.py migrate
python manage.py runserver
```

### 2. Frontend (React + Vite)
```bash
cd frontend
npm install
npm run dev
```

Open `http://localhost:5173` in your browser.
